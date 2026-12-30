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
 * The product lines shown on the payment page. Happy Pay requires that they add up to the amount.
 */
final class LineItems
{
    /**
     * Makes the lines add up to the total.
     *
     * PrestaShop takes vouchers off the whole order, not off single products. Happy Pay has no line for a discount, so
     * the discount is spread over all lines.
     *
     * @param array<array{id: string, name: string, cents: int}> $items
     *
     * @return array<array{product_id: string, product_name: string, product_price: string}>
     */
    public static function fit(array $items, int $totalCents, string $otherCostsName): array
    {
        $items = array_values(array_filter($items, static function (array $item): bool {
            return $item['cents'] > 0; // Not free shipping and gifts.
        }));
        $sum = array_sum(array_column($items, 'cents'));

        if ($sum < $totalCents) {
            $items[] = ['id' => 'other', 'name' => $otherCostsName, 'cents' => $totalCents - $sum];
        } elseif ($sum > $totalCents) {
            $rest = $totalCents;
            foreach ($items as $index => $item) {
                $items[$index]['cents'] = intdiv($item['cents'] * $totalCents, $sum);
                $rest -= $items[$index]['cents'];
            }
            $items[0]['cents'] += $rest; // A few cents of rounding.
        }

        return array_map(static function (array $item): array {
            return [
                'product_id' => $item['id'],
                'product_name' => $item['name'],
                'product_price' => Payment::formatAmount($item['cents'] / 100),
            ];
        }, $items);
    }
}
