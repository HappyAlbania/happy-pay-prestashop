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
 * Where a payment runs: staging (Testing mode) or production, with its addresses and credentials.
 *
 * Both sets of credentials are kept side by side. Every payment remembers the environment it was started in, so
 * switching Testing mode on or off never breaks the status checks, cancellations or refunds of existing orders.
 */
final class Environment
{
    public const STAGING = 'staging';
    public const PRODUCTION = 'production';

    /** Staging is the same for every merchant. Production addresses are entered in the settings. */
    private const STAGING_API_URL = 'https://happy-stage.aws.neofin.global';
    private const STAGING_PAYMENT_PAGE_URL = 'https://store.happy-stage.aws.neofin.global';

    private function __construct(
        public readonly string $name,
        public readonly string $apiUrl,
        public readonly string $paymentPageUrl,
        public readonly string $accessKey,
        #[\SensitiveParameter]
        public readonly string $secretKey,
        public readonly string $terminal,
        public readonly string $category,
        public readonly string $merchantName,
        public readonly string $mcc,
        public readonly bool $isLogDetailed,
    ) {
    }

    /**
     * The environment with this name, with the credentials saved for a shop.
     */
    public static function get(string $name, int $shopId): self
    {
        $isStaging = $name !== self::PRODUCTION;
        $name = $isStaging ? self::STAGING : self::PRODUCTION;
        $value = static function (string $field) use ($name, $shopId): string {
            return Config::get(Config::getKey($name, $field), $shopId);
        };

        return new self(
            $name,
            $isStaging ? self::STAGING_API_URL : rtrim($value('API_URL'), '/'),
            $isStaging ? self::STAGING_PAYMENT_PAGE_URL : rtrim($value('PAYMENT_PAGE_URL'), '/'),
            $value('ACCESS_KEY'),
            Config::getSecret(Config::getKey($name, Config::SECRET_FIELD), $shopId),
            $value('TERMINAL'),
            $value('CATEGORY'),
            $value('MERCHANT_NAME'),
            $value('MCC'),
            $isStaging || Config::isOn(Config::DETAILED_LOG, $shopId)
        );
    }

    /**
     * The environment new payments use. Testing mode is on until it is switched off.
     */
    public static function getCurrent(int $shopId): self
    {
        $isProduction = Config::get(Config::TESTING_MODE, $shopId) === '0';

        return self::get($isProduction ? self::PRODUCTION : self::STAGING, $shopId);
    }

    /**
     * True for staging: no real money moves.
     */
    public function isTesting(): bool
    {
        return $this->name === self::STAGING;
    }

    /**
     * The page where the customer pays.
     */
    public function getPaymentPageUrl(string $requestUid): string
    {
        return $this->paymentPageUrl . '/e-commerce/request/' . rawurlencode($requestUid) . '/';
    }

    /**
     * Fields that are still empty, for example ['TERMINAL', 'MCC']. Happy Pay is offered only when there are none.
     *
     * @return string[]
     */
    public function getMissingFields(): array
    {
        return array_keys(array_filter([
            'API_URL' => $this->apiUrl,
            'PAYMENT_PAGE_URL' => $this->paymentPageUrl,
            'ACCESS_KEY' => $this->accessKey,
            'SECRET_KEY' => $this->secretKey,
            'TERMINAL' => $this->terminal,
            'CATEGORY' => $this->category,
            'MERCHANT_NAME' => $this->merchantName,
            'MCC' => $this->mcc,
        ], static function (string $value): bool {
            return $value === '';
        }));
    }
}
