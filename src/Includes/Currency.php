<?php

/**
 * The currencies a site can price its domains in.
 *
 * One list for everything that shows or sends a currency: the Currency setting,
 * every price on the front end (templates, listings, offers, bids, emails), the
 * admin screens and the Escrow.com checkout. It used to be three: a symbol map in
 * Helpers, a switch in the listing (which printed "$" for anything it did not
 * know) and another in the admin app, so a currency added to one showed dollars
 * in the others.
 *
 * `escrow` marks the currencies Escrow.com transacts in (USD, EUR, GBP, AUD, CAD).
 * The others are for display: buyers make an offer or pay through the seller's
 * own payment button, and Escrow.com checkout is not offered.
 *
 * A symbol that is letters (R, CHF, SEK…) ends in a no-break space, so prices
 * read "R 2,500" and never wrap between the symbol and the amount.
 *
 * @package domain-for-sale
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Includes;

if (! defined('ABSPATH')) {
    exit;
}

class Currency
{
    /** No-break space: between a letter symbol and the amount. */
    const NBSP = "\u{00A0}";

    /** The default, and the answer for an unknown code. */
    const DEFAULT_CODE = 'usd';

    /**
     * Every currency: code => [symbol, Escrow.com supported].
     *
     * The first five are the original ones, in their original order, so the
     * setting's list opens as it always has; the rest follow by name.
     */
    const CURRENCIES = array(
        'usd' => array('$', true),
        'eur' => array('€', true),
        'aud' => array('A$', true),
        'cad' => array('$', true),
        'gbp' => array('£', true),
        'brl' => array('R$', false),
        'dkk' => array('DKK' . self::NBSP, false),
        'hkd' => array('HK$', false),
        'inr' => array('₹', false),
        'jpy' => array('¥', false),
        'mxn' => array('MX$', false),
        'nzd' => array('NZ$', false),
        'nok' => array('NOK' . self::NBSP, false),
        'pln' => array('PLN' . self::NBSP, false),
        'sgd' => array('S$', false),
        'zar' => array('R' . self::NBSP, false),
        'sek' => array('SEK' . self::NBSP, false),
        'chf' => array('CHF' . self::NBSP, false),
        'aed' => array('AED' . self::NBSP, false),
    );

    /**
     * The currency's display name, e.g. "South African Rand (ZAR)".
     *
     * @param string $code Currency code, any case.
     * @return string
     */
    public static function name(string $code): string
    {
        $code  = strtolower($code);
        $names = array(
            'usd' => __('US Dollars (USD)', 'domain-for-sale'),
            'eur' => __('Euros (EUR)', 'domain-for-sale'),
            'aud' => __('Australian Dollars (AUD)', 'domain-for-sale'),
            'cad' => __('Canadian Dollars (CAD)', 'domain-for-sale'),
            'gbp' => __('Pounds Sterling (GBP)', 'domain-for-sale'),
            'aed' => __('UAE Dirham (AED)', 'domain-for-sale'),
            'brl' => __('Brazilian Real (BRL)', 'domain-for-sale'),
            'chf' => __('Swiss Franc (CHF)', 'domain-for-sale'),
            'dkk' => __('Danish Krone (DKK)', 'domain-for-sale'),
            'hkd' => __('Hong Kong Dollar (HKD)', 'domain-for-sale'),
            'inr' => __('Indian Rupee (INR)', 'domain-for-sale'),
            'jpy' => __('Japanese Yen (JPY)', 'domain-for-sale'),
            'mxn' => __('Mexican Peso (MXN)', 'domain-for-sale'),
            'nzd' => __('New Zealand Dollar (NZD)', 'domain-for-sale'),
            'nok' => __('Norwegian Krone (NOK)', 'domain-for-sale'),
            'pln' => __('Polish Zloty (PLN)', 'domain-for-sale'),
            'sgd' => __('Singapore Dollar (SGD)', 'domain-for-sale'),
            'zar' => __('South African Rand (ZAR)', 'domain-for-sale'),
            'sek' => __('Swedish Krona (SEK)', 'domain-for-sale'),
        );

        return $names[$code] ?? strtoupper($code);
    }

    /**
     * The symbol printed before an amount.
     *
     * An unknown code (one a filter or an old setting left behind) prints as the
     * code itself, upper case, e.g. "XYZ 2,500", rather than as dollars.
     *
     * @param string $code Currency code, any case.
     * @return string
     */
    public static function symbol(string $code): string
    {
        $code = strtolower(trim($code));
        if (isset(self::CURRENCIES[$code])) {
            return self::CURRENCIES[$code][0];
        }

        return '' === $code ? self::CURRENCIES[self::DEFAULT_CODE][0] : strtoupper($code) . self::NBSP;
    }

    /**
     * Whether Escrow.com can transact in this currency.
     *
     * @param string $code Currency code, any case.
     * @return bool
     */
    public static function escrow_supported(string $code): bool
    {
        $code = strtolower(trim($code));
        $code = '' === $code ? self::DEFAULT_CODE : $code;   // as symbol(): empty means the default

        return isset(self::CURRENCIES[$code]) && self::CURRENCIES[$code][1];
    }

    /**
     * The codes Escrow.com transacts in, lower case.
     *
     * @return string[]
     */
    public static function escrow_codes(): array
    {
        return array_keys(array_filter(self::CURRENCIES, function ($c) {
            return $c[1];
        }));
    }

    /**
     * code => symbol, for the admin app.
     *
     * @return array<string,string>
     */
    public static function symbols(): array
    {
        return array_map(function ($c) {
            return $c[0];
        }, self::CURRENCIES);
    }

    /**
     * code => label for the Currency setting.
     *
     * Names only: the setting's help text says which ones Escrow.com takes (a
     * note in each label was cut off by the field's width).
     *
     * @return array<string,string>
     */
    public static function options(): array
    {
        $options = array();
        foreach (array_keys(self::CURRENCIES) as $code) {
            $options[$code] = self::name($code);
        }

        return $options;
    }
}
