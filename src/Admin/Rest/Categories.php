<?php

/**
 * Domain categories REST controller for the React admin SPA.
 *
 * Backs the Categories screen, which replaced WordPress's own edit-tags.php so
 * the whole admin is one application. The taxonomy keeps `show_ui` on — the
 * native screen is still what a direct link or a plugin integration would
 * reach — but the plugin's own menu now routes into React instead.
 *
 * Every count reported here is a count of *domains*. WordPress's own term
 * count is not usable: the taxonomy is shared with templates, so a term left
 * on a deleted template still reports a number that no domain backs.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Rest
 */

namespace ThemeAtelier\DomainForSale\Admin\Rest;

use ThemeAtelier\DomainForSale\Includes\DomainModel;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) {
    die;
}

class Categories extends AbstractRestController
{
    public function register_routes(): void
    {
        \register_rest_route(self::NS, '/categories', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'list_categories'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_category'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        // Registered before the {id} route so "bulk" is not read as an id.
        \register_rest_route(self::NS, '/categories/bulk', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'bulk_categories'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, '/categories/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_category'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_category'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_category'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);
    }

    /**
     * GET /categories — paginated list with search and sorting.
     */
    public function list_categories(WP_REST_Request $request): WP_REST_Response
    {
        $per_page = max(1, min(100, (int) ($request->get_param('per_page') ?: 10)));
        $page     = max(1, (int) ($request->get_param('page') ?: 1));
        $search   = \sanitize_text_field((string) $request->get_param('search'));

        $orderby = (string) $request->get_param('orderby');
        $orderby = \in_array($orderby, ['name', 'slug', 'count'], true) ? $orderby : 'name';
        $order   = \strtoupper((string) $request->get_param('order')) === 'DESC' ? 'DESC' : 'ASC';

        $args = [
            'taxonomy'   => DomainModel::TAXONOMY,
            'hide_empty' => false,
            'orderby'    => $orderby === 'count' ? 'count' : $orderby,
            'order'      => $order,
        ];

        if ($search !== '') {
            $args['search'] = $search;
        }

        $terms = \get_terms($args);
        if (\is_wp_error($terms)) {
            return \rest_ensure_response(['items' => [], 'total' => 0, 'pages' => 1]);
        }

        $counts = self::domain_counts();

        // Sorting by usage means sorting by the domain count shown, not the
        // taxonomy's own count, so it is applied after that is resolved.
        if ($orderby === 'count') {
            \usort($terms, static function ($a, $b) use ($counts, $order) {
                $cmp = ((int) ($counts[$a->term_id] ?? 0)) <=> ((int) ($counts[$b->term_id] ?? 0));
                return $order === 'DESC' ? -$cmp : $cmp;
            });
        }

        // Alphabetical *within* the tree, so indentation lines up. An explicit
        // sort on slug or usage is a flat question and stays flat.
        if ($orderby === 'name') {
            $terms = self::as_tree($terms);
        }

        $total = \count($terms);
        $pages = (int) \max(1, \ceil($total / $per_page));
        $slice = \array_slice($terms, ($page - 1) * $per_page, $per_page);

        return \rest_ensure_response([
            'items' => \array_map(static function ($term) use ($counts) {
                return [
                    'id'          => (int) $term->term_id,
                    'name'        => $term->name,
                    'slug'        => $term->slug,
                    'description' => $term->description,
                    'parent'      => (int) $term->parent,
                    'depth'       => self::depth((int) $term->term_id),
                    'domains'     => (int) ($counts[$term->term_id] ?? 0),
                    'view_url'    => self::view_url($term),
                ];
            }, \array_values($slice)),
            'total' => $total,
            'pages' => $pages,
        ]);
    }

    /**
     * GET /categories/{id} — a single term.
     */
    public function get_category(WP_REST_Request $request)
    {
        $term = \get_term((int) $request['id'], DomainModel::TAXONOMY);

        if (! $term || \is_wp_error($term)) {
            return new WP_REST_Response(['message' => \__('Category not found.', 'domain-for-sale')], 404);
        }

        $counts = self::domain_counts();

        return \rest_ensure_response([
            'id'          => (int) $term->term_id,
            'name'        => $term->name,
            'slug'        => $term->slug,
            'description' => $term->description,
            'parent'      => (int) $term->parent,
            'depth'       => self::depth((int) $term->term_id),
            'domains'     => (int) ($counts[$term->term_id] ?? 0),
            'view_url'    => self::view_url($term),
        ]);
    }

    /**
     * The category's public archive URL, or '' when archives are switched off.
     *
     * get_term_link() still returns a URL for a taxonomy with no rewrite — a
     * query-string one that resolves to nothing — so the taxonomy is asked
     * whether it is public first.
     *
     * @param \WP_Term $term The term.
     * @return string
     */
    private static function view_url($term): string
    {
        $taxonomy = \get_taxonomy(DomainModel::TAXONOMY);

        if (! $taxonomy || empty($taxonomy->public)) {
            return '';
        }

        $link = \get_term_link($term);

        return \is_wp_error($link) ? '' : (string) $link;
    }

    /**
     * POST /categories — create a term.
     */
    public function create_category(WP_REST_Request $request)
    {
        $name = \trim(\sanitize_text_field((string) $request->get_param('name')));

        if ($name === '') {
            return new WP_REST_Response(['message' => \__('Category name is required.', 'domain-for-sale')], 400);
        }

        // Scoped to the parent: "Shoes" under Men and "Shoes" under Women are
        // two different categories, which is the point of nesting.
        if (\term_exists($name, DomainModel::TAXONOMY, self::parent_id($request))) {
            return new WP_REST_Response(
                [
                    'message' => \__('A category with that name already exists here.', 'domain-for-sale'),
                    'field'   => 'name',
                ],
                409
            );
        }

        $result = \wp_insert_term($name, DomainModel::TAXONOMY, [
            'slug'        => \sanitize_title((string) $request->get_param('slug')),
            'description' => \sanitize_textarea_field((string) $request->get_param('description')),
            'parent'      => self::parent_id($request),
        ]);

        if (\is_wp_error($result)) {
            return new WP_REST_Response(['message' => $result->get_error_message()], 400);
        }

        $request->set_param('id', $result['term_id']);

        return $this->get_category($request);
    }

    /**
     * PUT /categories/{id} — rename, re-slug or re-describe a term.
     */
    public function update_category(WP_REST_Request $request)
    {
        $id   = (int) $request['id'];
        $term = \get_term($id, DomainModel::TAXONOMY);

        if (! $term || \is_wp_error($term)) {
            return new WP_REST_Response(['message' => \__('Category not found.', 'domain-for-sale')], 404);
        }

        $name = \trim(\sanitize_text_field((string) $request->get_param('name')));

        if ($name === '') {
            return new WP_REST_Response(['message' => \__('Category name is required.', 'domain-for-sale')], 400);
        }

        // A clash only matters when it is a *different* term: re-saving a
        // category without renaming it must not be reported as a duplicate.
        $existing = \term_exists($name, DomainModel::TAXONOMY, self::parent_id($request));
        $existing = \is_array($existing) ? (int) $existing['term_id'] : (int) $existing;
        if ($existing && $existing !== $id) {
            return new WP_REST_Response(
                [
                    'message' => \__('A category with that name already exists here.', 'domain-for-sale'),
                    'field'   => 'name',
                ],
                409
            );
        }

        $parent = self::parent_id($request);

        // A category cannot be its own parent, nor be moved beneath one of its
        // own descendants — either would orphan the branch from the tree.
        if ($parent === $id || \in_array($id, \get_ancestors($parent, DomainModel::TAXONOMY, 'taxonomy'), true)) {
            return new WP_REST_Response(
                [
                    'message' => \__('A category cannot be placed inside itself.', 'domain-for-sale'),
                    'field'   => 'parent',
                ],
                400
            );
        }

        $result = \wp_update_term($id, DomainModel::TAXONOMY, [
            'name'        => $name,
            'slug'        => \sanitize_title((string) $request->get_param('slug')),
            'description' => \sanitize_textarea_field((string) $request->get_param('description')),
            'parent'      => $parent,
        ]);

        if (\is_wp_error($result)) {
            return new WP_REST_Response(['message' => $result->get_error_message()], 400);
        }

        return $this->get_category($request);
    }

    /**
     * DELETE /categories/{id}.
     *
     * Deleting a term detaches it from every domain carrying it; the domains
     * themselves are untouched.
     */
    public function delete_category(WP_REST_Request $request)
    {
        $id     = (int) $request['id'];
        $result = \wp_delete_term($id, DomainModel::TAXONOMY);

        if (\is_wp_error($result)) {
            return new WP_REST_Response(['message' => $result->get_error_message()], 400);
        }

        if ($result === false || $result === 0) {
            return new WP_REST_Response(['message' => \__('Category not found.', 'domain-for-sale')], 404);
        }

        return \rest_ensure_response(['deleted' => $id]);
    }

    /**
     * POST /categories/bulk — delete several at once.
     */
    public function bulk_categories(WP_REST_Request $request): WP_REST_Response
    {
        $ids    = (array) $request->get_param('ids');
        $action = (string) $request->get_param('action');

        if ($action !== 'delete') {
            return new WP_REST_Response(['message' => \__('Unsupported action.', 'domain-for-sale')], 400);
        }

        $deleted = 0;
        foreach ($ids as $id) {
            $result = \wp_delete_term((int) $id, DomainModel::TAXONOMY);
            if ($result === true) {
                $deleted++;
            }
        }

        return \rest_ensure_response(['deleted' => $deleted]);
    }

    /**
     * The parent term id a request is asking for, or 0 for top level.
     *
     * @param WP_REST_Request $request REST request.
     * @return int
     */
    private static function parent_id(WP_REST_Request $request): int
    {
        $parent = (int) $request->get_param('parent');

        if ($parent <= 0) {
            return 0;
        }

        $term = \get_term($parent, DomainModel::TAXONOMY);

        return ($term && ! \is_wp_error($term)) ? $parent : 0;
    }

    /**
     * How deep a term sits in the tree. 0 is top level.
     *
     * @param int $term_id Term id.
     * @return int
     */
    private static function depth(int $term_id): int
    {
        return \count(\get_ancestors($term_id, DomainModel::TAXONOMY, 'taxonomy'));
    }

    /**
     * Re-order a flat term list so children follow their parent.
     *
     * get_terms() returns a flat alphabetical list, which reads as nonsense
     * once the names are indented by depth — a child can appear pages away
     * from its parent. This walks the tree instead, keeping each branch
     * together and alphabetical within a level.
     *
     * @param array $terms Flat term list.
     * @return array
     */
    private static function as_tree(array $terms): array
    {
        $by_parent = [];
        foreach ($terms as $term) {
            $by_parent[(int) $term->parent][] = $term;
        }

        $known  = \array_column($terms, null, 'term_id');
        $out    = [];
        $walk   = static function ($parent) use (&$walk, &$out, $by_parent) {
            foreach ($by_parent[$parent] ?? [] as $term) {
                $out[] = $term;
                $walk((int) $term->term_id);
            }
        };

        $walk(0);

        // Anything whose parent is not in this result set (a filtered search,
        // or a term whose parent was deleted) would otherwise be dropped.
        foreach ($terms as $term) {
            if (! \in_array($term, $out, true) && ! isset($known[(int) $term->parent])) {
                $out[] = $term;
            }
        }

        return $out;
    }

    /**
     * term_id => number of published domains carrying it.
     *
     * One query rather than one per term. Shared with the editor's category
     * picker so both screens report the same number.
     *
     * @return array<int,int>
     */
    public static function domain_counts(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT tt.term_id, COUNT(p.ID) AS total
               FROM {$wpdb->term_taxonomy} tt
               JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
               JOIN {$wpdb->posts} p ON p.ID = tr.object_id
              WHERE tt.taxonomy = %s
                AND p.post_type = %s
                AND p.post_status = 'publish'
              GROUP BY tt.term_id",
            DomainModel::TAXONOMY,
            DomainModel::POST_TYPE
        ));

        $out = [];
        foreach ((array) $rows as $row) {
            $out[(int) $row->term_id] = (int) $row->total;
        }

        return $out;
    }
}
