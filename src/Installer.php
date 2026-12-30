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
 * Creates and removes what the module needs in the database.
 */
final class Installer
{
    public const HOOKS = [
        'paymentOptions',
        'displayHeader',
        'displayAdminOrderMain',
        'actionOrderHistoryAddAfter',
        'actionEmailSendBefore',
        'actionDispatcherAfter',
    ];

    public const ADMIN_CONTROLLER = 'AdminHappypayOrder';

    public function install(\Happypay $module): bool
    {
        return $this->createTables()
            && $this->createSettings()
            && self::getAwaitingStateId() > 0
            && $this->addAdminController($module)
            && $module->registerHook(self::HOOKS);
    }

    /**
     * Removes the settings with all credentials. The payment records and the order status stay: existing orders use
     * them, and refunds work again after the module is reinstalled.
     */
    public function uninstall(): bool
    {
        $tabId = (int) \Tab::getIdFromClassName(self::ADMIN_CONTROLLER);
        if ($tabId > 0) {
            (new \Tab($tabId))->delete();
        }
        foreach (Config::getAllKeys() as $key) {
            \Configuration::deleteByName($key);
        }

        return true;
    }

    /**
     * The status "Awaiting Happy Pay payment". Created again when it was deleted in the back office.
     */
    public static function getAwaitingStateId(): int
    {
        $state = new \OrderState((int) \Configuration::getGlobalValue(Config::AWAITING_STATE));
        if (\Validate::isLoadedObject($state) && !$state->deleted) {
            return (int) $state->id;
        }

        $id = (int) \Db::getInstance()->getValue(
            'SELECT `id_order_state` FROM `' . _DB_PREFIX_ . 'order_state` WHERE `module_name` = \'happypay\' AND `deleted` = 0',
            false
        );
        if ($id === 0) {
            $state = new \OrderState();
            $state->name = [];
            foreach (\Language::getLanguages(false) as $language) {
                $state->name[(int) $language['id_lang']] = $language['iso_code'] === 'sq'
                    ? 'Në pritje të pagesës me Happy Pay'
                    : 'Awaiting Happy Pay payment';
            }
            $state->module_name = 'happypay';
            $state->color = '#2643D9';
            $state->add();
            $id = (int) $state->id;
        }
        \Configuration::updateGlobalValue(Config::AWAITING_STATE, (string) $id);

        return $id;
    }

    /**
     * Allows Happy Pay for the currency ALL. PrestaShop does this only for currencies that exist when a module is
     * installed.
     */
    public static function allowCurrency(int $moduleId, int $shopId): void
    {
        $currencyId = (int) \Currency::getIdByIsoCode(Checkout::CURRENCY, $shopId);
        if ($currencyId > 0) {
            \Db::getInstance()->insert('module_currency', [
                'id_module' => $moduleId,
                'id_shop' => $shopId,
                'id_currency' => $currencyId,
            ], false, true, \Db::INSERT_IGNORE);
        }
    }

    private function createTables(): bool
    {
        $engine = ' ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';
        $tables = [
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'happypay_payment` (
                `id_happypay_payment` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_cart` INT UNSIGNED NOT NULL,
                `id_shop` INT UNSIGNED NOT NULL,
                `environment` VARCHAR(10) NOT NULL,
                `token` CHAR(32) NOT NULL,
                `status` VARCHAR(10) NOT NULL,
                `request_uid` VARCHAR(64) DEFAULT NULL,
                `paid_amount` DECIMAL(20,2) DEFAULT NULL,
                `payment_type` VARCHAR(12) DEFAULT NULL,
                `loan_status` VARCHAR(32) DEFAULT NULL,
                `transaction_id` VARCHAR(64) DEFAULT NULL,
                `held_emails` MEDIUMTEXT DEFAULT NULL,
                `date_checked` DATETIME NOT NULL,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_happypay_payment`),
                UNIQUE KEY `id_cart` (`id_cart`),
                UNIQUE KEY `request_uid` (`request_uid`),
                KEY `status` (`status`)
            )',
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'happypay_payment_refund` (
                `id_happypay_payment_refund` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_happypay_payment` INT UNSIGNED NOT NULL,
                `id_employee` INT UNSIGNED DEFAULT NULL,
                `amount` DECIMAL(20,2) DEFAULT NULL,
                `reason` VARCHAR(255) DEFAULT NULL,
                `refund_uid` VARCHAR(64) DEFAULT NULL,
                `status` VARCHAR(10) NOT NULL,
                `is_confirmed` TINYINT(1) NOT NULL DEFAULT 0,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_happypay_payment_refund`),
                UNIQUE KEY `refund_uid` (`refund_uid`),
                KEY `id_happypay_payment` (`id_happypay_payment`)
            )',
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'happypay_payment_event` (
                `id_happypay_payment_event` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_happypay_payment` INT UNSIGNED NOT NULL,
                `code` VARCHAR(32) NOT NULL,
                `data` TEXT NOT NULL,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_happypay_payment_event`),
                KEY `id_happypay_payment` (`id_happypay_payment`)
            )',
        ];
        foreach ($tables as $sql) {
            if (!\Db::getInstance()->execute($sql . $engine)) {
                return false;
            }
        }

        return true;
    }

    private function createSettings(): bool
    {
        return \Configuration::updateGlobalValue(Config::ENABLED, '1')
            && \Configuration::updateGlobalValue(Config::TESTING_MODE, '1')
            && \Configuration::updateGlobalValue(Config::PENDING_TIMEOUT, (string) Config::DEFAULT_TIMEOUT_MINUTES)
            && \Configuration::updateGlobalValue(Config::DETAILED_LOG, '0')
            && \Configuration::updateGlobalValue(Config::CRON_TOKEN, bin2hex(random_bytes(16)));
    }

    /**
     * PrestaShop runs admin controllers of modules only when they have a tab. This one is not shown in the menu.
     */
    private function addAdminController(\Happypay $module): bool
    {
        if ((int) \Tab::getIdFromClassName(self::ADMIN_CONTROLLER) > 0) {
            return true;
        }
        $tab = new \Tab();
        $tab->class_name = self::ADMIN_CONTROLLER;
        $tab->module = $module->name;
        $tab->id_parent = -1;
        $tab->name = [];
        foreach (\Language::getLanguages(false) as $language) {
            $tab->name[(int) $language['id_lang']] = 'Happy Pay';
        }

        return (bool) $tab->add();
    }
}
