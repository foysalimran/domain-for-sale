<?php

/**
 * The one place that answers "does this domain already exist?".
 *
 * Manual creation, edits, CSV imports and the bundled sample import all ask the
 * same question, and they have to get the same answer — a name blocked in the
 * editor but accepted by an import is worse than no check at all. So the
 * comparison lives here rather than being re-derived per call site.
 *
 * @package domain-for-sale
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Includes;

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if (! defined('ABSPATH')) {
    die;
}

class DomainRegistry
{
    /**
     * name => post id, built once per request.
     *
     * @var array<string,int>|null
     */
    private static $index = null;

    /**
     * Reduce a domain to the form two entries are compared in.
     *
     * "  WWW.Example.COM/ " and "https://example.com" are the same domain, and
     * a duplicate check that says otherwise is not worth having. Delegates to
     * the same normaliser the front end displays through, so what a seller sees
     * and what is compared cannot diverge.
     *
     * @param string $domain Raw domain name.
     * @return string '' when nothing usable is left.
     */
    public static function normalize(string $domain): string
    {
        $normalized = Helpers::normalize_domain_name($domain);

        // normalize_domain_name() strips the scheme, path and any leading www.
        // Lower-casing here makes the match case-insensitive for every TLD,
        // since a host is case-insensitive by definition.
        return strtolower(trim($normalized));
    }

    /**
     * The post type that owns domain identity on this site.
     *
     * A name has to be unique among domains, and which posts *are* the domains
     * changes at migration. Before it, a `dfs_template` is the domain and holds
     * the name; after it, the `dfs_domain` records do, and every one of them
     * shares a name with the template it was copied from. Indexing both would
     * therefore report every migrated domain as a duplicate of itself, so the
     * index tracks exactly one side at a time.
     *
     * @return string
     */
    public static function source_post_type(): string
    {
        return DomainModel::migration_complete()
            ? DomainModel::POST_TYPE
            : DomainModel::TEMPLATE_POST_TYPE;
    }

    /**
     * Every domain name in use, normalized, mapped to the post holding it.
     *
     * Built in one pass and cached for the request, so importing a thousand
     * rows costs one query rather than a lookup per row.
     *
     * @return array<string,int>
     */
    public static function index(): array
    {
        if (null !== self::$index) {
            return self::$index;
        }

        $post_type = self::source_post_type();

        $ids = get_posts(array(
            'post_type'        => $post_type,
            'post_status'      => array('publish', 'draft', 'pending', 'private', 'future'),
            'posts_per_page'   => -1,
            'fields'           => 'ids',
            'no_found_rows'    => true,
            'suppress_filters' => false,
        ));

        $meta_key = $post_type === DomainModel::POST_TYPE
            ? DomainModel::DOMAIN_OPTIONS_KEY
            : DomainModel::OPTIONS_KEY;

        $index = array();
        foreach ($ids as $id) {
            $options = get_post_meta((int) $id, $meta_key, true);
            $options = is_array($options) ? $options : array();
            $name    = self::normalize((string) ($options['domain_name'] ?? ''));

            // First writer wins, so the oldest post stays the canonical owner
            // of a name if duplicates already exist from before this check.
            if ('' !== $name && ! isset($index[$name])) {
                $index[$name] = (int) $id;
            }
        }

        self::$index = $index;

        return self::$index;
    }

    /**
     * The post already using a domain name, or 0.
     *
     * @param string $domain    Raw domain name.
     * @param int    $exclude_id A post allowed to keep its own name (the one
     *                           being edited), so saving without renaming is
     *                           never reported as a conflict.
     * @return int
     */
    public static function find(string $domain, int $exclude_id = 0): int
    {
        $name = self::normalize($domain);
        if ('' === $name) {
            return 0;
        }

        $found = self::index()[$name] ?? 0;

        return ($found && $found !== $exclude_id) ? $found : 0;
    }

    /**
     * Whether a name is already taken by a different domain.
     *
     * @param string $domain     Raw domain name.
     * @param int    $exclude_id Post allowed to keep its own name.
     * @return bool
     */
    public static function exists(string $domain, int $exclude_id = 0): bool
    {
        return self::find($domain, $exclude_id) > 0;
    }

    /**
     * Record a name as taken without rebuilding the index.
     *
     * An import creates rows in a loop; without this the index would be stale
     * for the rest of the batch and a file listing the same domain twice would
     * import it twice.
     *
     * @param string $domain Raw domain name.
     * @param int    $id     Post now holding it.
     * @return void
     */
    public static function remember(string $domain, int $id): void
    {
        $name = self::normalize($domain);
        if ('' === $name) {
            return;
        }

        self::index();
        self::$index[$name] = $id;
    }

    /**
     * Drop a name from the index (the post was deleted or renamed).
     *
     * @param string $domain Raw domain name.
     * @return void
     */
    public static function forget(string $domain): void
    {
        $name = self::normalize($domain);
        if ('' === $name) {
            return;
        }

        self::index();
        unset(self::$index[$name]);
    }

    /**
     * Discard the cache. Only needed when something outside this class has
     * changed domain names mid-request.
     *
     * @return void
     */
    public static function flush(): void
    {
        self::$index = null;
    }

    /**
     * The message shown when a name is rejected.
     *
     * @return string
     */
    public static function duplicate_message(): string
    {
        return __('This domain already exists. Please use a unique domain name.', 'domain-for-sale');
    }
}
