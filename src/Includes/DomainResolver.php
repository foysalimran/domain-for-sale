<?php

/**
 * Where a template's domain data comes from.
 *
 * Until 3.7.0 a `dfs_template` post was both the domain and the design, with
 * every field in one `dfs_template_options` blob. 3.7.0 splits them, but it
 * splits them by *copying* — the legacy blob is left exactly as it was, so an
 * install that has not run the migration is indistinguishable from one that
 * cannot.
 *
 * That leaves exactly one question to answer, in one place: when a renderer
 * asks a template for `sale_content`, does it come from the attached domain or
 * from the legacy blob? The rule is "the relation if it points somewhere,
 * otherwise the blob", and it lives here rather than at the dozen call sites
 * that read domain data — those got it subtly different from each other the
 * last time this logic was duplicated.
 *
 * @package domain-for-sale
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Includes;

if (! defined('ABSPATH')) {
    die;
}

final class DomainResolver
{
    /**
     * Resolved merges keyed by template id, for the life of the request.
     *
     * A single page render asks for the same template's data from the layout,
     * the form, the price tag and each card; without this that is one meta read
     * per ask.
     *
     * @var array<int,array>
     */
    private static $cache = array();

    /**
     * The domain attached to a template, or 0 when it has none.
     *
     * Zero is the normal answer on an install that has not migrated yet, and
     * the signal every caller uses to fall back to the legacy blob. A relation
     * pointing at a deleted or trashed domain also reports 0 — a template must
     * never render a domain that is not there.
     *
     * @param int $template_id Template post id.
     * @return int
     */
    public static function domain_id_for_template(int $template_id): int
    {
        if ($template_id <= 0) {
            return 0;
        }

        // The flat mirror first: it is what meta queries sort and filter on, so
        // reading it here means a stale mirror shows up as a rendering bug
        // rather than hiding behind a blob that disagrees.
        $domain_id = (int) get_post_meta($template_id, DomainModel::SELECTED_DOMAIN_META, true);

        if ($domain_id <= 0) {
            $options   = get_post_meta($template_id, DomainModel::OPTIONS_KEY, true);
            $domain_id = is_array($options) ? (int) ($options[DomainModel::SELECTED_DOMAIN_KEY] ?? 0) : 0;
        }

        if ($domain_id <= 0) {
            return 0;
        }

        if (get_post_type($domain_id) !== DomainModel::POST_TYPE) {
            return 0;
        }

        $status = get_post_status($domain_id);
        if ($status === false || $status === 'trash') {
            return 0;
        }

        return $domain_id;
    }

    /**
     * The public URL a domain is reachable at, or '' when it has none.
     *
     * A `dfs_domain` has its own permalink (/domain/{slug}/) and renders
     * itself there by default via DomainView, and that own URL always wins:
     * the URL Slug shown on the domain's own editor must always match the
     * page it actually points at, or the two silently disagree. A `dfs_template`
     * pointed at the domain is only the fallback for the domain having no
     * publishable URL of its own — its bespoke design still renders at its
     * OWN URL if visited directly (see single-dfs_template.php), it just no
     * longer substitutes for the domain's URL.
     *
     * @param int $domain_id Domain post id.
     * @return string Permalink, or '' when nothing renders this domain.
     */
    public static function permalink_for_domain(int $domain_id): string
    {
        if ($domain_id <= 0) {
            return '';
        }

        if (get_post_type($domain_id) === DomainModel::POST_TYPE && get_post_status($domain_id) === 'publish') {
            $url = get_permalink($domain_id);
            if ($url) {
                return (string) $url;
            }
        }

        foreach (self::templates_for_domain($domain_id) as $template_id) {
            if (get_post_status($template_id) !== 'publish') {
                continue;
            }

            $url = get_permalink($template_id);
            if ($url) {
                return (string) $url;
            }
        }

        return '';
    }

    /**
     * Every template pointing at a domain.
     *
     * Uses the flat mirror, which is the reason it exists — the alternative is
     * a LIKE against serialized blobs.
     *
     * @param int $domain_id Domain post id.
     * @return int[] Template post ids.
     */
    public static function templates_for_domain(int $domain_id): array
    {
        if ($domain_id <= 0) {
            return array();
        }

        return array_map('intval', get_posts(array(
            'post_type'      => DomainModel::TEMPLATE_POST_TYPE,
            'post_status'    => array('publish', 'draft', 'pending', 'private', 'future'),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => DomainModel::SELECTED_DOMAIN_META,
            'meta_value'     => $domain_id,
        )));
    }

    /**
     * The template that draws a domain's own landing page, or 0 when none does.
     *
     * A template and the domain it points at routinely share a slug: the
     * domain's name is the obvious name for both, `wp_unique_post_slug()`
     * dedupes within a single post type only, and DomainSplit names a migrated
     * domain after the template it was copied out of. dfs_route_domain_slug()
     * then hands the shared URL to the domain — right for the URL, but it also
     * means the template's design renders nowhere at all, because its own
     * permalink IS that URL. A seller who filled in a sale title, an offer tag
     * and a contact block gets a page with none of them on it.
     *
     * So the domain's page asks here whether a template was built to draw it,
     * and renders that template's merged blob when one was.
     *
     * The domain answers first, and what it is asked is the *mode* — Automatic,
     * Standard or Template — not the template id stored beside it. A domain set
     * to Automatic hands the question to the assignment rules; only one that
     * says Template overrides them, and only for as long as it keeps saying so.
     *
     * Below that sits the pre-rules chain, which answers only for a domain the
     * conversion has not reached yet:
     *
     *  1. The domain's `_dfs_frozen_view`, for a record saved before the
     *     per-domain control existed.
     *  2. Any attached template frozen to PAGE_TEMPLATE. This is what carries a
     *     pre-split site across: the migration froze each template from its own
     *     legacy setting, so a seller who used layout templates keeps them and
     *     one who used the global page keeps that.
     *  3. The site-wide `single_page_display` default, whose control the rules
     *     replaced.
     *
     * Ties break to the lowest id — with several templates pointed at one
     * domain, the oldest is the one whose URL the domain took over.
     *
     * @param int        $domain_id Domain post id.
     * @param array|null $options   The domain's options blob, when the caller
     *                              already has it. Read here when null.
     * @return int Template post id, or 0 when the domain draws its own page.
     */
    public static function template_for_domain(int $domain_id, ?array $options = null): int
    {
        if ($domain_id <= 0) {
            return 0;
        }

        $options = is_array($options) ? $options : self::domain_options($domain_id);

        // The domain's own answer, and it is the mode that is read. Reading the
        // stored template id first was the bug this replaces: a domain set to
        // Automatic still rendered whatever id happened to be left behind, and
        // the picker that would have revealed it is hidden unless the mode says
        // Template. An override only overrides while the domain says it does.
        $chosen = (string) ($options['single_page_display'] ?? '');

        // The same answer in its own meta key, for a domain saved before the
        // per-domain control existed.
        if ($chosen === '') {
            $chosen = (string) get_post_meta($domain_id, DomainModel::FROZEN_VIEW_KEY, true);
        }

        if ($chosen === DomainModel::PAGE_GLOBAL) {
            return 0;
        }

        // Legacy tier, live only until this domain has been through the
        // assignment snapshot: a template that names it still assigns. Asked
        // per domain rather than per site, because domains keep arriving — an
        // import or a restored backup lands records the conversion has never
        // seen, and a site-wide "done" flag would leave every one of them
        // rendering the standard page.
        $candidates = array();

        if (! DomainModel::snapshot_taken($domain_id)) {
            foreach (self::templates_for_domain($domain_id) as $template_id) {
                if (get_post_status($template_id) === 'publish') {
                    $candidates[] = $template_id;
                }
            }

            sort($candidates);
        }

        $named = (int) ($options[DomainModel::LANDING_TEMPLATE_KEY] ?? 0);

        // "Template": this domain's own pick, or — before conversion — the
        // design built for it. Its answer, so nothing else gets a say.
        if ($chosen === DomainModel::PAGE_TEMPLATE) {
            if (self::is_usable_template($named)) {
                return $named;
            }

            return empty($candidates) ? 0 : $candidates[0];
        }

        // Automatic. The rules decide, and a stored override is deliberately
        // ignored — the domain has said it wants whatever the catalogue says.
        $assigned = TemplateRules::template_for($domain_id);

        if ($assigned > 0) {
            return $assigned;
        }

        // Nothing below here fires once a site has been converted; it is the
        // pre-rules chain, kept whole for the window before that happens.
        $target = empty($candidates) ? 0 : $candidates[0];

        foreach ($candidates as $template_id) {
            $template_options = get_post_meta($template_id, DomainModel::OPTIONS_KEY, true);
            $template_options = is_array($template_options) ? $template_options : array();

            if (DomainModel::frozen_view($template_id, $template_options) === DomainModel::PAGE_TEMPLATE) {
                return $target;
            }
        }

        // The site-wide default, last of all. Legacy for the same reason: the
        // control that set it is gone and the rules replaced it, but a site
        // that has not converted yet still renders from whatever it last said.
        return DomainModel::global_display() === DomainModel::PAGE_TEMPLATE ? $target : 0;
    }

    /**
     * Every domain that names a template as its design.
     *
     * The counterpart to templates_for_domain() for shared designs: those are
     * the domains a template selects, these are the domains that selected the
     * template. Used by the editor to say how many pages a design change
     * affects before it is made.
     *
     * @param int $template_id Template post id.
     * @return int[] Domain post ids.
     */
    public static function domains_using_template(int $template_id): array
    {
        if ($template_id <= 0) {
            return array();
        }

        return array_map('intval', get_posts(array(
            'post_type'      => DomainModel::POST_TYPE,
            'post_status'    => array('publish', 'draft', 'pending', 'private', 'future'),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => DomainModel::LANDING_TEMPLATE_META,
            'meta_value'     => $template_id,
        )));
    }

    /**
     * Whether an id names a published design this site can actually render.
     *
     * @param int $template_id Template post id.
     * @return bool
     */
    public static function is_usable_template(int $template_id): bool
    {
        return $template_id > 0
            && get_post_type($template_id) === DomainModel::TEMPLATE_POST_TYPE
            && get_post_status($template_id) === 'publish';
    }

    /**
     * A domain post's own options blob.
     *
     * @param int $domain_id Domain post id.
     * @return array
     */
    public static function domain_options(int $domain_id): array
    {
        if ($domain_id <= 0) {
            return array();
        }

        $options = get_post_meta($domain_id, DomainModel::DOMAIN_OPTIONS_KEY, true);

        return is_array($options) ? $options : array();
    }

    /**
     * The domain data a template should render, wherever it lives.
     *
     * @param int $template_id Template post id.
     * @return array The domain fields only — see merged() for the full blob.
     */
    public static function options_for_template(int $template_id): array
    {
        $domain_id = self::domain_id_for_template($template_id);

        if ($domain_id > 0) {
            return self::domain_options($domain_id);
        }

        $legacy = get_post_meta($template_id, DomainModel::OPTIONS_KEY, true);

        return is_array($legacy) ? $legacy : array();
    }

    /**
     * The complete blob a renderer needs: the template's presentation settings
     * with the attached domain's data laid over the top.
     *
     * The legacy blob is the base rather than the domain, deliberately. It
     * still holds every field it always did, so a key the domain has no opinion
     * on — because the seller never set it, or because the migration has not
     * run — resolves to the value the site is already rendering today. Only
     * keys the domain actually carries are overlaid, and only those in
     * DomainModel::template_overlay_fields(); a domain cannot reach into a
     * template's colour scheme.
     *
     * @param int  $template_id Template post id.
     * @param bool $fresh       Skip the request cache (after a save).
     * @return array
     */
    public static function merged_for_template(int $template_id, bool $fresh = false): array
    {
        if (! $fresh && isset(self::$cache[$template_id])) {
            return self::$cache[$template_id];
        }

        $legacy = get_post_meta($template_id, DomainModel::OPTIONS_KEY, true);
        $merged = is_array($legacy) ? $legacy : array();

        // The renderers are handed this blob and nothing else, so the ids they
        // would otherwise have to be re-plumbed to receive travel with it.
        $merged['_dfs_template_id'] = $template_id;

        $domain_id = self::domain_id_for_template($template_id);

        if ($domain_id > 0) {
            $domain = self::domain_options($domain_id);

            foreach (DomainModel::template_overlay_fields() as $key) {
                // array_key_exists, not isset: a domain that has explicitly
                // been set to an empty asking price or an unchecked toggle is
                // stating a value, and must override the legacy one rather
                // than fall through to it.
                if (array_key_exists($key, $domain)) {
                    $merged[$key] = $domain[$key];
                }
            }

            // The id the domain data actually came from, so renderers that need
            // the domain post itself (its logo attachment, its terms) do not
            // have to resolve the relation a second time.
            $merged['_dfs_domain_id'] = $domain_id;
        }

        self::$cache[$template_id] = $merged;

        return $merged;
    }

    /**
     * Keep the flat relation mirror in step with the blob.
     *
     * Called on every template save, the same contract
     * DomainModel::sync_indexed_meta() has for the featured flag.
     *
     * @param int   $template_id Template post id.
     * @param array $options     The template's options blob.
     * @return void
     */
    public static function sync_relation(int $template_id, array $options): void
    {
        $domain_id = (int) ($options[DomainModel::SELECTED_DOMAIN_KEY] ?? 0);

        if ($domain_id > 0 && get_post_type($domain_id) === DomainModel::POST_TYPE) {
            update_post_meta($template_id, DomainModel::SELECTED_DOMAIN_META, $domain_id);
        } else {
            delete_post_meta($template_id, DomainModel::SELECTED_DOMAIN_META);
        }

        unset(self::$cache[$template_id]);
    }

    /**
     * Drop the request cache. Needed when something outside this class has
     * written domain or relation meta mid-request.
     *
     * @return void
     */
    public static function flush(): void
    {
        self::$cache = array();
    }
}
