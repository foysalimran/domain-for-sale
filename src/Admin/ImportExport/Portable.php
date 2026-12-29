<?php

/**
 * Translation between what the database stores and what an export file can
 * carry across sites.
 *
 * Several option keys hold post ids or term ids — `selected_domain`,
 * `recommended_domains`, `domain_categories`, `recommended_categories`. Those
 * numbers mean nothing on another site: id 2223 is a domain here and a media
 * attachment there. Writing them into an export produces a file that appears to
 * import cleanly and silently points every template at the wrong thing.
 *
 * So every id crossing the file boundary is converted to the stable name behind
 * it — a domain name, a category path such as "Tech > Startups" — and converted
 * back on the way in, creating any category the target site is missing.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/src/Admin
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\ImportExport;

use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\DomainRegistry;

if (! defined('ABSPATH')) {
    die;
}

/**
 * Converts id-bearing option values to portable references and back.
 */
class Portable
{
    /**
     * Separator between a category and its parent in an exported path.
     *
     * Spaced so it reads naturally in a spreadsheet cell and cannot be confused
     * with a ">" inside a category name.
     */
    const PATH_SEP = ' > ';

    /**
     * The option keys holding domain post ids, and whether each is a list.
     *
     * Kept in one place so export and import cannot disagree about which keys
     * need translating — a mismatch there is exactly the silent-corruption case
     * this class exists to prevent.
     *
     * @var array<string,bool> option key => is a list of ids
     */
    const DOMAIN_ID_KEYS = array(
        DomainModel::SELECTED_DOMAIN_KEY => false,
        'recommended_domains'            => true,
    );

    /**
     * The option keys holding `domain_category` term ids. Always lists.
     *
     * @var string[]
     */
    const TERM_ID_KEYS = array(
        'domain_categories',
        'recommended_categories',
    );

    // ─── Categories ─────────────────────────────────────────────────────────

    /**
     * The full path of a term, parents first.
     *
     * A bare name stopped being a unique handle when the taxonomy became
     * hierarchical: two "Startups" under different parents are different
     * categories, and matching on the name alone would merge them on import.
     *
     * @param int $term_id Term to describe.
     * @return string e.g. "Tech > Startups", or '' when the term is gone.
     */
    public static function term_path(int $term_id): string
    {
        $term = get_term($term_id, DomainModel::TAXONOMY);
        if (! $term || is_wp_error($term)) {
            return '';
        }

        $names = array($term->name);
        foreach (get_ancestors($term_id, DomainModel::TAXONOMY, 'taxonomy') as $ancestor_id) {
            $ancestor = get_term($ancestor_id, DomainModel::TAXONOMY);
            if ($ancestor && ! is_wp_error($ancestor)) {
                // get_ancestors() returns nearest parent first, so each one is
                // prepended to build the path root-first.
                array_unshift($names, $ancestor->name);
            }
        }

        return implode(self::PATH_SEP, $names);
    }

    /**
     * The category paths actually assigned to a post.
     *
     * Read from the taxonomy rather than the options blob: the blob is a mirror
     * written on save, and an export has to reflect what the site really has —
     * including terms assigned by an importer or by WP-CLI that never went
     * through the editor.
     *
     * @param int $post_id Domain or template.
     * @return string[]
     */
    public static function post_category_paths(int $post_id): array
    {
        $term_ids = wp_get_object_terms($post_id, DomainModel::TAXONOMY, array('fields' => 'ids'));
        if (is_wp_error($term_ids)) {
            return array();
        }

        return self::term_paths($term_ids);
    }

