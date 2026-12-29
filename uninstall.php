<?php

/**
 * Fired when the plugin is uninstalled.
 *
 * Runs only when "Clean-up Data on Deletion" (Settings → Advanced) is on. With
 * it off, this file reads one option and exits, leaving every row untouched.
 *
 * Deliberately self-contained: it does NOT load the plugin. Uninstall runs
 * after `init` has already passed, so requiring the bootstrap would register
 * hooks that never fire — it cannot make the post types available — while
 * giving a fatal anywhere in the plugin the chance to abort the cleanup
 * half-way. Post ids are read straight from `wp_posts` instead. The names below
 * are duplicated from Admin/DomainModel rather than imported for the same
 * reason; a post type added there has to be added here.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

// If uninstall not called from WordPress, then exit.
if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Post types the plugin owns. Everything they hold goes with them.
 *
 * `domains` is DomainModel::POST_TYPE — the listings themselves, and the whole
 * point of the plugin. It is named here rather than imported for the reason
 * given above; leaving it out is what made "Clean-up Data on Deletion" look
 * like it did nothing, since every domain the user had created survived.
 *
 * `dfs_templates` is the plural name an earlier release registered templates
 * under. Nothing registers it today, so its posts are invisible in the admin —
 * but they are still this plugin's, carrying its `dfs_layouts` and
 * `dfs_template_options` meta, and a cleanup that left them behind would leave
 * rows nobody can reach or remove.
 */
const DOMAIN_FOR_SALE_UNINSTALL_POST_TYPES = ['domains', 'dfs_template', 'dfs_templates', 'domain_listing'];

/** The plugin's taxonomy — DomainModel::TAXONOMY. */
const DOMAIN_FOR_SALE_UNINSTALL_TAXONOMY = 'domain_category';

/** Tables the plugin creates, without the site prefix. */
const DOMAIN_FOR_SALE_UNINSTALL_TABLES = [
    'domain_for_sale_offers',
    'dfs_domain_views',
    'dfs_events',
    'dfs_stats_daily',
    'dfs_stats_site',
    'dfs_stats_hourly',
    'dfs_rate_limits',
];

/**
 * Options written by name.
 *
 * Listed rather than swept by prefix. The free and pro plugins share the `dfs_`
 * namespace — `dfs-opt` is literally the same settings row in both — so a
 * LIKE sweep over it would delete a still-installed pro plugin's bookkeeping
 * along with this one's. Naming each option keeps the cleanup to rows this
 * plugin actually wrote.
 */
const DOMAIN_FOR_SALE_UNINSTALL_OPTIONS = [
    'dfs-opt',
    'dfs_db_schema_version',
    'dfs_mapping_table_checked',
    'dfs_migration_3_10_0',
    'dfs_legacy_views_cursor',
    'dfs_offers_indexed',
    'dfs_agg_done_through',
    'dfs_agg_last_run',
    'dfs_stats_version',
    'dfs_lock_analytics',
    'dfs_lock_schema',
    'dfs_tools',
    'dfs_views_table_v1',
    'dfs_rewrite_signature',
    'dfs_stored_error_text_v1',
    'dfs_notification_health',
    // AI & MCP switches (mcp/, shared with the pro plugin, which sweeps dfs_).
    'dfs_mcp_enabled',
    'dfs_mcp_share_contact',
    'domain_for_sale_version',
    'domain_for_sale_db_version',
    'domain_for_sale_first_version',
    'domain_for_sale_activation_date',
    'domain_for_sale_review_notice_dismiss',
    'domain_for_sale_email_signup',
    // Earlier migrations' done-flags and log (3.7.0 to 3.10.0), left behind until 3.10.1.
    'dfs_migration_3_7_0',
    'dfs_migration_3_7_0_log',
    'dfs_domain_post_type_renamed',
    'dfs_brand_colors_migrated',
    'dfs_buyer_filters_migrated',
    'dfs_landing_template_index',
    'dfs_landing_page_unstamped_v2',
];

/**
 * `option_name` prefixes that belong to this plugin, for the options no list
 * kept by hand ever stays ahead of — the dismissal flags each carry the name of
 * the notice they dismissed, so they are added as notices are.
 *
 * Every match is checked against DOMAIN_FOR_SALE_UNINSTALL_FOREIGN_PREFIXES below before it
 * is deleted: `domain_for_sale_pro_*` matches `domain_for_sale_*`, and this
 * uninstaller has no business deleting the pro plugin's rows.
 */
