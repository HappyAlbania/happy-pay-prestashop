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
 * The Happy Pay API calls the module needs: signed JSON POST requests, server to server.
 */
final class Api
{
    private const BASE_PATH = '/api/v1/e-commerce/merchant/';
    private const CONNECT_TIMEOUT_SECONDS = 10;
    private const TIMEOUT_SECONDS = 20;

    /** Pauses before the second and the third attempt. */
    private const RETRY_PAUSES_SECONDS = [1, 3];

    public function __construct(private Environment $environment)
    {
        Logger::mask($environment->secretKey);
    }

    /**
     * Creates a payment request and returns its uid.
     *
     * @param array $body Everything except access_key and signature
     *
     * @throws ApiException When Happy Pay refuses it or does not answer
     */
    public function createRequest(array $body): string
    {
        $answer = $this->post('create_request/', $body, false);
        $data = $answer->data ?? null;
        // The signature of this answer covers its data object only.
        if (
            !$data instanceof \stdClass
            || empty($data->uid)
            || !is_string($data->uid)
            || !Signer::verify($data, $answer->signature ?? null, $this->environment->secretKey)
        ) {
            throw new ApiException(ApiException::INVALID_ANSWER);
        }

        return $data->uid;
    }

    /**
     * The current state of a payment request.
     *
     * @param bool $mayRetry False while a customer is waiting: one try only
     *
     * @throws ApiException When Happy Pay does not know it or does not answer
     */
    public function getRequest(string $requestUid, bool $mayRetry = true): \stdClass
    {
        $request = $this->post('request/' . rawurlencode($requestUid) . '/detail/', [], $mayRetry);
        if (($request->uid ?? null) !== $requestUid) {
            throw new ApiException(ApiException::INVALID_ANSWER);
        }

        return $request;
    }

    /**
     * Closes an unpaid payment request, so that it cannot be paid any more. Repeating the call is safe.
     *
     * @throws ApiException When it is already paid, unknown, or Happy Pay does not answer
     */
    public function cancelRequest(string $requestUid): void
    {
        $this->post('cancel_order/', ['uid' => $requestUid], true);
    }

    /**
     * Returns money of a completed wallet payment to the customer and returns the id of the refund.
     *
     * @param string|null $amount Null for the whole payment, which also returns the fee the customer paid
     * @param string $reason Shown in the Happy Pay back office
     *
     * @throws ApiException When Happy Pay refuses the refund or does not answer
     */
    public function refund(string $referenceNumber, ?string $amount, string $reason): string
    {
        $body = ['reference_number' => $referenceNumber, 'reason' => $reason];
        if ($amount !== null) {
            $body['amount'] = $amount;
        }
        $refund = $this->post('refund/', $body, false);
        if (empty($refund->uid) || !is_string($refund->uid)) {
            throw new ApiException(ApiException::INVALID_ANSWER);
        }

        return $refund->uid;
    }

    /**
     * The merchant account behind the credentials. Used to check them.
     *
     * @throws ApiException When the credentials are wrong or Happy Pay does not answer
     */
    public function getMerchant(): \stdClass
    {
        return $this->post('detail/', [], true);
    }

    /**
     * Sends a signed request.
     *
     * A 429 is always tried again, because nothing was done. Other temporary errors are tried again only for calls that
     * change nothing when repeated: create_request and refund may have gone through.
     *
     * @throws ApiException When the answer is not HTTP 200 with a JSON object or an empty body
     */
    private function post(string $path, array $body, bool $isSafeToRepeat): \stdClass
    {
        $body['access_key'] = $this->environment->accessKey;
        $body['signature'] = Signer::sign($body, $this->environment->secretKey);
        $json = (string) json_encode($body, Signer::JSON_FLAGS); // The bytes that were signed.

        for ($attempt = 0;; ++$attempt) {
            $startedAt = microtime(true);
            [$status, $text] = $this->send($this->environment->apiUrl . self::BASE_PATH . $path, $json);
            $this->log($path, $json, $status, $text, microtime(true) - $startedAt);

            if ($status === 200) {
                $answer = trim($text) === '' ? new \stdClass() : json_decode($text);
                if (!$answer instanceof \stdClass) {
                    throw new ApiException(ApiException::INVALID_ANSWER);
                }

                return $answer;
            }

            $error = new ApiException($status, $text);
            $mayRetry = $isSafeToRepeat ? $error->isTemporary() : $error->isRateLimited();
            if (!$mayRetry || !isset(self::RETRY_PAUSES_SECONDS[$attempt])) {
                throw $error;
            }
            sleep(self::RETRY_PAUSES_SECONDS[$attempt]);
        }
    }

    /**
     * @return array{int, string} HTTP status and body, or ApiException::NO_ANSWER and the connection error
     */
    private function send(string $url, string $json): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'Expect:'],
            CURLOPT_USERAGENT => 'HappyPay-PrestaShop/' . \Happypay::VERSION . ' PrestaShop/' . _PS_VERSION_ . ' PHP/' . PHP_VERSION,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
        ]);
        $text = curl_exec($curl);

        return is_string($text)
            ? [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $text]
            : [ApiException::NO_ANSWER, curl_error($curl)];
    }

    /**
     * One log line per call. Bodies only when the detailed log is on, the answer also when the call failed.
     */
    private function log(string $path, string $request, int $status, string $response, float $seconds): void
    {
        $isOk = $status === 200;
        $isDetailed = $this->environment->isLogDetailed;
        $line = sprintf('[%s] POST %s: HTTP %d in %.2f s', $this->environment->name, $path, $status, $seconds);
        if ($isDetailed) {
            $line .= ' | request ' . $request;
        }
        if ($isDetailed || !$isOk) {
            $line .= ' | response ' . mb_strimwidth($response, 0, $isDetailed ? 20000 : 1000, '…', 'UTF-8');
        }
        $isOk ? Logger::info($line) : Logger::warning($line);
    }
}
