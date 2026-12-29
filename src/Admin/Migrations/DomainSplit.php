<?php

/**
 * 3.7.0 — split the domain out of the template.
 *
 * Until 3.7.0 a `dfs_template` post was both the domain being sold and the
 * design that drew it, all in one `dfs_template_options` blob. This creates the
 * `dfs_domain` record that owns the domain half and points each template at it.
 *
 * The single rule this migration is built around: **nothing is moved, only
 * copied**. Every key stays exactly where it is on the template, so a bad run
 * is undone by rolling back the code — there is no data to restore. What the
 * migration adds is a relation and a second copy; what it never does is delete.
 *
 * Three cases it has to get right, all of which exist in real installs:
 *
 *  1. Two templates selling the same domain. Six of the thirteen templates on
 *     the development site are duplicate pairs (circle.com twice, and so on).
 *     Creating one domain per template would produce duplicate domain records
 *     and trip the uniqueness rule the editor enforces, so templates are
 *     grouped by normalized domain name and share one domain.
 *
 *  2. `dfs_domain` posts that already exist. The post type is not new — an
 *     older release had one, storing a different shape under the meta key
 *     `dfs_domain` (`domain_sell_price`, `domain_form_options`, …). Those rows
 *     are still in the database, invisible to the new UI because it reads
 *     `dfs_domain_options`. They are upgraded in place and reused when their
 *     name matches a template's, rather than being duplicated or ignored.
 *
 *  3. The logo. It only survives on those older `dfs_domain` rows, which is the
 *     one place a template cannot supply it from.
 *
 * @package domain-for-sale
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\Migrations;

use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\DomainLogo;
use ThemeAtelier\DomainForSale\Includes\DomainRegistry;

if (! defined('ABSPATH')) {
    die;
}

final class DomainSplit
{
    /**
     * The meta key the pre-3.7.0 domain post type stored its blob under.
     *
     * A post meta name, not a post type — it is read with get_post_meta()
     * below and has to keep matching what those older rows were saved with,
     * whatever the post type is called now.
     */
    const LEGACY_DOMAIN_KEY = 'dfs_domain';

    /**
     * Where failures are recorded. Capped — a migration that fails on every row
     * must not fill the options table with the evidence.
     */
    const LOG_OPTION = 'dfs_migration_3_7_0_log';

    /** Most log entries kept. */
    const LOG_MAX = 200;

    /**
     * Old field name => new field name, for the legacy `domains` blob.
     *
     * The price/form pair is not a rename and is handled separately; these are
     * the keys that only changed spelling.
     */
    const LEGACY_FIELD_MAP = array(
        'domain_name'        => 'domain_name',
        'domain_description' => 'domain_description',
        'domain_logo'        => 'domain_logo',
    );

    /**
     * Run the migration.
     *
     * @param array $args {
     *     @type bool  $dry_run      Report without writing. Defaults to TRUE —
     *                               a caller has to ask for writes explicitly.
     *     @type int   $batch_size   Templates per run, 0 for all.
     *     @type int   $offset       Where to resume from.
     *     @type int[] $template_ids Restrict to these templates.
     *     @type bool  $force        Re-run for templates already migrated.
     * }
     * @return array The report.
     */
    public static function run(array $args = array()): array
    {
        $args = array_merge(array(
            'dry_run'      => true,
            'batch_size'   => 0,
            'offset'       => 0,
            'template_ids' => array(),
            'force'        => false,
        ), $args);

        $report = array(
            'dry_run'      => (bool) $args['dry_run'],
            'scanned'      => 0,
            'created'      => 0,
            'reused'       => 0,
            'upgraded'     => 0,
            'linked'       => 0,
            'skipped'      => 0,
            'failed'       => 0,
            'complete'     => true,
            'next_offset'  => 0,
            'rows'         => array(),
            'errors'       => array(),
        );

        // Older `dfs_domain` rows are brought onto the new schema first, so the
        // name index below can see them and templates can reuse them instead of
        // creating a second record for a domain that already exists.
        self::upgrade_legacy_domains($args['dry_run'], $report);

        $templates = self::template_ids($args);
        $index     = self::domain_name_index();

        foreach ($templates as $template_id) {
            $report['scanned']++;

            try {
                self::migrate_template((int) $template_id, $args, $index, $report);
            } catch (\Throwable $e) {
                // One bad row must not abandon the other twelve.
                $report['failed']++;
                $message = sprintf('template %d: %s', $template_id, $e->getMessage());
                $report['errors'][] = $message;
                self::log($message, $args['dry_run']);
            }
        }

        if ($args['batch_size'] > 0) {
            $report['next_offset'] = $args['offset'] + count($templates);
            $report['complete']    = count($templates) < $args['batch_size'];
        }

        // The flag is what stops this running again and what switches name
        // uniqueness over to the domain side, so it is only set by a real run
        // that got all the way through without a failure.
        if (! $args['dry_run'] && $report['complete'] && $report['failed'] === 0 && empty($args['template_ids'])) {
            update_option(DomainModel::MIGRATION_FLAG, true);
        }

        return $report;
    }

    /**
     * One template: find or build its domain, copy the data, link the two.
     *
     * @param int   $template_id Template post id.
     * @param array $args        Run arguments.
     * @param array $index       normalized name => domain post id.
     * @param array $report      Report, by reference.
     * @return void
     */
    private static function migrate_template(int $template_id, array $args, array &$index, array &$report): void
    {
        $options = get_post_meta($template_id, DomainModel::OPTIONS_KEY, true);

        if (! is_array($options)) {
            $report['skipped']++;
            $report['rows'][] = array(
                'template' => $template_id,
                'action'   => 'skip',
                'reason'   => 'no options blob',
            );
            return;
        }

        $existing = (int) get_post_meta($template_id, DomainModel::MIGRATED_DOMAIN_ID, true);
        if ($existing > 0 && ! $args['force']) {
            $report['skipped']++;
            $report['rows'][] = array(
                'template' => $template_id,
                'domain'   => $existing,
                'action'   => 'skip',
                'reason'   => 'already migrated',
            );
            return;
        }

        // A template can point at a domain without this migration having been
        // what put it there — anything created or edited in the admin since the
        // split shipped carries the relation but none of its markers. Treating
        // only its own marker as proof of prior work meant re-running over such
        // a site minted a second domain for a template that already had one, so
        // any relation to a live domain counts as done.
        $related = (int) get_post_meta($template_id, DomainModel::SELECTED_DOMAIN_META, true);
        if ($related <= 0) {
            $related = (int) ($options[DomainModel::SELECTED_DOMAIN_KEY] ?? 0);
        }

        if ($related > 0 && ! $args['force'] && get_post_type($related) === DomainModel::POST_TYPE) {
            // Backfill the marker so the cheaper check above answers next time.
            update_post_meta($template_id, DomainModel::MIGRATED_DOMAIN_ID, $related);

            $report['skipped']++;
            $report['rows'][] = array(
                'template' => $template_id,
                'domain'   => $related,
                'action'   => 'skip',
                'reason'   => 'already linked to a domain',
            );
            return;
        }

        $raw_name  = (string) ($options['domain_name'] ?? '');
        $norm_name = DomainRegistry::normalize($raw_name);

        // A template with no domain name still gets a domain record — it is
        // still a listing someone configured, and leaving it behind would make
        // it uneditable once the fields are gone from the template editor.
        $key = $norm_name !== '' ? $norm_name : 'template-' . $template_id;

        $domain_id = $index[$key] ?? 0;
        $action    = 'reuse';

        if ($domain_id <= 0) {
            $domain_id = self::create_domain($template_id, $raw_name, $options, $args['dry_run']);
            $action    = 'create';
            $report['created']++;

            // Placeholder id in dry-run mode; still recorded so a second
            // template with the same name reports as a reuse rather than a
            // second create, which is what the real run will do.
            $index[$key] = $domain_id;
        } else {
            $report['reused']++;
        }

        if (! $args['dry_run'] && $domain_id > 0) {
            self::write_domain($domain_id, $template_id, $options);
            self::link($template_id, $domain_id, $options);
        }

        $report['linked']++;
        $report['rows'][] = array(
            'template'    => $template_id,
            'domain'      => $domain_id,
            'action'      => $action,
            'domain_name' => $raw_name,
            'frozen_view' => DomainModel::frozen_view(0, $options),
        );
    }

    /**
     * Create the domain post (or pretend to, in dry-run).
     *
     * @param int    $template_id Source template.
     * @param string $raw_name    Domain name for the title.
     * @param array  $options     Template options blob.
     * @param bool   $dry_run     Whether to actually insert.
     * @return int Post id, or 0 in dry-run.
     */
    private static function create_domain(int $template_id, string $raw_name, array $options, bool $dry_run): int
    {
        if ($dry_run) {
            return 0;
        }

        $title = trim($raw_name);
        if ($title === '') {
            $title = get_the_title($template_id);
        }
        if (trim($title) === '') {
            $title = sprintf(
                /* translators: %d: the source template's post id. */
                __('Domain #%d', 'domain-for-sale'),
                $template_id
            );
        }

        $domain_id = wp_insert_post(array(
            'post_type'   => DomainModel::POST_TYPE,
            'post_title'  => $title,
            // Domains are never public in their own right, but a draft would be
            // filtered out of the selector the templates now depend on.
            'post_status' => 'publish',
            'post_author' => (int) get_post_field('post_author', $template_id),
        ), true);

        if (is_wp_error($domain_id)) {
            throw new \RuntimeException(esc_html('could not create domain: ' . $domain_id->get_error_message()));
        }

        update_post_meta($domain_id, DomainModel::MIGRATED_FROM_TEMPLATE_ID, $template_id);

        return (int) $domain_id;
    }

    /**
     * Copy the template's domain fields onto the domain record.
     *
     * Values already on the domain win. That matters for the reused legacy
     * rows: their logo is the only copy of it anywhere, and a template — which
     * has never had a logo field since 3.6.0 removed it — must not blank it.
     *
     * @param int   $domain_id   Domain post id.
     * @param int   $template_id Source template.
     * @param array $options     Template options blob.
     * @return void
     */
    private static function write_domain(int $domain_id, int $template_id, array $options): void
    {
        $domain = get_post_meta($domain_id, DomainModel::DOMAIN_OPTIONS_KEY, true);
        $domain = is_array($domain) ? $domain : array();

        foreach (DomainModel::domain_fields() as $field) {
            if (! array_key_exists($field, $options)) {
                continue;
            }
            // Only fill what the domain has no answer for. An empty string on
            // the domain counts as unanswered; a 0 or false does not.
            $unset = ! array_key_exists($field, $domain)
                || $domain[$field] === ''
                || $domain[$field] === array();

            if ($unset) {
                $domain[$field] = $options[$field];
            }
        }

        update_post_meta($domain_id, DomainModel::DOMAIN_OPTIONS_KEY, $domain);
        update_post_meta($domain_id, DomainModel::MIGRATED_FROM_TEMPLATE_ID, $template_id);

        DomainModel::sync_indexed_meta($domain_id, $domain);
        DomainLogo::sync($domain_id, $domain);

        self::copy_terms($template_id, $domain_id);
    }

    /**
     * Point the template at its domain and pin the view it renders through.
     *
     * `selected_domain` is added to the template blob because that is what the
     * editor reads the field back from; it is an addition, never a replacement
     * — every key already in the blob is written back untouched.
     *
     * @param int   $template_id Template post id.
     * @param int   $domain_id   Domain post id.
     * @param array $options     Template options blob.
     * @return void
     */
    private static function link(int $template_id, int $domain_id, array $options): void
    {
        // Freeze before the relation is written: frozen_view() reads the
        // template's own `single_page_display`, which is the answer being
        // preserved, and the control that produced it no longer exists.
        DomainModel::freeze_view($template_id, $options);

        $options[DomainModel::SELECTED_DOMAIN_KEY] = $domain_id;
        update_post_meta($template_id, DomainModel::OPTIONS_KEY, $options);

        update_post_meta($template_id, DomainModel::SELECTED_DOMAIN_META, $domain_id);
        update_post_meta($template_id, DomainModel::MIGRATED_DOMAIN_ID, $domain_id);
    }

    /**
     * Give the domain the same categories as the template.
     *
     * @param int $template_id Template post id.
     * @param int $domain_id   Domain post id.
     * @return void
     */
    private static function copy_terms(int $template_id, int $domain_id): void
    {
        // Loud, not silent. Taxonomy functions validate against the registry,
        // so running before `init` returns a WP_Error here and every domain
        // would come out uncategorised with nothing to show for it. The caller
        // records this as a failure rather than letting it pass as "no terms".
        if (! taxonomy_exists(DomainModel::TAXONOMY)) {
            throw new \RuntimeException(
                esc_html('taxonomy ' . DomainModel::TAXONOMY . ' is not registered yet; categories cannot be copied')
            );
        }

        $terms = wp_get_object_terms($template_id, DomainModel::TAXONOMY, array('fields' => 'ids'));

        if (is_wp_error($terms)) {
            throw new \RuntimeException(esc_html('could not read categories: ' . $terms->get_error_message()));
        }

        if (empty($terms)) {
            return;
        }

        // append = true: a reused domain keeps any terms it already carries.
        wp_set_object_terms($domain_id, array_map('intval', $terms), DomainModel::TAXONOMY, true);
    }

    /**
     * Bring pre-3.7.0 `dfs_domain` rows onto the current schema.
     *
     * These rows are why the Domains screen can list records with no name
     * against them: the data is there, under a key nothing reads any more.
     *
     * @param bool  $dry_run Report only.
     * @param array $report  Report, by reference.
     * @return void
     */
    private static function upgrade_legacy_domains(bool $dry_run, array &$report): void
    {
        $ids = get_posts(array(
            'post_type'      => DomainModel::POST_TYPE,
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ));

        foreach ($ids as $id) {
            $id     = (int) $id;
            $legacy = get_post_meta($id, self::LEGACY_DOMAIN_KEY, true);

            if (! is_array($legacy) || empty($legacy)) {
                continue;
            }

            $current = get_post_meta($id, DomainModel::DOMAIN_OPTIONS_KEY, true);
            if (is_array($current) && ! empty($current['domain_name'])) {
                continue; // Already upgraded.
            }

            $upgraded = self::convert_legacy($legacy);

            $report['upgraded']++;
            $report['rows'][] = array(
                'domain'      => $id,
                'action'      => 'upgrade-legacy',
                'domain_name' => (string) ($upgraded['domain_name'] ?? ''),
                'logo'        => DomainLogo::attachment_id($upgraded['domain_logo'] ?? null),
            );

            if ($dry_run) {
                continue;
            }

            // The legacy key is deliberately left in place.
            update_post_meta($id, DomainModel::DOMAIN_OPTIONS_KEY, $upgraded);
            DomainModel::sync_indexed_meta($id, $upgraded);
            DomainLogo::sync($id, $upgraded);

            if (trim((string) get_the_title($id)) === '' && ! empty($upgraded['domain_name'])) {
                wp_update_post(array('ID' => $id, 'post_title' => $upgraded['domain_name']));
            }
        }
    }

    /**
     * Translate one legacy `dfs_domain` blob into the current shape.
     *
     * The sale model mapping is the same one update-3.6.0.php applied to the
     * template side, so a domain and a template that described the same sale
     * end up describing it identically.
     *
     * @param array $legacy The old blob.
     * @return array
     */
    public static function convert_legacy(array $legacy): array
    {
        $out = array();

        foreach (self::LEGACY_FIELD_MAP as $old => $new) {
            if (array_key_exists($old, $legacy)) {
                $out[$new] = $legacy[$old];
            }
        }

        $form  = (string) ($legacy['domain_form_options'] ?? '');
        $price = (string) ($legacy['domain_price_options'] ?? '');

        if ($form === 'sale' || $form === 'both') {
            $out['sale_method']           = DomainModel::SALE_FIXED;
            $out['enable_escrow_buy_now'] = true;
            $out['accept_below_asking']   = ($form === 'both');
        } elseif ($price === 'receive_offers') {
            $out['sale_method']           = DomainModel::SALE_OFFER;
            $out['enable_escrow_buy_now'] = false;
            $out['accept_below_asking']   = false;
        } else {
            $out['sale_method']           = DomainModel::SALE_FIXED;
            $out['enable_escrow_buy_now'] = false;
            $out['accept_below_asking']   = false;
        }

        $out['asking_price']  = $legacy['domain_sell_price'] ?? '';
        $out['reduced_price'] = '';
        $out['minimum_bid']   = $legacy['domain_starting_price'] ?? '';

        $out['sale_status'] = DomainModel::STATUS_AVAILABLE;
        $out['featured']    = false;

        return $out;
    }

    /**
     * Every domain name already spoken for, normalized => domain post id.
     *
     * Reads the new blob and falls back to the legacy one, so a row that has
     * not been upgraded yet is still matched rather than duplicated.
     *
     * @return array<string,int>
     */
    private static function domain_name_index(): array
    {
        $ids = get_posts(array(
            'post_type'      => DomainModel::POST_TYPE,
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ));

        $index = array();

        foreach ($ids as $id) {
            $options = get_post_meta((int) $id, DomainModel::DOMAIN_OPTIONS_KEY, true);
            $name    = is_array($options) ? (string) ($options['domain_name'] ?? '') : '';

            if ($name === '') {
                $legacy = get_post_meta((int) $id, self::LEGACY_DOMAIN_KEY, true);
                $name   = is_array($legacy) ? (string) ($legacy['domain_name'] ?? '') : '';
            }

            $name = DomainRegistry::normalize($name);

            if ($name !== '' && ! isset($index[$name])) {
                $index[$name] = (int) $id;
            }
        }

        return $index;
    }

    /**
     * The templates this run covers.
     *
     * @param array $args Run arguments.
     * @return int[]
     */
    private static function template_ids(array $args): array
    {
        if (! empty($args['template_ids'])) {
            return array_map('intval', $args['template_ids']);
        }

        $query = array(
            'post_type'      => DomainModel::TEMPLATE_POST_TYPE,
            // Trashed templates are left alone: they render nothing, and
            // migrating them would put deleted listings back in the selector.
            'post_status'    => array('publish', 'draft', 'pending', 'private', 'future'),
            'posts_per_page' => $args['batch_size'] > 0 ? (int) $args['batch_size'] : -1,
            'offset'         => (int) $args['offset'],
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'fields'         => 'ids',
            'no_found_rows'  => true,
        );

        return array_map('intval', get_posts($query));
    }

    /**
     * Record a failure without ever throwing from the logger itself.
     *
     * @param string $message The failure.
     * @param bool   $dry_run Dry runs are not logged.
     * @return void
     */
    private static function log(string $message, bool $dry_run): void
    {
        if ($dry_run) {
            return;
        }

        $log = get_option(self::LOG_OPTION, array());
        $log = is_array($log) ? $log : array();

        $log[] = array(
            'time'    => current_time('mysql'),
            'message' => $message,
        );

        if (count($log) > self::LOG_MAX) {
            $log = array_slice($log, -self::LOG_MAX);
        }

        update_option(self::LOG_OPTION, $log, false);
    }
}
