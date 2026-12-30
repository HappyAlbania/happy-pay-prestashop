<?php
/**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

use HappyPay\PrestaShop\Environment;
use HappyPay\PrestaShop\Logger;
use HappyPay\PrestaShop\Payment;
use HappyPay\PrestaShop\Payments;
use HappyPay\PrestaShop\Refunds;
use HappyPay\PrestaShop\Signer;

/**
 * The callback address: Happy Pay posts here when a payment, loan or refund changes.
 *
 * Nothing is read from the body and no order is looked up before the signature is checked. Any answer but 200 makes
 * Happy Pay send the callback again, 4 times in all, about 30 seconds apart.
 */
class HappypayCallbackModuleFrontController extends ModuleFrontController
{
    private const MAX_BODY_BYTES = 262144;

    public $ssl = true;

    public function postProcess()
    {
        $rawBody = (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY_BYTES);
        $body = json_decode($rawBody);
        $signer = $body instanceof stdClass ? $this->findSigner($body) : null;
        if ($signer === null) {
            // Anyone can post here, so only the beginning of an unsigned body is logged.
            Logger::warning('Callback refused, invalid signature: ' . mb_strimwidth($rawBody, 0, 300, '…', 'UTF-8'));
            $this->reply(400, 'INVALID SIGNATURE');
        }

        $request = $body->payment->request ?? $body->request ?? null;
        $requestUid = $request instanceof stdClass && is_string($request->uid ?? null) ? $request->uid : '';
        Logger::info('[' . $signer->name . '] Callback for request ' . $requestUid . ($signer->isLogDetailed ? ': ' . $rawBody : ''));
        if ($requestUid === '') {
            $this->reply(200, 'APPROVED'); // The payout of a loan: it names no order and is only logged.
        }
        $payment = Payment::findByRequestUid($requestUid, $signer->name);
        if ($payment === null) {
            Logger::warning('[' . $signer->name . '] Request ' . $requestUid . ' belongs to no order here.');
            $this->reply(200, 'APPROVED');
        }

        try {
            $refundUid = $body->refund->uid ?? null;
            if (is_string($refundUid) && $refundUid !== '') {
                (new Refunds())->registerConfirmation($payment->cartId, $refundUid, (string) ($body->payment->status ?? ''));
            } else {
                (new Payments())->apply($payment->cartId, $request);
            }
        } catch (Exception $exception) {
            Logger::error('The callback for cart ' . $payment->cartId . ' could not be processed: ' . $exception->getMessage());
            $this->reply(500, 'ERROR');
        }
        $this->reply(200, 'APPROVED');
    }

    /**
     * Callbacks must also arrive while the shop is in maintenance.
     */
    protected function displayMaintenancePage()
    {
    }

    /**
     * Happy Pay's server is not a visitor from a blocked country.
     */
    protected function displayRestrictedCountryPage()
    {
    }

    /**
     * The environment whose secret key signed the body. Orders placed before Testing mode was switched still get their
     * callbacks, so both keys are tried.
     */
    private function findSigner(stdClass $body): ?Environment
    {
        foreach ([Environment::PRODUCTION, Environment::STAGING] as $name) {
            $environment = Environment::get($name, (int) $this->context->shop->id);
            if (Signer::verify($body, $body->signature ?? null, $environment->secretKey)) {
                return $environment;
            }
        }

        return null;
    }

    private function reply(int $httpStatus, string $text): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($httpStatus);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo $text;
        exit;
    }
}
