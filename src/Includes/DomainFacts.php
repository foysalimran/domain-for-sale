<?php

/**
 * Facts derived from the domain name itself: its extension, how long it is,
 * and how old it is.
 *
 * These back the {length} and {extension} placeholders — what a seller wants to
 * write into a sentence: "a 7-character .com".
 *
 * Age is not here. It is the one fact that cannot be read off the string — it
 * takes an RDAP lookup against the registry, with the caching and failure
 * handling that implies — and it belongs to the Pro build. Placeholders keeps
 * {age} registered and silent so copy written in Pro does not print raw braces
 * on a site running Free.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/src/Includes
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Includes;

if (! defined('ABSPATH')) {
    die;
}

/**
 * Extension and length for a domain name.
 */
class DomainFacts
{
    /**
     * Split a domain into the name and its extension.
     *
     * "example.co.uk" gives label "co" — the last dot wins. Reading the public
     * suffix list to do better would be a lot of machinery for a label nobody
     * has complained about.
     *
     * @param string $domain Domain name, with or without a scheme.
     * @return array{label:string,extension:string} Extension keeps its dot.
     */
    public static function parts(string $domain): array
    {
        $domain = self::normalize($domain);
        $labels = array_values(array_filter(explode('.', $domain)));
        $count  = count($labels);

        return array(
            'label'     => $count > 1 ? (string) $labels[$count - 2] : (string) reset($labels),
            'extension' => $count > 1 ? '.' . strtolower((string) end($labels)) : '',
        );
    }

    /**
     * The domain's extension, dot included.
     *
     * @param string $domain Domain name.
     * @return string e.g. ".com", or '' when the name has no dot.
     */
    public static function extension(string $domain): string
    {
        return self::parts($domain)['extension'];
    }

    /**
     * How many characters the name is, not counting the extension.
     *
     * Multibyte-aware, because an IDN's length is what a buyer sees rather than
     * how many bytes it takes to store.
     *
     * @param string $domain Domain name.
     * @return int
     */
    public static function length(string $domain): int
    {
        $label = self::parts($domain)['label'];

        return function_exists('mb_strlen') ? mb_strlen($label) : strlen($label);
    }

    /**
     * The Length / Extension rows a page renders as a table.
     *
     * Only the facts that are actually known come back, so a caller renders
     * whatever it is given and never has to decide what an empty row looks
     * like. An empty array is the signal to drop the table itself rather than
     * print an empty shell.
     *
     * Age is absent by design, not by omission: it takes an RDAP lookup and
     * belongs to the Pro build, where this method returns the third row too.
     * The `$fallback_year` argument is accepted so the standard page can call
     * this identically in both builds.
     *
     * @param string $domain        Domain name.
     * @param int    $fallback_year Registration year the seller supplied.
     *                              Unused here; kept so the signature matches Pro.
     * @return array<int,array{key:string,label:string,value:string}>
     */
    public static function rows(string $domain, int $fallback_year = 0): array
    {
        unset($fallback_year);

        $parts  = self::parts($domain);
        $length = self::length($domain);
        $rows   = array();

        if ($length > 0) {
            $rows[] = array(
                'key'   => 'length',
                'label' => __('Length', 'domain-for-sale'),
                'value' => sprintf(
                    /* translators: %s: number of characters */
                    _n('%s char', '%s chars', $length, 'domain-for-sale'),
                    number_format_i18n($length)
                ),
            );
        }

        if ('' !== $parts['extension']) {
            $rows[] = array(
                'key'   => 'extension',
                'label' => __('Extension', 'domain-for-sale'),
                'value' => $parts['extension'],
            );
        }

        return $rows;
    }

    /**
     * Strip a domain down to the bare host, lowercased.
     *
     * @param string $domain Domain name, possibly pasted with a scheme or path.
     * @return string
     */
    private static function normalize(string $domain): string
    {
        $domain = strtolower(trim($domain));
        $domain = (string) preg_replace('~^[a-z][a-z0-9+.-]*://~', '', $domain);
        // Anything from the first path, query or fragment character on.
        $domain = (string) preg_replace('~[/?\#].*$~', '', $domain);

        return trim($domain, '.');
    }
}
