<?php

/**
 * The admin-facing functionality of the plugin.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/Admin
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\Rest;

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Includes\Forms\FormTokens;
use ThemeAtelier\DomainForSale\Includes\Analytics\Privacy;
use ThemeAtelier\DomainForSale\Includes\Analytics\Schema;
use WP_REST_Server;

/**
 * Handles admin functionality for domain offers.
 */
class Offers
{
    /**
     * Constructor.
     *
     * Hooks into WordPress actions and initializes required methods.
     *
     * @since 3.1.0
     */
    function __construct()
    {
        add_action('rest_api_init', [$this, 'register_rest_routes']);

        // The table is no longer checked with dbDelta() on every request: the
        // shared schema (Analytics\Schema) creates and upgrades it once, when
        // its version changes.

        // Three handlers Pro registers here are deliberately absent, because the
        // features behind them ship with Pro:
        //
        //   - `template_redirect` → handle_email_verification(). Buyer email
        //     verification is the locked half of Settings → Sales Forms →
        //     Features (`bidder_confirmations`), so it can never be switched on
        //     here — but the hook was public and token-driven, and it updated
        //     rows in the offers table on a plain GET regardless.
        //   - `wp_ajax_resend_verification` → the admin's re-send for the same
        //     flow.
        //   - `wp_ajax_send_congrats_email` → "Invite to Buy via Escrow", which
        //     mails a buyer a link into the Escrow.com checkout this build does
        //     not have. Its wording lives in the Payments panel, every field of
        //     which is registered `pro_only`.
        //
        // Offer *confirmation* mail is a Free feature and is unaffected; it is
        // sent from the submission handler via confirmation_mail().
    }


    /**
     * Creates the offers database table if it doesn't exist.
     *
     * @since 3.1.0
     */
    public function create_domain_for_sale_offers_table()
    {
        // Kept for anything that calls it directly. The definition lives in
        // Analytics\Schema with the rest of the shared tables.
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta(Schema::definitions()['offers']);
    }

    /**
     * Permission gate for the offers REST routes.
     *
     * @return bool
     */
    public function check_permission()
    {
        return current_user_can(Helpers::domain_for_sale_dashboard_capability());
    }

