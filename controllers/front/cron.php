<?php
/**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

use HappyPay\PrestaShop\Checker;
use HappyPay\PrestaShop\Config;

/**
 * The cron address: runs the regular check, see Checker. The address with its secret token is on the settings page.
 */
class HappypayCronModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        $token = Config::get(Config::CRON_TOKEN, (int) $this->context->shop->id);
        $submittedToken = Tools::getValue('token');
        if ($token === '' || !is_string($submittedToken) || !hash_equals($token, $submittedToken)) {
            http_response_code(403);
            exit('FORBIDDEN');
        }

        $count = (new Checker())->run();
        exit($count === null ? 'ALREADY RUNNING' : 'OK, checked ' . $count);
    }

    protected function displayMaintenancePage()
    {
    }

    protected function displayRestrictedCountryPage()
    {
    }
}
