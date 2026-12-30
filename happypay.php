<?php
/**
 * Happy Pay for PrestaShop
 *
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/autoload.php';

use HappyPay\PrestaShop\Checker;
use HappyPay\PrestaShop\Checkout;
use HappyPay\PrestaShop\Environment;
use HappyPay\PrestaShop\HeldEmails;
use HappyPay\PrestaShop\Installer;
use HappyPay\PrestaShop\OrderPanel;
use HappyPay\PrestaShop\Payment;
use HappyPay\PrestaShop\Payments;
use HappyPay\PrestaShop\SettingsPage;
use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

/**
 * Entry point: only connects PrestaShop with the classes in src/.
 *
 * This file avoids syntax newer than PHP 7.2, so that install() can explain which PHP version is needed.
 */
class Happypay extends PaymentModule
{
    public const VERSION = '1.0.0';
    public const MINIMUM_PHP_VERSION = '8.1.0';
    public const DOCS_URL = 'https://github.com/HappyAlbania/happy-pay-prestashop#readme';

    public function __construct()
    {
        $this->name = 'happypay';
        $this->tab = 'payments_gateways';
        $this->version = self::VERSION;
        $this->author = 'Happy Pay';
        $this->controllers = ['validation', 'callback', 'return', 'cron'];
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.99.99'];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = 'Happy Pay';
        $this->description = $this->trans('Customers pay with their Happy Wallet or in monthly installments.', [], 'Modules.Happypay.Admin');
        $this->confirmUninstall = $this->trans('The credentials will be deleted, and orders that still wait for a payment will not be updated any more. Continue?', [], 'Modules.Happypay.Admin');
    }

    public function isUsingNewTranslationSystem()
    {
        return true;
    }

    public function install()
    {
        if (version_compare(PHP_VERSION, self::MINIMUM_PHP_VERSION, '<') || !extension_loaded('curl')) {
            $this->_errors[] = $this->trans('Happy Pay needs PHP %version% or newer with the curl extension.', ['%version%' => self::MINIMUM_PHP_VERSION], 'Modules.Happypay.Admin');

            return false;
        }

        return parent::install() && (new Installer())->install($this);
    }

    public function uninstall()
    {
        return parent::uninstall() && (new Installer())->uninstall();
    }

    /**
     * The settings page.
     */
    public function getContent()
    {
        return (new SettingsPage($this, $this->context))->render();
    }

    /**
     * Offers Happy Pay at checkout.
     */
    public function hookPaymentOptions(array $params)
    {
        if (!(new Checkout($this, $this->context))->isAvailable($params['cart'])) {
            return [];
        }
        $this->context->smarty->assign(
            'happypay_is_test',
            Environment::getCurrent((int) $params['cart']->id_shop)->isTesting()
        );

        $option = new PaymentOption();
        $option->setModuleName($this->name)
            ->setCallToActionText($this->trans('Pay with Happy Pay', [], 'Modules.Happypay.Shop'))
            ->setLogo(Media::getMediaPath($this->getLocalPath() . 'views/img/checkout.svg'))
            ->setAdditionalInformation($this->fetch('module:happypay/views/templates/hook/payment_option.tpl'))
            ->setAction($this->context->link->getModuleLink($this->name, 'validation', [], true));

        return [$option];
    }

    /**
     * Tells a customer who left the payment page, on the cart and checkout pages, that an order still waits.
     */
    public function hookDisplayHeader()
    {
        $page = isset($this->context->controller->php_self) ? $this->context->controller->php_self : '';
        if (!in_array($page, ['cart', 'order'], true)) {
            return;
        }
        $payment = (new Checkout($this, $this->context))->findOpenPayment();
        if ($payment === null) {
            return;
        }
        $orders = $payment->getOrders();
        $this->context->smarty->assign([
            'happypay_order_reference' => $orders ? $orders[0]->reference : '',
            'happypay_continue_url' => $payment->getEnvironment()->getPaymentPageUrl($payment->requestUid),
            'happypay_cancel_url' => $payment->getReturnUrl(),
        ]);
        $this->context->controller->info[] = $this->fetch('module:happypay/views/templates/hook/open_payment.tpl');
    }

    /**
     * The panel on the order page in the back office.
     */
    public function hookDisplayAdminOrderMain(array $params)
    {
        return (new OrderPanel($this, $this->context))->render((int) $params['id_order']);
    }

    /**
     * Closes the payment page when an employee moved the order on.
     */
    public function hookActionOrderHistoryAddAfter(array $params)
    {
        $payment = Payment::findByOrder((int) $params['order_history']->id_order);
        if ($payment !== null && $payment->status === Payment::OPEN) {
            (new Payments())->closeAfterStatusChange($payment->cartId);
        }
    }

    /**
     * Holds back the emails of an order that is not paid yet, see HeldEmails.
     */
    public function hookActionEmailSendBefore(array $params)
    {
        return !HeldEmails::hold($params);
    }

    /**
     * Runs the regular check after a page was sent, see Checker.
     */
    public function hookActionDispatcherAfter()
    {
        Checker::runAfterResponse();
    }
}
