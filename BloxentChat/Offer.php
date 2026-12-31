<?php

namespace Paymenter\Extensions\Others\BloxentChat;

use App\Classes\Cart;
use App\Classes\Price;
use App\Exceptions\DisplayException;
use App\Helpers\ExtensionHelper;
use App\Models\Plan;
use App\Models\Product;
use Throwable;

/** A cart that somebody of the team put together for a customer. */
class Offer
{
    /** What the customer reads. Prices are looked up now, so an old offer never shows an old price. */
    public static function rows(array $offer): array
    {
        $out = [];
        foreach ($offer['items'] ?? [] as $one) {
            $product = Product::with('category', 'configOptions.children.plans.prices')->find($one['product'] ?? 0);
            $plan = $product?->plans()->find($one['plan'] ?? 0);
            if (! $product || ! $plan) {
                continue;
            }
            $options = self::options($product, $one['options'] ?? []);
            $price = $plan->price();
            $sum = (float) $price->price;
            foreach ($options as $made) {
                $child = $made->value && in_array($made->option_type, ['select', 'radio', 'slider', 'checkbox'], true) ? $product->configOptions->firstWhere('id', $made->option_id)?->children->firstWhere('id', $made->value) : null;
                $sum += (float) $child?->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit)->price;
            }
            $many = $product->allow_quantity === 'disabled' ? 1 : min(100, max(1, (int) ($one['many'] ?? 1)));
            $out[] = ['product' => $product, 'plan' => $plan, 'many' => $many, 'options' => $options, 'open' => self::open($product, $options), 'chosen' => implode(', ', array_map(fn (object $o): string => $o->option_name.': '.$o->value_name, array_filter($options, fn (object $o): bool => (bool) $o->value))), 'price' => $price->available ? (string) (new Price(['price' => $sum * $many, 'currency' => $price->currency, 'setup_fee' => 0], apply_exclusive_tax: true))->formatted->price : null, 'gone' => ! $price->available || $product->stock === 0];
        }

        return $out;
    }

    /** The choices in the form Paymenter keeps them in a cart. What was not chosen gets the first one, as on the page of the product. */
    public static function options(Product $product, array $chosen): array
    {
        return $product->configOptions->map(function ($option) use ($chosen): object {
            $value = $chosen[$option->id] ?? null;
            $base = ['option_id' => $option->id, 'option_name' => $option->name, 'option_type' => $option->type, 'option_env_variable' => $option->env_variable];
            if (in_array($option->type, ['text', 'number'], true)) {
                return (object) ($base + ['value' => $value, 'value_name' => $value]);
            }
            if ($option->type === 'checkbox') {
                return (object) ($base + ['value' => $value ? $option->children->first()?->id : null, 'value_name' => $value ? 'Yes' : 'No']);
            }
            $child = $option->children->firstWhere('id', (int) $value) ?? $option->children->first();

            return (object) ($base + ['value' => $child?->id, 'value_name' => $child?->name]);
        })->values()->all();
    }

    /** Something only the customer can say, like the name of the server: then the page of the product asks for it. */
    private static function open(Product $product, array $options): bool
    {
        foreach ($options as $one) {
            if (in_array($one->option_type, ['text', 'number'], true) && ($one->value === null || $one->value === '')) {
                return true;
            }
        }
        foreach (self::config($product) as $one) {
            if (($one['required'] ?? false) && ! isset($one['default']) && ! in_array($one['type'] ?? '', ['select', 'radio'], true)) {
                return true;
            }
        }

        return false;
    }

    private static function config(Product $product): array
    {
        try {
            return ExtensionHelper::getCheckoutConfig($product);
        } catch (Throwable) {
            return [];
        }
    }

    /** Puts it into the cart of whoever is here. Gives the address where it goes on. */
    public static function take(array $offer): string
    {
        $next = null;
        $did = 0;
        foreach (self::rows($offer) as $one) {
            if ($one['gone']) {
                continue;
            }
            $page = fn (): string => route('products.checkout', ['category' => $one['product']->category, 'product' => $one['product']->slug, 'plan' => $one['plan']->id, 'options' => array_filter(array_column(array_map(fn (object $o): array => ['id' => $o->option_id, 'value' => $o->option_type === 'checkbox' ? ($o->value ? 'true' : null) : $o->value], $one['options']), 'value', 'id'), fn ($v): bool => $v !== null && $v !== '')]);
            if ($one['open']) {
                $next ??= $page();

                continue;
            }
            $config = [];
            foreach (self::config($one['product']) as $field) {
                $config[$field['name']] = $field['default'] ?? (in_array($field['type'] ?? '', ['select', 'radio'], true) ? array_key_first($field['options']) : null);
            }
            $alone = in_array($one['product']->allow_quantity, ['disabled', 'separated'], true);
            if ($one['product']->allow_quantity === 'disabled' && Cart::createCart()->items()->where('product_id', $one['product']->id)->exists()) {
                $did++;

                continue;
            }
            foreach (range(1, $one['product']->allow_quantity === 'separated' ? min(10, $one['many']) : 1) as $ignored) {
                Cart::add($one['product'], $one['plan'], $one['options'], $config, $alone ? 1 : $one['many']);
            }
            $did++;
        }
        if (! $did && ! $next) {
            throw new DisplayException(__('bxchat::t.offer_gone'));
        }
        if (($code = trim((string) ($offer['coupon'] ?? ''))) !== '') {
            try {
                Cart::applyCoupon($code);
            } catch (DisplayException) {
                // The cart is right without it, and says itself what it costs.
            }
        }

        return $next ?? route('cart');
    }
}
