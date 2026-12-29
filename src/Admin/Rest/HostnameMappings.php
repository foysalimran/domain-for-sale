<?php

/**
 * REST endpoints backing the Domain Mapping settings screen: search across
 * every mappable post type, list/create/delete mappings, and the on-demand
 * live-status check.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/Admin
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\Rest;

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Includes\HostnameMapping;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if (! defined('ABSPATH')) {
    die;
}

class HostnameMappings
{
    const NS = 'domain-for-sale/v1';

    public function __construct()
    {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    /**
     * Permission gate for every route here — same capability the rest of the
     * React admin's REST layer gates on.
     *
     * @return bool
     */
    public function check_permission()
    {
        return current_user_can(Helpers::domain_for_sale_dashboard_capability());
    }

    public function register_routes(): void
    {
        register_rest_route(self::NS, '/hostname-mappings', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'list_mappings'],
                'permission_callback' => [$this, 'check_permission'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_mapping'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);

        // Registered before the {id} route below so "searchable-posts" and
        // "check" are never captured as a numeric id.
        register_rest_route(self::NS, '/hostname-mappings/searchable-posts', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'search_posts'],
            'permission_callback' => [$this, 'check_permission'],
        ]);

        register_rest_route(self::NS, '/hostname-mappings/check', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'check_live'],
            'permission_callback' => [$this, 'check_permission'],
        ]);

        register_rest_route(self::NS, '/hostname-mappings/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_mapping'],
                'permission_callback' => [$this, 'check_permission'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_mapping'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);
    }

    /**
     * GET /hostname-mappings — the site-wide list, searchable and paginated.
     */
    public function list_mappings(WP_REST_Request $request): WP_REST_Response
    {
        $result = HostnameMapping::all_mappings([
            'search'   => (string) $request->get_param('search'),
            'page'     => (int) ($request->get_param('page') ?: 1),
            'per_page' => (int) ($request->get_param('per_page') ?: 20),
        ]);

        return new WP_REST_Response([
            'items' => array_map([$this, 'format_row'], $result['items']),
            'total' => $result['total'],
        ], 200);
    }

    /**
     * GET /hostname-mappings/searchable-posts?search=… — what the "map to"
     * picker searches against: every post across every mappable post type
     * (see HostnameMapping::mappable_post_types()), matched by title.
     */
    public function search_posts(WP_REST_Request $request): WP_REST_Response
    {
        $search = sanitize_text_field((string) $request->get_param('search'));
        $types  = HostnameMapping::mappable_post_types();

        if (empty($types)) {
            return new WP_REST_Response([], 200);
        }

        $posts = get_posts([
            'post_type'      => $types,
            'post_status'    => ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page' => 20,
            's'              => $search,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]);

        return new WP_REST_Response(array_map([$this, 'format_post_choice'], $posts), 200);
    }

    /**
     * POST /hostname-mappings — map a hostname to a post.
     */
    public function create_mapping(WP_REST_Request $request): WP_REST_Response
    {
        $hostname  = sanitize_text_field((string) $request->get_param('hostname'));
        $post_id   = (int) $request->get_param('post_id');
        $post_type = sanitize_key((string) $request->get_param('post_type'));

        $result = HostnameMapping::add_mapping($hostname, $post_id, $post_type);

        if (is_wp_error($result)) {
            return new WP_REST_Response(['message' => $result->get_error_message()], 400);
        }

        $row = HostnameMapping::get_mapping_by_hostname($hostname);

        return new WP_REST_Response($row ? $this->format_row($row) : ['id' => $result], 201);
    }

    /**
     * PUT/PATCH /hostname-mappings/{id} — change an existing mapping's
     * hostname and/or the post it points at, in place.
     */
    public function update_mapping(WP_REST_Request $request): WP_REST_Response
    {
        $id        = (int) $request->get_param('id');
        $hostname  = sanitize_text_field((string) $request->get_param('hostname'));
        $post_id   = (int) $request->get_param('post_id');
        $post_type = sanitize_key((string) $request->get_param('post_type'));

        $result = HostnameMapping::update_mapping($id, $hostname, $post_id, $post_type);

        if (is_wp_error($result)) {
            return new WP_REST_Response(['message' => $result->get_error_message()], 400);
        }

        $row = HostnameMapping::get_mapping_by_id($id);

        return new WP_REST_Response($row ? $this->format_row($row) : ['id' => $id], 200);
    }

    /**
     * DELETE /hostname-mappings/{id} — remove one mapping.
     */
    public function delete_mapping(WP_REST_Request $request): WP_REST_Response
    {
        $id      = (int) $request->get_param('id');
        $deleted = HostnameMapping::remove_mapping($id);

        if (! $deleted) {
            return new WP_REST_Response(['message' => __('Mapping not found.', 'domain-for-sale')], 404);
        }

        return new WP_REST_Response(['deleted' => true], 200);
    }

    /**
     * GET /hostname-mappings/check?hostname=… — the lightweight "does this
     * currently resolve to this server?" probe behind the Live/DNS-not-yet
     * status badge. On-demand only; never stored, so a status shown once is
     * never trusted as still true later.
     */
    public function check_live(WP_REST_Request $request): WP_REST_Response
    {
        $hostname = sanitize_text_field((string) $request->get_param('hostname'));
        $live     = '' !== $hostname ? HostnameMapping::check_live($hostname) : false;

        return new WP_REST_Response(['live' => $live], 200);
    }

    /**
     * Shape one mapping row for the client: the raw row plus enough about the
     * post it points at (title, type, status, an edit link) that the list
     * doesn't need a second round trip per row.
     *
     * @param array $row Raw table row.
     * @return array
     */
    private function format_row(array $row): array
    {
        $post_id   = (int) ($row['post_id'] ?? 0);
        $post_type = (string) ($row['post_type'] ?? '');
        $post      = $post_id ? get_post($post_id) : null;
        $type_obj  = $post_type ? get_post_type_object($post_type) : null;

        return [
            'id'              => (int) ($row['id'] ?? 0),
            'hostname'        => (string) ($row['hostname'] ?? ''),
            'post_id'         => $post_id,
            'post_type'       => $post_type,
            'post_type_label' => $type_obj ? $type_obj->labels->singular_name : $post_type,
            'post_title'      => $post ? html_entity_decode(get_the_title($post), ENT_QUOTES, 'UTF-8') : '',
            'post_status'     => $post ? $post->post_status : '',
            'edit_url'        => $post ? $this->edit_url($post_id, $post_type) : '',
            'created_at'      => (string) ($row['created_at'] ?? ''),
        ];
    }

    /**
     * A post as the "map to" picker's choice shape.
     *
     * @param WP_Post $post Post object.
     * @return array
     */
    private function format_post_choice(WP_Post $post): array
    {
        $type_obj = get_post_type_object($post->post_type);
        $title    = '' !== $post->post_title
            ? html_entity_decode(get_the_title($post), ENT_QUOTES, 'UTF-8')
            : sprintf(
                /* translators: %d: post id of an untitled post. */
                __('(no title) #%d', 'domain-for-sale'),
                $post->ID
            );

        return [
            'id'              => $post->ID,
            'title'           => $title,
            'post_type'       => $post->post_type,
            'post_type_label' => $type_obj ? $type_obj->labels->singular_name : $post->post_type,
            'post_status'     => $post->post_status,
        ];
    }

    /**
     * The right edit link for a mapped post: the React admin's own routes for
     * the types it manages (a dfs_domain, a dfs_template — still under its
     * historical "/domains" route, see routes.js — and a domain_listing),
     * WordPress's own classic/block editor link for everything else (a page,
     * a post, or any other public post type this site happens to have).
     *
     * @param int    $post_id   Post id.
     * @param string $post_type Post type.
     * @return string
     */
    private function edit_url(int $post_id, string $post_type): string
    {
        if (DomainModel::POST_TYPE === $post_type) {
            return admin_url('admin.php?page=domain-for-sale#/domain-records/' . $post_id);
        }

        if (DomainModel::TEMPLATE_POST_TYPE === $post_type) {
            return admin_url('admin.php?page=domain-for-sale#/domains/' . $post_id);
        }

        if ('domain_listing' === $post_type) {
            return admin_url('admin.php?page=domain-for-sale#/listings/' . $post_id);
        }

        $edit_link = get_edit_post_link($post_id, 'raw');

        return $edit_link ?: '';
    }
}
