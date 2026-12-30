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
 * Refunds of wallet payments.
 *
 * Every refund is saved before it is sent. When Happy Pay does not answer, it may still have been carried out. The next
 * refund is then held back until the confirmation arrives or 10 minutes have passed, so that money is never sent twice.
 */
final class Refunds
{
    use TranslatesTexts;

    /** Sent, but not answered yet. */
    private const SENT = 'sent';
    private const DONE = 'done';
    private const FAILED = 'failed';

    private const TABLE = 'happypay_payment_refund';
    private const CONFIRMATION_WAIT_SECONDS = 600;

    /**
     * Sends money back to the customer.
     *
     * @throws \RuntimeException With a message for the employee when nothing was sent, or when it is not known yet
     */
    public function refund(Payment $payment, float $amount, string $reason, int $employeeId): void
    {
        $amount = Payment::formatAmount($amount);
        // Happy Pay requires a reason.
        $reason = trim($reason) !== '' ? trim($reason) : $this->trans('Refund', [], 'Modules.Happypay.Admin');

        [$refundId, $isWholePayment] = Payment::withLock(
            $payment->cartId,
            function (Payment $payment) use ($amount, $reason, $employeeId): array {
                $this->requireRefundable($payment, $amount);
                \Db::getInstance()->insert(self::TABLE, [
                    'id_happypay_payment' => $payment->id,
                    'id_employee' => $employeeId,
                    'amount' => $amount,
                    'reason' => pSQL(mb_substr($reason, 0, 255)),
                    'status' => self::SENT,
                    'date_add' => date('Y-m-d H:i:s'),
                ]);
                $refundId = (int) \Db::getInstance()->Insert_ID();

                return [$refundId, $amount === $payment->paidAmount];
            }
        );

        // Without the lock, because the confirmation can arrive before the answer.
        try {
            // The first refund of the whole payment goes without an amount: Happy Pay then also returns the fee the
            // customer paid.
            $refundUid = (new Api($payment->getEnvironment()))->refund(
                $payment->transactionId,
                $isWholePayment ? null : $amount,
                $reason
            );
        } catch (ApiException $exception) {
            $this->handleError($payment, $refundId, $amount, $exception);

            return;
        }
        $this->finish($payment->cartId, $refundId, $refundUid);
    }

    /**
     * Records a refund confirmation from Happy Pay, once.
     *
     * @param string $paymentStatus "REFUNDED" when nothing is left of the payment
     */
    public function registerConfirmation(int $cartId, string $refundUid, string $paymentStatus): void
    {
        Payment::withLock($cartId, function (Payment $payment) use ($refundUid, $paymentStatus): void {
            $refund = $this->findRow('`refund_uid` = \'' . pSQL($refundUid) . '\'')
                // Not answered yet, so this confirmation belongs to it.
                ?? $this->findRow('`refund_uid` IS NULL AND `status` = \'' . self::SENT . '\' AND `id_happypay_payment` = ' . $payment->id);
            if ($refund !== null && (bool) $refund['is_confirmed']) {
                return;
            }

            if ($refund !== null) {
                $this->update((int) $refund['id_happypay_payment_refund'], [
                    'refund_uid' => pSQL($refundUid),
                    'status' => self::DONE,
                    'is_confirmed' => 1,
                ]);
            } else {
                // Made in the Happy Pay back office. The confirmation has no amount.
                $isRest = $paymentStatus === 'REFUNDED';
                \Db::getInstance()->insert(self::TABLE, [
                    'id_happypay_payment' => $payment->id,
                    'amount' => $isRest ? $this->getRefundableAmount($payment) : null,
                    'refund_uid' => pSQL($refundUid),
                    'status' => self::DONE,
                    'is_confirmed' => 1,
                    'date_add' => date('Y-m-d H:i:s'),
                ], true);
            }
            $payment->addEvent($refund !== null ? 'refund_confirmed' : 'refund_elsewhere', ['uid' => $refundUid]);
            $this->markOrderRefunded($payment);
        });
    }

    /**
     * What can still be refunded, for example "250.00".
     */
    public function getRefundableAmount(Payment $payment): string
    {
        if ($payment->status !== Payment::PAID || $payment->type !== Payment::WALLET) {
            return '0.00';
        }
        $refunded = 0.0;
        foreach ($this->getAll($payment) as $refund) {
            $refunded += (float) $refund['amount'];
        }

        return Payment::formatAmount(max(0.0, (float) $payment->paidAmount - $refunded));
    }

