<?php

/**
 * The one place a domain gets rendered.
 *
 * A domain can appear in four places — its own URL, a shortcode embed, a page it
 * has replaced, and the admin preview — and each used to carry its own copy of
 * "which view, and which template preset". They drifted. This class resolves the
 * view through DomainModel::resolve_view() and dispatches to the right renderer,
 * so every placement answers those questions identically.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Frontend/Templates
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Frontend\Templates;

use ThemeAtelier\DomainForSale\Includes\DomainModel;

if (! defined('ABSPATH')) {
    exit;
}

class DomainView
{
    /**
     * Render a domain for a given placement.
     *
     * @param int    $domain_id Domain post id.
     * @param array  $options   The domain options blob.
     * @param string $context   One of DomainModel's VIEW_* constants.
     * @return void
     */
    public static function render(int $domain_id, array $options, string $context = DomainModel::VIEW_SINGLE): void
    {
        if (DomainModel::resolve_view($options, $context, $domain_id) === DomainModel::PAGE_GLOBAL) {
            GlobalSinglePage::render($domain_id, $options);
            return;
        }

        self::render_template($domain_id, $options);
    }

    /**
     * Render the template chosen in Page Options.
     *
     * Public because a caller that has already resolved which page to draw must
     * be able to draw it without this class resolving the question a second
     * time. A domain's own URL is that caller: DomainResolver::template_for_domain()
     * decides there, and asking resolve_view() again reads the *template's*
     * frozen view — which says `global` for any template built while the site
     * default was the global page, and would overrule the domain into a page it
     * did not ask for.
     *
     * @param int   $post_id Domain or template post id, whichever owns the
     *                       layout preset being drawn.
     * @param array $options The blob to render from.
     * @return void
     */
    public static function render_template(int $post_id, array $options): void
    {
        switch (self::preset($post_id, $options)) {
            // Layouts 02 and 03 ship with the pro plugin. A domain carried over
            // from pro still has the preset stored, so it is matched here and
            // answered with the layout this build does have, rather than being
            // left to fatal on a missing class or render an empty page.
            case 'layout_02':
            case 'layout_03':
                if (class_exists(Template_02::class) && self::preset($post_id, $options) === 'layout_02') {
                    Template_02::content($options);
                    break;
                }
                if (class_exists(Template_03::class) && self::preset($post_id, $options) === 'layout_03') {
                    Template_03::content($options, 'layout_03');
                    break;
                }
                Template_01::content($options);
                break;

            // Layout 01 is the schema default, and is also what an unset or
            // unrecognised preset falls back to — rendering nothing at all
            // would leave a blank page.
            default:
                Template_01::content($options);
                break;
        }
    }

    /**
     * The chosen template preset.
     *
     * "Choose Template" moved from the layouts blob into the options blob in
     * 3.5.0; the legacy location is still read for posts that predate that.
     *
     * @param int   $domain_id Domain post id.
     * @param array $options   The domain options blob.
     * @return string
     */
    public static function preset(int $domain_id, array $options): string
    {
        if (! empty($options['dfs_layout_preset'])) {
            return (string) $options['dfs_layout_preset'];
        }

        $layouts = get_post_meta($domain_id, 'dfs_layouts', true);

        return (is_array($layouts) && ! empty($layouts['dfs_layout_preset']))
            ? (string) $layouts['dfs_layout_preset']
            : 'layout_01';
    }
}
