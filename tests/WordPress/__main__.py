# SPDX-License-Identifier: AGPL-3.0-or-later
# Copyright (C) 2026 Jameson Grieve
"""Hidden prices, products that can't be bought and hidden variations, on a real WordPress and WooCommerce.

python3 -I tests/WordPress <site url>, with WP set to the wp command.
"""

import json
import re
import sys

from shop import Shop, at

SETUP = r"""
use WooCatalogMode\Flags;
use WooCatalogMode\Wp\CatalogMode;
$simple = static function (string $name, string $price): int {
    $product = new WC_Product_Simple();
    $product->set_name($name);
    $product->set_regular_price($price);
    return $product->save();
};
$plain = $simple('Plain kettle', '41.23');
$quiet = $simple('Quiet kettle', '42.34');
$shown = $simple('Display kettle', '43.45');
CatalogMode::set($quiet, new Flags(priceHidden: true, priceLabel: 'Call for price'));
CatalogMode::set($shown, new Flags(purchasable: false, purchaseMessage: 'In our showroom only'));
$size = new WC_Product_Attribute();
$size->set_name('Size');
$size->set_options(['Small', 'Large', 'Tiny']);
$size->set_visible(true);
$size->set_variation(true);
$set = new WC_Product_Grouped();
$set->set_name('Kettle set');
$set->set_children([$quiet, $plain]);
$set = $set->save();
$parent = new WC_Product_Variable();
$parent->set_name('Sized kettle');
$parent->set_attributes([$size]);
$sized = $parent->save();
$ids = [];
foreach (['Small' => '44.56', 'Large' => '45.67', 'Tiny' => '40.12'] as $name => $price) {
    $variation = new WC_Product_Variation();
    $variation->set_parent_id($sized);
    $variation->set_attributes(['size' => $name]);
    $variation->set_regular_price($price);
    $ids[$name] = $variation->save();
}
CatalogMode::set($ids['Large'], new Flags(hidden: true));
CatalogMode::set($ids['Tiny'], new Flags(priceHidden: true));
WC_Product_Variable::sync($sized);
echo wp_json_encode(['plain' => $plain, 'quiet' => $quiet, 'display' => $shown, 'sized' => $sized,
    'small' => $ids['Small'], 'large' => $ids['Large'], 'tiny' => $ids['Tiny'], 'set' => $set]);
"""


def leaks(page: str, amount: str) -> list[str]:
    """Find an amount in a page, with what stands around it."""
    return re.findall(f".{{0,80}}(?:{re.escape(amount)}|{amount.replace('.', '')}).{{0,40}}", page)


def price(shop: Shop) -> None:
    """Look for a hidden price everywhere a visitor can read one."""
    who = shop.visitor()
    page = who.page(shop.id["quiet"])
    shop.check("the label stands where the price was", passed="Call for price" in page, found=page[:300])
    shop.check("and the price is nowhere on the page", passed=not leaks(page, "42.34"), found=leaks(page, "42.34"))
    status, item = who.store(f"products/{shop.id['quiet']}")
    amounts = [at(item, "prices", name) for name in ("price", "regular_price", "sale_price")]
    shop.check("nor in what the blocks read", passed=status == 200 and amounts == [None] * 3, found=item)
    listed = who.ask("/?post_type=product")[1]
    shop.check("nor in the shop's list", passed="Quiet kettle" in listed and "42.34" not in listed)
    shop.check("where other prices are", passed="41.23" in listed, found=listed[-900:])


def blocked(shop: Shop) -> None:
    """Try to buy a product that isn't for sale, by either way into the cart."""
    who = shop.visitor()
    page = who.page(shop.id["display"])
    shop.check("its message is on the page", passed="In our showroom only" in page)
    shop.check("without a button", passed="single_add_to_cart_button" not in page)
    status, answer = who.add(shop.id["display"])
    shop.check("the blocks can't add it", passed=status >= 400, found=answer)
    who.ask(f"/?add-to-cart={shop.id['display']}")
    shop.check("nor can a link", passed=who.lines() == [], found=who.lines())
    status, answer = who.add(shop.id["plain"])
    shop.check("another product is sold as ever", passed=status == 201 and len(who.lines()) == 1, found=answer)


def variation(shop: Shop) -> None:
    """Look for a hidden variation, and try to buy it."""
    who = shop.visitor()
    page = who.page(shop.id["sized"])
    shop.check(
        "the form offers the other variation only",
        passed="44.56" in page and not leaks(page, "45.67"),
        found=leaks(page, "45.67"),
    )
    item = who.store(f"products/{shop.id['sized']}")[1]
    listed = at(item, "variations")
    ids = [at(one, "id") for one in listed] if isinstance(listed, list) else None
    shop.check("so do the blocks", passed=ids == [shop.id["small"], shop.id["tiny"]], found=item)
    amounts = json.dumps(at(item, "prices"))
    hidden = [amount for amount in ("4567", "4012") if amount in amounts]
    shop.check("whose price is that of what is shown", passed="4456" in amounts and not hidden, found=amounts)
    shop.check("nor is one whose price only is hidden", passed=not leaks(page, "40.12"), found=leaks(page, "40.12"))
    page = who.page(shop.id["set"])
    shop.check(
        "nor is it in a group's price",
        passed="Kettle set" in page and not leaks(page, "42.34"),
        found=leaks(page, "42.34"),
    )
    amounts = json.dumps(at(who.store(f"products/{shop.id['set']}")[1], "prices"))
    shop.check("nor in the group's for the blocks", passed="4234" not in amounts, found=amounts)
    status, answer = who.add(shop.id["large"])
    shop.check("and it can't be added", passed=status >= 400 and who.lines() == [], found=answer)


def later(shop: Shop) -> None:
    """Block a product while it is in a cart: it leaves the cart and isn't ordered."""
    who = shop.visitor()
    who.add(shop.id["plain"])
    block = "new WooCatalogMode\\Flags(purchasable: false)"
    saved = shop.php(f"var_export(WooCatalogMode\\Wp\\CatalogMode::set({shop.id['plain']}, {block}));")
    again = shop.php(f"var_export(WooCatalogMode\\Wp\\CatalogMode::set({shop.id['plain']}, {block}));")
    shop.check("setting the same twice saves once", passed=(saved, again) == ("true", "false"), found=(saved, again))
    status, answer = who.pay()
    shop.check("what was blocked since can't be ordered", passed=status >= 400, found=answer)
    shop.check("and is out of the cart", passed=who.lines() == [], found=who.lines())


def main() -> int:
    """Run every check; 1 when one failed."""
    shop = Shop(sys.argv[1], SETUP)
    price(shop)
    blocked(shop)
    variation(shop)
    later(shop)
    return shop.finish("WooCatalogMode", "wp-woo-catalog-mode")


if __name__ == "__main__":
    sys.exit(main())
