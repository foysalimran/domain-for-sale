<?php

/**
 * Dynamic placeholders a template's copy can use to pull in live data.
 *
 * A template is written once and may render any domain the seller points it at,
 * so its copy should be able to say "…{description}…" rather than repeating
 * text that already lives on the domain record. Tokens resolve at render time
 * against the merged template + domain options the layout is drawing from,
 * which is what makes them follow the selected domain — including in the editor
 * preview, where that merge is fed from unsaved values.
 *
 * Every field listed in fields() gets the same treatment in one pass, so a token
 * that works in Sale Content works in the Price Tag too. Adding a variable is
 * one entry in variables(); third parties can add their own through the
 * `domain_for_sale_content_placeholders` filter.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/src/Includes
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Includes;

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if (! defined('ABSPATH')) {
    die;
}

/**
 * Registry and renderer for the {token} placeholders used in template copy.
 */
class Placeholders
{
    /**
     * The option keys whose text is scanned for tokens.
     *
     * Everything a seller writes by hand and a buyer reads. Fields holding a
     * price, a colour or a layout choice are left out — a brace in those is not
     * a placeholder.
     *
     * @return string[]
     */
    public static function fields(): array
    {
        /**
         * Filters which option keys are scanned for placeholders.
         *
         * @param string[] $fields Option keys.
         */
        return (array) apply_filters(
            'domain_for_sale_placeholder_fields',
            array(
                'sale_title',
                'sale_content',
                'domain_description',
                'offer_tag',
                'price_tag',
                'contact_title',
                'more_domain_title',
            )
        );
    }

    /**
     * Placeholder-aware fields whose own text backs a token.
     *
     * The Description is the only one today: it accepts tokens *and* is what
     * {description} resolves to. apply() gives these a pass of their own first
     * so the value they hand to other fields is already finished.
     *
     * @return string[] Option keys, in fields() order.
     */
    public static function token_sources(): array
    {
        return array_values(array_intersect(self::fields(), array('domain_description')));
    }

    /**
     * Tokens a given field does not offer, and does not resolve.
     *
     * A field that is itself the source of a token cannot use it: `{description}`
     * inside the Description would paste the field into the middle of itself.
     * The exclusion is applied to the reference list and to replace() from the
     * same map, so a token the editor declines to offer is not one that quietly
     * works anyway when typed by hand.
     *
     * @param string $field Option key.
     * @return string[] Tokens to withhold.
     */
    public static function excluded_for(string $field): array
    {
        $map = array(
            // The Description is where {description} comes from, and {tagline}
            // is the one-line version of the same thing — a buyer reading the
            // long copy has already been shown it.
            'domain_description' => array('{description}', '{tagline}'),
        );

        /**
         * Filters the tokens withheld from a particular field.
         *
         * @param string[] $excluded Tokens to withhold.
         * @param string   $field    The option key being written.
         */
        return (array) apply_filters(
            'domain_for_sale_placeholder_exclusions',
            $map[$field] ?? array(),
            $field
        );
    }

