<?php

/**
 * Grid view.
 *
 * Grid and list share one shell — the layout is a class on the results
 * container, not a different document — so this file only resolves the
 * shared template and hands off.
 *
 * @var array $listing The listing context built by DomainListingLoopHtml.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/public/template
 */

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if (!defined('ABSPATH')) {
    exit;
}

require Helpers::dfs_locate_template('Template_listing.php');
