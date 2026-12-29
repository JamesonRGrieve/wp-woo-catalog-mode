<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode\Wp;

use WC_Product;
use WC_Product_Grouped;
use WC_Product_Variable;
use WC_Product_Variation;
use WooCatalogMode\Flags;
use WooCatalogMode\MetaKeys;
use WooCatalogMode\Read;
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
        add_filter('woocommerce_get_children', self::children(...), 100, 3);
        add_filter('woocommerce_variation_prices', self::range(...), 100, 2);
        add_filter('woocommerce_product_get_price', self::startingPrice(...), 100, 2);
        add_filter('woocommerce_structured_data_product', self::structuredData(...), 100, 2);
        add_filter('woocommerce_available_variation', self::availableVariation(...), 100, 3);
        add_filter('woocommerce_add_to_cart_validation', self::addToCart(...), 100, 4);
        add_action('woocommerce_single_product_summary', self::summaryMessage(...), 31);
        add_filter('woocommerce_open_graph_tags', self::openGraph(...), 100, 2);
        add_filter('rest_request_after_callbacks', self::storeApi(...), 100, 3);
        // The same answers, which WooCommerce writes into its pages for the blocks.
        add_filter('woocommerce_hydration_request_after_callbacks', self::storeApi(...), 100, 3);
    }

    public static function priceHtml(mixed $html, mixed $product): mixed
    {
        if (!$product instanceof WC_Product) {
            return $html;
        }
        $flags = self::flags($product);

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
     * The blocks list a product's variations by these IDs, without asking whether each is visible.
     *
     * @return array<array-key, mixed>|mixed
     */
    public static function children(mixed $ids, mixed $product, mixed $visibleOnly): mixed
    {
        if (!is_array($ids) || $visibleOnly !== true || !$product instanceof WC_Product_Variable) {
            return $ids;
        }
        $hidden = self::concealed($product, [MetaKeys::HIDDEN]);

        return array_values(array_filter($ids, static fn(mixed $id): bool => !is_numeric($id) || !in_array((int) $id, $hidden, true)));
    }

    /**
     * A variable product's price range is that of the variations whose price is shown.
     *
     * @param mixed $prices the prices, sale prices and regular prices by variation ID
     * @return array<array-key, mixed>|mixed
     */
    public static function range(mixed $prices, mixed $product): mixed
    {
        if (!is_array($prices) || !$product instanceof WC_Product_Variable) {
            return $prices;
        }
        $concealed = array_flip(self::concealed($product, [MetaKeys::HIDDEN, MetaKeys::PRICE_HIDDEN]));

        return array_map(static fn(mixed $byId): mixed => is_array($byId) ? array_diff_key($byId, $concealed) : $byId, $prices);
    }

    /** What a variable product costs from: WooCommerce stores the lowest of all its variations. */
    public static function startingPrice(mixed $price, mixed $product): mixed
    {
        if (!$product instanceof WC_Product_Variable || $price === '' || self::concealed($product, [MetaKeys::HIDDEN, MetaKeys::PRICE_HIDDEN]) === []) {
            return $price;
        }
        $prices = Read::array($product->get_variation_prices()['price'] ?? null);
        $shown = array_filter($prices, is_numeric(...));

        return $shown === [] ? '' : (string) min($shown);
    }

    /** Search engines read the price from the page's product data. */
    public static function structuredData(mixed $markup, mixed $product): mixed
    {
        if (is_array($markup) && $product instanceof WC_Product && self::flags($product)->priceHidden) {
            unset($markup['offers']);
        }

        return $markup;
    }

    /** Social networks and shop catalogs read it from the page's meta tags. */
    public static function openGraph(mixed $tags, mixed $product): mixed
    {
        if (!is_array($tags) || !$product instanceof WC_Product || !self::flags($product)->priceHidden) {
            return $tags;
        }

        return array_values(array_filter(
            $tags,
            static fn(mixed $group): bool => !is_array($group) || preg_match('/^(og|product):(sale_)?price/', (string) array_key_first($group)) !== 1,
        ));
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

        return $product instanceof WC_Product ? self::flags($product) : Flags::none();
    }

    /** The product's flags; a group's price is made of its products' prices, so one that is hidden hides it. */
    private static function flags(WC_Product $product): Flags
    {
        $flags = CatalogMode::effective($product);
        if (!$product instanceof WC_Product_Grouped || $flags->priceHidden) {
            return $flags;
        }
        foreach ($product->get_children() as $id) {
            $child = wc_get_product($id);
            if ($child instanceof WC_Product && CatalogMode::effective($child)->priceHidden) {
                return $flags->under(new Flags(priceHidden: true));
            }
        }

        return $flags;
    }

    /**
     * The product's variations with one of these flags. WordPress keeps the answer until a product changes.
     *
     * @param list<string> $flags meta keys
     * @return list<int>
     */
    private static function concealed(WC_Product_Variable $product, array $flags): array
    {
        if ($product->get_id() < 1) {
            return [];
        }
        $any = ['relation' => 'OR'];
        foreach ($flags as $flag) {
            $any[] = ['key' => $flag, 'value' => MetaKeys::YES];
        }

        return array_values(array_filter(get_posts([
            'post_type' => 'product_variation',
            'post_parent' => $product->get_id(),
            'post_status' => 'any',
            'numberposts' => -1,
            'fields' => 'ids',
            'meta_query' => $any,
        ]), is_int(...)));
    }

    /** @param array<array-key, mixed> $item */
    private static function labelFor(array $item): string
    {
        $id = Read::whole($item['id'] ?? null);

        return $id === null ? '' : self::label(self::flagsOf($id));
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
