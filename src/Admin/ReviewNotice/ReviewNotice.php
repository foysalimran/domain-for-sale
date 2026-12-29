<?php

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Helpers
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\ReviewNotice;

if (! defined('ABSPATH')) {
    exit; // Direct access is not allowed.
}

/**
 * The Helpers class to manage all public facing stuffs.
 *
 * @since 1.0.0
 */
class ReviewNotice
{
    public function __construct()
    {
        add_action('admin_notices', [$this, 'display_admin_notice']);
        add_action('wp_ajax_domain-for-sale-never-show-review-notice', [$this, 'dismiss_review_notice']);
    }
    public function display_admin_notice()
    {
        // Show only to Admins.
        if (! current_user_can('manage_options')) {
            return;
        }

        // Variable default value.
        $review = get_option('domain_for_sale_review_notice_dismiss');
        $time   = time();
        $load   = false;

        if (! $review) {
            $review = array(
                'time'      => $time,
                'dismissed' => false,
            );
            add_option('domain_for_sale_review_notice_dismiss', $review);
        } else {
            // Check if it has been dismissed or not.
            if ((isset($review['dismissed']) && ! $review['dismissed']) && (isset($review['time']) && (($review['time'] + (DAY_IN_SECONDS * 3)) <= $time))) {
                $load = true;
            }
        }

        // If we cannot load, return early.
        if (! $load) {
            return;
        }
?>
        <div id="domain-for-sale-review-notice" class="domain-for-sale-review-notice">
            <div class="domain-for-sale-plugin-icon">
                <img src="<?php echo esc_url(DOMAIN_FOR_SALE_URL . '/src/Admin/assets/images/domain-for-sale-icon.webp'); ?>" alt="Domain For Sale plugin">
            </div>
            <div class="domain-for-sale-notice-text">
                <?php
                $review    = get_option('domain_for_sale_review_notice_dismiss');
             
                ?>
                <h3><?php echo esc_html__('Enjoying', 'domain-for-sale') ?> <strong><?php echo esc_html__('Domain For Sale', 'domain-for-sale') ?></strong>?</h3>
                <p><?php echo esc_html__('We hope you had a wonderful experience using', 'domain-for-sale') ?> <strong><?php echo esc_html__('Domain For Sale', 'domain-for-sale') ?></strong>. <?php echo esc_html__('Please take a moment to leave a review on', 'domain-for-sale') ?> <a href="https://wordpress.org/support/plugin/domain-for-sale/reviews/#new-post" target="_blank"><strong><?php echo esc_html__('WordPress.org', 'domain-for-sale') ?></strong></a>.
                    <?php echo esc_html__('Your positive review will help us improve. Thank you!', 'domain-for-sale') ?> 😊</p>

                <p class="domain-for-sale-review-actions">
                    <a href="https://wordpress.org/support/plugin/domain-for-sale/reviews/#new-post" target="_blank" class="button button-primary notice-dismissed rate-domain-for-sale"><?php echo esc_html__('Ok, you deserve', 'domain-for-sale') ?> ★★★★★</a>
                    <a href="#" class="notice-dismissed remind-me-later"><span class="dashicons dashicons-clock"></span><?php echo esc_html__('Nope, maybe later', 'domain-for-sale') ?>
                    </a>
                    <a href="#" class="notice-dismissed never-show-again"><span class="dashicons dashicons-dismiss"></span><?php echo esc_html__('Never show again', 'domain-for-sale') ?></a>
                </p>
            </div>
        </div>

        <script type='text/javascript'>
            jQuery(document).ready(function($) {
                $(document).on('click', '#domain-for-sale-review-notice.domain-for-sale-review-notice .notice-dismissed', function(event) {
                    if ($(this).hasClass('rate-domain-for-sale')) {
                        var notice_dismissed_value = "1";
                    }
                    if ($(this).hasClass('remind-me-later')) {
                        var notice_dismissed_value = "2";
                        event.preventDefault();
                    }
                    if ($(this).hasClass('never-show-again')) {
                        var notice_dismissed_value = "3";
                        event.preventDefault();
                    }

                    $.post(ajaxurl, {
                        action: 'domain-for-sale-never-show-review-notice',
                        notice_dismissed_data: notice_dismissed_value,
                        nonce: '<?php echo esc_attr(wp_create_nonce('domain_for_sale_review_notice')); ?>'
                    });

                    $('#domain-for-sale-review-notice.domain-for-sale-review-notice').hide();
                });
            });
        </script>
<?php
    }

    /**
     * Dismiss review notice
     *
     * @since  2.0.4
     *
     * @return void
     **/
    public function dismiss_review_notice()
    {
        $post_data = wp_unslash($_POST);
        $review    = get_option('domain_for_sale_review_notice_dismiss');

        if (! isset($post_data['nonce']) || ! wp_verify_nonce(sanitize_key($post_data['nonce']), 'domain_for_sale_review_notice')) {
            return;
        }

        if (! $review) {
            $review = array();
        }
        switch (isset($post_data['notice_dismissed_data']) ? $post_data['notice_dismissed_data'] : '') {
            case '1':
                $review['time']      = time();
                $review['dismissed'] = true;
                break;
            case '2':
                $review['time']      = time();
                $review['dismissed'] = false;
                break;
            case '3':
                $review['time']      = time();
                $review['dismissed'] = true;
                break;
        }
        update_option('domain_for_sale_review_notice_dismiss', $review);
        die;
    }
}