    /**
     * Every placeholder the reference lists and the front end resolves.
     *
     * Keyed by token. Each entry has:
     *   - label:   the human name shown in the reference.
     *   - resolve: callable(array $options, array $context): string
     *
     * Order matters: `{{price}}` is declared before `{price}` so the double-brace
     * form is consumed first. Replacing the shorter token first would leave a
     * stray pair of braces wrapped around an already-substituted number.
     *
     * @return array<string,array{label:string,resolve:callable}>
     */
    public static function variables(): array
    {
        $money = static function ($amount, array $context) {
            $currency = (string) ($context['currency'] ?? '');
            if ('' === $currency) {
                $options  = get_option('dfs-opt', array());
                $currency = $options['price_currency'] ?? 'usd';
            }

            return Helpers::price_currency($currency) . $amount;
        };

        $admin_email = static function () {
            return (string) get_option('admin_email', '');
        };

        // The name these three are derived from. A domain that has not been
        // named yet resolves them all to nothing rather than to ".", "0" or a
        // lookup on the empty string.
        $name = static function (array $options) {
            return (string) ($options['domain_name'] ?? '');
        };

        $starting = static function (array $options, array $context) {
            return array_key_exists('starting_price', $context)
                ? (string) $context['starting_price']
                : (string) DomainModel::minimum_bid($options);
        };

        $price = static function (array $options, array $context) {
            return array_key_exists('sell_price', $context)
                ? (string) $context['sell_price']
                : (string) DomainModel::effective_price($options);
        };

        $highest = static function (array $options, array $context) use ($price) {
            // With no bids yet the highest offer is the asking price, which is
            // what the landing pages already fall back to.
            return array_key_exists('highest_offer', $context) && '' !== $context['highest_offer']
                ? (string) $context['highest_offer']
                : $price($options, $context);
        };

        $variables = array(
            // ── Domain content ──────────────────────────────────────────────
            '{domain}' => array(
                'label'   => __('Domain name', 'domain-for-sale'),
                'resolve' => static function (array $options) {
                    return (string) ($options['domain_name'] ?? '');
                },
            ),
            '{description}' => array(
                'label'   => __('Domain description', 'domain-for-sale'),
                'resolve' => static function (array $options) {
                    return (string) ($options['domain_description'] ?? '');
                },
            ),
            '{tagline}' => array(
                'label'   => __('Domain tagline', 'domain-for-sale'),
                'resolve' => static function (array $options) {
                    return (string) ($options['listing_tagline'] ?? '');
                },
            ),

            // ── Facts read off the name itself ──────────────────────────────
            // Written for prose: {length} carries its unit so a sentence reads
            // "a 7 chars .com", and the bare-number form is there for copy that
            // supplies its own wording. Both go quiet rather than guessing when
            // the domain has no name yet.
            // A domain's age is Pro. Registered here all the same, hidden and
            // resolving to nothing: copy written in Pro and carried to a site
            // running Free would otherwise print "{age}" to buyers, and a raw
            // token in a sales page is worse than a missing clause. Reading it
            // needs an RDAP lookup against the registry — see the Pro build's
            // DomainFacts — which is the part being sold.
            '{age}' => array(
                'label'   => __('Domain age', 'domain-for-sale'),
                'resolve' => static function () {
                    return '';
                },
                'hidden'  => true,
            ),
            '{ageYears}' => array(
                'label'   => __('Domain age, number only', 'domain-for-sale'),
                'resolve' => static function () {
                    return '';
                },
                'hidden'  => true,
            ),
            '{length}' => array(
                'label'   => __('Name length, e.g. 7 chars', 'domain-for-sale'),
                'resolve' => static function (array $options) use ($name) {
                    $domain = $name($options);
                    if ('' === $domain) {
                        return '';
                    }

                    $length = DomainFacts::length($domain);

                    return sprintf(
                        /* translators: %s: number of characters. */
                        _n('%s char', '%s chars', $length, 'domain-for-sale'),
                        number_format_i18n($length)
                    );
                },
            ),
            '{lengthChars}' => array(
                'label'   => __('Name length, number only', 'domain-for-sale'),
                'resolve' => static function (array $options) use ($name) {
                    $domain = $name($options);

                    return '' === $domain ? '' : (string) DomainFacts::length($domain);
                },
            ),
            '{extension}' => array(
                'label'   => __('Extension, e.g. .com', 'domain-for-sale'),
                'resolve' => static function (array $options) use ($name) {
                    return DomainFacts::extension($name($options));
                },
            ),

            // ── Contact ─────────────────────────────────────────────────────
            // The site's admin address, so contact copy written once keeps
            // naming the right inbox after the site changes hands. Not the
            // "Target Email Addresses" setting: that one may hold several
            // comma-separated addresses and its own {adminEmail} token, neither
            // of which reads as an address in a sentence a buyer sees.
            '{email}' => array(
                'label'   => __('Admin email', 'domain-for-sale'),
                'resolve' => $admin_email,
            ),
            // The name this same value already goes by in the email templates
            // and the notification settings. Registered so copy pasted from
            // there keeps working, and left out of the reference list so the
            // panel offers one token per value.
            '{adminEmail}' => array(
                'label'   => __('Admin email', 'domain-for-sale'),
                'resolve' => $admin_email,
                'hidden'  => true,
            ),

            // ── Prices (double-brace form carries the currency symbol) ──────
            '{{price}}' => array(
                'label'   => __('Asking price, with currency', 'domain-for-sale'),
                'resolve' => static function (array $o, array $c) use ($money, $price) {
                    return $money($price($o, $c), $c);
                },
            ),
            '{price}' => array(
                'label'   => __('Asking price, number only', 'domain-for-sale'),
                'resolve' => $price,
            ),
            '{{startingPrice}}' => array(
                'label'   => __('Minimum bid, with currency', 'domain-for-sale'),
                'resolve' => static function (array $o, array $c) use ($money, $starting) {
                    return $money($starting($o, $c), $c);
                },
            ),
            '{startingPrice}' => array(
                'label'   => __('Minimum bid, number only', 'domain-for-sale'),
                'resolve' => $starting,
            ),
            '{{highestPrice}}' => array(
                'label'   => __('Highest offer, with currency', 'domain-for-sale'),
                'resolve' => static function (array $o, array $c) use ($money, $highest) {
                    return $money($highest($o, $c), $c);
                },
            ),
            '{highestPrice}' => array(
                'label'   => __('Highest offer, number only', 'domain-for-sale'),
                'resolve' => $highest,
            ),
        );

        /**
         * Filters the placeholders available in template copy.
         *
         * @param array $variables Token => [label, resolve].
         */
        return (array) apply_filters('domain_for_sale_content_placeholders', $variables);
    }

