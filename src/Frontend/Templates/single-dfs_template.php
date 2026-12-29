<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
use ThemeAtelier\DomainForSale\Frontend\Templates\DomainView;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Frontend\Templates\ThemeShell;

$single_page_header_footer = ThemeShell::show_header_footer();

if ($single_page_header_footer) {
    $is_block_theme = ThemeShell::is_block_theme();

    if ($is_block_theme) {
        // Both parts render before wp_head() — see ThemeShell::template_part().
        $dfs_header_html = ThemeShell::template_part('header');
        $dfs_footer_html = ThemeShell::template_part('footer');
?>
        <!doctype html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <?php wp_head(); ?>
        </head>

        <body <?php body_class(); ?>>
            <?php wp_body_open(); ?>
            <div class="wp-site-blocks">
            <?php
            echo $dfs_header_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup rendered by do_blocks().
        } else {
            get_header();
        }
    } else {
            ?>

            <!DOCTYPE html>
            <html <?php language_attributes(); ?>>

            <head>
                <meta charset="<?php bloginfo('charset'); ?>">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <?php wp_head(); ?>
            </head>

            <body>
            <?php
        }

        while (have_posts()) : the_post();

            $dfs_id  = get_the_ID();
            $template_options  = \ThemeAtelier\DomainForSale\Includes\DomainResolver::merged_for_template((int) $dfs_id);

            // The domain's own URL, so it follows the view frozen for it when
            // "Single page display" was removed — unless the admin preview has
            // pinned one.
            DomainView::render((int) $dfs_id, $template_options, DomainModel::VIEW_SINGLE);

        endwhile;

        if ($single_page_header_footer) {
            if ($is_block_theme) {
                echo $dfs_footer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup rendered by do_blocks().
                echo '</div>';
                wp_footer();
                echo '</body>';
                echo '</html>';
            } else {
                get_footer();
            }
        } else {
            wp_footer();
            ?>
            </body>

            </html>
        <?php
        }
