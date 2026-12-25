# wp-woo-catalog-mode

Per-product hidden prices and blocked purchase for WooCommerce.

A companion to [wp-woo-idempotent-importer](https://github.com/JamesonRGrieve/wp-woo-idempotent-importer):
the importer mirrors stores from Shopify, BigCommerce, Squarespace, Wix, Magento, Lightspeed, Ecwid, Etsy and
Square into WooCommerce, and must enforce everything the source store enforced. Where WooCommerce can't hold
a concern natively, a companion plugin like this one holds it, one plugin per concern.

## Scope

- Hidden prices per product.
- Purchasing disabled with a message, per product or variation.
- Hidden variants; browsable but not buyable products.

## Contract

- A stable data model and a PHP API the importer writes into idempotently: an unchanged source causes zero
  writes.
- Usable on its own as a WooCommerce plugin, with an admin UI to view and edit its records.
- Requires WooCommerce; it does nothing until they are active.

## What it does

Each product and variation can carry three flags, edited on the product's General tab and in each
variation's panel:

| Flag | On the storefront |
|---|---|
| Hide price (with an optional label) | The label replaces the price in the price HTML, the variation form and the Store API (block themes), whose amounts become `null`. |
| Disable purchasing (with an optional message) | The product can't be added to a cart; the message shows where the buy button was, and as the add-to-cart error. WooCommerce's cart check removes it from carts it is already in. |
| Hide variation (variations only) | The variation is left out of the variation form and the Store API, and can't be bought. |

A price range covers only the variations whose price is shown, a group with a hidden price in it shows none, and the data
for search engines leaves a hidden price out. The shop's price filter still counts every price.

A hidden price or disabled purchasing on a product holds for all its variations; a variation's own label or
message wins over the product's.

## PHP API

```php
use WooCatalogMode\Flags;
use WooCatalogMode\Wp\CatalogMode;

// Saves only when the flags differ from what the product has (returns whether it saved).
CatalogMode::set($productId, new Flags(priceHidden: true, priceLabel: 'Call for price', purchasable: false));
CatalogMode::set($variationId, new Flags(hidden: true));

// For a caller that saves the product itself: puts the flags on the object (returns whether anything changed).
CatalogMode::apply($product, new Flags(purchasable: false, purchaseMessage: 'Sold in store only'));

CatalogMode::get($product);       // the product's own flags
CatalogMode::effective($product); // what the storefront enforces (a variation with its product's flags applied)
```

`Flags` refuses a label without a hidden price, a message with purchasing enabled, and `apply` refuses to
hide a product that isn't a variation (hide a product with its catalog visibility). The flags are stored as
product meta (`_wccm_price_hidden`, `_wccm_price_label`, `_wccm_not_purchasable`, `_wccm_purchase_message`,
`_wccm_hidden`); a product with no flags carries none of them.

## Status

Data model, PHP API, storefront enforcement and admin fields are built, with unit tests. It has not yet been run end to end on a real WooCommerce store.

## Development

```
composer install   # also wires the pre-commit hook
bash tools/ci.sh <result dir>   # the whole gate, in podman: format, types, tests, coverage, ratchets, audit
```

## License

AGPL-3.0-or-later.
