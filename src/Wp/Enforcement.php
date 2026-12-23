<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode\Wp;

use WC_Product;
use WC_Product_Variation;
use WooCatalogMode\Flags;
use WooCatalogMode\StoreApiProduct;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Enforces the flags on the storefront: in the price HTML (classic and block themes), the Store API, the
 * variation form, the buy button and add to cart. A product already in a cart when it is blocked is removed by
 * WooCommerce's own cart check, which asks is_purchasable().
 */
final class Enforcement
{
    private const STORE_API_PRODUCTS = '#^/wc/store(/v\d+)?/products#';

    public static function register(): void
    {
        add_filter('woocommerce_get_price_html', self::priceHtml(...), 100, 2);
        add_filter('woocommerce_is_purchasable', self::purchasable(...), 100, 2);
        add_filter('woocommerce_variation_is_purchasable', self::purchasable(...), 100, 2);
        add_filter('woocommerce_variation_is_visible', self::variationVisible(...), 100, 4);
        add_filter('woocommerce_available_variation', self::availableVariation(...), 100, 3);
        add_filter('woocommerce_add_to_cart_validation', self::addToCart(...), 100, 4);
        add_action('woocommerce_single_product_summary', self::summaryMessage(...), 31);
        add_filter('rest_request_after_callbacks', self::storeApi(...), 100, 3);
    }

    public static function priceHtml(mixed $html, mixed $product): mixed
    {
        if (!$product instanceof WC_Product) {
            return $html;
        }
        $flags = CatalogMode::effective($product);

        return $flags->priceHidden ? self::label($flags) : $html;
    }

    public static function purchasable(mixed $purchasable, mixed $product): mixed
    {
        if ($purchasable !== true || !$product instanceof WC_Product) {
            return $purchasable;
        }
        $flags = CatalogMode::effective($product);

        return $flags->purchasable && !$flags->hidden;
    }

    public static function variationVisible(mixed $visible, mixed $variationId, mixed $parentId, mixed $variation): mixed
    {
        if ($visible !== true || !$variation instanceof WC_Product_Variation) {
            return $visible;
        }

        return !CatalogMode::get($variation)->hidden;
    }

    /**
     * @param mixed $data the variation's data for the variation form
     * @return mixed
     */
    public static function availableVariation(mixed $data, mixed $product, mixed $variation): mixed
    {
        if (!is_array($data) || !$variation instanceof WC_Product_Variation) {
            return $data;
        }
        $flags = CatalogMode::effective($variation);
        if ($flags->priceHidden) {
            $data['price_html'] = self::label($flags);
            unset($data['display_price'], $data['display_regular_price']);
        }
        if (!$flags->purchasable) {
            $data['is_purchasable'] = false;
            if ($flags->purchaseMessage !== null) {
                $data['availability_html'] = self::message($flags->purchaseMessage);
            }
        }

        return $data;
    }

    public static function addToCart(mixed $passed, mixed $productId, mixed $quantity, mixed $variationId = 0): mixed
    {
        if ($passed !== true) {
            return $passed;
        }
        $id = is_numeric($variationId) && (int) $variationId > 0 ? (int) $variationId : (is_numeric($productId) ? (int) $productId : 0);
        $product = wc_get_product($id);
        if (!$product instanceof WC_Product) {
            return $passed;
        }
        $flags = CatalogMode::effective($product);
        if ($flags->purchasable && !$flags->hidden) {
            return true;
        }
        wc_add_notice(
            $flags->purchaseMessage ?? sprintf(
                /* translators: %s: product name */
                __('%s cannot be purchased.', 'wp-woo-catalog-mode'),
                $product->get_name(),
            ),
            'error',
        );

        return false;
    }

    /** The product's own purchase message on its page, where the buy button would be. */
    public static function summaryMessage(): void
    {
        global $product;
        if (!$product instanceof WC_Product || $product instanceof WC_Product_Variation) {
            return;
        }
        $flags = CatalogMode::get($product);
        if (!$flags->purchasable && $flags->purchaseMessage !== null) {
            echo wp_kses_post(self::message($flags->purchaseMessage));
        }
    }

    /**
     * The Store API (block storefront and cart) reads amounts, not the price HTML: redact them there too.
     *
     * @param mixed $response
     * @return mixed
     */
    public static function storeApi(mixed $response, mixed $handler, mixed $request): mixed
    {
        if (!$response instanceof WP_REST_Response || !$request instanceof WP_REST_Request
            || preg_match(self::STORE_API_PRODUCTS, $request->get_route()) !== 1) {
            return $response;
        }
        $data = $response->get_data();
        if (!is_array($data)) {
            return $response;
        }
        $redact = static fn(array $item): array => StoreApiProduct::redact($item, self::flagsOf(...), self::labelFor($item));
        $response->set_data(array_is_list($data)
            ? array_map(static fn(mixed $item): mixed => is_array($item) ? $redact($item) : $item, $data)
            : $redact($data));

        return $response;
    }

    private static function flagsOf(int $id): Flags
    {
        $product = wc_get_product($id);

        return $product instanceof WC_Product ? CatalogMode::effective($product) : Flags::none();
    }

    /** @param array<array-key, mixed> $item */
    private static function labelFor(array $item): string
    {
        return is_int($item['id'] ?? null) ? self::label(self::flagsOf($item['id'])) : '';
    }

    private static function label(Flags $flags): string
    {
        return $flags->priceLabel === null ? '' : '<span class="wccm-price-label">' . esc_html($flags->priceLabel) . '</span>';
    }

    private static function message(string $message): string
    {
        return '<p class="stock wccm-purchase-message">' . esc_html($message) . '</p>';
    }
}
