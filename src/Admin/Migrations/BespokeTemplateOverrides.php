<?php

/**
 * Write down the assignments that used to be implied by a template's relation.
 *
 * Until the assignment-rules release, a `dfs_template` naming a domain meant
 * two things at once: "show me this domain while I design" and "this is the
 * design that domain renders".
 * Assign Template makes the second an explicit, visible rule — which leaves the
 * relation answering a question it should not, invisibly, and above every rule
 * a seller can see. A rule that one domain quietly ignores, for a reason
 * nothing on screen mentions, is worse than no rules at all.
 *
 * So the relation stops assigning, and the assignments it was carrying are
 * written where they can be read: onto the domain, as its own Template
 * override. After this, the whole chain is
 *
 *   the domain's override → the rules → the standard page
 *
 * and each step is somewhere a seller can look.
 *
 * The conversion is a snapshot, not a re-derivation. Each domain is asked what
 * it renders *now*, before anything is written, and that exact answer is stored
 * — so a site upgrades with every page unchanged, including the ones whose
 * answer came from a frozen view or a template's own pre-split setting. Domains
 * that render the standard page are left alone rather than being given an
 * override of 0, which would be a second way of saying nothing.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Migrations
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\Migrations;

use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\DomainResolver;

if (! defined('ABSPATH')) {
    die;
}

final class BespokeTemplateOverrides
{
    /**
     * How many domains one request will convert.
     *
     * The first pass on an upgraded site has a whole catalogue to get through;
     * later passes normally have none. Capping it keeps the request that
     * happens to trigger a large import from being the one that times out, and
     * the next admin page load picks up where this one stopped.
     */
    const BATCH = 200;

    /**
     * Convert whatever has not been converted yet.
     *
     * Deliberately not latched behind a site-wide "done" option. Domains keep
     * arriving after any such flag would have been set — an import, a restored
     * backup, a WordPress export from an older site — and each one needs the
     * same treatment the original catalogue got. The marker is per domain, so
     * this is a no-op on a settled site and correct on a changing one.
     *
     * @return array{written:int,skipped:int}|null Report, or null when nothing
     *                                             was due.
     */
    public static function maybe_run(): ?array
    {
        if (! is_admin() && ! (defined('WP_CLI') && WP_CLI)) {
            return null;
        }

        $pending = self::pending_ids(self::BATCH);

        if (! $pending) {
            return null;
        }

        return self::run(false, $pending);
    }

    /**
     * Domains that have not been through the snapshot.
     *
     * A direct query rather than get_posts() with a meta_query: this runs on
     * admin page loads and normally returns nothing at all.
     *
     * @param int $limit Most ids to return.
     * @return int[]
     */
    private static function pending_ids(int $limit): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID
               FROM {$wpdb->posts} p
               LEFT JOIN {$wpdb->postmeta} m
                 ON m.post_id = p.ID AND m.meta_key = %s
              WHERE p.post_type = %s
                AND p.post_status IN ('publish', 'draft', 'pending', 'private', 'future')
                AND m.post_id IS NULL
              LIMIT %d",
            DomainModel::SNAPSHOT_MARKER,
            DomainModel::POST_TYPE,
            $limit
        )));
    }

    /**
     * Snapshot every domain's current design onto the domain itself.
     *
     * @param bool $dry_run Report without writing.
     * @return array{written:int,skipped:int}
     */
    public static function run(bool $dry_run = false, ?array $domains = null): array
    {
        $report = array('written' => 0, 'skipped' => 0);

        if ($domains === null) {
            $domains = get_posts(array(
                'post_type'      => DomainModel::POST_TYPE,
                'post_status'    => array('publish', 'draft', 'pending', 'private', 'future'),
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ));
        }

        foreach ($domains as $domain_id) {
            $domain_id = (int) $domain_id;

            $options = get_post_meta($domain_id, DomainModel::DOMAIN_OPTIONS_KEY, true);
            $options = is_array($options) ? $options : array();

            // Resolved BEFORE the marker is written. The marker is what turns
            // the legacy tier off for this domain, and that tier is the very
            // thing being snapshotted — mark first and the answer read back is
            // the one with the relation already ignored.
            $template_id = DomainResolver::template_for_domain($domain_id, $options);

            // Marked for every domain the pass considers, including the ones it
            // leaves alone, so "looked at" and "changed" stay separate and a
            // settled site is not re-scanned on every admin load.
            if (! $dry_run) {
                update_post_meta($domain_id, DomainModel::SNAPSHOT_MARKER, 1);
            }

            // Already explicit. The seller picked a design for this domain, or
            // an earlier run wrote one; either way it is not this migration's
            // to restate.
            if (! empty($options[DomainModel::LANDING_TEMPLATE_KEY])) {
                $report['skipped']++;
                continue;
            }

            if ($template_id <= 0) {
                // Renders the standard page. Left alone: writing "no design"
                // would only add a second way of saying what an empty field
                // already says.
                $report['skipped']++;
                continue;
            }

            $report['written']++;

            if ($dry_run) {
                continue;
            }

            $options[DomainModel::LANDING_TEMPLATE_KEY] = (string) $template_id;

            // The mode travels with it. Most of these domains never stated one
            // — they rendered a design because a template built for them said
            // so, and that template is about to stop being consulted.
            $options['single_page_display'] = DomainModel::PAGE_TEMPLATE;

            update_post_meta($domain_id, DomainModel::DOMAIN_OPTIONS_KEY, $options);
            DomainModel::sync_indexed_meta($domain_id, $options);
        }

        if (! $dry_run && $report['written'] > 0) {
            DomainResolver::flush();
        }

        return $report;
    }
}