const DOMAIN_FOR_SALE_UNINSTALL_OPTION_PREFIXES = [
    '_transient_dfs_stats_',
    '_transient_timeout_dfs_stats_',
    '_transient_dfs_analytics_fallback',
    '_transient_timeout_dfs_analytics_fallback',
    'domain_for_sale_',
    // Appsero names its rows after the plugin's *directory*, so its options are
    // `domain-for-sale_allow_tracking` and friends — hyphens, not underscores,
    // and therefore never matched by the prefix above. The pro plugin sweeps
    // its own hyphenated slug for the same reason.
    'domain-for-sale_',
    'themeatelier_offer_banner_dismissed_',
    '_transient_domain_for_sale_',
    '_transient_timeout_domain_for_sale_',
    '_site_transient_domain_for_sale_',
    '_site_transient_timeout_domain_for_sale_',
];

/**
 * Namespaces the prefix sweep must never touch: they belong to the pro plugin,
 * which may still be installed and running.
 */
const DOMAIN_FOR_SALE_UNINSTALL_FOREIGN_PREFIXES = [
    'domain_for_sale_pro_',
    'domain-for-sale-pro_',
    '_transient_domain_for_sale_pro_',
    '_transient_timeout_domain_for_sale_pro_',
    '_site_transient_domain_for_sale_pro_',
    '_site_transient_timeout_domain_for_sale_pro_',
];

/** Scheduled events the plugin registers. */
const DOMAIN_FOR_SALE_UNINSTALL_CRON_HOOKS = [
    'domain-for-sale_tracker_send_event',
    'dfs_analytics_aggregate',
    'dfs_analytics_cleanup',
    'dfs_migration_tick',
];

/**
 * Meta keys the plugin writes onto posts it does NOT own.
 *
 * The importer stamps `_dfs_source_url` on attachments it side-loads so a
 * re-import can recognise them. The attachments themselves are the user's media
 * and stay; only the plugin's marker on them goes.
 */
const DOMAIN_FOR_SALE_UNINSTALL_FOREIGN_POST_META = ['_dfs_source_url'];

/**
 * Whether an option name belongs to another plugin in the same family.
 *
 * @param string $name Option name.
 * @return bool
 */
function domain_for_sale_uninstall_is_foreign($name)
{
    foreach (DOMAIN_FOR_SALE_UNINSTALL_FOREIGN_PREFIXES as $foreign) {
        if (0 === strpos($name, $foreign)) {
            return true;
        }
    }

    return false;
}

/**
 * Remove every trace of the plugin from the current site.
 *
 * @return void
 */
