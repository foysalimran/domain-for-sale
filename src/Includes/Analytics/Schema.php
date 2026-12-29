<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

use ThemeAtelier\DomainForSale\Includes\HostnameMapping;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Database schema shared by Domain For Sale and Domain For Sale Pro.
 *
 * Both plugins ship this class (Pro runs instead of Free whenever it is
 * active) and both write the same table names, so the schema version lives in
 * one option, `dfs_db_schema_version`, that either plugin can advance. A copy
 * that finds a version at or above its own does nothing, which is what keeps
 * an older copy from undoing a newer one's schema.
 *
 * Tables are created and upgraded with dbDelta() only when the stored version
 * is behind. That replaces the dbDelta() calls the offers and hostname-mapping
 * tables used to make on every single request.
 */
class Schema
{
    const VERSION = '3.10.0';
    const OPTION  = 'dfs_db_schema_version';

    const EVENTS  = 'dfs_events';
    const DAILY   = 'dfs_stats_daily';
    const HOURLY  = 'dfs_stats_hourly';
    const SITE    = 'dfs_stats_site';
    const RATE    = 'dfs_rate_limits';
    const OFFERS  = 'domain_for_sale_offers';
    const VIEWS   = 'dfs_domain_views';

    /**
     * Full table name.
     *
     * @param string $short One of the constants above.
     * @return string
     */
    public static function table(string $short): string
    {
        global $wpdb;
        return $wpdb->prefix . $short;
    }

    /**
     * Whether the installed schema is this version or newer.
     *
     * Reads an autoloaded option, so it costs nothing on a normal request.
     *
     * @return bool
     */
    public static function is_current(): bool
    {
        $stored = (string) get_option(self::OPTION, '');
        return '' !== $stored && version_compare($stored, self::VERSION, '>=');
    }

    /**
     * Bring the schema up to date if it is behind.
     *
     * Only the table definitions change here; the data migration that follows
     * runs in the background (see Migration). Concurrent requests that arrive
     * while another one holds the lock return straight away.
     *
     * @return void
     */
    public static function maybe_upgrade(): void
    {
        if (self::is_current() || ! Lock::acquire('schema', 300)) {
            return;
        }

        try {
            $errors = self::install();
            if ($errors) {
                Migration::log_error('schema', implode(' | ', $errors));
                return;
            }
            update_option(self::OPTION, self::VERSION, true);
            Migration::start();
        } finally {
            Lock::release('schema');
        }
    }

    /**
     * Create or upgrade every table. Safe to run repeatedly.
     *
     * @return string[] Database errors, empty on success.
     */
    public static function install(): array
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $errors = array();
        foreach (self::definitions() as $sql) {
            $wpdb->last_error = '';
            dbDelta($sql);
            if ('' !== $wpdb->last_error) {
                $errors[] = $wpdb->last_error;
            }
        }

        // The mapping table has its own definition in HostnameMapping.
        HostnameMapping::maybe_create_table(true);

        return $errors;
    }

    /**
     * CREATE TABLE statements in dbDelta's format.
     *
     * The offers table keeps every column it has always had. The four new
     * ones are derived from the serialized `field` blob so offers can be
     * matched and counted with an index instead of being loaded and
     * unserialized in PHP.
     *
     * @return string[]
     */
    public static function definitions(): array
    {
        global $wpdb;
        $c = $wpdb->get_charset_collate();

        return array(
            'offers' => 'CREATE TABLE ' . self::table(self::OFFERS) . " (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  field LONGTEXT NOT NULL,
  meta LONGTEXT NOT NULL,
  verify_email VARCHAR(255) DEFAULT '' NOT NULL,
  verify_status VARCHAR(20) DEFAULT 'pending' NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  domain_key VARCHAR(191) DEFAULT '' NOT NULL,
  email_hash CHAR(64) DEFAULT '' NOT NULL,
  amount DECIMAL(20,2) DEFAULT NULL,
  is_indexed TINYINT(1) DEFAULT 0 NOT NULL,
  PRIMARY KEY  (id),
  KEY domain_key (domain_key,created_at),
  KEY domain_amount (domain_key,amount),
  KEY email_status (email_hash,verify_status),
  KEY verify_email (verify_email(64)),
  KEY created_at (created_at),
  KEY is_indexed (is_indexed)
) {$c};",
            'events' => 'CREATE TABLE ' . self::table(self::EVENTS) . " (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  occurred_at DATETIME NOT NULL,
  domain_id BIGINT(20) UNSIGNED NOT NULL,
  event_type TINYINT(3) UNSIGNED NOT NULL,
  source TINYINT(3) UNSIGNED DEFAULT 0 NOT NULL,
  referrer_host VARCHAR(100) DEFAULT '' NOT NULL,
  session_hash CHAR(16) DEFAULT '' NOT NULL,
  PRIMARY KEY  (id),
  KEY occurred (occurred_at,domain_id,event_type)
) {$c};",
            'daily' => 'CREATE TABLE ' . self::table(self::DAILY) . " (
  stat_date DATE NOT NULL,
  domain_id BIGINT(20) UNSIGNED NOT NULL,
  event_type TINYINT(3) UNSIGNED NOT NULL,
  cnt INT(10) UNSIGNED DEFAULT 0 NOT NULL,
  PRIMARY KEY  (stat_date,domain_id,event_type),
  KEY domain_date (domain_id,stat_date)
) {$c};",
            // Site-wide daily totals per type, derived from the daily table.
            // One row per day per type, so charts and totals stay small
            // however many domains a site lists.
            'site' => 'CREATE TABLE ' . self::table(self::SITE) . " (
  stat_date DATE NOT NULL,
  event_type TINYINT(3) UNSIGNED NOT NULL,
  cnt INT(10) UNSIGNED DEFAULT 0 NOT NULL,
  PRIMARY KEY  (stat_date,event_type)
) {$c};",
            'hourly' => 'CREATE TABLE ' . self::table(self::HOURLY) . " (
  stat_hour DATETIME NOT NULL,
  event_type TINYINT(3) UNSIGNED NOT NULL,
  cnt INT(10) UNSIGNED DEFAULT 0 NOT NULL,
  PRIMARY KEY  (stat_hour,event_type)
) {$c};",
            'rate' => 'CREATE TABLE ' . self::table(self::RATE) . " (
  bucket CHAR(40) NOT NULL,
  win INT(10) UNSIGNED NOT NULL,
  hits INT(10) UNSIGNED DEFAULT 0 NOT NULL,
  PRIMARY KEY  (bucket),
  KEY win (win)
) {$c};",
        );
    }

    /**
     * Whether a table exists. Used by status reporting, never per request.
     *
     * @param string $short Table constant.
     * @return bool
     */
    public static function exists(string $short): bool
    {
        global $wpdb;
        $t = self::table($short);
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t;
    }
}
