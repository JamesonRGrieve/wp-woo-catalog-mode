<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooCatalogMode;

use InvalidArgumentException;

/**
 * The catalog flags of one product or variation (pure, WordPress-free). This is the public contract the importer
 * writes: change it only compatibly.
 *
 * - `priceHidden`: the price is not shown anywhere on the storefront; `priceLabel` (if any) is shown instead.
 * - `purchasable`: false blocks adding it to a cart; `purchaseMessage` (if any) is shown where the buy button was.
 * - `hidden`: a variation the storefront doesn't offer at all (it can't be chosen or bought).
 *
 * Empty labels and messages are null, so two equal intents always compare equal.
 */
final readonly class Flags
{
    public ?string $priceLabel;
    public ?string $purchaseMessage;

    public function __construct(
        public bool $priceHidden = false,
        ?string $priceLabel = null,
        public bool $purchasable = true,
        ?string $purchaseMessage = null,
        public bool $hidden = false,
    ) {
        $this->priceLabel = self::text($priceLabel);
        $this->purchaseMessage = self::text($purchaseMessage);
        if (!$priceHidden && $this->priceLabel !== null) {
            throw new InvalidArgumentException('A price label is only shown when the price is hidden.');
        }
        if ($purchasable && $this->purchaseMessage !== null) {
            throw new InvalidArgumentException('A purchase message is only shown when purchasing is disabled.');
        }
    }

    /** No flag set: the product sells as WooCommerce would sell it. */
    public static function none(): self
    {
        return new self();
    }

    public function isDefault(): bool
    {
        return $this->equals(self::none());
    }

    public function equals(self $other): bool
    {
        return $this->toMeta() === $other->toMeta();
    }

    /**
     * A variation's flags with its parent product's applied: a hidden price or blocked purchase on the product
     * holds for every variation; the variation's own label and message win.
     */
    public function under(self $parent): self
    {
        $priceHidden = $this->priceHidden || $parent->priceHidden;
        $purchasable = $this->purchasable && $parent->purchasable;

        return new self(
            $priceHidden,
            $priceHidden ? ($this->priceLabel ?? $parent->priceLabel) : null,
            $purchasable,
            $purchasable ? null : ($this->purchaseMessage ?? $parent->purchaseMessage),
            $this->hidden,
        );
    }

    /**
     * The stored form, meta key => value; a default flag is absent (null), so a product with no flags carries no
     * meta at all.
     *
     * @return array<string, string|null>
     */
    public function toMeta(): array
    {
        return [
            MetaKeys::PRICE_HIDDEN => $this->priceHidden ? MetaKeys::YES : null,
            MetaKeys::PRICE_LABEL => $this->priceLabel,
            MetaKeys::NOT_PURCHASABLE => $this->purchasable ? null : MetaKeys::YES,
            MetaKeys::PURCHASE_MESSAGE => $this->purchaseMessage,
            MetaKeys::HIDDEN => $this->hidden ? MetaKeys::YES : null,
        ];
    }

    /**
     * Reads the stored form back; anything unrecognised is the default.
     *
     * @param callable(string): mixed $meta meta key => stored value ('' when absent)
     */
    public static function fromMeta(callable $meta): self
    {
        $yes = static fn(string $key): bool => $meta($key) === MetaKeys::YES;
        $text = static fn(string $key): ?string => is_string($meta($key)) ? $meta($key) : null;
        $priceHidden = $yes(MetaKeys::PRICE_HIDDEN);
        $purchasable = !$yes(MetaKeys::NOT_PURCHASABLE);

        return new self(
            $priceHidden,
            $priceHidden ? $text(MetaKeys::PRICE_LABEL) : null,
            $purchasable,
            $purchasable ? null : $text(MetaKeys::PURCHASE_MESSAGE),
            $yes(MetaKeys::HIDDEN),
        );
    }

    private static function text(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }
}
