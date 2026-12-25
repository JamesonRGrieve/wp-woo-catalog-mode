<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode\Wp;

use InvalidArgumentException;
use WC_Product;
use WC_Product_Variation;
use WooCatalogMode\Flags;

/**
 * The plugin's PHP API: read and write the catalog flags of a product or variation. Writes are idempotent:
 * applying the flags a product already has changes nothing and saves nothing.
 *
 * ```php
 * use WooCatalogMode\Flags;
 * use WooCatalogMode\Wp\CatalogMode;
 *
 * CatalogMode::set($productId, new Flags(priceHidden: true, priceLabel: 'Call for price', purchasable: false));
 * CatalogMode::set($variationId, new Flags(hidden: true));
 * ```
 */
final class CatalogMode
{
    /** The flags stored on this product or variation itself. */
    public static function get(WC_Product $product): Flags
    {
        return Flags::fromMeta(static fn(string $key): mixed => $product->get_meta($key, true, 'edit'));
    }

    /** The flags the storefront enforces: a variation's own, with its parent product's applied. */
    public static function effective(WC_Product $product): Flags
    {
        $own = self::get($product);
        if (!$product instanceof WC_Product_Variation) {
            return $own;
        }
        $parent = wc_get_product($product->get_parent_id());

        return $parent instanceof WC_Product ? $own->under(self::get($parent)) : $own;
    }

    /**
     * Puts the flags on the product object without saving it (for a caller that saves the product itself).
     *
     * @return bool whether anything changed
     * @throws InvalidArgumentException when a product that isn't a variation is to be hidden
     */
    public static function apply(WC_Product $product, Flags $flags): bool
    {
        if ($flags->hidden && !$product instanceof WC_Product_Variation) {
            throw new InvalidArgumentException('Only a variation can be hidden; hide a product with its catalog visibility.');
        }
        if (self::get($product)->equals($flags)) {
            return false;
        }
        foreach ($flags->toMeta() as $key => $value) {
            if ($value === null) {
                $product->delete_meta_data($key);
            } else {
                $product->update_meta_data($key, $value);
            }
        }

        return true;
    }

    /**
     * Sets the flags of a product or variation by id and saves it, only when they differ from what it has.
     *
     * @api
     *
     * @return bool whether it was saved
     * @throws InvalidArgumentException for an id that isn't a product or variation
     */
    public static function set(int $productId, Flags $flags): bool
    {
        $product = wc_get_product($productId);
        if (!$product instanceof WC_Product) {
            throw new InvalidArgumentException("No product or variation {$productId}.");
        }
        if (!self::apply($product, $flags)) {
            return false;
        }
        $product->save();

        return true;
    }
}