    /**
     * Replace every known token in a string.
     *
     * A value the domain has not filled in resolves to an empty string, so the
     * token disappears rather than being shown raw to a buyer.
     *
     * @param string $text    Raw copy, possibly containing tokens.
     * @param array  $options The merged template + domain options being rendered.
     * @param array  $context Render-time values the options cannot supply on
     *                        their own: starting_price, sell_price,
     *                        highest_offer, currency.
     * @param array  $except  Tokens to leave alone. See excluded_for().
     * @return string
     */
    public static function replace($text, array $options, array $context = array(), array $except = array()): string
    {
        $text = (string) $text;

        // Most copy has no braces at all, and this runs on every page render.
        if ('' === $text || false === strpos($text, '{')) {
            return $text;
        }

        foreach (self::variables() as $token => $variable) {
            if (false === strpos($text, $token) || in_array($token, $except, true)) {
                continue;
            }

            $value = '';
            if (isset($variable['resolve']) && is_callable($variable['resolve'])) {
                $value = (string) call_user_func($variable['resolve'], $options, $context);
            }

            $text = str_replace($token, $value, $text);
        }

        return $text;
    }

    /**
     * Resolve the tokens in every placeholder-aware field of an options array.
     *
     * The single call each layout makes. Returning the whole options array —
     * rather than asking every template to remember which fields to run through
     * replace() — is what keeps the behaviour identical across layouts.
     *
     * @param array $options The merged options for this render.
     * @param array $context Render-time price values. See replace().
     * @return array The options, with placeholder-aware fields resolved.
     */
    public static function apply(array $options, array $context = array()): array
    {
        // Two passes, because one field is both a token and a place tokens can
        // be written: the Description backs {description}. Resolving it first
        // means Sale Content's {description} inserts finished copy instead of a
        // second string of unresolved tokens — and that the answer no longer
        // depends on which key fields() happens to list first.
        $source = $options;

        foreach (self::token_sources() as $key) {
            if (isset($source[$key]) && is_string($source[$key])) {
                $source[$key] = self::replace(
                    $source[$key],
                    $options,
                    $context,
                    self::excluded_for($key)
                );
            }
        }

        foreach (self::fields() as $key) {
            if (isset($options[$key]) && is_string($options[$key])) {
                $options[$key] = self::replace(
                    $options[$key],
                    $source,
                    $context,
                    self::excluded_for($key)
                );
            }
        }

        return $options;
    }

    /**
     * Human names for the fields that accept placeholders.
     *
     * The editor's reference panel says where the tokens work; deriving that
     * from fields() means the sentence cannot claim support the code does not
     * have, and a field added there shows up without a second edit.
     *
     * @return string[]
     */
    public static function field_labels(): array
    {
        $labels = array(
            'sale_title'         => __('Sale Title', 'domain-for-sale'),
            'sale_content'       => __('Sale Content', 'domain-for-sale'),
            'domain_description' => __('Description', 'domain-for-sale'),
            'offer_tag'         => __('Offer Tag', 'domain-for-sale'),
            'price_tag'         => __('Price Tag', 'domain-for-sale'),
            'contact_title'     => __('Contact Title', 'domain-for-sale'),
            'more_domain_title' => __('More Domain Title', 'domain-for-sale'),
        );

        $out = array();
        foreach (self::fields() as $field) {
            // A field added through the filter has no entry above; fall back to
            // a readable form of its key rather than dropping it from the list.
            $out[] = isset($labels[$field])
                ? $labels[$field]
                : ucwords(str_replace('_', ' ', $field));
        }

        return $out;
    }

    /**
     * The token/label pairs the editor lists as a reference.
     *
     * Drops the resolver, which is a PHP callable and cannot cross into JSON,
     * and any variable marked `hidden` — an alias kept working for copy written
     * against an older name still resolves, but listing it beside the token it
     * duplicates would only ask the seller to choose between two spellings of
     * one value.
     *
     * @param string $field The option key the list is being built for, so a
     *                      field that cannot use a token is not offered it.
     *                      '' lists everything.
     * @return array<int,array{token:string,label:string}>
     */
    public static function for_editor(string $field = ''): array
    {
        $out     = array();
        $excluded = '' === $field ? array() : self::excluded_for($field);

        foreach (self::variables() as $token => $variable) {
            if (! empty($variable['hidden']) || in_array($token, $excluded, true)) {
                continue;
            }

            $out[] = array(
                'token' => $token,
                'label' => (string) ($variable['label'] ?? $token),
            );
        }

        return $out;
    }
}
