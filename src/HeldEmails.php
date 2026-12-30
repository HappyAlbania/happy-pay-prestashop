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
 * Emails that PrestaShop and other modules send while an order is created, for example "Order confirmation" to the
 * customer and "New order" to the shop.
 *
 * The order is created before the customer pays, so these emails would be sent for orders that are never paid. They are
 * kept with the payment instead and sent as soon as it is paid.
 */
final class HeldEmails
{
    /** Parameters of Mail::Send() as the hook actionEmailSendBefore names them. */
    private const FIELDS = [
        'idLang', 'template', 'subject', 'templateVars', 'to', 'toName',
        'from', 'fromName', 'templatePath', 'idShop', 'bcc', 'replyTo',
    ];

    /** Null while emails are sent as usual. */
    private static ?array $emails = null;

    public static function start(): void
    {
        self::$emails = [];
    }

    /**
     * @return string The held emails, '' when there are none
     */
    public static function stop(): string
    {
        $json = self::$emails ? (string) json_encode(self::$emails) : '';
        self::$emails = null;

        return $json;
    }

    /**
     * @param array $email Parameters of the hook actionEmailSendBefore
     *
     * @return bool True when the email is held and must not be sent now
     */
    public static function hold(array $email): bool
    {
        // Attachments are binary and would not survive as JSON.
        if (self::$emails === null || !empty($email['fileAttachment'])) {
            return false;
        }
        $email = array_intersect_key($email, array_flip(self::FIELDS));
        if (json_encode($email) === false) {
            return false;
        }
        self::$emails[] = $email;

        return true;
    }

    public static function send(string $json): void
    {
        foreach (self::decode($json) as $email) {
            \Mail::Send(
                (int) $email['idLang'],
                $email['template'],
                $email['subject'],
                (array) $email['templateVars'],
                $email['to'],
                $email['toName'],
                $email['from'],
                $email['fromName'],
                null,
                null,
                $email['templatePath'],
                false,
                (int) $email['idShop'],
                $email['bcc'],
                $email['replyTo']
            );
        }
    }

    /**
     * Codes of the vouchers that PrestaShop created for what was left of a voucher larger than the order. It announces
     * them in an email, so they can be found here.
     *
     * @return string[]
     */
    public static function getVoucherCodes(string $json): array
    {
        $codes = [];
        foreach (self::decode($json) as $email) {
            if ($email['template'] === 'voucher' && isset($email['templateVars']['{voucher_num}'])) {
                $codes[] = (string) $email['templateVars']['{voucher_num}'];
            }
        }

        return $codes;
    }

    private static function decode(string $json): array
    {
        $emails = json_decode($json, true);

        return array_map(static function (array $email): array {
            return $email + array_fill_keys(self::FIELDS, null);
        }, is_array($emails) ? $emails : []);
    }
}
