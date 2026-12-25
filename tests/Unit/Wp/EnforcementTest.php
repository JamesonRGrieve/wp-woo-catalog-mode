<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode\Tests\Unit\Wp;

use WooCatalogMode\Flags;
use WooCatalogMode\Wp\CatalogMode;

final class EnforcementTest extends ShopTestCase
{
    /**
     * @param array<string, string> $prices by size
     *
     * @return array{int, array<string, int>} the product and its variations by size
     */
    private static function sized(array $prices): array
    {
        $size = new \WC_Product_Attribute();
        $size->set_name('Size');
        $size->set_options(array_keys($prices));
        $size->set_visible(true);
        $size->set_variation(true);
        $product = new \WC_Product_Variable();
        $product->set_name('Sized kettle');
        $product->set_attributes([$size]);
        $id = $product->save();
        $variations = [];
        foreach ($prices as $name => $price) {
            $variation = new \WC_Product_Variation();
            $variation->set_parent_id($id);
            $variation->set_attributes(['size' => $name]);
            $variation->set_regular_price($price);
            $variations[$name] = $variation->save();
        }
        \WC_Product_Variable::sync($id);

        return [$id, $variations];
    }

    public function testAHiddenPriceIsInNothingAVisitorGets(): void
    {
        $id = self::product('Quiet kettle', '42.34');
        CatalogMode::set($id, new Flags(priceHidden: true, priceLabel: 'Call for price'));
        $product = self::read($id);

        self::assertStringContainsString('Call for price', $product->get_price_html());
        self::assertSame(['name' => 'Quiet kettle'], apply_filters('woocommerce_structured_data_product', ['name' => 'Quiet kettle', 'offers' => ['price' => '42.34']], $product));
        self::assertStringNotContainsString('4234', self::blocks($id));
        $tags = [['og:title' => 'Quiet kettle'], ['product:price:amount' => '42.34'], ['og:price:amount' => '42.34'], ['product:sale_price:amount' => '42.34']];
        self::assertSame([['og:title' => 'Quiet kettle']], apply_filters('woocommerce_open_graph_tags', $tags, $product));
        $page = apply_filters('woocommerce_hydration_request_after_callbacks', new \WP_REST_Response(['id' => $id, 'prices' => ['price' => '4234']]), [], new \WP_REST_Request('GET', "/wc/store/v1/products/{$id}"));
        self::assertInstanceOf(\WP_REST_Response::class, $page);
        self::assertStringNotContainsString('4234', (string) wp_json_encode($page->get_data()), 'as the page brings it for the blocks');

        $group = new \WC_Product_Grouped();
        $group->set_name('Kettle set');
        $group->set_children([$id, self::product('Plain kettle', '41.23')]);
        self::assertStringNotContainsString('42', self::read($group->save())->get_price_html());
    }

    public function testHiddenVariationsLeaveTheRange(): void
    {
        [$id, $variations] = self::sized(['Tiny' => '40.12', 'Small' => '44.56', 'Medium' => '44.99', 'Large' => '45.67']);
        CatalogMode::set($variations['Large'], new Flags(hidden: true));
        CatalogMode::set($variations['Tiny'], new Flags(priceHidden: true));
        $product = self::read($id);
        self::assertInstanceOf(\WC_Product_Variable::class, $product);

        self::assertSame([$variations['Tiny'], $variations['Small'], $variations['Medium']], $product->get_visible_children());
        self::assertSame(['44.56', '44.99'], [$product->get_variation_price(), $product->get_variation_price('max')]);
        self::assertSame(44.56, (float) $product->get_price());
        $blocks = self::blocks($id);
        self::assertStringNotContainsString('4012', $blocks);
        self::assertStringNotContainsString('4567', $blocks);
    }

    public function testWhatIsNotForSale(): void
    {
        $id = self::product('Display kettle', '43');
        CatalogMode::set($id, new Flags(purchasable: false, purchaseMessage: 'Only to look at'));

        self::assertFalse(self::read($id)->is_purchasable());
        self::assertFalse(self::add($id));
        self::assertStringContainsString('Only to look at', self::said());
    }

    private static function blocks(int $id): string
    {
        $answer = rest_do_request(new \WP_REST_Request('GET', "/wc/store/v1/products/{$id}"));
        self::assertSame(200, $answer->get_status());

        return (string) wp_json_encode($answer->get_data());
    }
}
