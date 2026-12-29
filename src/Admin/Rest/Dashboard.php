<?php

namespace ThemeAtelier\DomainForSale\Admin\Rest;

if (! defined('ABSPATH')) {
    exit; // Direct access is not allowed.
}

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\DomainResolver;
use ThemeAtelier\DomainForSale\Includes\Analytics\OfferIndex;
use ThemeAtelier\DomainForSale\Includes\Analytics\Schema;
use ThemeAtelier\DomainForSale\Includes\Analytics\Stats;

class Dashboard
{
    public function __construct()
    {
        \add_action('rest_api_init', [$this, 'register_rest_routes']);
        \add_action('init', [$this, 'maybe_create_views_table']);
    }

    public function maybe_create_views_table(): void
    {
        if (\get_option('dfs_views_table_v1')) {
            return;
        }

        global $wpdb;
        $table           = $wpdb->prefix . 'dfs_domain_views';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            domain_id BIGINT UNSIGNED NOT NULL,
            viewed_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_domain_id (domain_id),
            KEY idx_viewed_at (viewed_at)
        ) {$charset_collate};";

        require_once \ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        \update_option('dfs_views_table_v1', '1');
    }

    public function register_rest_routes(): void
    {
        \register_rest_route(
            'domain-for-sale/v1',
            '/dashboard',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_dashboard_data'],
                'permission_callback' => [$this, 'check_permission'],
            ]
        );
    }

    /**
     * Permission gate for the dashboard REST route.
     *
     * @return bool
     */
    public function check_permission(): bool
    {
        return \current_user_can(Helpers::domain_for_sale_dashboard_capability());
    }

    public function get_dashboard_data(\WP_REST_Request $request): \WP_REST_Response
    {
        $valid_periods = ['all_time', 'today', 'yesterday', 'this_week', 'last_week', 'this_month', 'this_year', 'last_year'];
        $raw_period    = $request->get_param('period');
        $period        = \in_array($raw_period, $valid_periods, true) ? $raw_period : 'this_year';

        // Since 3.10.0 every figure comes from the summary tables (impressions)
        // or from an indexed range on the offers table. No raw event is read
        // and nothing scans a whole table. The data part is cached for 10
        // minutes and invalidated by every aggregation run and every new offer
        // (Analytics\Stats).
        $data = Stats::remember('dashboard|' . $period, function () use ($period) {
            return $this->build_dashboard($period);
        });

        $user = \wp_get_current_user();

        return \rest_ensure_response($data + [
            'user_name'  => $user->display_name ?: $user->user_login,
            'avatar_url' => \get_avatar_url($user->ID, ['size' => 96]),
            'version'    => \DOMAIN_FOR_SALE_VERSION,
        ]);
    }

    /**
     * The cacheable part of the dashboard response.
     *
     * @param string $period Period key.
     * @return array
     */
    private function build_dashboard(string $period): array
    {
        global $wpdb;

        // Domains, not templates. A template is a layout that points at a
        // domain — several can point at the same one, and since the 3.7.0
        // split a site can have domains with no template at all.
        $counts        = \wp_count_posts(DomainModel::POST_TYPE);
        $total_domains = (int) ($counts->publish ?? 0);

        $listing_counts = \wp_count_posts('domain_listing');
        $total_listings = (int) ($listing_counts->publish ?? 0);

        $offers_table = Schema::table(Schema::OFFERS);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $total_offers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$offers_table}");

        $config = Stats::period($period, 'all_time' === $period ? Stats::first_year($offers_table, 'created_at') : 0);

        // ── Domain performance table (all-time) ──────────────────────────
        $raw_posts = \get_posts([
            'post_type'      => DomainModel::POST_TYPE,
            'posts_per_page' => 10,
            'post_status'    => 'publish',
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);

        // One grouped query each, not one per domain.
        $imp_per_domain = Stats::views_by_domain(\array_map(fn($p) => (int) $p->ID, $raw_posts));

        $domain_performance = [];
        foreach ($raw_posts as $post) {
            // Resolved, not read straight off the template: since the 3.7.0
            // split the name lives on the domain the template selects.
            $domain_options = DomainResolver::domain_options((int) $post->ID);
            $domain_name    = ! empty($domain_options['domain_name']) ? $domain_options['domain_name'] : $post->post_title;

            $domain_performance[] = [
                'id'          => $post->ID,
                'domain'      => $post->post_title,
                'domain_name' => $domain_name,
                'impressions' => $imp_per_domain[$post->ID] ?? 0,
                // Exact (normalized) match on the indexed domain_key. The old
                // LIKE '%name%' also counted other domains containing the name.
                'offers'      => '' !== $domain_name ? OfferIndex::count_in_list($domain_name) : 0,
                'status'      => $post->post_status,
                'url'         => \get_edit_post_link($post->ID, 'raw'),
            ];
        }

        \usort($domain_performance, fn($a, $b) => $b['offers'] - $a['offers']);

        return [
            'stats' => [
                'total_domains'     => $total_domains,
                'total_listings'    => $total_listings,
                'total_offers'      => $total_offers,
                'total_impressions' => Stats::total_views(),
            ],
            'chart' => [
                'labels'      => $config['labels'],
                'impressions' => Stats::view_series($config),
                'offers'      => Stats::row_series($offers_table, 'created_at', $config),
            ],
            'domain_performance' => $domain_performance,
        ];
    }
}
