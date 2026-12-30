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
 * HMAC-SHA256 signatures of requests, answers and callbacks.
 *
 * The signature covers the canonical form of the body: without "signature", object keys sorted, nulls and empty strings
 * removed, as compact UTF-8 JSON.
 */
final class Signer
{
    /**
     * The byte-exact JSON form Happy Pay signs. PHP's defaults would escape slashes and non-ASCII letters, and turn 5.0
     * into 5. Requests are sent with the same flags.
     */
    public const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS
        | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * @param array|\stdClass $body Decoded JSON body
     */
    public static function sign($body, #[\SensitiveParameter] string $secretKey): string
    {
        return hash_hmac('sha256', self::getCanonicalJson($body), $secretKey);
    }

    /**
     * Whether the signature belongs to this body and secret key.
     *
     * @param \stdClass $body Decoded JSON body
     * @param mixed $signature The signature received with it
     */
    public static function verify(\stdClass $body, $signature, #[\SensitiveParameter] string $secretKey): bool
    {
        return is_string($signature)
            && $signature !== ''
            && $secretKey !== ''
            && hash_equals(self::sign($body, $secretKey), $signature);
    }

    /**
     * The exact text that is signed.
     *
     * @param array|\stdClass $body Decoded JSON body
     */
    public static function getCanonicalJson($body): string
    {
        // Through JSON and back as objects, so that {} and [] stay different things.
        $copy = json_decode((string) json_encode($body, self::JSON_FLAGS));
        if (!$copy instanceof \stdClass) {
            $copy = new \stdClass(); // An empty PHP array.
        }
        unset($copy->signature);

        return (string) json_encode(self::normalize($copy), self::JSON_FLAGS);
    }

    /**
     * Sorts object keys and removes nulls and empty strings, at every level.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    private static function normalize($value)
    {
        if (!is_array($value) && !$value instanceof \stdClass) {
            return $value;
        }
        $isList = is_array($value);
        $items = array_filter((array) $value, static function ($item): bool {
            return $item !== null && $item !== '';
        });
        $items = array_map([self::class, 'normalize'], $items);
        if ($isList) {
            return array_values($items);
        }
        ksort($items, SORT_STRING);

        return (object) $items;
    }
}
