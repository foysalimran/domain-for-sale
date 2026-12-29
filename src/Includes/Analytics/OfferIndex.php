<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Indexed lookups over the offers table.
 *
 * An offer's domain, email and amount live inside the serialized `field`
 * column, which no index can reach. Since 3.10.0 each row also carries
 * `domain_key`, `email_hash` and `amount`, written on insert and backfilled for
 * older rows by Migration. Every lookup here uses those columns once the
 * backfill has finished (`dfs_offers_indexed`). Until then it falls back to
 * the scan the plugin used before, so results are correct during the upgrade.
 *
 * `field` and `meta` are never changed, so exports, the Offers screen, email
 * tokens and integrations reading the blob keep working as before.
 */
class OfferIndex
{
    const READY_OPTION = 'dfs_offers_indexed';

    /** @var array<string,int>|null Per-request memo of counts by domain key. */
    private static $counts = null;

    /**
     * The comparison form of a domain name: no scheme, no www., no trailing
     * slash, lower case.
     *
     * @param string $domain Raw domain name.
     * @return string
     */
    public static function key(string $domain): string
    {
        $domain     = trim($domain);
        $normalized = Helpers::normalize_domain_name($domain);
        $normalized = '' !== $normalized ? $normalized : $domain;

        return substr(strtolower(trim($normalized)), 0, 191);
    }

    /**
     * @param string $email Address.
     * @return string sha256 hex, or '' when empty.
     */
    public static function email_hash(string $email): string
    {
        $email = strtolower(trim($email));
        return '' === $email ? '' : hash('sha256', $email);
    }

    /**
     * Derived columns for an offer payload.
     *
     * `amount` follows the old PHP comparisons exactly: present whenever the
     * payload has an `offer` key, cast with (float).
     *
     * @param mixed $field Unserialized `field`.
     * @return array<string,mixed>
     */
    public static function columns($field): array
    {
        $field  = is_array($field) ? $field : array();
        $domain = isset($field['domain']) && is_scalar($field['domain']) ? (string) $field['domain'] : '';
        $email  = isset($field['email']) && is_scalar($field['email']) ? (string) $field['email'] : '';
        $amount = null;

        if (array_key_exists('offer', $field) && is_scalar($field['offer'])) {
            $amount = max(-1e17, min(1e17, (float) $field['offer']));
        }

        return array(
            'domain_key' => '' !== $domain ? self::key($domain) : '',
            'email_hash' => self::email_hash($email),
            'amount'     => $amount,
            'is_indexed' => 1,
        );
    }

