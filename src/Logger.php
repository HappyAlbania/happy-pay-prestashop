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
 * The module's log: var/logs/happypay.log. Errors also appear in Advanced Parameters > Logs.
 *
 * Access keys, signatures and secret keys are always masked.
 */
final class Logger
{
    private const MAX_BYTES = 5242880;
    private const PRESTASHOP_SEVERITY_ERROR = 3;

    /** Secret keys seen in this request, masked wherever they appear. */
    private static array $secrets = [];

    public static function getFile(): string
    {
        return _PS_ROOT_DIR_ . '/var/logs/happypay.log';
    }

    public static function mask(#[\SensitiveParameter] string $secret): void
    {
        if ($secret !== '') {
            self::$secrets[$secret] = '***';
        }
    }

    /**
     * Something normal happened.
     */
    public static function info(string $message): void
    {
        self::write('INFO', $message);
    }

    /**
     * Something unusual happened that the module handles by itself.
     */
    public static function warning(string $message): void
    {
        self::write('WARNING', $message);
    }

    /**
     * Something failed.
     */
    public static function error(string $message): void
    {
        $message = self::write('ERROR', $message);
        \PrestaShopLogger::addLog('Happy Pay: ' . $message, self::PRESTASHOP_SEVERITY_ERROR, null, null, null, true);
    }

    private static function write(string $level, string $message): string
    {
        $message = (string) preg_replace(
            '/"(signature|access_key|secret_key)"\s*:\s*"[^"]*"/',
            '"$1":"***"',
            strtr($message, self::$secrets + ["\r" => ' ', "\n" => ' '])
        );
        $file = self::getFile();
        if (is_file($file) && filesize($file) > self::MAX_BYTES) {
            @rename($file, $file . '.1');
        }
        // A log that cannot be written must never stop a payment.
        @file_put_contents($file, '[' . date('Y-m-d H:i:s') . '] ' . $level . ' ' . $message . PHP_EOL, FILE_APPEND | LOCK_EX);

        return $message;
    }
}
