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
 * One row of the happypay_payment table: the Happy Pay payment of a cart that became an order.
 */
final class Payment
{
    /** The customer can still pay on the payment page. */
    public const OPEN = 'open';
    public const PAID = 'paid';
    /** Ended without a payment. */
    public const CLOSED = 'closed';

    public const WALLET = 'wallet';
    public const INSTALLMENTS = 'installments';

    private const TABLE = 'happypay_payment';
    private const LOCK_WAIT_SECONDS = 15;

    public readonly int $id;
    public readonly int $cartId;
    public readonly int $shopId;
    /** Environment the payment was started in, see Environment. */
    public readonly string $environmentName;
    /** Secret in the return address. It proves that the visitor is the customer. */
    public readonly string $token;
    public readonly int $createdAt;

    public string $status;
    /** '' until the payment page is open. */
    public string $requestUid;
    /** Received amount, '' until paid. */
    public string $paidAmount;
    /** WALLET or INSTALLMENTS, '' until paid. */
    public string $type;
    public string $loanStatus;
    /** Reference number of the wallet payment or id of the loan. PrestaShop shows it as the transaction id. */
    public string $transactionId;
    /** See HeldEmails. */
    public string $heldEmails;

    private function __construct(array $row)
    {
        $this->id = (int) $row['id_happypay_payment'];
        $this->cartId = (int) $row['id_cart'];
        $this->shopId = (int) $row['id_shop'];
        $this->environmentName = (string) $row['environment'];
        $this->token = (string) $row['token'];
        $this->createdAt = (int) strtotime((string) $row['date_add']);
        $this->status = (string) $row['status'];
        $this->requestUid = (string) $row['request_uid'];
        $this->paidAmount = (string) $row['paid_amount'];
        $this->type = (string) $row['payment_type'];
        $this->loanStatus = (string) $row['loan_status'];
        $this->transactionId = (string) $row['transaction_id'];
        $this->heldEmails = (string) $row['held_emails'];
    }

    /**
     * Saves a new payment. The order must exist already.
     */
    public static function create(int $cartId, int $shopId, string $environmentName, string $heldEmails): self
    {
        $now = date('Y-m-d H:i:s');
        \Db::getInstance()->insert(self::TABLE, [
            'id_cart' => $cartId,
            'id_shop' => $shopId,
            'environment' => pSQL($environmentName),
            'token' => bin2hex(random_bytes(16)),
            'status' => self::OPEN,
            'held_emails' => pSQL($heldEmails, true),
            'date_checked' => $now,
            'date_add' => $now,
        ], true);

        $payment = self::findByCart($cartId);
        if ($payment === null) {
            throw new \RuntimeException('The payment of cart ' . $cartId . ' could not be saved.');
        }

        return $payment;
    }

    public static function find(int $id): ?self
    {
        return self::findWhere('p.`id_happypay_payment` = ' . $id);
    }

    public static function findByCart(int $cartId): ?self
    {
        return self::findWhere('p.`id_cart` = ' . $cartId);
    }

    public static function findByOrder(int $orderId): ?self
    {
        return self::findWhere(
            'p.`id_cart` = (SELECT `id_cart` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_order` = ' . $orderId . ')'
        );
    }

    /**
     * Finds the payment only in the environment the message came from: a message signed with the staging key can never
     * reach an order that is paid in production.
     */
    public static function findByRequestUid(string $requestUid, string $environmentName): ?self
    {
        return $requestUid === '' ? null : self::findWhere(
            'p.`request_uid` = \'' . pSQL($requestUid) . '\' AND p.`environment` = \'' . pSQL($environmentName) . '\''
        );
    }

    /**
     * Runs a change on the freshly loaded payment of a cart while no other request can change it.
     *
     * @param callable $change Gets the ?Payment. Its return value is returned.
     *
     * @return mixed
     */
    public static function withLock(int $cartId, callable $change)
    {
        $db = \Db::getInstance();
        $name = 'happypay_' . substr(md5(_DB_NAME_ . _DB_PREFIX_), 0, 12) . '_' . $cartId;
        $isLocked = $db->getValue('SELECT GET_LOCK(\'' . $name . '\', ' . self::LOCK_WAIT_SECONDS . ')', false);
        if ((int) $isLocked !== 1) {
            throw new \RuntimeException('Cart ' . $cartId . ' is being changed by another request.');
        }
        try {
            return $change(self::findByCart($cartId));
        } finally {
            $db->getValue('SELECT RELEASE_LOCK(\'' . $name . '\')', false);
        }
    }

