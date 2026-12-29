<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
use ThemeAtelier\DomainForSale\Frontend\Helpers\DomainListingLoopHtml;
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

            $listing_id               = get_the_ID();
            $section_title            = get_the_title($listing_id);
            $listing_template_options = get_post_meta($listing_id, 'listing_template_options', true);

            if (! empty($listing_template_options)) {
                DomainListingLoopHtml::domain_listing_html_show($listing_id, $listing_template_options, $section_title);
            }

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
