<?php

/**
 * The active theme's page around the plugin's own templates.
 *
 * The plugin's single and archive templates replace the theme's template
 * outright, so they have to draw the theme's header and footer themselves.
 * Each template used to carry its own copy of that, and every copy rendered a
 * block theme's template parts after wp_head() — too late for the layout and
 * block styles those parts collect while rendering, so the header and footer
 * printed without their flex rules and with navigation styles landing in the
 * footer. The answers live here once so the templates cannot drift again.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Frontend/Templates
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Frontend\Templates;

if (! defined('ABSPATH')) {
    exit;
}

class ThemeShell
{
    /**
     * Whether a single page should sit inside the theme's header and footer.
     *
     * Falls back to true, the schema default the settings screen shows, so a
     * site that has never saved settings gets the page it is told it has.
     *
     * @return bool
     */
    public static function show_header_footer(): bool
    {
        // Admin preview (dfs_preview=1): render only the plugin's output — no
        // theme header/footer — so the iframe shows the exact frontend page.
        // Read-only display toggle (no state change), so no nonce is required.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET['dfs_preview'])) {
            return false;
        }

        $options = get_option('dfs-opt');

        return (bool) (is_array($options) && array_key_exists('single_page_header_footer', $options)
            ? $options['single_page_header_footer']
            : true);
    }

    /**
     * Whether the active theme is a block theme.
     *
     * @return bool
     */
    public static function is_block_theme(): bool
    {
        global $wp_version;

        return version_compare($wp_version, '5.9', '>=')
            && function_exists('wp_is_block_theme')
            && wp_is_block_theme();
    }

    /**
     * Render one of a block theme's template parts.
     *
     * Must be called before wp_head(), as core's template-canvas.php renders
     * the whole template first: layout and spacing supports, and the styles of
     * blocks loaded on demand, are collected while blocks render and printed
     * by wp_head(). Rendered after it, they are dropped or printed late.
     *
     * @param string $area 'header' or 'footer'.
     * @return string
     */
    public static function template_part(string $area): string
    {
        // get_stylesheet(), not the theme's TextDomain: the template-part block
        // only resolves parts for the active stylesheet, and a child theme's
        // text domain need not match its directory.
        $attributes = array(
            'slug'      => $area,
            'theme'     => get_stylesheet(),
            'tagName'   => $area,
            'className' => 'site-' . $area,
            'layout'    => array('inherit' => true),
        );

        return do_blocks('<!-- wp:template-part ' . wp_json_encode($attributes) . ' /-->');
    }
}