function domain_for_sale_delete_plugin_data()
{
    global $wpdb;

    // ── Posts ───────────────────────────────────────────────────────────────
    // Ids come from SQL rather than get_posts(): the post types are not
    // registered during uninstall, and WP_Query's `post_status` handling would
    // otherwise have to be coaxed into covering trash and auto-draft as well as
    // published. wp_delete_post() itself works on an unregistered type, and
    // force-deleting takes the post's meta, comments, revisions and term
    // relationships with it — which is what removes every dfs_* meta key.
    $placeholders = implode(', ', array_fill(0, count(DOMAIN_FOR_SALE_UNINSTALL_POST_TYPES), '%s'));

    $post_ids = $wpdb->get_col(
        $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ($placeholders)",
            DOMAIN_FOR_SALE_UNINSTALL_POST_TYPES
        )
    );

    foreach ($post_ids as $post_id) {
        wp_delete_post((int) $post_id, true);
    }

    // ── Terms ───────────────────────────────────────────────────────────────
    // The taxonomy is registered here because nothing else has: uninstall runs
    // past `init`, so the plugin's own registration never fired. Without this,
    // get_terms()/wp_delete_term() reject the taxonomy as invalid and every
    // category survives the cleanup.
    if (! taxonomy_exists(DOMAIN_FOR_SALE_UNINSTALL_TAXONOMY)) {
        register_taxonomy(DOMAIN_FOR_SALE_UNINSTALL_TAXONOMY, DOMAIN_FOR_SALE_UNINSTALL_POST_TYPES, ['hierarchical' => true]);
    }

    $term_ids = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s",
            DOMAIN_FOR_SALE_UNINSTALL_TAXONOMY
        )
    );

    // Children first, so deleting a parent cannot re-home a term that is about
    // to be deleted anyway.
    foreach (array_reverse($term_ids) as $term_id) {
        wp_delete_term((int) $term_id, DOMAIN_FOR_SALE_UNINSTALL_TAXONOMY);
    }

    // ── The plugin's marks on other people's posts ──────────────────────────
    foreach (DOMAIN_FOR_SALE_UNINSTALL_FOREIGN_POST_META as $meta_key) {
        delete_metadata('post', 0, $meta_key, '', true);
    }

    // ── Admin screen preferences for the plugin's post types ────────────────
    // WordPress stores these per user as it goes; they are meaningless once the
    // screens are gone.
    foreach (DOMAIN_FOR_SALE_UNINSTALL_POST_TYPES as $post_type) {
        $screen_meta_keys = [
            'meta-box-order_' . $post_type,
            'screen_layout_' . $post_type,
            'closedpostboxes_' . $post_type,
            'metaboxhidden_' . $post_type,
            'edit_' . $post_type . '_per_page',
        ];

        foreach ($screen_meta_keys as $meta_key) {
            delete_metadata('user', 0, $meta_key, '', true);
        }
    }

    // ── Options, transients and their timeouts ──────────────────────────────
    foreach (DOMAIN_FOR_SALE_UNINSTALL_OPTIONS as $option_name) {
        delete_option($option_name);
        delete_site_option($option_name);
    }

    foreach (DOMAIN_FOR_SALE_UNINSTALL_OPTION_PREFIXES as $prefix) {
        $like = $wpdb->esc_like($prefix) . '%';

        $names = $wpdb->get_col(
            $wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like)
        );

        // Deleted through the API rather than by SQL so the options cache does
        // not keep serving rows that no longer exist for the rest of the request.
        foreach ($names as $name) {
            if (domain_for_sale_uninstall_is_foreign($name)) {
                continue;
            }
            delete_option($name);
        }

        if (is_multisite()) {
            $meta_names = $wpdb->get_col(
                $wpdb->prepare("SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $like)
            );

            foreach ($meta_names as $name) {
                if (domain_for_sale_uninstall_is_foreign($name)) {
                    continue;
                }
                delete_site_option($name);
            }
        }
    }

    // ── Scheduled events ────────────────────────────────────────────────────
    // Cleared last: anything above could otherwise have re-armed them.
    foreach (DOMAIN_FOR_SALE_UNINSTALL_CRON_HOOKS as $hook) {
        wp_clear_scheduled_hook($hook);
    }

    // ── Tables ──────────────────────────────────────────────────────────────
    // Names are derived from $wpdb->prefix (not user input); %i requires WP 6.2+
    // and this plugin supports 5.9+, so identifiers are interpolated.
    foreach (DOMAIN_FOR_SALE_UNINSTALL_TABLES as $suffix) {
        $table_name = $wpdb->prefix . $suffix;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("DROP TABLE IF EXISTS `$table_name`");
    }
}

// ── Entry point ─────────────────────────────────────────────────────────────
// The flag is a checkbox stored as the string "1" or "0", so it is read through
// FILTER_VALIDATE_BOOLEAN rather than trusted to PHP's own truthiness: "0" is
// falsy but a stored "false" would not be, and that difference is the whole
// question of whether a site keeps its data.
$domain_for_sale_settings = get_option('dfs-opt');
$domain_for_sale_settings = is_array($domain_for_sale_settings) ? $domain_for_sale_settings : [];

$domain_for_sale_should_delete = filter_var(
    $domain_for_sale_settings['cleanup_data_deletion'] ?? false,
    FILTER_VALIDATE_BOOLEAN
);

if (! $domain_for_sale_should_delete) {
    return;
}

// ── Shared data stays while the other edition is installed ─────────────────
// Free and Pro read the same posts, settings and tables. Deleting one edition
// while the other is still installed must not take that data with it, so the
// clean-up only runs when the last of the two is removed.
if (file_exists(WP_PLUGIN_DIR . '/domain-for-sale-pro/domain-for-sale-pro.php')) {
    return;
}

if (is_multisite()) {
    // Every site holds its own posts, options and tables, and uninstall fires
    // once for the network — so a single-site pass would leave all but the
    // current site fully populated.
    $domain_for_sale_site_ids = get_sites(['fields' => 'ids', 'number' => 0]);

    foreach ($domain_for_sale_site_ids as $domain_for_sale_site_id) {
        switch_to_blog((int) $domain_for_sale_site_id);
        domain_for_sale_delete_plugin_data();
        restore_current_blog();
    }

    return;
}

domain_for_sale_delete_plugin_data();
