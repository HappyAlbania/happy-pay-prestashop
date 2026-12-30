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
 * The module's settings in PrestaShop's configuration table. Secret keys are stored encrypted.
 */
final class Config
{
    public const ENABLED = 'HAPPYPAY_ENABLED';
    public const TESTING_MODE = 'HAPPYPAY_TESTING_MODE';
    public const PENDING_TIMEOUT = 'HAPPYPAY_PENDING_TIMEOUT';
    public const DETAILED_LOG = 'HAPPYPAY_DETAILED_LOG';

    /** Fields of both sets of credentials, for example HAPPYPAY_STAGING_ACCESS_KEY. */
    public const CREDENTIAL_FIELDS = ['ACCESS_KEY', 'SECRET_KEY', 'TERMINAL', 'CATEGORY', 'MERCHANT_NAME', 'MCC'];
    public const PRODUCTION_URL_FIELDS = ['API_URL', 'PAYMENT_PAGE_URL'];
    public const SECRET_FIELD = 'SECRET_KEY';

    /** Not settings, but kept here as well. */
    public const CRON_TOKEN = 'HAPPYPAY_CRON_TOKEN';
    public const LAST_CHECK = 'HAPPYPAY_LAST_CHECK';
    public const AWAITING_STATE = 'HAPPYPAY_OS_AWAITING';

    public const DEFAULT_TIMEOUT_MINUTES = 30;
    public const MIN_TIMEOUT_MINUTES = 5;
    public const MAX_TIMEOUT_MINUTES = 1440;

    /**
     * The key of a credential, for example getKey('staging', 'ACCESS_KEY').
     */
    public static function getKey(string $environmentName, string $field): string
    {
        return 'HAPPYPAY_' . strtoupper($environmentName) . '_' . $field;
    }

    /**
     * A setting of a shop, '' when it is not set.
     */
    public static function get(string $key, int $shopId): string
    {
        return trim((string) \Configuration::get($key, null, null, $shopId));
    }

    public static function isOn(string $key, int $shopId): bool
    {
        return self::get($key, $shopId) === '1';
    }

    public static function getTimeoutMinutes(int $shopId): int
    {
        $minutes = (int) self::get(self::PENDING_TIMEOUT, $shopId) ?: self::DEFAULT_TIMEOUT_MINUTES;

        return max(self::MIN_TIMEOUT_MINUTES, min(self::MAX_TIMEOUT_MINUTES, $minutes));
    }

    /**
     * A secret key in plain text, '' when it is missing or was encrypted on another installation.
     */
    public static function getSecret(string $key, int $shopId): string
    {
        $encrypted = self::get($key, $shopId);
        if ($encrypted === '') {
            return '';
        }
        try {
            return (string) (new \PhpEncryption(_NEW_COOKIE_KEY_))->decrypt($encrypted);
        } catch (\Exception $exception) {
            return '';
        }
    }

    public static function encrypt(string $secret): string
    {
        return $secret === '' ? '' : (new \PhpEncryption(_NEW_COOKIE_KEY_))->encrypt($secret);
    }

    /**
     * Every key the module writes, for uninstalling.
     *
     * @return string[]
     */
    public static function getAllKeys(): array
    {
        $keys = [
            self::ENABLED,
            self::TESTING_MODE,
            self::PENDING_TIMEOUT,
            self::DETAILED_LOG,
            self::CRON_TOKEN,
            self::LAST_CHECK,
            self::AWAITING_STATE,
        ];
        foreach (self::CREDENTIAL_FIELDS as $field) {
            $keys[] = self::getKey(Environment::STAGING, $field);
            $keys[] = self::getKey(Environment::PRODUCTION, $field);
        }
        foreach (self::PRODUCTION_URL_FIELDS as $field) {
            $keys[] = self::getKey(Environment::PRODUCTION, $field);
        }

        return $keys;
    }
}
