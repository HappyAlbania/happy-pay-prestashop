<?php
/**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
declare(strict_types=1);

namespace HappyPay\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The Happy Pay panel on the order page in the back office: state of the payment, refunds and history.
 */
final class OrderPanel
{
    use TranslatesTexts;

    /** Events the employee has to act on. */
    private const WARNINGS = [
        'amount_differs', 'paid_after_end', 'paid_twice', 'close_failed', 'refund_failed', 'refund_unanswered',
    ];

    public function __construct(private \Happypay $module, private \Context $context)
    {
    }

    public function render(int $orderId): string
    {
        $payment = Payment::findByOrder($orderId);
        if ($payment === null) {
            return '';
        }

        $refunds = new Refunds();
        $this->context->smarty->assign([
            'happypay_can_act' => self::canAct($this->context->employee),
            'happypay_is_test' => $payment->getEnvironment()->isTesting(),
            'happypay_status' => $payment->status,
            'happypay_details' => array_filter($this->getDetails($payment)),
            'happypay_refunds' => array_map(static function (array $refund): array {
                return ['date' => \Tools::displayDate($refund['date'], true)] + $refund;
            }, $refunds->getAll($payment)),
            'happypay_refundable' => $refunds->getRefundableAmount($payment),
            'happypay_is_loan' => $payment->type === Payment::INSTALLMENTS,
            'happypay_events' => array_map(function (array $event): array {
                return [
                    'date' => \Tools::displayDate($event['date'], true),
                    'text' => $this->describe($event['code'], $event['data']),
                    'is_warning' => in_array($event['code'], self::WARNINGS, true),
                ];
            }, $payment->getEvents()),
            'happypay_action_url' => $this->context->link->getAdminLink(Installer::ADMIN_CONTROLLER, true, [], ['id_order' => $orderId]),
        ]);

        return $this->module->fetch('module:happypay/views/templates/admin/order_panel.tpl');
    }

    /**
     * Whoever may edit orders may use the buttons of the panel: the permissions of the Orders page apply.
     */
    public static function canAct(\Employee $employee): bool
    {
        return \Access::isGranted('ROLE_MOD_TAB_ADMINORDERS_UPDATE', (int) $employee->id_profile);
    }

    /**
     * @return array<string, string> Label and value
     */
    private function getDetails(Payment $payment): array
    {
        $states = [
            Payment::OPEN => $this->trans('Waiting for the customer', [], 'Modules.Happypay.Admin'),
            Payment::PAID => $this->trans('Paid', [], 'Modules.Happypay.Admin'),
            Payment::CLOSED => $this->trans('Ended without a payment', [], 'Modules.Happypay.Admin'),
        ];
        $types = [
            Payment::WALLET => $this->trans('Happy Wallet', [], 'Modules.Happypay.Admin'),
            Payment::INSTALLMENTS => $this->trans('Installments', [], 'Modules.Happypay.Admin'),
        ];

        return [
            $this->trans('Payment', [], 'Modules.Happypay.Admin') => $states[$payment->status] ?? '',
            $this->trans('Paid with', [], 'Modules.Happypay.Admin') => $types[$payment->type] ?? '',
            $this->trans('Amount', [], 'Modules.Happypay.Admin') => $payment->paidAmount !== '' ? $payment->paidAmount . ' ALL' : '',
            $this->trans('Reference', [], 'Modules.Happypay.Admin') => $payment->transactionId,
            $this->trans('Loan status', [], 'Modules.Happypay.Admin') => $payment->loanStatus,
            $this->trans('Payment request', [], 'Modules.Happypay.Admin') => $payment->requestUid,
        ];
    }

    /**
     * A history line as a sentence.
     */
    private function describe(string $code, array $data): string
    {
        $values = [];
        foreach ($data as $name => $value) {
            $values['%' . $name . '%'] = is_scalar($value) ? (string) $value : '';
        }

        switch ($code) {
            case 'opened':
                return $this->trans('The payment page was opened.', [], 'Modules.Happypay.Admin');
            case 'not_opened':
                return $this->trans('The payment page could not be opened, so the order was cancelled. %error%', $values, 'Modules.Happypay.Admin');
            case 'approved':
                return $this->trans('Happy Pay approved the installments. The customer still has to sign the contract. Do not ship yet.', [], 'Modules.Happypay.Admin');
            case 'paid':
                return ($data['type'] ?? '') === Payment::INSTALLMENTS
                    ? $this->trans('Paid in installments: %amount% ALL.', $values, 'Modules.Happypay.Admin')
                    : $this->trans('Paid with the Happy Wallet: %amount% ALL.', $values, 'Modules.Happypay.Admin');
            case 'amount_differs':
                return $this->trans('Happy Pay received %received% ALL, but the order total is %total% ALL. Check the order before you ship it.', $values, 'Modules.Happypay.Admin');
            case 'paid_after_end':
                return $this->trans('The payment arrived after the order was cancelled, so the order is active again. Check that the products are still in stock.', [], 'Modules.Happypay.Admin');
            case 'paid_twice':
                return $this->trans('Happy Pay received a payment for this order, but the order had already been moved on. If the customer has paid twice, refund this payment.', [], 'Modules.Happypay.Admin');
            case 'cancelled':
                return $this->trans('The payment was cancelled on the payment page.', [], 'Modules.Happypay.Admin');
            case 'left':
                return $this->trans('The customer cancelled the payment and went back to the cart.', [], 'Modules.Happypay.Admin');
            case 'replaced':
                return $this->trans('The customer placed a new order instead.', [], 'Modules.Happypay.Admin');
            case 'overdue':
                return $this->trans('Not paid in time.', [], 'Modules.Happypay.Admin');
            case 'loan_failed':
                return $this->trans('The installment application ended: %status%.', $values, 'Modules.Happypay.Admin');
            case 'closed_by_status':
                return $this->trans('The payment page was closed, because the order status was changed.', [], 'Modules.Happypay.Admin');
            case 'close_failed':
                return $this->trans('The order status was changed, but the payment page could not be closed yet. The module tries again every few minutes. %error%', $values, 'Modules.Happypay.Admin');
            case 'refunded':
                return $this->trans('Refunded %amount% ALL.', $values, 'Modules.Happypay.Admin');
            case 'refund_confirmed':
                return $this->trans('Happy Pay confirmed refund %uid%.', $values, 'Modules.Happypay.Admin');
            case 'refund_elsewhere':
                return $this->trans('Happy Pay refunded this payment from its own back office (refund %uid%).', $values, 'Modules.Happypay.Admin');
            case 'refund_unanswered':
                return $this->trans('Happy Pay did not answer the refund of %amount% ALL.', $values, 'Modules.Happypay.Admin');
            case 'refund_failed':
                return $this->trans('The refund of %amount% ALL was refused. %error%', $values, 'Modules.Happypay.Admin');
            default:
                return $code;
        }
    }
}
