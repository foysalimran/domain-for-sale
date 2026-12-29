<?php

/**
 * The buyer-facing filter bar.
 *
 * Search and sort sit on one compact row.
 *
 * Pro adds the rest: a labelled panel of single-select facet groups (sale
 * status, sale type, extension, category, featured, price band, character
 * length) behind a "Filters" button, and a grid/list toggle beside the sort
 * dropdown. Neither is rendered here.
 *
 * This template can be overridden by copying it to
 * yourtheme/domain-for-sale/templates/filter-bar.php
 *
 * @var array $listing     The listing context built by DomainListingLoopHtml.
 * @var array $dfs_config  The client config for this listing.
 * @var array $dfs_options The listing options blob.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/public/template
 */

use ThemeAtelier\DomainForSale\Includes\ListingModel;

if (! defined('ABSPATH')) {
    exit;
}

$dfs_facets = $listing['facets'];

// Pro renders the grouped facets below the compact row, as a panel behind a
// "Filters" button, in either chip or dropdown form. The panel is a Pro
// feature: ListingModel::enabled_filters() yields nothing but `search` in this
// build, so there is never a group to draw and the toggle, the panel and the
// `filter_display` choice that styles it are all absent.
//
// Search is not part of that panel — it sits on the compact row below, beside
// sort and the result count, and is unaffected.

if (! $dfs_facets && ! $dfs_config['showSort'] && ! $dfs_config['allowLayout']) {
    return;
}
?>

<div class="dfs_filter_bar" data-dfs-filters>
    <div class="dfs_filter_row">

        <?php if (isset($dfs_facets['search'])) : ?>
            <div class="dfs_filter_search">
                <svg class="dfs_search_icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <circle cx="11" cy="11" r="7"></circle>
                    <path d="m20 20-3.5-3.5"></path>
                </svg>
                <input type="search" class="dfs_control" data-dfs-search
                    placeholder="<?php esc_attr_e('Search domain name or description', 'domain-for-sale'); ?>"
                    aria-label="<?php esc_attr_e('Search domains', 'domain-for-sale'); ?>">
            </div>
        <?php endif; ?>

        <?php if ($dfs_config['showSort']) : ?>
            <label class="dfs_filter_sort">
                <span class="dfs_filter_sort_label"><?php esc_html_e('Sort', 'domain-for-sale'); ?></span>
                <select class="dfs_control" data-dfs-sort aria-label="<?php esc_attr_e('Sort domains', 'domain-for-sale'); ?>">
                    <?php foreach (ListingModel::sort_options() as $dfs_sort_key => $dfs_sort_label) : ?>
                        <option value="<?php echo esc_attr($dfs_sort_key); ?>" <?php selected($dfs_config['sort'], $dfs_sort_key); ?>>
                            <?php echo esc_html($dfs_sort_label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>

        <?php
        // Pro prints a grid/list toggle here. Layout switching ships with Pro;
        // the listing's opening layout does not, so a Free listing still honours
        // its seller's "Default layout" — it simply cannot be changed from the
        // page. `allowLayout` is false in this build either way.
        ?>
    </div>

    <?php if ($dfs_config['showCount']) : ?>
        <p class="dfs_result_count" data-dfs-count aria-live="polite"></p>
    <?php endif; ?>
</div>