    /**
     * Refunds that were carried out or may still be, newest first.
     *
     * @return array<array{uid: string, amount: string, reason: string, is_confirmed: bool, is_waiting: bool, date: string}>
     */
    public function getAll(Payment $payment): array
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_happypay_payment` = ' . $payment->id . ' AND `status` != \'' . self::FAILED . '\'
             ORDER BY `id_happypay_payment_refund` DESC',
            true,
            false
        );
        $refunds = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $isWaiting = $row['status'] === self::SENT;
            if ($isWaiting && $this->isExpired($row)) {
                continue; // No confirmation came, so it was not carried out.
            }
            $refunds[] = [
                'uid' => (string) $row['refund_uid'],
                'amount' => (string) $row['amount'],
                'reason' => (string) $row['reason'],
                'is_confirmed' => (bool) $row['is_confirmed'],
                'is_waiting' => $isWaiting,
                'date' => (string) $row['date_add'],
            ];
        }

        return $refunds;
    }

    /**
     * @throws \RuntimeException When this amount cannot be refunded now
     */
    private function requireRefundable(Payment $payment, string $amount): void
    {
        foreach ($this->getAll($payment) as $refund) {
            if ($refund['is_waiting']) {
                throw new \RuntimeException($this->getUnansweredMessage($refund['amount'], (int) strtotime($refund['date'])));
            }
        }
        $refundable = $this->getRefundableAmount($payment);
        if ((float) $amount <= 0 || (float) $amount > (float) $refundable) {
            throw new \RuntimeException($this->trans('Enter an amount between 0.01 and %amount% ALL.', ['%amount%' => $refundable], 'Modules.Happypay.Admin'));
        }
    }

    /**
     * @throws \RuntimeException Always, unless the confirmation has arrived in the meantime
     */
    private function handleError(Payment $payment, int $refundId, string $amount, ApiException $exception): void
    {
        $refund = $this->findRow('`id_happypay_payment_refund` = ' . $refundId);
        if ($refund !== null && $refund['status'] === self::DONE) {
            return;
        }
        if ($exception->isOutcomeUnknown()) {
            $payment->addEvent('refund_unanswered', ['amount' => $amount]);
            throw new \RuntimeException($this->getUnansweredMessage($amount, (int) strtotime((string) $refund['date_add'])));
        }
        $this->update($refundId, ['status' => self::FAILED]);
        $payment->addEvent('refund_failed', ['amount' => $amount, 'error' => $exception->getMessage()]);
        throw new \RuntimeException($exception->getMessage());
    }

    private function finish(int $cartId, int $refundId, string $refundUid): void
    {
        Payment::withLock($cartId, function (Payment $payment) use ($refundId, $refundUid): void {
            $this->update($refundId, ['refund_uid' => pSQL($refundUid), 'status' => self::DONE]);
            $refund = $this->findRow('`id_happypay_payment_refund` = ' . $refundId);
            $payment->addEvent('refunded', ['amount' => (string) $refund['amount'], 'uid' => $refundUid]);
            $this->markOrderRefunded($payment);
        });
    }

    /**
     * Moves the order to "Refunded" once nothing is left of the payment.
     */
    private function markOrderRefunded(Payment $payment): void
    {
        if ($this->getRefundableAmount($payment) === '0.00') {
            (new Payments())->changeOrderStatus($payment, (int) \Configuration::get('PS_OS_REFUND'), true);
        }
    }

    private function getUnansweredMessage(string $amount, int $sentAt): string
    {
        return $this->trans(
            'Happy Pay did not answer the refund of %amount% ALL, so it is not known yet whether it was carried out. It appears here as soon as Happy Pay confirms it. If it does not by %time%, it was not carried out and you can send it again.',
            ['%amount%' => $amount, '%time%' => date('H:i', $sentAt + self::CONFIRMATION_WAIT_SECONDS + 60)],
            'Modules.Happypay.Admin'
        );
    }

    private function isExpired(array $row): bool
    {
        return time() > (int) strtotime((string) $row['date_add']) + self::CONFIRMATION_WAIT_SECONDS;
    }

    private function findRow(string $condition): ?array
    {
        $row = \Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE ' . $condition . ' ORDER BY `id_happypay_payment_refund` DESC',
            false
        );

        return is_array($row) && $row ? $row : null;
    }

    private function update(int $refundId, array $values): void
    {
        \Db::getInstance()->update(self::TABLE, $values, '`id_happypay_payment_refund` = ' . $refundId, 1);
    }
}
