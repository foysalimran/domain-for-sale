<?php

/**
 * Which design draws which domains, as a list of rules.
 *
 * Before this, the same question was answered in three places — a site-wide
 * default, a per-category setting, and two bulk actions that wrote the answer
 * onto every domain — and the order they outranked each other in was visible
 * only in the resolver's source. A seller reading the Settings screen could not
 * tell what any given domain would render.
 *
 * The rules are one ordered list, read top-down, first match wins. The order on
 * screen *is* the precedence, so the whole policy is legible at a glance:
 *
 *   1. Specific domains: alpha.com, beta.com  → Bespoke Design
 *   2. Categories: Premium .com               → Premium Layout
 *   3. All domains                            → Layout 01
 *
 * Two properties this buys, both of which the bulk actions could not:
 *
 *  - Nothing is written to a domain. Changing a rule changes every page it
 *    covers, and changing it back restores them — where "apply to all domains"
 *    overwrote 187 records and could only be undone by overwriting them again.
 *  - A rule answers *whether* a design draws the page as well as *which* one.
 *    An unmatched domain renders the standard single page, so the separate
 *    "Standard page / Template design" question disappears.
 *
 * A domain's own Template field still outranks every rule — see
 * DomainResolver::template_for_domain(). That is the exception mechanism, and
 * the reason a one-off does not need a rule of its own.
 *
 * Free applies only "All domains" rules. Rules by category or by named
 * domains are a Pro feature: a site that wrote them under Pro keeps them
 * stored (they work again when Pro is reactivated), but this build skips
 * them, so the domains they covered fall through to the all-domains rule or,
 * without one, the standard page. Admin\TemplateRulesNotice tells the seller.
 *
 * @package domain-for-sale
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Includes;

if (! defined('ABSPATH')) {
    die;
}

final class TemplateRules
{
    /** Settings key holding the rule list, inside `dfs-opt`. */
    const OPTION_KEY = 'template_rules';

    /** Row keys. Named here so the schema and the matcher cannot drift. */
    const ROW_MODE       = 'assign_by';
    const ROW_DOMAINS    = 'rule_domains';
    const ROW_CATEGORIES = 'rule_categories';
    const ROW_TEMPLATE   = 'rule_template';

    /** Match every domain. The catch-all a portfolio runs on. */
    const MODE_ALL = 'all';

    /** Match the domains named in the row. */
    const MODE_DOMAINS = 'domains';

    /** Match domains filed under the row's categories. */
    const MODE_CATEGORIES = 'categories';

    /**
     * Resolved answers for this request, keyed by domain id.
     *
     * A single page render asks more than once — the resolver, the permalink
     * and the listing card each want to know — and the answer cannot change
     * mid-request.
     *
     * @var array<int,int>
     */
    private static $cache = array();

    /**
     * The stored rules, in the order the seller arranged them.
     *
     * @return array<int,array>
     */
    public static function all(): array
    {
        $settings = get_option('dfs-opt', array());

        if (! is_array($settings) || empty($settings[self::OPTION_KEY])) {
            return array();
        }

        $rules = $settings[self::OPTION_KEY];

        return is_array($rules) ? array_values($rules) : array();
    }

    /**
     * The design a domain gets from the rules, or 0 when none matches.
     *
     * @param int $domain_id Domain post id.
     * @return int Template post id.
     */
    public static function template_for(int $domain_id): int
    {
        if ($domain_id <= 0) {
            return 0;
        }

        if (isset(self::$cache[$domain_id])) {
            return self::$cache[$domain_id];
        }

        $rules = self::applicable();
        $match = 0;

        // Terms are read once, and only if a category rule actually needs them
        // — most sites' rules are "all domains", and a taxonomy query per
        // rendered page for a question nobody asked is not worth paying.
        $terms = null;

        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $template_id = (int) ($rule[self::ROW_TEMPLATE] ?? 0);

            // A rule naming no design, or one since deleted, is skipped rather
            // than treated as "no design": the seller's intent was to point
            // these domains somewhere, and the next rule down is a better
            // answer than the standard page.
            if (! DomainResolver::is_usable_template($template_id)) {
                continue;
            }

            $mode = (string) ($rule[self::ROW_MODE] ?? self::MODE_ALL);

            if ($mode === self::MODE_ALL) {
                $match = $template_id;
                break;
            }

            if ($mode === self::MODE_DOMAINS) {
                $ids = self::ids($rule[self::ROW_DOMAINS] ?? array());

                if (in_array($domain_id, $ids, true)) {
                    $match = $template_id;
                    break;
                }

                continue;
            }

            if ($mode === self::MODE_CATEGORIES) {
                if ($terms === null) {
                    $terms = self::terms_of($domain_id);
                }

                if (array_intersect(self::ids($rule[self::ROW_CATEGORIES] ?? array()), $terms)) {
                    $match = $template_id;
                    break;
                }
            }
        }

        self::$cache[$domain_id] = $match;

        return $match;
    }

    /**
     * Whether any rule covers this domain.
     *
     * Distinct from template_for() returning 0 only in intent: callers asking
     * this are deciding whether a design draws the page at all, not which.
     *
     * @param int $domain_id Domain post id.
     * @return bool
     */
    public static function matches(int $domain_id): bool
    {
        return self::template_for($domain_id) > 0;
    }

    /**
     * A domain's category ids, including the ancestors of each.
     *
     * A rule naming a parent category covers the domains filed under its
     * children: the tree is how a seller groups a catalogue, and a rule for
     * "Premium" that skipped "Premium → .com" would be a trap.
     *
     * @param int $domain_id Domain post id.
     * @return int[]
     */
    private static function terms_of(int $domain_id): array
    {
        if (! taxonomy_exists(DomainModel::TAXONOMY)) {
            return array();
        }

        $terms = wp_get_object_terms($domain_id, DomainModel::TAXONOMY, array('fields' => 'ids'));

        if (is_wp_error($terms) || empty($terms)) {
            return array();
        }

        $ids = array_map('intval', $terms);

        foreach ($ids as $term_id) {
            $ancestors = get_ancestors($term_id, DomainModel::TAXONOMY, 'taxonomy');

            if (! empty($ancestors)) {
                $ids = array_merge($ids, array_map('intval', $ancestors));
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * A stored multi-select value as a list of ints.
     *
     * The editor stores these as arrays of strings; an older single-select row
     * may have stored a bare scalar.
     *
     * @param mixed $value Stored field value.
     * @return int[]
     */
    private static function ids($value): array
    {
        if (! is_array($value)) {
            $value = ($value === '' || $value === null) ? array() : array($value);
        }

        return array_values(array_filter(array_map('intval', $value)));
    }

    /**
     * Whether a stored rule is one this build applies: "All domains" (a row
     * saved without a mode is one too, as the matcher has always read it).
     *
     * @param mixed $rule Stored rule row.
     * @return bool
     */
    public static function is_free_rule($rule): bool
    {
        return is_array($rule) && (string) ($rule[self::ROW_MODE] ?? self::MODE_ALL) === self::MODE_ALL;
    }

    /**
     * The stored rules this build applies, in order.
     *
     * @return array<int,array>
     */
    public static function applicable(): array
    {
        return array_values(array_filter(self::all(), array(__CLASS__, 'is_free_rule')));
    }

    /**
     * Stored rules kept for Pro (by category or by domain) that this build
     * does not apply.
     *
     * @return array<int,array>
     */
    public static function held(): array
    {
        return array_values(array_filter(self::all(), static function ($rule) {
            return is_array($rule) && ! self::is_free_rule($rule);
        }));
    }

    /**
     * Drop the request cache. Needed after rules or terms are written.
     *
     * @return void
     */
    public static function flush(): void
    {
        self::$cache = array();
    }
}
