<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use WooCatalogMode\Flags;
use WooCatalogMode\MetaKeys;

final class FlagsTest extends TestCase
{
    public function testNoFlagsStoreNoMeta(): void
    {
        self::assertSame([], array_filter(Flags::none()->toMeta(), static fn(?string $value): bool => $value !== null));
        self::assertTrue(Flags::none()->isDefault());
    }

    public function testEmptyTextIsNoText(): void
    {
        $flags = new Flags(priceHidden: true, priceLabel: '  ', purchasable: false, purchaseMessage: '');

        self::assertNull($flags->priceLabel);
        self::assertNull($flags->purchaseMessage);
        self::assertTrue($flags->equals(new Flags(priceHidden: true, purchasable: false)));
    }

    public function testALabelNeedsAHiddenPrice(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Flags(priceLabel: 'Call us');
    }

    public function testAMessageNeedsPurchasingDisabled(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Flags(purchaseMessage: 'Not for sale');
    }

    public function testMetaRoundTrips(): void
    {
        $flags = new Flags(true, 'Call for price', false, 'Sold in store only', true);
        $meta = $flags->toMeta();

        self::assertSame(MetaKeys::YES, $meta[MetaKeys::PRICE_HIDDEN]);
        self::assertTrue(Flags::fromMeta(static fn(string $key): mixed => $meta[$key] ?? '')->equals($flags));
    }

    public function testUnrecognisedMetaIsTheDefault(): void
    {
        $stored = [MetaKeys::PRICE_HIDDEN => '1', MetaKeys::PRICE_LABEL => 'stale', MetaKeys::NOT_PURCHASABLE => 'no', MetaKeys::PURCHASE_MESSAGE => ['x']];

        self::assertTrue(Flags::fromMeta(static fn(string $key): mixed => $stored[$key] ?? '')->isDefault());
    }

    public function testAVariationInheritsItsParentsBlocksAndKeepsItsOwnText(): void
    {
        $parent = new Flags(true, 'Call for price', false, 'Not sold online');

        $inherited = Flags::none()->under($parent);
        self::assertTrue($inherited->priceHidden);
        self::assertSame('Call for price', $inherited->priceLabel);
        self::assertFalse($inherited->purchasable);
        self::assertSame('Not sold online', $inherited->purchaseMessage);

        $own = (new Flags(purchasable: false, purchaseMessage: 'Discontinued', hidden: true))->under($parent);
        self::assertSame('Discontinued', $own->purchaseMessage);
        self::assertTrue($own->hidden);
    }

    public function testAParentWithNoFlagsChangesNothing(): void
    {
        $flags = new Flags(purchasable: false, purchaseMessage: 'Discontinued');

        self::assertTrue($flags->under(Flags::none())->equals($flags));
    }

    public function testHiddenIsNotInherited(): void
    {
        self::assertFalse(Flags::none()->under(new Flags(hidden: true))->hidden);
    }
}
