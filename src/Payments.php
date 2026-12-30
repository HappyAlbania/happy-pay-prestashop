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
 * The only place where a Happy Pay payment changes a PrestaShop order.
 *
 * Callbacks, the return page and the regular check all end in apply(). It works on the current state inside a lock, so
 * events can arrive twice, late, in any order or at the same moment.
 */
final class Payments
{
    use TranslatesTexts;

    private const PAID_STATUSES = ['paid', 'loan_issued'];
    private const FAILED_LOAN_STATUSES = ['rejected', 'client_declined', 'withdrawn'];

    /** The customer has signed the contract and the payout is on its way: such a payment never times out. */
    private const COMMITTED_LOAN_STATUSES = ['signed', 'ready_to_fund', 'wait_payout'];

    private const MAX_REFERENCE_ATTEMPTS = 5;

    /**
     * The address of the payment page. Opened once per order: coming back leads to the same page.
     *
     * @throws ApiException When Happy Pay refuses the request or does not answer
     */
    public function open(int $cartId): string
    {
        return Payment::withLock($cartId, function (Payment $payment): string {
            if ($payment->status !== Payment::OPEN) {
                return $payment->getReturnUrl(); // It has ended in the meantime. This page shows how.
            }
            $environment = $payment->getEnvironment();
            if ($payment->requestUid === '') {
                $payment->requestUid = $this->createRequest($payment, $environment);
                $payment->save();
                $payment->addEvent('opened');
            }

            return $environment->getPaymentPageUrl($payment->requestUid);
        });
    }

    /**
     * Applies the state of a payment request to its order.
     *
     * @param \stdClass $request Payment request as the API and the callbacks send it
     *
     * @throws ApiException When a rejected payment page cannot be closed, because Happy Pay does not answer
     */
    public function apply(int $cartId, \stdClass $request): void
    {
        Payment::withLock($cartId, function (Payment $payment) use ($request): void {
            $this->applyToLocked($payment, $request);
        });
    }

    /**
     * Asks Happy Pay for the current state and applies it.
     *
     * @param bool $mayRetry False while a customer is waiting: one try only
     *
     * @throws ApiException When Happy Pay does not answer
     */
    public function refresh(Payment $payment, bool $mayRetry = true): void
    {
        $request = (new Api($payment->getEnvironment()))->getRequest($payment->requestUid, $mayRetry);
        $this->apply($payment->cartId, $request);
    }

    /**
     * Cancels an order that is not paid. Its payment page is closed first: an order is never cancelled while the
     * customer can still pay it.
     *
     * @param string $event Reason, see OrderPanel
     *
     * @return bool False when it turned out to be paid
     *
     * @throws ApiException When Happy Pay does not answer
     */
    public function cancel(int $cartId, string $event, array $data = []): bool
    {
        return Payment::withLock($cartId, function (Payment $payment) use ($event, $data): bool {
            if ($payment->status === Payment::OPEN && $this->closeRequest($payment)) {
                $this->end($payment, 'PS_OS_CANCELED', $event, $data);
            }

            return $payment->status === Payment::CLOSED;
        });
    }

    /**
     * Closes the payment page when an employee moved the order on, for example cancelled it or accepted another payment.
     */
    public function closeAfterStatusChange(int $cartId): void
    {
        Payment::withLock($cartId, function (Payment $payment): void {
            if ($payment->status !== Payment::OPEN || array_filter($payment->getOrders(), [$this, 'isWaiting'])) {
                return;
            }
            try {
                if ($this->closeRequest($payment)) {
                    $payment->status = Payment::CLOSED;
                    $payment->save();
                    $payment->addEvent('closed_by_status');
                }
            } catch (ApiException $exception) {
                $payment->addEvent('close_failed', ['error' => $exception->getMessage()]); // The Checker tries again.
            }
        });
    }