    /**
     * Store a new offer with its derived columns filled in.
     *
     * Every insert path goes through here, so new rows never need backfilling.
     *
     * @param array $row field (array), meta (array), verify_email, verify_status.
     * @return int Insert id, 0 on failure.
     */
    public static function insert(array $row): int
    {
        global $wpdb;

        $field = is_array($row['field'] ?? null) ? $row['field'] : array();
        $data  = array(
            'field'         => maybe_serialize($field),
            'meta'          => maybe_serialize(is_array($row['meta'] ?? null) ? $row['meta'] : array()),
            'verify_email'  => (string) ($row['verify_email'] ?? ''),
            'verify_status' => (string) ($row['verify_status'] ?? 'pending'),
        );
        $format = array('%s', '%s', '%s', '%s');

        // The columns only exist once the 3.10.0 schema is in place. wpdb
        // writes a null value as SQL NULL whatever its format.
        if (Schema::is_current()) {
            $data  += self::columns($field);
            $format = array_merge($format, array('%s', '%s', '%f', '%d'));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert(Schema::table(Schema::OFFERS), $data, $format);
        if (! $ok) {
            return 0;
        }

        self::$counts = null;
        Stats::bump_version();

        return (int) $wpdb->insert_id;
    }

    /**
     * Clear cached reports after offers are removed outside this class.
     *
     * @return void
     */
    public static function bump_reports(): void
    {
        self::$counts = null;
        Stats::bump_version();
    }

    /**
     * Whether the backfill has finished and the indexed columns can be trusted.
     *
     * @return bool
     */
    public static function ready(): bool
    {
        return '1' === (string) get_option(self::READY_OPTION, '');
    }

    /**
     * Offers recorded for a domain.
     *
     * @param string $domain Domain name.
     * @return int
     */
    public static function count(string $domain): int
    {
        $key = self::key($domain);
        if ('' === $key) {
            return 0;
        }

        if (! self::ready()) {
            return count(self::legacy_rows($key));
        }

        // Already counted for every domain this request (a list table).
        if (null !== self::$counts) {
            return self::$counts[$key] ?? 0;
        }

        global $wpdb;
        $table = Schema::table(Schema::OFFERS);
        // One domain: an index range on domain_key.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE domain_key = %s", $key));
    }

    /**
     * Offer count for a domain, read from the all-domains grouped count.
     * For callers that ask about many domains in one request.
     *
     * @param string $domain Domain name.
     * @return int
     */
    public static function count_in_list(string $domain): int
    {
        if (! self::ready()) {
            return self::count($domain);
        }

        return self::counts()[self::key($domain)] ?? 0;
    }

    /**
     * Offer counts for every domain, from one grouped query per request.
     *
     * The admin list table and the dashboard ask for many domains in one
     * request. Reading them all at once avoids one query per row.
     *
     * @return array<string,int>
     */
    public static function counts(): array
    {
        if (null !== self::$counts) {
            return self::$counts;
        }

        global $wpdb;
        $table = Schema::table(Schema::OFFERS);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results("SELECT domain_key, COUNT(*) AS c FROM {$table} WHERE domain_key <> '' GROUP BY domain_key", ARRAY_A);

        self::$counts = array();
        foreach ((array) $rows as $r) {
            self::$counts[(string) $r['domain_key']] = (int) $r['c'];
        }

        return self::$counts;
    }

    /**
     * Row ids of a domain's offers.
     *
     * @param string $domain Domain name.
     * @return int[]
     */
    public static function ids(string $domain): array
    {
        $key = self::key($domain);
        if ('' === $key) {
            return array();
        }

        if (! self::ready()) {
            return array_map('intval', array_keys(self::legacy_rows($key)));
        }

        global $wpdb;
        $table = Schema::table(Schema::OFFERS);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT id FROM {$table} WHERE domain_key = %s", $key)));
    }

    /**
     * Highest offer amount for a domain.
     *
     * @param string $domain Domain name.
     * @return float|null Null when the domain has no offer with an amount.
     */
    public static function max_amount(string $domain): ?float
    {
        $key = self::key($domain);
        if ('' === $key) {
            return null;
        }

        if (! self::ready()) {
            $max = null;
            foreach (self::legacy_rows($key) as $field) {
                if (array_key_exists('offer', $field)) {
                    $max = null === $max ? (float) $field['offer'] : max($max, (float) $field['offer']);
                }
            }
            return $max;
        }

        global $wpdb;
        $table = Schema::table(Schema::OFFERS);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $v = $wpdb->get_var($wpdb->prepare("SELECT MAX(amount) FROM {$table} WHERE domain_key = %s", $key));

        return null === $v ? null : (float) $v;
    }

    /**
     * Amount of the most recent offer for a domain (Layout 01's rule).
     *
     * @param string $domain Domain name.
     * @return float|null Null when the domain has no offer with an amount.
     */
    public static function latest_amount(string $domain): ?float
    {
        $key = self::key($domain);
        if ('' === $key) {
            return null;
        }

        if (! self::ready()) {
            $latest = null;
            foreach (self::legacy_rows($key) as $field) {
                if (array_key_exists('offer', $field)) {
                    $latest = (float) $field['offer'];
                }
            }
            return $latest;
        }

        global $wpdb;
        $table = Schema::table(Schema::OFFERS);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $v = $wpdb->get_var($wpdb->prepare("SELECT amount FROM {$table} WHERE domain_key = %s AND amount IS NOT NULL ORDER BY created_at DESC, id DESC LIMIT 1", $key));

        return null === $v ? null : (float) $v;
    }

    /**
     * Whether an address has a verified offer.
     *
     * @param string $email Address.
     * @return bool
     */
    public static function email_verified(string $email): bool
    {
        $hash = self::email_hash($email);
        if ('' === $hash) {
            return false;
        }

        global $wpdb;
        $table = Schema::table(Schema::OFFERS);

        if (! self::ready()) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_col($wpdb->prepare("SELECT field FROM {$table} WHERE verify_status = 'verified' AND field LIKE %s", '%' . $wpdb->esc_like(trim($email)) . '%'));
            foreach ((array) $rows as $raw) {
                $f = maybe_unserialize($raw);
                if (is_array($f) && isset($f['email']) && self::email_hash((string) $f['email']) === $hash) {
                    return true;
                }
            }
            return false;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$table} WHERE email_hash = %s AND verify_status = 'verified' LIMIT 1", $hash));
    }

