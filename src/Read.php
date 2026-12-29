<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode;

/** Values whose type nobody promises (stored options and meta, requests, filters), read with a type: one of another type counts as absent. */
final class Read
{
    public static function string(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /** An integer that is one already. */
    public static function whole(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    /** @return array<array-key, mixed> the array, or an empty one */
    public static function array(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