    /**
     * Brings one cart up to date: asks Happy Pay, finishes what was interrupted and cancels what waited too long.
     *
     * @throws ApiException When Happy Pay does not answer
     */
    public function check(int $cartId): void
    {
        $payment = Payment::findByCart($cartId);
        if ($payment->status !== Payment::CLOSED && $payment->requestUid !== '') {
            try {
                $this->refresh($payment);
            } catch (ApiException $exception) {
                if ($exception->isTemporary()) {
                    throw $exception;
                }
                Logger::warning('Cart ' . $cartId . ': ' . $exception->getMessage());
            }
        }
        $this->closeAfterStatusChange($cartId);

        $payment = Payment::findByCart($cartId);
        if ($payment->status === Payment::CLOSED && array_filter($payment->getOrders(), [$this, 'isWaiting'])) {
            $this->changeOrderStatus($payment, (int) \Configuration::get('PS_OS_CANCELED'), false); // Was interrupted.
        }
        $isCommitted = in_array($payment->loanStatus, self::COMMITTED_LOAN_STATUSES, true);
        $isOverdue = time() - $payment->createdAt > Config::getTimeoutMinutes($payment->shopId) * 60;
        if ($payment->status === Payment::OPEN && $isOverdue && !$isCommitted) {
            $this->cancel($cartId, 'overdue');
        }
    }

    /**
     * Moves all orders of a payment to another status.
     *
     * @param int|null $stateId Null for "Payment accepted", or "On backorder (paid)" for orders on backorder
     * @param bool $sendEmail Whether the customer gets the email of the new status
     */
    public function changeOrderStatus(Payment $payment, ?int $stateId, bool $sendEmail): void
    {
        $changes = [];
        foreach ($payment->getOrders() as $order) {
            $newStateId = $stateId ?? (int) \Configuration::get(
                $this->hasStatus($order, 'PS_OS_OUTOFSTOCK_UNPAID') ? 'PS_OS_OUTOFSTOCK_PAID' : 'PS_OS_PAYMENT'
            );
            if ((int) $order->current_state === $newStateId) {
                continue;
            }
            $history = new \OrderHistory();
            $history->id_order = (int) $order->id;
            $history->changeIdOrderState($newStateId, $order, true);
            $history->add();
            $changes[] = $history;
        }

        if (!$sendEmail) {
            return;
        }
        if ($payment->heldEmails !== '') {
            $heldEmails = $payment->heldEmails;
            $payment->heldEmails = '';
            $payment->save();
            HeldEmails::send($heldEmails);
        }
        foreach ($changes as $history) {
            $history->sendEmail(new \Order((int) $history->id_order));
        }
    }

    /**
     * Whether the order still waits for its payment.
     */
    public function isWaiting(\Order $order): bool
    {
        return $this->hasStatus($order, Config::AWAITING_STATE) || $this->hasStatus($order, 'PS_OS_OUTOFSTOCK_UNPAID');
    }

    private function applyToLocked(Payment $payment, \stdClass $request): void
    {
        $status = (string) ($request->status ?? '');
        if (in_array($status, self::PAID_STATUSES, true)) {
            $this->registerPayment($payment, $request);

            return;
        }
        if ($payment->status !== Payment::OPEN) {
            return; // Anything else matters only while the customer can still pay.
        }
        if ($status === 'cancelled') {
            $this->end($payment, 'PS_OS_CANCELED', 'cancelled');

            return;
        }

        $loanStatus = (string) ($request->loan_status ?? '');
        if ($loanStatus === '' || $loanStatus === $payment->loanStatus) {
            return;
        }
        if (in_array($loanStatus, self::FAILED_LOAN_STATUSES, true)) {
            if ($this->closeRequest($payment)) {
                $this->end($payment, 'PS_OS_ERROR', 'loan_failed', ['status' => $loanStatus]);
            }

            return;
        }
        $payment->loanStatus = $loanStatus;
        $payment->save();
        if ($loanStatus === 'approved') {
            $payment->addEvent('approved');
        }
    }

