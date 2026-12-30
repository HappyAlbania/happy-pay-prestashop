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
 * "Place order" leads here: creates the order and sends the customer to the payment page.
 */
class HappypayValidationModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    /** @var Happypay */
    public $module;

    /** The cart in the cookie, before PrestaShop drops it because it has become an order. */
    private int $submittedCartId = 0;

    public function init()
    {
        $this->submittedCartId = (int) $this->context->cookie->id_cart;
        parent::init();
    }

    public function postProcess()
    {
        $checkout = new Checkout($this->module, $this->context);
        try {
            // A second click, or the customer came back with the browser: the order exists, so go on with its payment.
            $payment = $this->submittedCartId > 0 ? Payment::findByCart($this->submittedCartId) : null;
            if ($payment !== null) {
                Tools::redirect((new Payments())->open($payment->cartId));
            }
            if (!$this->isOrderable()) {
                $this->backToCheckout($this->trans('Your order could not be placed. Please check your cart and try again.', [], 'Modules.Happypay.Shop'));
            }
            if (!$this->isAllowed() || !$checkout->isAvailable($this->context->cart)) {
                $this->backToCheckout($this->trans('Happy Pay is not available for this order. Please choose another payment method.', [], 'Modules.Happypay.Shop'));
            }
            Tools::redirect($checkout->start());
        } catch (ApiException $exception) {
            Logger::error('A payment could not be started: ' . $exception->getMessage());
            $this->backToCheckout($this->trans('Happy Pay is not available right now. Please try again or choose another payment method.', [], 'Modules.Happypay.Shop'));
        }
    }

    private function isOrderable(): bool
    {
        $cart = $this->context->cart;

        return Validate::isLoadedObject($cart)
            && $cart->nbProducts() > 0
            && Validate::isLoadedObject(new Customer((int) $cart->id_customer))
            && (int) $cart->id_address_invoice > 0
            && ((int) $cart->id_address_delivery > 0 || $cart->isVirtualCart());
    }

    /**
     * Whether the shop allows Happy Pay for the customer's country, group and carrier. They can have changed since the
     * payment methods were shown.
     */
    private function isAllowed(): bool
    {
        return in_array($this->module->name, array_column(Module::getPaymentModules(), 'name'), true);
    }

    private function backToCheckout(string $message): void
    {
        $this->errors[] = $message;
        $this->redirectWithNotifications($this->context->link->getPageLink('order'));
    }
}
