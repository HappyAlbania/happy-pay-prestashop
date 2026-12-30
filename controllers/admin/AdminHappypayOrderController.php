<?php
/**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

use HappyPay\PrestaShop\OrderPanel;
use HappyPay\PrestaShop\Payment;
use HappyPay\PrestaShop\Payments;
use HappyPay\PrestaShop\Refunds;
use PrestaShop\PrestaShop\Adapter\SymfonyContainer;

/**
 * Handles the buttons of the Happy Pay panel on the order page, then returns to the order.
 */
class AdminHappypayOrderController extends ModuleAdminController
{
    public function postProcess()
    {
        $orderId = (int) Tools::getValue('id_order');
        $payment = Payment::findByOrder($orderId);
        if ($payment !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                // PrestaShop 8 asks access() only after this method.
                if (!OrderPanel::canAct($this->context->employee)) {
                    throw new RuntimeException($this->trans('You do not have permission to edit this.', [], 'Admin.Notifications.Error'));
                }
                if (Tools::isSubmit('refundHappypay')) {
                    $amount = (float) str_replace(',', '.', (string) Tools::getValue('amount'));
                    (new Refunds())->refund($payment, $amount, (string) Tools::getValue('reason'), (int) $this->context->employee->id);
                    $this->addMessage('success', $this->trans('Happy Pay refunded %amount% ALL.', ['%amount%' => Payment::formatAmount($amount)], 'Modules.Happypay.Admin'));
                } elseif (Tools::isSubmit('checkHappypay') && $payment->requestUid !== '') {
                    (new Payments())->refresh($payment);
                    $this->addMessage('success', $this->trans('The status was fetched from Happy Pay.', [], 'Modules.Happypay.Admin'));
                }
            } catch (RuntimeException $exception) {
                $this->addMessage('error', $exception->getMessage());
            }
        }
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminOrders', true, [], ['id_order' => $orderId, 'vieworder' => 1]));
    }

    /**
     * This controller has no page of its own in the permission settings.
     */
    public function access($action, $disable = false)
    {
        return OrderPanel::canAct($this->context->employee);
    }

    /**
     * Shows a message at the top of the order page.
     */
    private function addMessage(string $type, string $message): void
    {
        $container = SymfonyContainer::getInstance();
        $session = $container->has('session') ? $container->get('session') : $container->get('request_stack')->getSession();
        $session->getFlashBag()->add($type, htmlspecialchars($message));
    }
}