    /**
     * Records the money and moves the order to "Payment accepted".
     *
     * Every step checks whether it is done already, so an interrupted run is finished by the next one.
     */
    private function registerPayment(Payment $payment, \stdClass $request): void
    {
        $orders = $payment->getOrders();
        $waiting = array_filter($orders, [$this, 'isWaiting']);
        if ($payment->status === Payment::PAID && !$waiting) {
            return;
        }

        if ($payment->status !== Payment::PAID) {
            $isLoan = $request->status === 'loan_issued';
            $payment->status = Payment::PAID;
            $payment->type = $isLoan ? Payment::INSTALLMENTS : Payment::WALLET;
            $payment->loanStatus = (string) ($request->loan_status ?? '');
            $payment->paidAmount = Payment::formatAmount((float) ($request->total_amount ?? $request->amount ?? 0));
            $transactionId = $isLoan ? (string) ($request->loan_uid ?? '') : $this->findReferenceNumber($request);
            $payment->transactionId = $transactionId !== '' ? $transactionId : $payment->requestUid;
            $payment->save();
            $payment->addEvent('paid', ['type' => $payment->type, 'amount' => $payment->paidAmount]);
        }

        $order = end($orders);
        if (!$this->hasOrderPayment($order, $payment->transactionId)) {
            $order->addOrderPayment($payment->paidAmount, $order->payment, $payment->transactionId);
        }

        $ended = array_filter($orders, function (\Order $order): bool {
            return $this->hasStatus($order, 'PS_OS_CANCELED') || $this->hasStatus($order, 'PS_OS_ERROR');
        });
        if (!$waiting && !$ended) {
            $payment->addEvent('paid_twice'); // An employee accepted another payment before.

            return;
        }
        $total = Payment::getTotal($orders);
        if ($payment->paidAmount !== $total) {
            // The order was changed after the payment page was opened.
            $payment->addEvent('amount_differs', ['received' => $payment->paidAmount, 'total' => $total]);
            $this->changeOrderStatus($payment, (int) \Configuration::get('PS_OS_ERROR'), false);

            return;
        }
        if ($ended) {
            $payment->addEvent('paid_after_end');
        }
        $this->changeOrderStatus($payment, null, true);
    }

    /**
     * Ends a payment that can no longer be paid. No emails: the customer has never paid and never got a confirmation.
     */
    private function end(Payment $payment, string $orderStatusKey, string $event, array $data = []): void
    {
        $payment->status = Payment::CLOSED;
        $payment->save();
        $payment->addEvent($event, $data);
        Vouchers::release($payment);
        $this->changeOrderStatus($payment, (int) \Configuration::get($orderStatusKey), false);
    }

    /**
     * Cancels the payment request.
     *
     * @return bool True when nothing can be paid any more, false when it had already been paid
     *
     * @throws ApiException When Happy Pay does not answer
     */
    private function closeRequest(Payment $payment): bool
    {
        if ($payment->requestUid === '') {
            return true;
        }
        $environment = $payment->getEnvironment();
        $api = new Api($environment);
        try {
            $api->cancelRequest($payment->requestUid);
        } catch (ApiException $exception) {
            if ($exception->isAlreadyPaid()) {
                $this->applyToLocked($payment, $api->getRequest($payment->requestUid));

                return false;
            }
            // A test payment that Happy Pay refuses to look up, for example after new staging keys, needs no more care.
            $isLostTest = $environment->isTesting() && !$exception->isTemporary();
            if (!$exception->isNotFound() && !$isLostTest) {
                throw $exception;
            }
        }

        return true;
    }

