<?php
/**
 * Tests of everything that needs neither PrestaShop nor Happy Pay. Run: php tests/run.php
 *
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
declare(strict_types=1);

use HappyPay\PrestaShop\ApiException;
use HappyPay\PrestaShop\LineItems;
use HappyPay\PrestaShop\Signer;

if (PHP_SAPI !== 'cli') {
    exit;
}

define('_PS_VERSION_', 'tests');
require __DIR__ . '/../autoload.php';

$failed = 0;
$count = 0;
$check = static function (string $name, $expected, $actual) use (&$failed, &$count): void {
    ++$count;
    if ($expected !== $actual) {
        ++$failed;
        echo 'FAILED ' . $name . PHP_EOL . '  expected ' . var_export($expected, true) . PHP_EOL . '  actual   ' . var_export($actual, true) . PHP_EOL;
    }
};

// Signatures. The expected values come from an independent implementation.
$vectors = json_decode((string) file_get_contents(__DIR__ . '/signature-vectors.json'), true);
$secretKey = $vectors['secret_key'];
foreach ($vectors['vectors'] as $vector) {
    $body = json_decode($vector['body']);
    $check('canonical JSON: ' . $vector['name'], $vector['canonical_json'], Signer::getCanonicalJson($body));
    $check('signature: ' . $vector['name'], $vector['signature'], Signer::sign($body, $secretKey));
    $check('verify: ' . $vector['name'], true, Signer::verify($body, $vector['signature'], $secretKey));
}
$body = json_decode('{"a":"1"}');
$signature = Signer::sign($body, $secretKey);
$check('array and object give the same signature', $signature, Signer::sign(['a' => '1'], $secretKey));
$check('changed body', false, Signer::verify(json_decode('{"a":"2"}'), $signature, $secretKey));
$check('other key', false, Signer::verify($body, $signature, 'other-key'));
$check('missing signature', false, Signer::verify($body, null, $secretKey));
$check('signature is not a text', false, Signer::verify($body, [$signature], $secretKey));
$check('empty key never verifies', false, Signer::verify($body, Signer::sign($body, ''), ''));

// Product lines always add up to the amount.
$items = [
    ['id' => 'A', 'name' => 'Table', 'cents' => 100000],
    ['id' => 'B', 'name' => 'Chair', 'cents' => 33333],
    ['id' => 'shipping', 'name' => 'Shipping', 'cents' => 0],
];
$prices = static function (int $totalCents) use ($items): array {
    return array_column(LineItems::fit($items, $totalCents, 'Other costs'), 'product_price', 'product_id');
};
$check('lines that add up stay as they are, free ones are left out', ['A' => '1000.00', 'B' => '333.33'], $prices(133333));
$check('a voucher is spread over the lines', ['A' => '750.01', 'B' => '249.99'], $prices(100000));
$check('something is missing', ['A' => '1000.00', 'B' => '333.33', 'other' => '0.67'], $prices(133400));
foreach ([1, 99, 12345, 133332, 999999999] as $totalCents) {
    $sum = array_sum(array_map(static function (string $price): int {
        return (int) round((float) $price * 100);
    }, $prices($totalCents)));
    $check('lines add up to ' . $totalCents, $totalCents, $sum);
}

// Errors of the API as a person can read them.
$message = static function (int $status, string $body): string {
    return (new ApiException($status, $body))->getMessage();
};
$check('detail as text', 'Happy Pay: Not found (HTTP 404)', $message(404, '{"detail":"Not found"}'));
$check('detail as list', 'Happy Pay: One Two (HTTP 400)', $message(400, '{"detail":["One","Two"]}'));
$check('field errors', 'Happy Pay: amount: A valid number is required. (HTTP 400)', $message(400, '{"amount":["A valid number is required."]}'));
$check('no JSON', 'Happy Pay: HTTP 502', $message(502, '<html>Bad gateway</html>'));
$check('reference taken', true, (new ApiException(400, '{"order_id":["already exists"]}'))->isOrderReferenceTaken());
$check('a refused refund was not carried out', false, (new ApiException(400))->isOutcomeUnknown());
$check('a refund without an answer may have been', true, (new ApiException(ApiException::NO_ANSWER))->isOutcomeUnknown());
$check('a rate limit is worth another try', true, (new ApiException(429))->isTemporary());

echo $count . ' checks, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
