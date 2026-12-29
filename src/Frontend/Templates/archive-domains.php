<?php

/**
 * Domains archive.
 *
 * Every domain on the site, at /domains/ — the catalogue page a site otherwise
 * has to build by hand out of a listing. Same cards, filter bar, sorting and
 * pagination the [domain_listing] shortcode prints, styled from a real listing
 * (see DomainListingLoopHtml::archive_options).
 *
 * Can be overridden by copying it to
 * yourtheme/domain-for-sale/templates/archive-domains.php
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/public/template
 */

use ThemeAtelier\DomainForSale\Frontend\Helpers\DomainListingLoopHtml;
use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Includes\DomainModel;

if (! defined('ABSPATH')) {
    exit;
}

$dfs_post_type = get_post_type_object(DomainModel::POST_TYPE);
$dfs_heading   = $dfs_post_type ? $dfs_post_type->labels->name : esc_html__('Domains', 'domain-for-sale');

/**
 * The heading and lede above the domains archive.
 *
 * The post type's plural label by default — whatever the site already calls
 * these — and no lede, since there is no per-archive text to draw one from.
 */
$dfs_heading = (string) apply_filters('domain_for_sale_domain_archive_heading', $dfs_heading);
$dfs_intro   = (string) apply_filters('domain_for_sale_domain_archive_intro', '');

// 0, not a post id: the archive is the whole catalogue and has no listing post
// behind it, so nothing else on the page can claim the same namespace.
$dfs_archive_id      = 0;
$dfs_archive_options = DomainListingLoopHtml::archive_options($dfs_heading, $dfs_intro);
$dfs_archive_title   = $dfs_heading;

require Helpers::dfs_locate_template('archive-shell.php');
