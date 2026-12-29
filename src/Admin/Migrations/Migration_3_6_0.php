<?php

/**
 * 3.6.0 — the release that reshapes how a domain is stored.
 *
 * Three passes, shipped together. **The order is not arbitrary and must not be
 * rearranged:**
 *
 *   1. Sale model. `sale_method` replaces the `form_options` / `price_options`
 *      pair, prices are renamed to say what they are, and the auction table is
 *      created.
 *   2. Categories. The category names duplicated in the options blob are turned
 *      into real taxonomy terms.
 *   3. Domain split. Each template's domain half is copied into its own
 *      `domains` record (DomainSplit).
 *
 * Pass 3 copies a template's categories by reading its *terms*, not the blob —
 * so pass 2 has to have converted them first, or domains come out
 * uncategorised. Pass 1 likewise normalises the keys pass 3 then copies.
 *
 * **Everything here runs on `init`, never earlier.** The `domains` post type
 * and the `domain_category` taxonomy are registered on `init`, and taxonomy
 * functions validate against the registry: a term written before those
 * registrations is rejected with a WP_Error, not saved. Passes 1 and 2 used to
 * run inline at `plugins_loaded` for exactly that reason, which is how every
 * upgraded site lost its categories — the terms were never written, and the
 * blob copy was deleted anyway.
 *
 * Every pass is individually idempotent, so a partial run followed by a re-run
 * finishes the job rather than duplicating it.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Migrations
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\Migrations;

use ThemeAtelier\DomainForSale\Includes\DomainModel;

if (! defined('ABSPATH')) {
    die;
}

final class Migration_3_6_0
{
    /**
     * Run the migration unless it has already finished.
     *
     * Hooked unconditionally from the plugin bootstrap, not only from the
     * update file. The updater includes `update-3.6.0.php` exactly once and
     * records the version immediately, so anything that stopped the migration
     * completing in that one request — a fatal in another plugin, a request
     * that never reached `init`, a single failed row — used to leave the site
     * marked as upgraded with its templates never split, and nothing would ever
     * try again. Checking the flag on each request costs one cached option read
     * and makes an interrupted upgrade finish itself on the next page load.
     *
     * @return array|null The DomainSplit report, or null when nothing was due.
     */
    public static function maybe_run(): ?array
    {
        // Independent of the split, and of each other: the mirror below indexes
        // a key domains have carried since 3.7.0, and a site that finished the
        // split long ago still needs it built once.
        self::backfill_landing_template_index();

        if (! get_option(DomainModel::MIGRATION_FLAG)) {
            return self::run();
        }

        // The split finished on some earlier request, so the domains these need
        // exist. No rules are derived here the way Pro derives them from its
        // category and default-template settings — this build never had either,
        // so there is nothing to convert and a site starts with an empty list.
        //
        // The snapshot first: it records what each domain renders *now*, before
        // anything below changes the answer.
        BespokeTemplateOverrides::maybe_run();

        // Only after that snapshot: it clears the stamped "standard page" that
        // kept domains deaf to the rules. Run before the snapshot it would
        // change what the snapshot recorded.
        UnstampLandingPage::maybe_run();

        // The flag is set — but it only records that the migration once ran to
        // completion, which is not the same as "no template needs splitting".
        // A fresh install migrates zero templates and latches it immediately,
        // so every template that arrives AFTER that — imported through the
        // plugin's own importer, restored from a database backup, or carried in
        // by a WordPress export from an older site — was never split, and the
        // latch guaranteed nothing would ever look at it again. That is a site
        // with templates listed and its Domains screen empty.
        //
        // Only in the admin (or under WP-CLI). The check below is one indexed
        // LIMIT 1 query, which is cheap but not free, and a front-end request
        // has nothing to gain from it: templates render through their own
        // relation, and anyone importing or restoring data reaches the admin.
        if (! is_admin() && ! (defined('WP_CLI') && WP_CLI)) {
            return null;
        }

        $pending = self::pending_template_ids();

        if (! $pending) {
            return null;
        }

        // Scoped to the templates that actually need it, unlike the upgrade
        // path above which sweeps the site. After the migration has once
        // completed, a template with no domain name is not a legacy record to
        // preserve — it is an unfinished draft someone is still filling in, and
        // a site-wide sweep would mint a nameless domain for every one of them
        // the moment some unrelated import triggered a run.
        self::migrate_sale_model($pending);
        self::migrate_categories($pending);

        return DomainSplit::run(array('dry_run' => false, 'template_ids' => $pending));
    }

    /**
     * The templates that still have no domain record behind them.
     *
     * A direct query rather than get_posts() with a meta_query: this runs on
     * admin page loads, and normally returns nothing at all.
     *
     * @return int[]
     */
    private static function pending_template_ids(): array
    {
        global $wpdb;

        // This has to select exactly what DomainSplit would act on, no wider.
        // Anything it counts that the split then skips stays "pending" forever
        // and re-runs the whole migration on every admin page load — which is
        // why the statuses match its own list (trash and auto-draft are out)
        // and why an options blob is required: a template without one is
        // skipped there, so it must not register as work here.
        //
        // Both relation keys are checked, not just the migration's own marker.
        // A template created in the admin since the split shipped carries
        // `_dfs_selected_domain_id` and no marker, and counting those as
        // unmigrated is what made this re-run and mint a duplicate domain for
        // every template that already had one.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $candidates = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID
               FROM {$wpdb->posts} p
               INNER JOIN {$wpdb->postmeta} o
                 ON o.post_id = p.ID AND o.meta_key = %s
               LEFT JOIN {$wpdb->postmeta} m
                 ON m.post_id = p.ID AND m.meta_key = %s
               LEFT JOIN {$wpdb->postmeta} s
                 ON s.post_id = p.ID AND s.meta_key = %s
              WHERE p.post_type = %s
                AND p.post_status IN ('publish', 'draft', 'pending', 'private', 'future')
                AND m.post_id IS NULL
                AND s.post_id IS NULL
            ",
            DomainModel::OPTIONS_KEY,
            DomainModel::MIGRATED_DOMAIN_ID,
            DomainModel::SELECTED_DOMAIN_META,
            DomainModel::TEMPLATE_POST_TYPE
        ));

        // The blob is the last word. A template only needs splitting if it
        // actually carries the pre-3.6.0 domain half — a half-finished one
        // created in the admin has neither a relation nor a domain name, and
        // minting a nameless domain for it on every page load would be worse
        // than leaving it alone.
        $pending = array();

        foreach ($candidates as $id) {
            $options = get_post_meta((int) $id, DomainModel::OPTIONS_KEY, true);

            if (! is_array($options)) {
                continue;
            }

            if (! empty($options[DomainModel::SELECTED_DOMAIN_KEY])) {
                continue;
            }

            if (trim((string) ($options['domain_name'] ?? '')) !== '') {
                $pending[] = (int) $id;
            }
        }

        return $pending;
    }

    /**
     * Run all three passes in order.
     *
     * @return array The DomainSplit report.
     */
    public static function run(): array
    {
        self::migrate_sale_model();
        self::migrate_categories();

        return DomainSplit::run(array('dry_run' => false));
    }

    /**
     * Pass 1 — convert every template to the new sale model.
     *
     * Old → new:
     *   form_options=sale            → fixed price + Escrow buy now
     *   form_options=both            → fixed price + Escrow + below-asking offers
     *   price_options=receive_offers → make an offer
     *   price_options=fixed_price    → fixed price
     *   sell_price                   → asking_price
     *   starting_price               → minimum_bid (auctions only)
     *
     * Existing domains keep the layout they were designed with: they are set to
     * "Use the template chosen in Page Options" so nothing about their front end
     * changes on upgrade. New domains default to the global single page.
     *
     * Idempotent — a template that already carries `sale_method` is skipped.
     *
     * @param int[] $only Restrict to these templates; empty means every one.
     * @return void
     */
    private static function migrate_sale_model(array $only = array()): void
    {
        // Pro creates the auction table here — it is new in that release. This
        // build does not: auctions ship with Pro, nothing here writes a bid, and
        // a migration that creates a table no code reads or writes leaves the
        // Free plugin holding schema it cannot account for.
        foreach ($only ?: self::template_ids() as $post_id) {
            $options = get_post_meta($post_id, DomainModel::OPTIONS_KEY, true);
            if (! is_array($options)) {
                continue;
            }

            // Already migrated — leave it alone (re-run safe).
            if (! empty($options['sale_method'])) {
                continue;
            }

            $form_mode  = isset($options['form_options']) ? (string) $options['form_options'] : 'get_proposal';
            $price_mode = isset($options['price_options']) ? (string) $options['price_options'] : 'fixed_price';

            // "Sale with Escrow.com" was always a fixed price; otherwise the
            // price mode decides between a set price and open offers.
            if ($form_mode === 'sale' || $form_mode === 'both') {
                $options['sale_method']           = DomainModel::SALE_FIXED;
                $options['enable_escrow_buy_now'] = true;
                // "Both" offered an Escrow purchase *and* a proposal form, which
                // is exactly what below-asking offers now express.
                $options['accept_below_asking']   = ($form_mode === 'both');
            } elseif ($price_mode === 'receive_offers') {
                $options['sale_method']           = DomainModel::SALE_OFFER;
                $options['enable_escrow_buy_now'] = false;
                $options['accept_below_asking']   = false;
            } else {
                $options['sale_method']           = DomainModel::SALE_FIXED;
                $options['enable_escrow_buy_now'] = false;
                $options['accept_below_asking']   = false;
            }

            // Prices. `starting_price` was the floor an offer had to clear,
            // which now only exists for auctions as the minimum bid.
            $options['asking_price']  = isset($options['sell_price']) ? $options['sell_price'] : '';
            $options['reduced_price'] = '';
            $options['minimum_bid']   = isset($options['starting_price']) ? $options['starting_price'] : '';

            // The rest of the auction model has no predecessor; seed the defaults.
            $options['bid_increment'] = '';
            $options['bid_deadline']  = '';
            $options['reserve_price'] = '';

            $options['show_countdown']    = true;
            $options['show_bid_count']    = true;
            $options['show_highest_bid']  = true;
            $options['show_bidders']      = true;

            // Availability is new. Everything that exists today is on sale.
            $options['sale_status'] = DomainModel::STATUS_AVAILABLE;
            $options['featured']    = false;

            if (! isset($options['listing_tagline'])) {
                $options['listing_tagline'] = '';
            }

            // Keep every existing domain looking exactly as it does today. Only
            // domains created after this release start on the global single page.
            $options['single_page_display'] = DomainModel::PAGE_TEMPLATE;

            // The logo also becomes the post's featured image, but the blob key
            // STAYS. `domain_logo` is one of DomainModel::domain_fields(), so
            // pass 3 is what carries it onto the domain record the new UI reads
            // it from; deleting it here left every migrated domain logo-less
            // with the image stranded on the template.
            $logo_id = isset($options['domain_logo']['id']) ? (int) $options['domain_logo']['id'] : 0;
            if ($logo_id > 0 && ! has_post_thumbnail($post_id)) {
                set_post_thumbnail($post_id, $logo_id);
            }

            // Drop the superseded keys so no deprecated data is left behind.
            // Every one of them is fully represented by a key written above.
            unset(
                $options['form_options'],
                $options['price_options'],
                $options['sell_price'],
                $options['starting_price']
            );

            update_post_meta($post_id, DomainModel::OPTIONS_KEY, $options);

            DomainModel::sync_indexed_meta((int) $post_id, $options);
        }
    }

    /**
     * Pass 2 — the category taxonomy becomes the only store.
     *
     * Category names were written to real terms *and* left behind in the
     * `dfs_template_options` blob. Only the terms were ever read, so the blob
     * copy was dead weight that could drift from the truth.
     *
     * For every template this assigns terms from the blob when the template has
     * none yet, then drops `domain_categories` from the blob — **but only once
     * the terms are confirmed to exist**. The previous version dropped the key
     * unconditionally, including in the case where the write had just failed,
     * which destroyed the only copy of the data.
     *
     * Idempotent: a template whose blob no longer carries the key is skipped.
     *
     * @param int[] $only Restrict to these templates; empty means every one.
     * @return void
     */
    private static function migrate_categories(array $only = array()): void
    {
        // Nothing is safe to do without the taxonomy: wp_set_object_terms()
        // would return a WP_Error and the names would be dropped for nothing.
        if (! taxonomy_exists(DomainModel::TAXONOMY)) {
            return;
        }

        foreach ($only ?: self::template_ids() as $template_id) {
            $options = get_post_meta($template_id, DomainModel::OPTIONS_KEY, true);

            if (! is_array($options) || ! array_key_exists('domain_categories', $options)) {
                continue;
            }

            $names = array_values(array_filter(array_map(
                'trim',
                array_map('strval', (array) $options['domain_categories'])
            )));

            // Only seed terms when the template has none. A template edited
            // since the taxonomy landed already holds the truth, and the blob
            // may be older.
            $existing = wp_get_object_terms($template_id, DomainModel::TAXONOMY, array('fields' => 'names'));
            $existing = is_wp_error($existing) ? array() : $existing;

            if ($names && ! $existing) {
                $result = wp_set_object_terms($template_id, $names, DomainModel::TAXONOMY, false);

                // The blob is the only other copy. Keep it if the write failed
                // so the next run can try again, rather than losing the names.
                if (is_wp_error($result)) {
                    continue;
                }

            }

            // Safe to drop now. Either the names are in the taxonomy — written
            // just above, or already there from an edit since — or there were
            // never any names to keep. The failed-write case took the `continue`
            // above and still has its blob copy.
            unset($options['domain_categories']);
            update_post_meta($template_id, DomainModel::OPTIONS_KEY, $options);
        }
    }

    /**
     * Every template the migration covers.
     *
     * Trashed templates are included here but not by DomainSplit: passes 1 and
     * 2 only reshape a template's own blob, which must stay readable if the
     * template is ever restored, while pass 3 deliberately leaves them out of
     * the domain selector.
     *
     * @return int[]
     */
    private static function template_ids(): array
    {
        return array_map('intval', get_posts(array(
            'post_type' => DomainModel::TEMPLATE_POST_TYPE,
            // Spelled out rather than 'any', which excludes exactly the two
            // statuses worth being explicit about: 'trash' and 'auto-draft'.
            'post_status'    => array('publish', 'draft', 'pending', 'private', 'future', 'trash'),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        )));
    }
    /**
     * Option flag for the landing-template mirror, so it is built once.
     */
    const LANDING_INDEX_FLAG = 'dfs_landing_template_index';

    /**
     * Build the flat index of which design each domain names.
     *
     * `landing_template` has been in the domain blob since 3.7.0, but nothing
     * ever needed to ask the question backwards until designs became
     * shareable — "how many domains does this template draw?" is a meta query
     * against DomainModel::LANDING_TEMPLATE_META, and on an upgraded site that
     * key exists only for domains saved since. Without this the editor reports
     * a design shared by fifty domains as used by none, and offers to delete it
     * as unused.
     *
     * Writes nothing but the mirror: the blob it reads from is untouched, so a
     * bad run is repaired by clearing the flag and running it again.
     *
     * @return void
     */
    private static function backfill_landing_template_index(): void
    {
        if (get_option(self::LANDING_INDEX_FLAG)) {
            return;
        }

        // Front-end requests have nothing to gain from this — rendering reads
        // the blob, not the mirror — and it is the admin that displays counts.
        if (! is_admin() && ! (defined('WP_CLI') && WP_CLI)) {
            return;
        }

        $domains = get_posts(array(
            'post_type'      => DomainModel::POST_TYPE,
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ));

        foreach ($domains as $domain_id) {
            $options = get_post_meta((int) $domain_id, DomainModel::DOMAIN_OPTIONS_KEY, true);

            if (! is_array($options)) {
                continue;
            }

            // sync_indexed_meta() owns the rule for what the mirror holds,
            // including deleting it for a design that no longer exists. Calling
            // it here rather than writing the key means the two cannot disagree
            // about what a valid value is.
            DomainModel::sync_indexed_meta((int) $domain_id, $options);
        }

        update_option(self::LANDING_INDEX_FLAG, true, false);
    }

}
