<?php

/**
 * Clear the "standard page" nobody chose.
 *
 * `single_page_display` on a domain means "this domain renders the standard
 * page whatever the rules say" — a deliberate opt-out, and one that has to
 * outrank assignment. Two places used to write it without anyone deciding
 * anything:
 *
 *  - the new-domain defaults, which seeded every domain with PAGE_GLOBAL;
 *  - the domain editor, which pre-filled the field with whatever the domain
 *    currently resolved to and then wrote that back on the next save.
 *
 * Both are fixed at the source. This clears what they already stored, because
 * the stored value is indistinguishable from a real choice and, left alone,
 * silently excludes those domains from every rule a seller writes — the exact
 * symptom that "I assigned a template and it still shows the standard page"
 * describes.
 *
 * Only PAGE_GLOBAL is cleared. A domain that renders a design says so with
 * PAGE_TEMPLATE and is never touched here — the assignment-rules release snapshot made those
 * explicit (see BespokeTemplateOverrides) — so anything cleared here was
 * rendering the standard page and continues to unless a rule covers it. That is
 * the intended behaviour change, and the reason this ships alongside Assign
 * Template rather than after it.
 *
 * A template id stored beside PAGE_GLOBAL goes with it. The two together are a
 * contradiction no seller can have entered: the picker only appears while
 * Template design is selected. It is the editor's old pre-fill, which wrote
 * both keys in one save, so the id is exactly as unchosen as the mode beside
 * it — and leaving it would pin the domain to a design it never picked.
 *
 * The cost, stated plainly: a seller who genuinely picked "Standard page" for
 * one domain before this release loses that choice and has to make it again.
 * There is no way to tell that domain from the ones stamped automatically, and
 * leaving every stamped domain permanently deaf to the rules is worse.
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

final class UnstampLandingPage
{
    /**
     * Option flag, so this runs once.
     *
     * Version-suffixed. The first pass skipped any domain that also carried a
     * template id, on the reasoning that naming a design and stating the
     * standard page together had to be deliberate — which was wrong: the
     * editor's pre-fill wrote *both* keys, so the incoherent pair is the
     * signature of the stamping rather than evidence against it. Sites that ran
     * that pass need this one too, and a new flag is how they get it.
     */
    const FLAG = 'dfs_landing_page_unstamped_v2';

    /**
     * Clear stamped values, unless that has already happened.
     *
     * @return array{cleared:int}|null Report, or null when nothing was due.
     */
    public static function maybe_run(): ?array
    {
        if (get_option(self::FLAG)) {
            return null;
        }

        if (! is_admin() && ! (defined('WP_CLI') && WP_CLI)) {
            return null;
        }

        $report = self::run();

        update_option(self::FLAG, true, false);

        return $report;
    }

    /**
     * Do the clearing.
     *
     * @param bool $dry_run Report without writing.
     * @return array{cleared:int}
     */
    public static function run(bool $dry_run = false): array
    {
        $report = array('cleared' => 0);

        $domains = get_posts(array(
            'post_type'      => DomainModel::POST_TYPE,
            'post_status'    => array('publish', 'draft', 'pending', 'private', 'future'),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ));

        foreach ($domains as $domain_id) {
            $domain_id = (int) $domain_id;

            $options = get_post_meta($domain_id, DomainModel::DOMAIN_OPTIONS_KEY, true);

            if (! is_array($options)) {
                continue;
            }

            if (($options['single_page_display'] ?? '') !== DomainModel::PAGE_GLOBAL) {
                continue;
            }

            $report['cleared']++;

            if ($dry_run) {
                continue;
            }

            $options['single_page_display'] = '';

            // A template named alongside "standard page" is a contradiction —
            // the picker is only reachable while Template design is selected,
            // so no seller can have chosen the pair. It is the editor's old
            // pre-fill, which wrote both keys at once, and the id is as
            // unchosen as the mode beside it. Cleared too, so the domain is
            // fully unstated and the rules can answer for it.
            //
            // The snapshot migration is not undone by this: it wrote its
            // overrides alongside PAGE_TEMPLATE, so nothing it recorded reaches
            // here.
            unset($options[DomainModel::LANDING_TEMPLATE_KEY]);

            update_post_meta($domain_id, DomainModel::DOMAIN_OPTIONS_KEY, $options);

            // The flat mirror follows the blob, or "which domains use this
            // design" keeps counting one that no longer names it.
            DomainModel::sync_indexed_meta($domain_id, $options);

            // The frozen view is the same answer written a second time, by the
            // control this key replaced. Left in place it re-answers the
            // question the moment the blob says nothing.
            delete_post_meta($domain_id, DomainModel::FROZEN_VIEW_KEY);
        }

        if (! $dry_run && $report['cleared'] > 0) {
            DomainResolver::flush();
        }

        return $report;
    }
}
