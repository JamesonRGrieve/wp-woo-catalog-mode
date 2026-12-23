<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode\Wp;

use WC_Product;
use WC_Product_Variation;
use WooCatalogMode\Flags;
use WooCatalogMode\MetaKeys;
use WP_Post;

/**
 * The flags in the product editor: on the General tab for a product, and in each variation's panel. WooCommerce
 * checks the editor's nonce and the user's capability before either save hook runs.
 */
final class AdminFields
{
    private const DOMAIN = 'wp-woo-catalog-mode';

    public static function register(): void
    {
        add_action('woocommerce_product_options_general_product_data', self::productFields(...));
        add_action('woocommerce_admin_process_product_object', self::saveProduct(...));
        add_action('woocommerce_product_after_variable_attributes', self::variationFields(...), 10, 3);
        add_action('woocommerce_admin_process_variation_object', self::saveVariation(...), 10, 2);
    }

    public static function productFields(): void
    {
        global $product_object;
        if (!$product_object instanceof WC_Product) {
            return;
        }
        $flags = CatalogMode::get($product_object);
        echo '<div class="options_group wccm-flags">';
        self::fields($flags, '', '', false);
        echo '</div>';
    }

    public static function saveProduct(mixed $product): void
    {
        if ($product instanceof WC_Product) {
            CatalogMode::apply($product, self::posted(false));
        }
    }

    public static function variationFields(mixed $loop, mixed $variationData, mixed $post): void
    {
        if (!is_int($loop) || !$post instanceof WP_Post) {
            return;
        }
        $variation = wc_get_product($post->ID);
        if (!$variation instanceof WC_Product_Variation) {
            return;
        }
        echo '<div class="wccm-flags">';
        self::fields(CatalogMode::get($variation), "[{$loop}]", "_{$loop}", true);
        echo '</div>';
    }

    public static function saveVariation(mixed $variation, mixed $loop): void
    {
        if ($variation instanceof WC_Product_Variation && is_int($loop)) {
            CatalogMode::apply($variation, self::posted(true, $loop));
        }
    }

    private static function fields(Flags $flags, string $nameSuffix, string $idSuffix, bool $variation): void
    {
        $wrapper = $variation ? 'form-row form-row-full' : '';
        woocommerce_wp_checkbox([
            'id' => MetaKeys::PRICE_HIDDEN . $idSuffix,
            'name' => MetaKeys::PRICE_HIDDEN . $nameSuffix,
            'label' => __('Hide price', self::DOMAIN),
            'description' => __('The storefront shows the label below instead of the price.', self::DOMAIN),
            'value' => $flags->priceHidden ? MetaKeys::YES : '',
            'cbvalue' => MetaKeys::YES,
            'wrapper_class' => $wrapper,
        ]);
        woocommerce_wp_text_input([
            'id' => MetaKeys::PRICE_LABEL . $idSuffix,
            'name' => MetaKeys::PRICE_LABEL . $nameSuffix,
            'label' => __('Price label', self::DOMAIN),
            'value' => $flags->priceLabel ?? '',
            'wrapper_class' => $wrapper,
        ]);
        woocommerce_wp_checkbox([
            'id' => MetaKeys::NOT_PURCHASABLE . $idSuffix,
            'name' => MetaKeys::NOT_PURCHASABLE . $nameSuffix,
            'label' => __('Disable purchasing', self::DOMAIN),
            'description' => __('It can be browsed but not added to a cart.', self::DOMAIN),
            'value' => $flags->purchasable ? '' : MetaKeys::YES,
            'cbvalue' => MetaKeys::YES,
            'wrapper_class' => $wrapper,
        ]);
        woocommerce_wp_text_input([
            'id' => MetaKeys::PURCHASE_MESSAGE . $idSuffix,
            'name' => MetaKeys::PURCHASE_MESSAGE . $nameSuffix,
            'label' => __('Message shown instead of the buy button', self::DOMAIN),
            'value' => $flags->purchaseMessage ?? '',
            'wrapper_class' => $wrapper,
        ]);
        if ($variation) {
            woocommerce_wp_checkbox([
                'id' => MetaKeys::HIDDEN . $idSuffix,
                'name' => MetaKeys::HIDDEN . $nameSuffix,
                'label' => __('Hide this variation from the storefront', self::DOMAIN),
                'value' => $flags->hidden ? MetaKeys::YES : '',
                'cbvalue' => MetaKeys::YES,
                'wrapper_class' => $wrapper,
            ]);
        }
    }

    /** The flags as submitted; a label or message whose flag is off is dropped. */
    private static function posted(bool $variation, ?int $loop = null): Flags
    {
        $value = static function (string $key) use ($loop): string {
            // WooCommerce has verified the editor nonce before this hook runs.
            $raw = $_POST[$key] ?? null;
            if ($loop !== null) {
                $raw = is_array($raw) ? ($raw[$loop] ?? null) : null;
            }

            return is_string($raw) ? sanitize_text_field(wp_unslash($raw)) : '';
        };
        $priceHidden = $value(MetaKeys::PRICE_HIDDEN) === MetaKeys::YES;
        $purchasable = $value(MetaKeys::NOT_PURCHASABLE) !== MetaKeys::YES;

        return new Flags(
            $priceHidden,
            $priceHidden ? $value(MetaKeys::PRICE_LABEL) : null,
            $purchasable,
            $purchasable ? null : $value(MetaKeys::PURCHASE_MESSAGE),
            $variation && $value(MetaKeys::HIDDEN) === MetaKeys::YES,
        );
    }
}
