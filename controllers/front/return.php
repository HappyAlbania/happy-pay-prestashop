<?php
/**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

use HappyPay\PrestaShop\ApiException;
use HappyPay\PrestaShop\Checkout;
use HappyPay\PrestaShop\Logger;
use HappyPay\PrestaShop\Payment;
use HappyPay\PrestaShop\Payments;

/**
 * Where the customer lands after the payment page.
 *
 * The address says nothing about the outcome, so the page follows the payment. While the payment still waits for its
 * callback, the page asks Happy Pay for the status itself, so a customer gets an answer within seconds even when a
 * firewall blocks callbacks.
 */
class HappypayReturnModuleFrontController extends ModuleFrontController
{
    private const REFRESH_EVERY_SECONDS = 10;

    public $ssl = true;

    /** @var Happypay */
    public $module;

    private ?Payment $payment = null;

    public function postProcess()
    {
        header('Cache-Control: no-store, private');
        $this->payment = $this->findPayment();
        if ($this->payment === null) {
            Tools::redirect($this->context->link->getPageLink('cart', null, null, ['action' => 'show']));
        }
        if (Tools::isSubmit('cancelHappypay')) {
            $this->cancelPayment();
        }
        if (Tools::getValue('poll')) {
            $this->refresh();
            header('Content-Type: application/json');
            exit(json_encode(['is_settled' => $this->payment->status !== Payment::OPEN]));
        }
        if ($this->payment->status === Payment::PAID) {
            Tools::redirect($this->getConfirmationUrl());
        }
        if ($this->payment->status === Payment::CLOSED) {
            $this->backToCart($this->trans('The payment was not completed. You can try again or choose another payment method.', [], 'Modules.Happypay.Shop'));
        }
    }

    /**
     * "We are confirming your payment", checked every 2 seconds for half a minute by views/js/return.js.
     */
    public function initContent()
    {
        parent::initContent();
        $orders = $this->payment->getOrders();
        $this->context->smarty->assign([
            'happypay_order_reference' => $orders ? $orders[0]->reference : '',
            'happypay_page_url' => $this->payment->getReturnUrl(),
            'happypay_poll_url' => $this->payment->getReturnUrl(['poll' => 1]),
            'happypay_payment_page_url' => $this->payment->getEnvironment()->getPaymentPageUrl($this->payment->requestUid),
        ]);
        $this->setTemplate('module:happypay/views/templates/front/return.tpl');
    }

    public function setMedia()
    {
        $this->registerJavascript('happypay-return', 'modules/happypay/views/js/return.js', ['position' => 'bottom']);

        return parent::setMedia();
    }

    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();
        $page['meta']['title'] = $this->trans('Confirming your payment', [], 'Modules.Happypay.Shop');
        $page['meta']['robots'] = 'noindex';

        return $page;
    }

    private function findPayment(): ?Payment
    {
        $token = Tools::getValue('token');
        $payment = Payment::find((int) Tools::getValue('payment'));

        return $payment !== null && is_string($token) && hash_equals($payment->token, $token) ? $payment : null;
    }

    /**
     * Fetches the status from Happy Pay, at most once every 10 seconds per payment.
     */
    private function refresh(): void
    {
        if ($this->payment->status !== Payment::OPEN || $this->payment->requestUid === '' || !$this->payment->startCheck(self::REFRESH_EVERY_SECONDS)) {
            return;
        }
        try {
            (new Payments())->refresh($this->payment, false);
        } catch (Exception $exception) {
            Logger::warning('Cart ' . $this->payment->cartId . ': the status could not be fetched. ' . $exception->getMessage());
        }
        $this->payment = Payment::find($this->payment->id);
    }

    /**
     * The customer left the payment page and wants the cart back.
     */
    private function cancelPayment(): void
    {
        try {
            $isCancelled = (new Payments())->cancel($this->payment->cartId, 'left');
        } catch (ApiException $exception) {
            Logger::warning('Cart ' . $this->payment->cartId . ' could not be cancelled: ' . $exception->getMessage());
            $this->backToCart($this->trans('Your payment could not be cancelled right now. Please try again in a few minutes.', [], 'Modules.Happypay.Shop'), false);
        }
        if (!empty($isCancelled)) {
            (new Checkout($this->module, $this->context))->giveCartBack($this->payment);
            Tools::redirect($this->context->link->getPageLink('cart', null, null, ['action' => 'show']));
        }
        $this->payment = Payment::find($this->payment->id); // Paid in the meantime.
    }

    private function backToCart(string $message, bool $giveCartBack = true): void
    {
        if ($giveCartBack) {
            (new Checkout($this->module, $this->context))->giveCartBack($this->payment);
        }
        $this->errors[] = $message;
        $this->redirectWithNotifications($this->context->link->getPageLink('cart', null, null, ['action' => 'show']));
    }

    private function getConfirmationUrl(): string
    {
        $orders = $this->payment->getOrders();

        return $this->context->link->getPageLink('order-confirmation', true, null, [
            'id_cart' => $this->payment->cartId,
            'id_module' => (int) $this->module->id,
            'id_order' => (int) $orders[0]->id,
            'key' => $orders[0]->secure_key,
        ]);
    }
}