    /**
     * Saves the changed properties. Only inside withLock().
     */
    public function save(): void
    {
        \Db::getInstance()->update(self::TABLE, [
            'status' => pSQL($this->status),
            'request_uid' => pSQL($this->requestUid),
            'paid_amount' => pSQL($this->paidAmount),
            'payment_type' => pSQL($this->type),
            'loan_status' => pSQL($this->loanStatus),
            'transaction_id' => pSQL($this->transactionId),
            'held_emails' => pSQL($this->heldEmails, true),
        ], '`id_happypay_payment` = ' . $this->id, 1, true);
    }

    /**
     * Whether it is time to ask Happy Pay for the status again. Only one of several simultaneous requests gets true.
     */
    public function startCheck(int $intervalSeconds): bool
    {
        \Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE . '` SET `date_checked` = \'' . date('Y-m-d H:i:s') . '\'
             WHERE `id_happypay_payment` = ' . $this->id . '
                AND `date_checked` <= \'' . date('Y-m-d H:i:s', time() - $intervalSeconds) . '\''
        );

        return \Db::getInstance()->Affected_Rows() > 0;
    }

    public function getEnvironment(): Environment
    {
        return Environment::get($this->environmentName, $this->shopId);
    }

    /**
     * All orders of the cart, freshly loaded. PrestaShop splits an order when no carrier takes all of its products.
     *
     * @return \Order[]
     */
    public function getOrders(): array
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT `id_order` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_cart` = ' . $this->cartId . ' ORDER BY `id_order`',
            true,
            false
        );

        return array_map(static function (array $row): \Order {
            \Cache::clean('objectmodel_Order_' . (int) $row['id_order'] . '_*');

            return new \Order((int) $row['id_order']);
        }, is_array($rows) ? $rows : []);
    }

    /**
     * Sum of the order totals, for example "58900.00".
     *
     * @param \Order[] $orders
     */
    public static function getTotal(array $orders): string
    {
        return self::formatAmount(array_sum(array_map(static function (\Order $order): float {
            return (float) $order->total_paid;
        }, $orders)));
    }

    /**
     * Happy Pay expects amounts as text with two decimals.
     */
    public static function formatAmount(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    /**
     * Where the payment page sends the customer back to. The address says nothing about the outcome.
     */
    public function getReturnUrl(array $parameters = []): string
    {
        return \Context::getContext()->link->getModuleLink(
            'happypay',
            'return',
            ['payment' => $this->id, 'token' => $this->token] + $parameters,
            true,
            null,
            $this->shopId
        );
    }

    /**
     * Adds a line to the history on the order page. OrderPanel turns the code into a sentence.
     */
    public function addEvent(string $code, array $data = []): void
    {
        \Db::getInstance()->insert('happypay_payment_event', [
            'id_happypay_payment' => $this->id,
            'code' => pSQL($code),
            'data' => pSQL((string) json_encode($data, Signer::JSON_FLAGS), true),
            'date_add' => date('Y-m-d H:i:s'),
        ]);
        Logger::info('Cart ' . $this->cartId . ' [' . $this->environmentName . ']: ' . $code . ($data ? ' ' . json_encode($data, Signer::JSON_FLAGS) : ''));
    }

    /**
     * @return array<array{code: string, data: array, date: string}> Newest first
     */
    public function getEvents(): array
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT `code`, `data`, `date_add` FROM `' . _DB_PREFIX_ . 'happypay_payment_event`
             WHERE `id_happypay_payment` = ' . $this->id . ' ORDER BY `id_happypay_payment_event` DESC',
            true,
            false
        );

        return array_map(static function (array $row): array {
            return [
                'code' => (string) $row['code'],
                'data' => (array) json_decode((string) $row['data'], true),
                'date' => (string) $row['date_add'],
            ];
        }, is_array($rows) ? $rows : []);
    }

    private static function findWhere(string $condition): ?self
    {
        $row = \Db::getInstance()->getRow(
            'SELECT p.* FROM `' . _DB_PREFIX_ . self::TABLE . '` p WHERE ' . $condition,
            false
        );

        return is_array($row) && $row ? new self($row) : null;
    }
}
