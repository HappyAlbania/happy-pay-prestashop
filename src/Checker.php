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
 * The regular check of all orders that wait for a payment.
 *
 * Happy Pay repeats a callback for about 2 minutes only. This check catches whatever was lost, for example while the
 * site was down, and cancels orders that waited too long. PrestaShop has no scheduler of its own, so the check runs
 * every 5 minutes after a page was sent to a visitor, or through the cron address.
 */
final class Checker
{
    private const INTERVAL_SECONDS = 300;

    /** Younger payments are left to their callback. */
    private const MINIMUM_AGE_SECONDS = 120;
    private const MAX_RUN_SECONDS = 25;
    private const LOCK_NAME = 'happypay_checker_';

    /**
     * Runs the check after the page is sent, so no visitor waits for it. Does nothing where PHP cannot do that.
     */
    public static function runAfterResponse(): void
    {
        $canFinishResponse = function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
        if (!$canFinishResponse || time() - self::getLastRunTime() < self::INTERVAL_SECONDS) {
            return;
        }
        register_shutdown_function(static function (): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close(); // The visitor's next page would wait for the session.
            }
            function_exists('fastcgi_finish_request') ? fastcgi_finish_request() : litespeed_finish_request();
            (new self())->run();
        });
    }

    public static function getLastRunTime(): int
    {
        return (int) \Configuration::getGlobalValue(Config::LAST_CHECK);
    }

    /**
     * @return int|null Number of checked orders, null when another run is active
     */
    public function run(): ?int
    {
        $db = \Db::getInstance();
        $lockName = self::LOCK_NAME . substr(md5(_DB_NAME_ . _DB_PREFIX_), 0, 12);
        if ((int) $db->getValue('SELECT GET_LOCK(\'' . $lockName . '\', 0)', false) !== 1) {
            return null;
        }
        try {
            \Configuration::updateGlobalValue(Config::LAST_CHECK, (string) time());

            return $this->checkAll();
        } finally {
            $db->getValue('SELECT RELEASE_LOCK(\'' . $lockName . '\')', false);
        }
    }

    private function checkAll(): int
    {
        $stopAt = time() + self::MAX_RUN_SECONDS;
        $count = 0;
        foreach ($this->getCarts() as $cart) {
            if (time() > $stopAt) {
                break;
            }
            $cartId = (int) $cart['id_cart'];
            try {
                if (Payment::findByCart($cartId) === null) {
                    // The page crashed while the order was created. From now on it is treated like any other order.
                    Payment::create($cartId, (int) $cart['id_shop'], Environment::getCurrent((int) $cart['id_shop'])->name, '');
                }
                // The longest unchecked orders come first, so none is starved.
                \Db::getInstance()->update('happypay_payment', ['date_checked' => date('Y-m-d H:i:s')], '`id_cart` = ' . $cartId);
                (new Payments())->check($cartId);
                ++$count;
            } catch (\Exception $exception) {
                Logger::warning('Check of cart ' . $cartId . ': ' . $exception->getMessage());
                if ($exception instanceof ApiException && $exception->isTemporary()) {
                    break; // Happy Pay is busy or restarting. The next run goes on.
                }
            }
        }

        return $count;
    }

    /**
     * Carts whose payment is open or whose order still waits, longest unchecked first.
     */
    private function getCarts(): array
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT o.`id_cart`, MIN(o.`id_shop`) AS `id_shop`, MIN(p.`date_checked`) AS `date_checked`
             FROM `' . _DB_PREFIX_ . 'orders` o
             LEFT JOIN `' . _DB_PREFIX_ . 'happypay_payment` p ON p.`id_cart` = o.`id_cart`
             WHERE o.`module` = \'happypay\'
                AND (p.`status` = \'' . Payment::OPEN . '\' OR o.`current_state` = ' . (int) \Configuration::getGlobalValue(Config::AWAITING_STATE) . ')
                AND o.`date_add` < \'' . date('Y-m-d H:i:s', time() - self::MINIMUM_AGE_SECONDS) . '\'
             GROUP BY o.`id_cart`
             ORDER BY `date_checked`',
            true,
            false
        );

        return is_array($rows) ? $rows : [];
    }
}
