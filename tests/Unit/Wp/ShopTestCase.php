<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode\Tests\Unit\Wp;

use PHPUnit\Framework\TestCase;

/** A shop with an empty cart before each test. The same in every companion plugin, but for its namespace and helpers it has no use for. */
abstract class ShopTestCase extends TestCase
{
    protected function setUp(): void
    {
        $_POST = $_REQUEST = $_GET = [];
        wp_set_current_user(0);
        self::cart()->empty_cart();
        self::session()->set('order_awaiting_payment', null);
        self::session()->set('store_api_draft_order', null);
        wc_clear_notices();
    }

    protected static function product(string $name, string $price, ?int $stock = null): int
    {
        $product = new \WC_Product_Simple();
        $product->set_name($name);
        $product->set_regular_price($price);
        if ($stock !== null) {
            $product->set_manage_stock(true);
            $product->set_stock_quantity($stock);
        }

        return $product->save();
    }

    protected static function read(int $id): \WC_Product
    {
        $product = wc_get_product($id);
        self::assertInstanceOf(\WC_Product::class, $product);

        return $product;
    }

    /**
     * What the product page's form does.
     *
     * @param array<string, mixed> $form
     */
    protected static function add(int $id, int $quantity = 1, array $form = []): bool
    {
        $_REQUEST = $_POST = $form;
        $added = apply_filters('woocommerce_add_to_cart_validation', true, $id, $quantity) === true && self::cart()->add_to_cart($id, $quantity) !== false;
        $_REQUEST = $_POST = [];

        return $added;
    }

    /** What WooCommerce tells the visitor. */
    protected static function said(): string
    {
        $said = '';
        foreach (wc_get_notices('error') as $notice) {
            $text = $notice['notice'] ?? '';
            $said .= is_string($text) ? html_entity_decode($text) . "\n" : '';
        }
        wc_clear_notices();

        return $said;
    }

    protected static function cart(): \WC_Cart
    {
        $cart = WC()->cart;
        self::assertInstanceOf(\WC_Cart::class, $cart);

        return $cart;
    }

    protected static function session(): \WC_Session
    {
        $session = WC()->session;
        self::assertInstanceOf(\WC_Session::class, $session);

        return $session;
    }
}
