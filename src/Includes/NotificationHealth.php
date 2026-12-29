<?php

namespace ThemeAtelier\DomainForSale\Includes;

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Remembers when an offer reached the site but something after it failed,
 * and tells the seller.
 *
 * Two failures are recorded:
 *
 * - `mail`:  the seller's new-offer (or new-bid) email could not be sent.
 *            The offer is saved, so the buyer is told it arrived; the seller
 *            only finds out from this notice.
 * - `store`: the offer could not be written to the database. When the seller's
 *            email still went out the buyer is told it arrived (the seller has
 *            it by email); otherwise the buyer sees the error message.
 *
 * Stored in one option that is not autoloaded and is only written when a
 * failure happens, so a site whose mail works never touches it. The notice
 * shows on the plugin's own screens and the WordPress Dashboard until the
 * seller dismisses it.
 *
 * Shared by Domain For Sale and Domain For Sale Pro (apart from the namespace
 * and text domain). Both write the same option.
 */
final class NotificationHealth
{
    const OPTION  = 'dfs_notification_health';
    const DISMISS = 'dfs_dismiss_notification_health';

    /**
     * Record a failure.
     *
     * @param string $kind     'mail' or 'store'.
     * @param int    $offer_id The offer or bid it happened to, 0 when unknown.
     * @return void
     */
    public static function failed(string $kind, int $offer_id = 0): void
    {
        if (! in_array($kind, array('mail', 'store'), true)) {
            return;
        }

        $state = self::state();
        $entry = $state[$kind] ?? array('count' => 0, 'first' => 0);

        $entry['count']    = (int) $entry['count'] + 1;
        $entry['first']    = (int) $entry['first'] > 0 ? (int) $entry['first'] : time();
        $entry['last']     = time();
        $entry['offer_id'] = max(0, $offer_id);

        $state[$kind] = $entry;
        update_option(self::OPTION, $state, false);
    }

    /**
     * What has been recorded since the seller last dismissed the notice.
     *
     * @return array<string,array{count:int,first:int,last:int,offer_id:int}>
     */
    public static function state(): array
    {
        $state = get_option(self::OPTION, array());
        return is_array($state) ? $state : array();
    }

    /**
     * Show the notice on this screen when something is recorded.
     *
     * @param \WP_Screen|null $screen Current screen.
     * @return void
     */
    public static function on_screen($screen): void
    {
        if (! is_object($screen) || ! isset($screen->id)) {
            return;
        }
        $id = (string) $screen->id;
        $ours = 'toplevel_page_domain-for-sale' === $id || 0 === strpos($id, 'domain-for-sale_page_');
        if (! $ours && 'dashboard' !== $id) {
            return;
        }
        if (! current_user_can(Helpers::domain_for_sale_dashboard_capability()) || ! self::state()) {
            return;
        }
        // The plugin's screens remove every admin_notices callback at
        // admin_print_scripts (Assets::suppress_admin_notices()); in_admin_header
        // runs after that, just before notices print.
        add_action('in_admin_header', static function () {
            add_action('admin_notices', array(__CLASS__, 'render'));
        });
    }

    /**
     * @return void
     */
    public static function render(): void
    {
        $state = self::state();
        if (! $state) {
            return;
        }

        $lines = array();

        if (! empty($state['mail']['count'])) {
            $lines[] = sprintf(
                /* translators: 1: number of emails, 2: date and time of the last failure. */
                _n(
                    '%1$d email about a new offer could not be sent to you (last on %2$s). The offer is saved: you can see it under Offers. To get these emails, check Settings → Sales Forms → Notifications and use an SMTP plugin, such as WP Mail SMTP or FluentSMTP.',
                    '%1$d emails about new offers could not be sent to you (last on %2$s). The offers are saved: you can see them under Offers. To get these emails, check Settings → Sales Forms → Notifications and use an SMTP plugin, such as WP Mail SMTP or FluentSMTP.',
                    (int) $state['mail']['count'],
                    'domain-for-sale'
                ),
                (int) $state['mail']['count'],
                self::when((int) ($state['mail']['last'] ?? 0))
            );
        }

        if (! empty($state['store']['count'])) {
            $lines[] = sprintf(
                /* translators: 1: number of offers, 2: date and time of the last failure. */
                _n(
                    '%1$d offer could not be saved to the database (last on %2$s). If your offer email was on, it was still sent to you. Ask your host to check the database error log.',
                    '%1$d offers could not be saved to the database (last on %2$s). If your offer emails were on, they were still sent to you. Ask your host to check the database error log.',
                    (int) $state['store']['count'],
                    'domain-for-sale'
                ),
                (int) $state['store']['count'],
                self::when((int) ($state['store']['last'] ?? 0))
            );
        }

        $dismiss = wp_nonce_url(admin_url('admin-post.php?action=' . self::DISMISS), self::DISMISS);
        $offers  = admin_url('admin.php?page=domain-for-sale#/offers');

        echo '<div class="notice notice-warning"><p><strong>'
            . esc_html__('Domain For Sale: there was a problem with incoming offers.', 'domain-for-sale')
            . '</strong></p>';
        foreach ($lines as $line) {
            echo '<p>' . esc_html($line) . '</p>';
        }
        echo '<p><a href="' . esc_url($offers) . '">' . esc_html__('View offers', 'domain-for-sale') . '</a> · '
            . '<a href="' . esc_url($dismiss) . '">' . esc_html__('Dismiss', 'domain-for-sale') . '</a></p></div>';
    }

    /**
     * admin-post handler for the Dismiss link: forget what was recorded.
     *
     * @return void
     */
    public static function dismiss(): void
    {
        if (! current_user_can(Helpers::domain_for_sale_dashboard_capability())) {
            wp_die(esc_html__('Sorry, you are not allowed to do that.', 'domain-for-sale'), 403);
        }
        check_admin_referer(self::DISMISS);

        delete_option(self::OPTION);

        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=domain-for-sale'));
        exit;
    }

    /**
     * A timestamp in the site's date and time format.
     *
     * @param int $timestamp Unix time.
     * @return string
     */
    private static function when(int $timestamp): string
    {
        return $timestamp > 0
            ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $timestamp)
            : '';
    }
}
