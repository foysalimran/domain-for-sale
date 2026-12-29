<?php

/**
 * The listing shell: heading, filter bar, cards and pagination.
 *
 * Resolved through Template_grid.php. Can be overridden by copying it to
 * yourtheme/domain-for-sale/templates/Template_listing.php
 *
 * @var array $listing The listing context built by DomainListingLoopHtml.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/public/template
 */

use ThemeAtelier\DomainForSale\Frontend\Helpers\DomainListingLoopHtml;
use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Includes\ListingModel;

if (! defined('ABSPATH')) {
    exit;
}

$dfs_options  = $listing['options'];
$dfs_heading  = trim((string) ListingModel::option($dfs_options, 'listing_heading'));
$dfs_intro    = trim((string) ListingModel::option($dfs_options, 'listing_intro'));
// Buyer controls → Default layout, always. Layout switching only decides
// whether the visitor may change it afterwards.
$dfs_layout   = 'list' === $listing['default_layout'] ? 'list' : 'grid';
$dfs_wrap_id  = 'domain_listing_' . $listing['id'];

// Everything the client script needs to filter, sort and page this listing.
// Printed as JSON rather than a pile of data-* attributes because the facet
// choices and sort labels are structured data, not flat strings.
$dfs_config = array(
    'id'          => $listing['id'],
    'total'       => $listing['total'],
    'perPage'     => $listing['paginate'] ? $listing['per_page'] : 0,
    'layout'      => $dfs_layout,
    'allowLayout' => ! empty($listing['layout_switch']),
    // Read through the model rather than off the stored flag: layout switching
    // and the result count ship with Pro, and a listing carried over from Pro
    // still has both switched on in its blob.
    'showCount'   => ListingModel::result_count_enabled($dfs_options)
        && ListingModel::flag($dfs_options, 'show_result_count'),
    'showSort'    => ListingModel::flag($dfs_options, 'show_sort'),
    // Not read from `default_sort`: the opening order ships with Pro, so a
    // listing configured there does not carry its choice over to this build.
    // The dropdown still offers all seven orders to the visitor.
    'sort'        => ListingModel::opening_sort($dfs_options),
    'facets'      => $listing['facets'],
    'i18n'        => array(
        /* translators: 1: number of matching domains, 2: total number of domains. */
        'count'    => esc_html__('Showing %1$s of %2$s domains', 'domain-for-sale'),
        'empty'    => esc_html__('No domains match these filters.', 'domain-for-sale'),
        'prev'     => esc_html__('Previous', 'domain-for-sale'),
        'next'     => esc_html__('Next', 'domain-for-sale'),
    ),
);
?>

<div id="<?php echo esc_attr($dfs_wrap_id); ?>"
    class="<?php DomainListingLoopHtml::domain_listing_wrapper_classes($dfs_options, $listing['layout'], $listing['id'], ' domain_listing_same_height'); ?>">

    <?php
    // The client script only takes over when the filter bar is on. Without the
    // gate it would re-paginate the single page the server already sliced.
    $dfs_client = $listing['filter_bar']
        ? ' data-dfs-listing="' . esc_attr(wp_json_encode($dfs_config)) . '"'
        : '';
    ?>
    <div class="domain_listing dfs_listing dfs_listing--<?php echo esc_attr($listing['preset']); ?>"
        <?php echo $dfs_client; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() above. ?>
        style="<?php echo esc_attr($listing['style_vars']); ?>">

        <?php if ('' !== $dfs_heading || '' !== $dfs_intro) : ?>
            <header class="dfs_listing_intro">
                <?php if ('' !== $dfs_heading) : ?>
                    <h2 class="dfs_listing_heading"><?php echo esc_html($dfs_heading); ?></h2>
                <?php endif; ?>
                <?php if ('' !== $dfs_intro) : ?>
                    <p class="dfs_listing_lede"><?php echo esc_html($dfs_intro); ?></p>
                <?php endif; ?>
            </header>
        <?php endif; ?>

        <?php
        if ($listing['filter_bar']) {
            require Helpers::dfs_locate_template('filter-bar.php');
        }
        ?>

        <div class="dfs_domains dfs_domains--<?php echo esc_attr($dfs_layout); ?>" data-dfs-results>
            <?php DomainListingLoopHtml::render_cards($listing); ?>
        </div>

        <?php if ($listing['filter_bar']) : ?>
            <p class="dfs_listing_empty" data-dfs-empty hidden>
                <?php echo esc_html($dfs_config['i18n']['empty']); ?>
            </p>
        <?php endif; ?>

        <div class="dfs-pagination" data-dfs-pagination>
            <?php
            // Server-rendered pager, used only when the filter bar is off — with
            // it on the client owns paging (see DomainListingLoopHtml).
            if (! $listing['filter_bar']) {
                $show_domain_pagination   = $listing['paginate'];
                $listing_gl_id            = $listing['id'];
                $listing_template_options = $dfs_options;
                $domain_found             = $listing['total'];
                require Helpers::dfs_locate_template('pagination.php');
            }
            ?>
        </div>
    </div>
</div>