    /**
     * Mark every pending offer from an address as verified.
     *
     * @param string $email Address.
     * @return int Rows updated.
     */
    public static function verify_all_for_email(string $email): int
    {
        global $wpdb;
        $table = Schema::table(Schema::OFFERS);
        $hash  = self::email_hash($email);

        if ('' === $hash) {
            return 0;
        }

        if (self::ready()) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            return (int) $wpdb->query($wpdb->prepare("UPDATE {$table} SET verify_status = 'verified' WHERE email_hash = %s AND verify_status = 'pending'", $hash));
        }

        $n = 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results("SELECT id, field FROM {$table} WHERE verify_status = 'pending'");
        foreach ((array) $rows as $row) {
            $f = maybe_unserialize($row->field);
            if (is_array($f) && ! empty($f['email']) && self::email_hash(sanitize_email((string) $f['email'])) === $hash) {
                $n += (int) $wpdb->update($table, array('verify_status' => 'verified'), array('id' => (int) $row->id), array('%s'), array('%d'));
            }
        }
        return $n;
    }

    /**
     * Whether the same buyer already sent the same offer for the same domain
     * within the window: a double-click or a resubmitted form.
     *
     * @param string     $domain Domain name.
     * @param string     $email  Address.
     * @param float|null $amount Amount.
     * @param int        $window Seconds.
     * @return bool
     */
    public static function is_duplicate(string $domain, string $email, ?float $amount, int $window = 600): bool
    {
        if (! self::ready()) {
            return false;
        }

        $key  = self::key($domain);
        $hash = self::email_hash($email);
        if ('' === $key || '' === $hash) {
            return false;
        }

        global $wpdb;
        $table = Schema::table(Schema::OFFERS);
        $amt   = null === $amount ? 'amount IS NULL' : $wpdb->prepare('amount = %f', round($amount, 2));

        // created_at defaults to the database's CURRENT_TIMESTAMP, so the
        // window is measured on the database clock too.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$table} WHERE email_hash = %s AND domain_key = %s AND {$amt} AND created_at >= NOW() - INTERVAL %d SECOND LIMIT 1",
            $hash,
            $key,
            $window
        ));
    }

    /**
     * Pre-3.10 matching: every row with a domain, unserialized in PHP.
     *
     * Only used until the backfill finishes.
     *
     * @param string $key Domain key.
     * @return array<int,array> Payloads keyed by row id, oldest first.
     */
    private static function legacy_rows(string $key): array
    {
        static $memo = array();
        if (isset($memo[$key])) {
            return $memo[$key];
        }

        global $wpdb;
        $table = Schema::table(Schema::OFFERS);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, field FROM {$table} WHERE field LIKE %s ORDER BY created_at ASC, id ASC", '%' . $wpdb->esc_like($key) . '%'));

        $out = array();
        foreach ((array) $rows as $row) {
            $f = maybe_unserialize($row->field);
            if (is_array($f) && ! empty($f['domain']) && self::key((string) $f['domain']) === $key) {
                $out[(int) $row->id] = $f;
            }
        }

        return $memo[$key] = $out;
    }
}
