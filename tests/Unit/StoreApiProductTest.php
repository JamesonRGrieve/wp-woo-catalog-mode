<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WooCatalogMode\Flags;
use WooCatalogMode\StoreApiProduct;

final class StoreApiProductTest extends TestCase
{
    private const ITEM = [
        'id' => 10,
        'on_sale' => true,
        'price_html' => '<span>$5.00</span>',
        'is_purchasable' => true,
        'prices' => ['price' => '500', 'regular_price' => '600', 'sale_price' => '500', 'currency_code' => 'CAD'],
        'variations' => [['id' => 11, 'attributes' => []], ['id' => 12, 'attributes' => []]],
    ];

    public function testAnUnflaggedProductIsUnchanged(): void
    {
        self::assertSame(self::ITEM, StoreApiProduct::redact(self::ITEM, static fn(int $id): Flags => Flags::none(), ''));
    }

    public function testAHiddenPriceLosesItsAmountsButKeepsItsCurrency(): void
    {
        $item = StoreApiProduct::redact(self::ITEM, static fn(int $id): Flags => new Flags(priceHidden: true), '<span>Call</span>');

        self::assertSame(['price' => null, 'regular_price' => null, 'sale_price' => null, 'currency_code' => 'CAD'], $item['prices']);
        self::assertSame('<span>Call</span>', $item['price_html']);
        self::assertFalse($item['on_sale']);
        self::assertTrue($item['is_purchasable']);
    }

    public function testABlockedProductIsNotPurchasable(): void
    {
        $item = StoreApiProduct::redact(self::ITEM, static fn(int $id): Flags => new Flags(purchasable: false), '');

        self::assertFalse($item['is_purchasable']);
        self::assertSame(self::ITEM['prices'], $item['prices']);
    }

    public function testHiddenVariationsAreLeftOut(): void
    {
        $item = StoreApiProduct::redact(self::ITEM, static fn(int $id): Flags => new Flags(hidden: $id === 11), '');

        self::assertSame([['id' => 12, 'attributes' => []]], $item['variations']);

        $objects = ['variations' => array_map(static fn(array $variation): object => (object) $variation, self::ITEM['variations'])] + self::ITEM;
        $item = StoreApiProduct::redact($objects, static fn(int $id): Flags => new Flags(hidden: $id === 11), '');

        self::assertIsArray($item['variations']);
        self::assertCount(1, $item['variations'], 'as WooCommerce gives them');
    }

    public function testAnItemWithoutAnIdIsUnchanged(): void
    {
        $item = ['name' => 'x'];

        self::assertSame($item, StoreApiProduct::redact($item, static fn(int $id): Flags => new Flags(priceHidden: true), ''));
    }
}
