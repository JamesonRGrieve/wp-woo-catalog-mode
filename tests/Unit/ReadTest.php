<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WooCatalogMode\Read;

final class ReadTest extends TestCase
{
    public function testOnlyTextIsAString(): void
    {
        self::assertSame('a', Read::string('a'));
        self::assertNull(Read::string(7));
    }

    public function testOnlyAnIntegerIsWhole(): void
    {
        self::assertSame(7, Read::whole(7));
        self::assertNull(Read::whole('7'));
    }

    public function testAnythingButAnArrayIsEmpty(): void
    {
        self::assertSame(['a' => 1], Read::array(['a' => 1]));
        self::assertSame([], Read::array('a'));
    }
}