    /**
     * Registers REST API routes for Offers.
     *
     * @since 3.1.0
     */
    public function register_rest_routes()
    {
        register_rest_route(
            'domain-for-sale/v1',
            '/offers',
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'domain_for_sale_offers'],
                'permission_callback' => [$this, 'check_permission'],
            ]
        );

        // Delete offers by ID
        register_rest_route(
            'domain-for-sale/v1',
            '/offers/(?P<id>\d+)',
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_domain_for_sale_offers'],
                'permission_callback' => [$this, 'check_permission'],
                'args'                => [
                    'id' => [
                        'validate_callback' => fn($param) => is_numeric($param),
                    ],
                ],
            ]
        );
    }

    /**
     * Deletes an offer by ID.
     *
     * @param \WP_REST_Request $request REST API request.
     * @return \WP_REST_Response|\WP_Error
     *
     * @since 3.1.0
     */
    public function delete_domain_for_sale_offers(\WP_REST_Request $request)
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'domain_for_sale_offers';
        $id = intval($request['id']);

        $deleted = $wpdb->delete($table_name, ['id' => $id], ['%d']);
        if ($deleted) {
            \ThemeAtelier\DomainForSale\Includes\Analytics\Stats::bump_version();
        }

        if ($deleted === false) {
            return new \WP_Error('db_error', 'Failed to delete offers', ['status' => 500]);
        }

        if ($deleted === 0) {
            return new \WP_Error('not_found', 'Offers not found', ['status' => 404]);
        }

        return new \WP_REST_Response(['deleted' => true, 'id' => $id], 200);
    }

    /**
     * Gets all offers.
     *
     * @param \WP_REST_Request $request REST API request.
     * @return \WP_REST_Response
     *
     * @since 3.1.0
     */
    public function domain_for_sale_offers(\WP_REST_Request $request)
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'domain_for_sale_offers'; // table name
        // $table_name is $wpdb->prefix-derived (not user input); no dynamic
        // values to prepare, so prepare() would trip WP 6.2+'s "no placeholders" notice.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        // The original columns only: the 3.10 index columns are not part of
        // the response, and leaving them out keeps memory where it was.
        $results = $wpdb->get_results("SELECT id, field, meta, verify_email, verify_status, created_at FROM {$table_name}", ARRAY_A);

        foreach ($results as &$row) {
            if (!empty($row['field'])) {
                // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
                $unserialized = @unserialize($row['field'], array('allowed_classes' => false));
                if ($unserialized !== false) {
                    $row['field'] = $unserialized; // now it's an array
                }
            }
            if (!empty($row['meta'])) {
                // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
                $unserialized = @unserialize($row['meta'], array('allowed_classes' => false));
                if ($unserialized !== false) {
                    $row['meta'] = $unserialized; // now it's an array
                }
            }

            // Never expose a full IP, including on rows the background
            // migration has not reached yet.
            if (is_array($row['meta']) && !empty($row['meta']['ip']) && is_string($row['meta']['ip'])) {
                $short = Privacy::short_ip($row['meta']['ip']);
                $row['meta']['ip'] = '' !== $short ? $short : $row['meta']['ip'];
            }

            // Internal index columns are not part of the API response.
            unset($row['domain_key'], $row['email_hash'], $row['amount'], $row['is_indexed']);
        }
        unset($row);

        return new \WP_REST_Response($results, 200);
    }

    /**
     * Acknowledge a submitted offer to the person who sent it.
     *
     * Pro's equivalent (`verification_mail()`) is one method serving two
     * features: the confirmation this sends, and the email-verification flow
     * whose token it also carried. Verification is the locked half of
     * `bidder_confirmations` and ships with Pro, so all that survives here is
     * the confirmation — no token, no verify link, and no branch that could
     * send a verification message if the option were somehow set.
     *
     * Silent when Confirmation is switched off, which is what an unset option
     * means for a site that has never opened Settings.
     *
     * @param array $formData The sanitized submission.
     * @param array  $meta     Offer metadata (referrer, page, user agent…).
     * @param string $form     The sales form it came from — offer or fixed —
     *                         so hidden fields' lines leave the template.
     * @return void
     */
    public static function confirmation_mail(array $formData, array $meta = [], string $form = 'offer'): void
    {
        $options = get_option('dfs-opt', []);
        $options = is_array($options) ? $options : [];

        $confirmations = ! empty($options['bidder_confirmations']) ? (array) $options['bidder_confirmations'] : [];

        if (! in_array('confirmation', $confirmations, true)) {
            return;
        }

        $email = isset($formData['email']) ? $formData['email'] : '';

        if ('' === $email || ! is_email($email)) {
            return;
        }

        $form_name  = $options['bidder_confirmation_form_name']  ?? '{siteTitle}';
        $form_email = $options['bidder_confirmation_form_email'] ?? '{adminEmail}';
        $subject    = $options['bidder_confirmation_subject']    ?? 'New Offer For {domain}';
        $message    = $options['bidder_confirmation_message']
            ?? 'Dear {name};\nThanks for your offer. We will review your submission and will back to you soon!\n\nThis was your submission: {name}, {email}, {phone}, {offer}, {proposal}, {domain}';

        if ('' === trim((string) $message)) {
            return;
        }

        // The empty third argument is the verification token Pro would resolve
        // {verifyLink} from. Passed empty so a template carried over from Pro
        // that still contains the tag renders it away rather than mailing a
        // half-built link to a route this build does not register.
        // Form-aware tokens first, so a hidden field's line leaves the mail.
        $body = Helpers::dfs_dynamic_variables(FormTokens::apply((string) $message, $form, $formData), $formData, '', $meta);

        $headers = [
            'From: ' . Helpers::dfs_dynamic_variables($form_name, $formData)
                . ' <' . Helpers::dfs_dynamic_variables($form_email, $formData) . '>',
        ];

        // $meta on the subject too: a subject line takes the same tags the body
        // does, so one carrying {currentURL} must name the page the offer came
        // from rather than falling back to the site root.
        wp_mail($email, Helpers::dfs_dynamic_variables(FormTokens::apply((string) $subject, $form, $formData), $formData, '', $meta), $body, $headers);
    }
}
