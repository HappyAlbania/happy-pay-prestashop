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
 * Vouchers of orders that were never paid.
 */
final class Vouchers
{
    /**
     * Gives the vouchers back. PrestaShop counts them as used from the moment the order is created, so without this a
     * customer who cancels the payment could not use them again.
     */
    public static function release(Payment $payment): void
    {
        $db = \Db::getInstance();
        $vouchersOfCart = '`' . _DB_PREFIX_ . 'orders` o
            INNER JOIN `' . _DB_PREFIX_ . 'order_cart_rule` used ON used.`id_order` = o.`id_order`
            INNER JOIN `' . _DB_PREFIX_ . 'cart_rule` voucher ON voucher.`id_cart_rule` = used.`id_cart_rule`';
        $condition = ' WHERE o.`id_cart` = ' . $payment->cartId . ' AND used.`deleted` = 0';

        $db->execute('UPDATE ' . $vouchersOfCart . ' SET voucher.`quantity` = voucher.`quantity` + 1' . $condition);
        $db->execute('UPDATE ' . $vouchersOfCart . ' SET used.`deleted` = 1' . $condition);

        // The original voucher has its full value again, so the voucher for the rest of its value has to go.
        foreach (HeldEmails::getVoucherCodes($payment->heldEmails) as $code) {
            $voucher = new \CartRule((int) \CartRule::getIdByCode($code));
            if (\Validate::isLoadedObject($voucher)) {
                $voucher->delete();
            }
        }
        \CartRule::cleanCache();
    }
}
