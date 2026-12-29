<?php

/**
 * Which offers belong to a domain.
 *
 * Offers are buyer submissions stored in `{prefix}domain_for_sale_offers`, with
 * the whole form payload serialized into the `field` column and no foreign key
 * to any post. The domain is one entry in that payload, so answering "whose
 * offer is this?" means unserializing the row and reading its `domain` key.
 *
 * The naive `field LIKE '%name%'` that used to answer this is a substring test
 * over the entire payload: it matches an offer for "myfoxhub.com" when asked
 * about "foxhub.com", and it matches a proposal that merely mentions the name.
 * Fine for an approximate count, not fine for a DELETE. Both the count and the
 * delete now come through here so the number shown in the admin is exactly the
 * set that gets removed.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/src/Includes
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Includes;

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Includes\Analytics\OfferIndex;

if (! defined('ABSPATH')) {
    die;
}

/**
 * Reads and removes the offers recorded against a domain name.
 */
class DomainOffers
{
    /**
     * The offers table name.
     *
     * @return string
     */
    private static function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'domain_for_sale_offers';
    }

    /**
     * Whether the offers table has been created yet.
     *
     * @return bool
     */
    private static function table_exists(): bool
    {
        global $wpdb;

        static $exists = null;
        if (null === $exists) {
            $table = self::table();
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $exists = ($wpdb->get_var("SHOW TABLES LIKE '{$table}'") === $table);
        }

        return (bool) $exists;
    }

    /**
     * A domain name reduced to the form used for comparison.
     *
     * Stored values are whatever the buyer's form submitted — this table holds
     * "themeatelier.net", "http://alvarez.local" and "https://wpchathelp.com/"
     * side by side — so both sides are normalized before they are compared.
     *
     * @param string $domain Raw domain name.
     * @return string
     */
    private static function normalize(string $domain): string
    {
        $normalized = Helpers::normalize_domain_name($domain);
        $normalized = '' !== $normalized ? $normalized : $domain;

        return strtolower(trim($normalized));
    }

    /**
     * The offer row ids recorded against a domain name.
     *
     * The LIKE only narrows the rows that have to be unserialized; the answer
     * comes from comparing the payload's own `domain` entry. A normalized name
     * is always a substring of the raw stored value it came from (normalizing
     * only strips the scheme, "www." and a trailing slash), so nothing that
     * should match is filtered out before the exact test runs.
     *
     * @param string $domain_name The domain to look up.
     * @return int[] Offer ids.
     */
    public static function ids_for_domain(string $domain_name): array
    {
        global $wpdb;

        $wanted = self::normalize($domain_name);

        if ('' === $wanted || ! self::table_exists()) {
            return array();
        }

        // Indexed on domain_key since 3.10.0. Until the background backfill
        // finishes, OfferIndex falls back to the scan below.
        if (OfferIndex::ready()) {
            return OfferIndex::ids($domain_name);
        }

        $table = self::table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, field FROM {$table} WHERE field LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            '%' . $wpdb->esc_like($wanted) . '%'
        ));

        $ids = array();

        foreach ((array) $rows as $row) {
            $field = maybe_unserialize($row->field);

            if (! is_array($field) || ! isset($field['domain'])) {
                continue;
            }

            if (self::normalize((string) $field['domain']) === $wanted) {
                $ids[] = (int) $row->id;
            }
        }

        return $ids;
    }

    /**
     * How many offers a domain has received.
     *
     * @param string $domain_name The domain to count for.
     * @return int
     */
    public static function count_for_domain(string $domain_name): int
    {
        // Served from one grouped query per request, so a list table of 20
        // rows makes one query instead of twenty table scans.
        if (OfferIndex::ready() && self::table_exists()) {
            return OfferIndex::count_in_list($domain_name);
        }

        return count(self::ids_for_domain($domain_name));
    }

    /**
     * Delete every offer recorded against a domain name.
     *
     * @param string $domain_name The domain whose offers should go.
     * @return int How many rows were removed.
     */
    public static function delete_for_domain(string $domain_name): int
    {
        global $wpdb;

        $ids = self::ids_for_domain($domain_name);

        if (! $ids) {
            return 0;
        }

        $table        = self::table();
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $ids
        ));

        if ($deleted) {
            OfferIndex::bump_reports();
        }

        return (int) $deleted;
    }
}