    /**
     * Map a list of term ids to their paths, dropping any that no longer exist.
     *
     * @param array $term_ids Term ids (or paths already — passed through).
     * @return string[]
     */
    public static function term_paths(array $term_ids): array
    {
        $paths = array();

        foreach ($term_ids as $value) {
            // A non-numeric value is already a name or path — from an older
            // stored blob, or a file being re-exported. Keep it as-is.
            if (! is_numeric($value)) {
                $name = trim((string) $value);
                if ('' !== $name) {
                    $paths[] = $name;
                }
                continue;
            }

            $path = self::term_path((int) $value);
            if ('' !== $path) {
                $paths[] = $path;
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Resolve exported paths back to term ids, creating whatever is missing.
     *
     * Each level is created under the one before it, so importing
     * "Tech > Startups" onto a site with neither term produces the same two-level
     * shape it had on the source site rather than two unrelated top-level
     * categories.
     *
     * @param array $paths Paths, names, or ids.
     * @return int[] Term ids, in the order given.
     */
    public static function resolve_paths(array $paths): array
    {
        $ids = array();

        foreach ($paths as $value) {
            // Already an id (a same-site re-import, or a hand-edited file).
            if (is_numeric($value)) {
                $ids[] = (int) $value;
                continue;
            }

            $path = trim((string) $value);
            if ('' === $path) {
                continue;
            }

            $parent = 0;
            foreach (explode('>', $path) as $segment) {
                $name = trim($segment);
                if ('' === $name) {
                    continue;
                }

                $parent = self::term_id_for($name, $parent);
                if (0 === $parent) {
                    // Creation failed; abandon this path rather than attaching
                    // the remaining segments to the wrong parent.
                    break;
                }
            }

            if ($parent) {
                $ids[] = $parent;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * The id of a category with this name under this parent, creating it if the
     * site does not have one.
     *
     * @param string $name   Category name.
     * @param int    $parent Parent term id, 0 for top level.
     * @return int Term id, or 0 when it could not be created.
     */
    private static function term_id_for(string $name, int $parent): int
    {
        // get_term_by('name') ignores the parent, so two same-named categories
        // under different parents would collide. Query the level explicitly.
        $existing = get_terms(
            array(
                'taxonomy'   => DomainModel::TAXONOMY,
                'name'       => $name,
                'parent'     => $parent,
                'hide_empty' => false,
                'number'     => 1,
            )
        );

        if (! is_wp_error($existing) && ! empty($existing)) {
            return (int) $existing[0]->term_id;
        }

        $created = wp_insert_term($name, DomainModel::TAXONOMY, array('parent' => $parent));

        if (is_wp_error($created)) {
            // A race or a slug collision can still return the existing term id.
            $data = $created->get_error_data();
            return is_array($data) && isset($data['term_id']) ? (int) $data['term_id'] : 0;
        }

        return (int) $created['term_id'];
    }

    // ─── Domains ────────────────────────────────────────────────────────────

    /**
     * The domain name a domain post id stands for.
     *
     * The name is the domain's identity everywhere else in the plugin — offers
     * are keyed by it, the duplicate check is keyed by it — so it is the natural
     * portable reference.
     *
     * @param int $domain_id Domain post id.
     * @return string Domain name, or '' when the post is gone.
     */
    public static function domain_name(int $domain_id): string
    {
        if ($domain_id <= 0) {
            return '';
        }

        $options = get_post_meta($domain_id, DomainModel::DOMAIN_OPTIONS_KEY, true);
        if (is_array($options) && ! empty($options['domain_name'])) {
            return (string) $options['domain_name'];
        }

        // No name in the blob: fall back to the post title, which is what the
        // Domains list shows for such a record anyway.
        $post = get_post($domain_id);

        return $post ? (string) $post->post_title : '';
    }

    /**
     * Map domain ids to names, dropping any that no longer resolve.
     *
     * @param mixed $value A single id, or a list of them.
     * @return string[]
     */
    public static function domain_names($value): array
    {
        $names = array();

        foreach ((array) $value as $item) {
            if (! is_numeric($item)) {
                // Already a name (older blob, or a file being re-exported).
                $name = trim((string) $item);
                if ('' !== $name) {
                    $names[] = $name;
                }
                continue;
            }

            $name = self::domain_name((int) $item);
            if ('' !== $name) {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Resolve exported domain names back to post ids on this site.
     *
     * Names with no match here are dropped rather than guessed at: a template
     * pointing at nothing renders its fallback, whereas a template pointed at
     * the wrong domain advertises the wrong price.
     *
     * @param mixed $value A name, or a list of them.
     * @return int[]
     */
    public static function resolve_domain_names($value): array
    {
        $ids = array();

        foreach ((array) $value as $item) {
            if (is_numeric($item)) {
                $ids[] = (int) $item;
                continue;
            }

            $name = trim((string) $item);
            if ('' === $name) {
                continue;
            }

            $found = DomainRegistry::find($name);
            if ($found) {
                $ids[] = $found;
            }
        }

        return array_values(array_unique($ids));
    }

    // ─── Whole-blob conversion ──────────────────────────────────────────────

    /**
     * Rewrite every id-bearing key in an options blob into portable references,
     * ready to be written to a file.
     *
     * @param array $options    The stored options blob.
     * @param int   $post_id    The post it came from, for reading real terms.
     * @return array
     */
    public static function to_portable(array $options, int $post_id = 0): array
    {
        foreach (self::DOMAIN_ID_KEYS as $key => $is_list) {
            if (! array_key_exists($key, $options)) {
                continue;
            }

            $names = self::domain_names($options[$key]);
            $options[$key] = $is_list ? $names : (string) ($names ? $names[0] : '');
        }

        foreach (self::TERM_ID_KEYS as $key) {
            if (! array_key_exists($key, $options)) {
                continue;
            }

            $options[$key] = self::term_paths((array) $options[$key]);
        }

        // The post's real category assignments win over the blob's mirror copy,
        // which can lag behind terms set outside the editor.
        if ($post_id > 0 && array_key_exists('domain_categories', $options)) {
            $real = self::post_category_paths($post_id);
            if ($real) {
                $options['domain_categories'] = $real;
            }
        }

        return $options;
    }

    /**
     * Rewrite the portable references in an imported row back into local ids.
     *
     * @param array $options Options parsed from the import file.
     * @return array
     */
    public static function from_portable(array $options): array
    {
        foreach (self::DOMAIN_ID_KEYS as $key => $is_list) {
            if (! array_key_exists($key, $options)) {
                continue;
            }

            $ids = self::resolve_domain_names($options[$key]);
            $options[$key] = $is_list ? $ids : (int) ($ids ? $ids[0] : 0);
        }

        foreach (self::TERM_ID_KEYS as $key) {
            if (! array_key_exists($key, $options)) {
                continue;
            }

            $options[$key] = self::resolve_paths((array) $options[$key]);
        }

        return $options;
    }
}
