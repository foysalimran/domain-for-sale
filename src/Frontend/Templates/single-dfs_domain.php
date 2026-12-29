<?php

/**
 * A domain's own single page — the default landing page every `dfs_domain`
 * gets at /domain/{slug}/ without a bespoke `dfs_template` pointed at it.
 * Mirrors single-dfs_template.php, reading the domain's own options blob
 * instead of a template's merged one.
 */

if (! defined('ABSPATH')) {
    exit;
}
use ThemeAtelier\DomainForSale\Frontend\Templates\DomainView;
use ThemeAtelier\DomainForSale\Frontend\Templates\GlobalSinglePage;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\DomainResolver;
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

            $domain_id = (int) get_the_ID();

            // A template designed to draw this domain owns the page when one
            // exists. It usually shares this exact slug, which is why the
            // request landed on the domain at all (see dfs_route_domain_slug()),
            // and rendering the domain's own blob here would drop every field
            // the template owns — sale title, offer tag, contact block, colours,
            // background — none of which a domain record carries.
            $template_id = DomainResolver::template_for_domain($domain_id);

            // The admin preview may still pin a view; nothing else overrules
            // the domain's own choice here.
            if (DomainModel::preview_view() === DomainModel::PAGE_GLOBAL) {
                $template_id = 0;
            }

            if ($template_id > 0) {
                // Drawn directly, not through DomainView::render(): that would
                // resolve the view a second time and read the *template's*
                // frozen answer, which says `global` for every template built
                // while the site default was the global page — overruling the
                // domain into the page it just said it did not want.
                DomainView::render_template(
                    $template_id,
                    DomainResolver::merged_for_template($template_id)
                );
            } else {
                // No template draws this domain, so the global page is the only
                // page it has. Rendered directly rather than through DomainView,
                // which would resolve the view a second time and could still
                // answer PAGE_TEMPLATE — from a frozen answer left by a template
                // since deleted. A layout handed a domain blob renders an empty
                // hero: sale title, sale content and the contact block are
                // template fields, and a domain record has never carried them.
                GlobalSinglePage::render(
                    $domain_id,
                    DomainResolver::domain_options($domain_id)
                );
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
