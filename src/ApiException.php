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
 * A Happy Pay API call that did not succeed. Carries the HTTP status and Happy Pay's own error text.
 */
final class ApiException extends \RuntimeException
{
    /** No answer at all: the connection failed or timed out. */
    public const NO_ANSWER = 0;

    /** HTTP 200, but the answer cannot be read or trusted. */
    public const INVALID_ANSWER = -1;

    /**
     * @param int $status HTTP status, NO_ANSWER or INVALID_ANSWER
     * @param string $body Response body, or the connection error
     */
    public function __construct(private int $status, private string $body = '')
    {
        parent::__construct('Happy Pay: ' . $this->getErrorText(), $status);
    }

    /**
     * Happy Pay has this order reference already. Every attempt needs its own.
     */
    public function isOrderReferenceTaken(): bool
    {
        return $this->status === 400 && isset(json_decode($this->body, true)['order_id']);
    }

    /**
     * Happy Pay does not know the payment request.
     */
    public function isNotFound(): bool
    {
        return $this->status === 404;
    }

    /**
     * The payment request is paid and cannot be cancelled any more.
     */
    public function isAlreadyPaid(): bool
    {
        return $this->status === 409;
    }

    /**
     * Refused before anything was done. Safe to send again after a pause.
     */
    public function isRateLimited(): bool
    {
        return $this->status === 429;
    }

    /**
     * Happy Pay is busy, restarting or unreachable.
     */
    public function isTemporary(): bool
    {
        return $this->status === self::NO_ANSWER || $this->status === 429 || $this->status >= 500;
    }

    /**
     * The call may have been carried out although no usable answer arrived.
     */
    public function isOutcomeUnknown(): bool
    {
        return $this->status === self::NO_ANSWER || $this->status === self::INVALID_ANSWER || $this->status >= 500;
    }

    /**
     * The error as a person can read it: {"detail": "Transaction not found"}, {"detail": ["…"]}, {"message": "…"} or
     * field errors such as {"amount": ["A valid number is required."]}.
     */
    private function getErrorText(): string
    {
        if ($this->status === self::NO_ANSWER) {
            return 'no answer. ' . $this->body;
        }
        if ($this->status === self::INVALID_ANSWER) {
            return 'the answer could not be verified.';
        }
        $error = json_decode($this->body, true);
        if (!is_array($error)) {
            return 'HTTP ' . $this->status;
        }
        $texts = [];
        foreach ((array) ($error['detail'] ?? $error['message'] ?? $error) as $field => $messages) {
            $text = implode(' ', array_filter((array) $messages, 'is_scalar'));
            $texts[] = is_string($field) && $field !== 'non_field_errors' ? $field . ': ' . $text : $text;
        }

        return implode(' ', $texts) . ' (HTTP ' . $this->status . ')';
    }
}
