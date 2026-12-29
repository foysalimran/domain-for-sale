<?php

/**
 * The page an archive is printed into.
 *
 * Both archives — the domains catalogue and a single category — are the same
 * page with a different set of domains in it, so the theme scaffolding lives
 * here once and each template only decides what to render.
 *
 * Unlike the plugin's single-domain pages, this renders inside the theme's
 * header and footer without asking: an archive is a browsing page of the site,
 * not a landing page that stands in for one.
 *
 * Expects the calling template to have set:
 *
 * @var int    $dfs_archive_id      Id the listing markup is namespaced with.
 * @var array  $dfs_archive_options Options from DomainListingLoopHtml.
 * @var string $dfs_archive_title   The archive's title.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/public/template
 */

use ThemeAtelier\DomainForSale\Frontend\Helpers\DomainListingLoopHtml;
use ThemeAtelier\DomainForSale\Frontend\Templates\ThemeShell;

if (! defined('ABSPATH')) {
    exit;
}

$dfs_is_block_theme = ThemeShell::is_block_theme();

if ($dfs_is_block_theme) {
    // Both parts render before wp_head() — see ThemeShell::template_part().
    $dfs_header_html = ThemeShell::template_part('header');
    $dfs_footer_html = ThemeShell::template_part('footer');
?>
    <!doctype html>
    <html <?php language_attributes(); ?>>

    <head>
        <meta charset="<?php bloginfo('charset'); ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <?php wp_head(); ?>
    </head>

    <body <?php body_class(); ?>>
        <?php wp_body_open(); ?>
        <div class="wp-site-blocks">
            <?php
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup rendered by do_blocks().
            echo $dfs_header_html;
            ?>
        <?php
} else {
    get_header();
}

// The listing markup carries no width of its own — inside a shortcode it
// inherits the container of whatever page it was dropped into. An archive has
// no such page, so without this wrapper the cards run edge to edge and the
// heading sits flush against the viewport. Added here rather than in the
// listing templates so an embedded listing is not constrained twice.
?>
<div class="dfs-archive">
    <div class="dfs-archive__container">
        <?php
        DomainListingLoopHtml::domain_listing_html_show(
            $dfs_archive_id,
            $dfs_archive_options,
            $dfs_archive_title
        );
        ?>
    </div>
</div>
<?php

if ($dfs_is_block_theme) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup rendered by do_blocks().
    echo $dfs_footer_html;
    echo '</div>';
    wp_footer();
    echo '</body>';
    echo '</html>';
} else {
    get_footer();
}
