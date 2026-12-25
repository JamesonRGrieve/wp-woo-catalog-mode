<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode;

/**
 * Applies the flags to one product as the WooCommerce Store API returns it (the block storefront reads prices
 * from there, not from the price HTML): a hidden price loses its amounts, a blocked product is not purchasable,
 * and hidden variations are left out of its variation list (pure, WordPress-free).
 */
final class StoreApiProduct
{
    /** Store API price fields holding an amount; currency fields stay so the response keeps its shape. */
    private const AMOUNTS = ['price', 'regular_price', 'sale_price', 'price_range'];

    /**
     * @param array<array-key, mixed> $item one product of a Store API response
     * @param callable(int): Flags $flagsOf effective flags of a product or variation id
     * @return array<array-key, mixed>
     */
    public static function redact(array $item, callable $flagsOf, string $priceHtml): array
    {
        $id = $item['id'] ?? null;
        if (!is_int($id)) {
            return $item;
        }
        $flags = $flagsOf($id);
        if ($flags->priceHidden) {
            $prices = is_array($item['prices'] ?? null) ? $item['prices'] : [];
            foreach (self::AMOUNTS as $field) {
                if (array_key_exists($field, $prices)) {
                    $prices[$field] = null;
                }
            }
            $item['prices'] = $prices;
            $item['price_html'] = $priceHtml;
            $item['on_sale'] = false;
        }
        if (!$flags->purchasable) {
            $item['is_purchasable'] = false;
        }
        if (is_array($item['variations'] ?? null)) {
            $item['variations'] = array_values(array_filter(
                $item['variations'],
                static function (mixed $variation) use ($flagsOf): bool {
                    // WooCommerce gives them as objects.
                    $id = is_array($variation) ? $variation['id'] ?? null : (is_object($variation) ? get_object_vars($variation)['id'] ?? null : null);

                    return !is_int($id) || !$flagsOf($id)->hidden;
                },
            ));
        }

        return $item;
    }
}
