<?php

/**
 * The domain's logo.
 *
 * The logo has moved twice. It began as a `domain_logo` field on the template's
 * options blob; 3.6.0 removed the field and copied the image into the post's
 * featured image; 3.7.0 brings the field back, but on the domain, where it
 * belongs — the mark identifies the domain, not the layout drawing it, and the
 * same domain rendered through two templates should not show two logos.
 *
 * That leaves three places a real install's logo might be sitting, and this
 * class is the one that knows about all of them:
 *
 *   1. `domain_logo` on the domain's own blob — where 3.7.0 puts it;
 *   2. the domain post's featured image — the 3.6.0 location, kept in step so
 *      themes, feeds and anything else reading the thumbnail keep working;
 *   3. `domain_logo` on the legacy template blob — sites that never ran 3.6.0.
 *
 * Reads consult all three in that order; writes keep the first two in step.
 * Nothing is ever deleted from the legacy blob.
 *
 * @package domain-for-sale
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Includes;

if (! defined('ABSPATH')) {
    die;
}

final class DomainLogo
{
    /**
     * Normalize whatever a logo field holds into an attachment id.
     *
     * The media field round-trips `['id' => .., 'url' => ..]`, older data is a
     * bare id, and hand-edited data has been seen as a numeric string.
     *
     * @param mixed $value Raw stored value.
     * @return int 0 when there is nothing usable.
     */
    public static function attachment_id($value): int
    {
        if (is_array($value)) {
            return (int) ($value['id'] ?? 0);
        }

        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * The logo for a domain post, as an attachment id.
     *
     * @param int   $domain_id Domain post id.
     * @param array $options   The domain's options blob, when already loaded.
     * @return int 0 when the domain has no logo.
     */
    public static function for_domain(int $domain_id, array $options = array()): int
    {
        if ($domain_id <= 0) {
            return 0;
        }

        if (empty($options)) {
            $options = DomainResolver::domain_options($domain_id);
        }

        $id = self::attachment_id($options['domain_logo'] ?? null);
        if ($id > 0) {
            return $id;
        }

        // Falls back to the featured image, which is where 3.6.0 left the logo
        // of every install that upgraded through it.
        return (int) get_post_thumbnail_id($domain_id);
    }

    /**
     * The logo a template should render.
     *
     * Follows the selected domain when there is one, and otherwise reads the
     * template's own legacy blob — including the pre-3.6.0 `domain_logo` key on
     * sites that never ran that migration.
     *
     * @param int   $template_id Template post id.
     * @param array $merged      The merged options, when already resolved.
     * @return int 0 when there is no logo anywhere.
     */
    public static function for_template(int $template_id, array $merged = array()): int
    {
        $domain_id = DomainResolver::domain_id_for_template($template_id);

        if ($domain_id > 0) {
            $id = self::for_domain($domain_id);
            if ($id > 0) {
                return $id;
            }
        }

        if (empty($merged)) {
            $merged = DomainResolver::merged_for_template($template_id);
        }

        $id = self::attachment_id($merged['domain_logo'] ?? null);
        if ($id > 0) {
            return $id;
        }

        return (int) get_post_thumbnail_id($template_id);
    }

    /**
     * Keep a domain's blob and featured image in step on save.
     *
     * Removing the logo in the editor clears the featured image too — the two
     * are one control as far as the seller is concerned, and leaving a stale
     * thumbnail behind would put the logo back on next render.
     *
     * @param int   $domain_id Domain post id.
     * @param array $options   The domain's just-saved options blob.
     * @return void
     */
    public static function sync(int $domain_id, array $options): void
    {
        if ($domain_id <= 0) {
            return;
        }

        // Absent key means this save did not carry the field at all (a partial
        // update), which is not the same as the seller clearing it.
        if (! array_key_exists('domain_logo', $options)) {
            return;
        }

        $id = self::attachment_id($options['domain_logo']);

        if ($id > 0) {
            set_post_thumbnail($domain_id, $id);
            return;
        }

        delete_post_thumbnail($domain_id);
    }
}
