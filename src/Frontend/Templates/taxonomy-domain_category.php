<?php

/**
 * Category archive.
 *
 * The public page behind a domain category: every domain filed under the term,
 * rendered with the same cards, filter bar and pagination the [domain_listing]
 * shortcode prints. The options come from a real listing (see
 * DomainListingLoopHtml::category_archive_options), so an archive looks like
 * the site's listings rather than like a second, separately styled screen.
 *
 * Can be overridden by copying it to
 * yourtheme/domain-for-sale/templates/taxonomy-domain_category.php
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/public/template
 */

use ThemeAtelier\DomainForSale\Frontend\Helpers\DomainListingLoopHtml;
use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if (! defined('ABSPATH')) {
    exit;
}

$dfs_term = get_queried_object();

if (! $dfs_term instanceof WP_Term) {
    return;
}

// The term id doubles as the listing id: it is what makes the wrapper id, the
// client script's config and the `paged<id>` query arg unique on the page, and
// an archive has no listing post of its own to borrow one from.
$dfs_archive_id      = (int) $dfs_term->term_id;
$dfs_archive_options = DomainListingLoopHtml::category_archive_options($dfs_term);
$dfs_archive_title   = $dfs_term->name;

require Helpers::dfs_locate_template('archive-shell.php');