    /**
     * Creates the payment request and returns its uid.
     *
     * @throws ApiException When Happy Pay refuses it or does not answer
     */
    private function createRequest(Payment $payment, Environment $environment): string
    {
        $orders = $payment->getOrders();
        $orderReference = (string) $orders[0]->reference;
        $amount = Payment::getTotal($orders);
        $body = [
            'terminal' => $environment->terminal,
            'amount' => $amount,
            'total_amount' => $amount,
            'success_redirect_url' => $payment->getReturnUrl(),
            'fail_redirect_url' => $payment->getReturnUrl(),
            'callback_url' => self::getCallbackUrl($payment->shopId),
            'invoice' => [
                'number' => $orderReference,
                'create_date' => date('Y-m-d', (int) strtotime((string) $orders[0]->date_add)),
            ],
            'meta' => [
                'details' => [
                    'invoice_id' => $orderReference,
                    'category' => $environment->category,
                    'merchant' => ['merchant_name' => $environment->merchantName, 'mcc' => $environment->mcc],
                    'products' => LineItems::fit(
                        $this->getItems($orders),
                        (int) round((float) $amount * 100),
                        $this->trans('Other costs', [], 'Modules.Happypay.Shop')
                    ),
                ],
            ],
        ];

        for ($attempt = 1;; ++$attempt) {
            // Happy Pay takes every reference only once. The staging account is shared by all merchants who test, so
            // test references get a random ending.
            $body['order_id'] = $orderReference . '-' . $attempt
                . ($environment->isTesting() ? '-' . bin2hex(random_bytes(3)) : '');
            try {
                return (new Api($environment))->createRequest($body);
            } catch (ApiException $exception) {
                if (!$exception->isOrderReferenceTaken() || $attempt >= self::MAX_REFERENCE_ATTEMPTS) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * Products, shipping and gift wrapping, taxes included.
     *
     * @param \Order[] $orders
     *
     * @return array<array{id: string, name: string, cents: int}>
     */
    private function getItems(array $orders): array
    {
        $items = [];
        foreach ($orders as $order) {
            foreach ($order->getProducts() as $product) {
                $quantity = (int) $product['product_quantity'];
                $items[] = [
                    'id' => (string) ($product['product_reference'] ?: $product['product_id']),
                    'name' => $product['product_name'] . ($quantity > 1 ? ' x ' . $quantity : ''),
                    'cents' => (int) round((float) $product['total_price_tax_incl'] * 100),
                ];
            }
            $items[] = [
                'id' => 'shipping',
                'name' => $this->trans('Shipping', [], 'Modules.Happypay.Shop'),
                'cents' => (int) round((float) $order->total_shipping_tax_incl * 100),
            ];
            $items[] = [
                'id' => 'gift-wrapping',
                'name' => $this->trans('Gift wrapping', [], 'Modules.Happypay.Shop'),
                'cents' => (int) round((float) $order->total_wrapping_tax_incl * 100),
            ];
        }

        return $items;
    }

    /**
     * The address Happy Pay reports payments to.
     *
     * For tests on a computer that Happy Pay cannot reach, HAPPYPAY_CALLBACK_BASE in config/defines_custom.inc.php can
     * hold the https address of a tunnel. It is ignored when Testing mode is off.
     */
    public static function getCallbackUrl(int $shopId): string
    {
        $url = \Context::getContext()->link->getModuleLink('happypay', 'callback', [], true, null, $shopId);
        if (defined('HAPPYPAY_CALLBACK_BASE') && Environment::getCurrent($shopId)->isTesting()) {
            $url = preg_replace('#^https?://[^/]+#', rtrim((string) constant('HAPPYPAY_CALLBACK_BASE'), '/'), $url);
        }

        return $url;
    }

    /**
     * Reference number of the wallet payment, '' when there is none.
     */
    private function findReferenceNumber(\stdClass $request): string
    {
        foreach (is_array($request->payments ?? null) ? $request->payments : [] as $payment) {
            if (in_array($payment->status ?? '', ['COMPLETED', 'REFUNDED'], true)) {
                return (string) ($payment->reference_number ?? '');
            }
        }

        return '';
    }

    private function hasOrderPayment(\Order $order, string $transactionId): bool
    {
        return (bool) \Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'order_payment`
             WHERE `order_reference` = \'' . pSQL($order->reference) . '\' AND `transaction_id` = \'' . pSQL($transactionId) . '\'',
            false
        );
    }

    private function hasStatus(\Order $order, string $configurationKey): bool
    {
        return (int) $order->current_state === (int) \Configuration::get($configurationKey);
    }
}
