<?php

/**
 *  Carousel view
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/public/template
 */

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if (!defined('ABSPATH')) {
    exit;
}
?>

<div id="domain_listing_<?php echo esc_attr($listing_gl_id); ?>" class="<?php self::domain_listing_wrapper_classes($listing_template_options, $listing_layout_preset, $listing_gl_id); ?>">
    <div class="domain_listing" style="<?php echo esc_attr($item_style_var) ?>">
        <div class="ta-row dfs_domains">
            <?php self::domain_listing_get_posts($listing_template_options, $listing_layout_preset, $domain_listing_posts, $listing_gl_id, $price_currency); ?>
        </div>
        <div class="ta-row">
            <div class="ta-col-xs-1">
                <div class="dfs-pagination">
                    <?php require Helpers::dfs_locate_template('pagination.php'); ?>
                </div>
            </div>
        </div>
    </div>
</div>