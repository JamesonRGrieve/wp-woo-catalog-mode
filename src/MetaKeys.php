<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode;

/** The product and variation meta keys the flags are stored in. Persisted: never rename one. */
final class MetaKeys
{
    public const YES = 'yes';
    public const PRICE_HIDDEN = '_wccm_price_hidden';
    public const PRICE_LABEL = '_wccm_price_label';
    public const NOT_PURCHASABLE = '_wccm_not_purchasable';
    public const PURCHASE_MESSAGE = '_wccm_purchase_message';
    public const HIDDEN = '_wccm_hidden';

    /** @var list<string> */
    public const ALL = [self::PRICE_HIDDEN, self::PRICE_LABEL, self::NOT_PURCHASABLE, self::PURCHASE_MESSAGE, self::HIDDEN];
}
