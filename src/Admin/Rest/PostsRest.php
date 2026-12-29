<?php

/**
 * Posts REST controller for the React admin SPA.
 *
 * Backs the domain/listing CRUD screens: list/create/read/update/delete,
 * bulk actions, duplicate/restore, distinct extensions, the editor schema and
 * the live (unsaved) preview transient. Reads the SchemaRegistry via the base
 * controller and persists into the same option/meta keys the front-end reads.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Rest
 */

namespace ThemeAtelier\DomainForSale\Admin\Rest;

use ThemeAtelier\DomainForSale\Admin\Data\PostStore;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\DomainOffers;
use ThemeAtelier\DomainForSale\Includes\DomainResolver;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) {
    die;
}

class PostsRest extends AbstractRestController
{
    /**
     * The save path, see store().
     *
     * @var PostStore|null
     */
    private $store = null;

    /**
     * Constructor — extends the parent's rest_api_init hook and registers the
     * cascade-delete listener for domain posts.
     */
    public function __construct()
    {
        parent::__construct();
        \add_action('before_delete_post', [$this, 'cascade_delete_domain_offers'], 10, 2);
    }

    public function register_routes(): void
    {
        // Term list for the editor's taxonomy field (Domain Options → Category).
        \register_rest_route(self::NS, '/taxonomy/(?P<taxonomy>[a-z_\-]+)', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'list_terms'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        // Lightweight id+name list for the template's domain picker. The full
        // /posts/{type} list is the wrong tool for a combobox: it runs an
        // offers count, a permalink and a thumbnail lookup per row, and it
        // pages — so a searchable picker would only ever see the first page.
        \register_rest_route(self::NS, '/domain-options', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'list_domain_options'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        // Editor schema (used by the "new" screen, which has no post yet).
        \register_rest_route(self::NS, '/schema/(?P<type>[a-z_]+)', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_post_schema'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        // Post collection: list (GET) + create (POST).
        \register_rest_route(self::NS, '/posts/(?P<type>[a-z_]+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'list_posts'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_post'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        // Distinct domain extensions in use (registered before {id} so it isn't matched as one).
        \register_rest_route(self::NS, '/posts/(?P<type>[a-z_]+)/extensions', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'list_extensions'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        // Bulk actions (registered before the {id} route so "bulk" isn't matched as an id).
        // Bulk field editing: one value written to many records. Its own route
        // rather than another `action` on /bulk, because that one moves posts
        // between statuses and this one writes into their options blob.
        // The fields a bulk edit may offer, with their real controls attached.
        \register_rest_route(self::NS, '/posts/(?P<type>[a-z_]+)/bulk-edit-fields', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'bulk_edit_fields'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, '/posts/(?P<type>[a-z_]+)/bulk-edit', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'bulk_edit_posts'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, '/posts/(?P<type>[a-z_]+)/bulk', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'bulk_posts'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        // Single post: read / update / delete.
        \register_rest_route(self::NS, '/posts/(?P<type>[a-z_]+)/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_post_item'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_post'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_post'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        \register_rest_route(self::NS, '/posts/(?P<type>[a-z_]+)/(?P<id>\d+)/restore', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'restore_post'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, '/posts/(?P<type>[a-z_]+)/(?P<id>\d+)/duplicate', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'duplicate_post'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, '/posts/(?P<type>[a-z_]+)/(?P<id>\d+)/set-replace-theme', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'set_replace_theme'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, '/posts/(?P<type>[a-z_]+)/(?P<id>\d+)/remove-replace-theme', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'remove_replace_theme'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        // Live preview: stash the editor's CURRENT (unsaved) state in a short-lived
        // transient so the frontend preview iframe can render it. This NEVER writes
        // to the post meta — it is not a save.
        \register_rest_route(self::NS, '/posts/(?P<type>[a-z_]+)/(?P<id>\d+)/preview', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'preview_post'],
            'permission_callback' => [$this, 'can_manage'],
        ]);
    }

    /**
     * POST /posts/{type}/{id}/preview — store the current editor state in a
     * per-user, per-post transient for the preview iframe to render. Does NOT
     * persist to post meta (no save).
     */
    public function preview_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        $id  = (int) $request['id'];
        $post = \get_post($id);
        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => 'Not found.'], 404);
        }

        $layouts = $request->get_param('layouts');
        $options = $request->get_param('options');

        $layout_types = $this->collect_field_types($this->get_registered_sections($cfg['layouts']));
        $option_types = $this->collect_field_types($this->get_registered_sections($cfg['options']));

        $data = [
            'layouts_key' => $cfg['layouts'],
            'options_key' => $cfg['options'],
            'layouts'     => \is_array($layouts) ? $this->sanitize_values($layouts, $layout_types) : [],
            'options'     => \is_array($options) ? $this->sanitize_values($options, $option_types) : [],
        ];

        \set_transient($this->preview_transient_key($id, \get_current_user_id()), $data, 15 * MINUTE_IN_SECONDS);

        return \rest_ensure_response(['ok' => true]);
    }

    /**
     * The shortcode that renders a post, or '' when it has none.
     *
     * A `dfs_domain` is not something you embed. The `[dfs]` shortcode renders
     * a template, and a template is what selects a domain — so handing out
     * `[dfs id="<domain id>"]` would give sellers a shortcode that resolves to
     * nothing. Domains are displayed through the template that points at them.
     *
     * @param int   $post_id The post being described.
     * @param array $cfg     Its type config.
     * @return string
     */
    private function shortcode_for(int $post_id, array $cfg): string
    {
        if ($cfg['post_type'] === DomainModel::POST_TYPE) {
            return '';
        }

        return '[' . $cfg['shortcode'] . ' id="' . $post_id . '"]';
    }

    /**
     * The URL the editor previews a post at, or '' when it has none.
     *
     * A `dfs_domain` is not publicly queryable — it describes what is for sale
     * and is drawn by whichever template selects it, so there is no page of its
     * own to preview. Returning a permalink anyway would hand the editor a URL
     * that resolves to nothing.
     *
     * @param \WP_Post|null $post The post being edited.
     * @param array         $cfg  Its type config.
     * @return string
     */
    private function preview_url($post, array $cfg): string
    {
        if (! $post || $cfg['post_type'] === DomainModel::POST_TYPE) {
            return '';
        }

        $url = (string) (\get_preview_post_link($post) ?: \get_permalink($post));

        // A template's permalink is the single-domain URL, which the attached
        // domain usually owns the slug of — so the URL alone previews the
        // domain's page rather than the template being edited. TEMPLATE_PIN_ARG
        // names the template, and dfs_route_domain_slug() steps aside for it.
        if ($url === '' || $cfg['post_type'] !== DomainModel::TEMPLATE_POST_TYPE) {
            return $url;
        }

        return (string) \add_query_arg(DomainModel::TEMPLATE_PIN_ARG, (int) $post->ID, $url);
    }

    /**
     * The URL the list's "View" action opens, or '' when the row has no page.
     *
     * For a template or a listing this is the same target as the editor's
     * preview pane, with `dfs_preview=1` already applied so the tab opens on
     * the rendered landing output rather than the theme-wrapped permalink. A
     * template's rewrite slug is the site's single-domain slug, so that bare
     * permalink reads as the domain's public page — not the template preview
     * the action is labelled as. A domain opens its own permalink; see below.
     *
     * @param \WP_Post|null $post The row's post.
     * @param array         $cfg  Its type config.
     * @return string
     */
    private function view_url($post, array $cfg): string
    {
        if (! $post) {
            return '';
        }

        // A domain has a public page of its own — the single-domain page the
        // plugin renders at its permalink — so View opens that. It is not a
        // preview of anything: there is no template to pin and no editor pane
        // to mirror, so none of the arguments below apply. preview_url() still
        // returns '' for a domain, which is what keeps the domain editor from
        // growing a preview pane it was never designed around.
        if ($cfg['post_type'] === DomainModel::POST_TYPE) {
            return (string) (\get_preview_post_link($post) ?: \get_permalink($post));
        }

        $url = $this->preview_url($post, $cfg);
        if ($url === '') {
            return '';
        }

        $args = array('dfs_preview' => 1);

        // A template row previews the template, full stop. Without the pin the
        // render falls back to the "Single page display" setting, which on a
        // site set to the global page draws that page instead — the same
        // layout for every template, which is not what the row is about.
        if ($cfg['post_type'] === DomainModel::TEMPLATE_POST_TYPE) {
            $args['dfs_preview_view'] = DomainModel::PAGE_TEMPLATE;
        }

        return (string) \add_query_arg($args, $url);
    }

    /**
     * Fill the Landing page template picker for one domain.
     *
     * The picker's options are the templates pointing at this domain, so they
     * cannot be declared in a static schema — there is no domain to ask when
     * the schema is built. This walks the sections and fills them in, along
     * with the links that edit the selected design or build another.
     *
     * A domain with nothing pointing at it gets the notice instead of an empty
     * dropdown: "Template design" with no template renders the standard page
     * (see single-dfs_domain.php), and a seller should be told that rather than
     * left to discover it on the front end.
     *
     * @param array $sections The options schema sections.
     * @param int   $domain_id The domain being edited.
     * @param array $options   Its stored options.
     * @return array The sections, with the picker resolved.
     */
    private function fill_landing_template_field(array $sections, int $domain_id, array $options): array
    {
        $templates = [];

        // Every design on the site, not only the ones that select this domain.
        // A template no longer belongs to a single domain — any published one
        // draws this page with this domain's data laid over it — and listing
        // only its own was what forced a portfolio onto one design per domain.
        $all = \get_posts([
            'post_type'      => DomainModel::TEMPLATE_POST_TYPE,
            'post_status'    => ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]);

        // The ones built for this domain specifically, so the list can say so:
        // with a shared design in play, "which of these is mine" stops being
        // obvious from the name alone.
        $own = DomainResolver::templates_for_domain($domain_id);

        foreach ($all as $post) {
            $template_id = (int) $post->ID;

            $label = $post->post_title !== ''
                ? $post->post_title
                : sprintf(
                    /* translators: %d: template post id. */
                    \__('Template #%d', 'domain-for-sale'),
                    $template_id
                );

            if (\in_array($template_id, $own, true)) {
                $label = sprintf(
                    /* translators: %s: template name. */
                    \__('%s (built for this domain)', 'domain-for-sale'),
                    $label
                );
            }

            // A design still in draft can be selected — it simply does not draw
            // the page until it is published, which the label says out loud
            // rather than leaving the seller to wonder why nothing changed.
            if ($post->post_status !== 'publish') {
                $label = sprintf(
                    /* translators: %s: template name. */
                    \__('%s (draft)', 'domain-for-sale'),
                    $label
                );
            }

            $templates[(string) $template_id] = $label;
        }

        $spa      = \admin_url('admin.php?page=domain-for-sale');
        $selected = (int) ($options[DomainModel::LANDING_TEMPLATE_KEY] ?? 0);

        if ($selected <= 0 || ! isset($templates[(string) $selected])) {
            // Nothing named, so the renderer draws the oldest one; the links
            // below have to point at the same template the page actually uses.
            $selected = DomainResolver::template_for_domain($domain_id, $options);
        }

        // The template editor's route is `/domains`, not `/templates`: the SPA
        // kept `dfs_template`'s historical slug so no existing admin link or
        // bookmark broke when domains became their own record. A domain record
        // is `/domain-records`. See routes.js.
        $create_url = $spa . '#/domains/new';
        $edit_link  = $selected > 0
            ? sprintf(
                ' <a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                \esc_url($spa . '#/domains/' . $selected),
                \esc_html__('Edit this design', 'domain-for-sale')
            )
            : '';

        $desc = \esc_html__('Overrides Settings → Assign Template for this domain alone. Its layout, colours and contact block come from the design; the name, price and status come from this domain.', 'domain-for-sale')
            . $edit_link;

        // What the page renders right now, said out loud. The field itself is
        // left blank when the domain has stated nothing — that blank is what
        // lets the rules answer — so without this line an empty picker and a
        // page drawn by a rule look exactly like an empty picker and a page
        // drawn by nothing.
        $stated = (int) ($options[DomainModel::LANDING_TEMPLATE_KEY] ?? 0);

        if ($stated <= 0) {
            $desc .= '<br>' . ($selected > 0
                ? sprintf(
                    /* translators: %s: template name. */
                    \esc_html__('Currently drawn by %s, from Settings → Assign Template. Choosing here overrides that.', 'domain-for-sale'),
                    \esc_html($templates[(string) $selected] ?? \__('a design', 'domain-for-sale'))
                )
                : \esc_html__('No rule covers this domain, so it renders the standard single page.', 'domain-for-sale'));
        }

        // How far an edit to that design reaches. A seller who points fifty
        // domains at one template is doing exactly what the picker is for, but
        // needs to know before clicking Edit that the next change lands on all
        // fifty pages.
        $sharing = $selected > 0 ? \count(DomainResolver::domains_using_template($selected)) : 0;

        if ($sharing > 1) {
            $desc .= ' ' . sprintf(
                /* translators: %d: number of other domains sharing the design. */
                \esc_html(\_n(
                    'Shared with %d other domain — editing it changes that page too.',
                    'Shared with %d other domains — editing it changes those pages too.',
                    $sharing - 1,
                    'domain-for-sale'
                )),
                $sharing - 1
            );
        }

        // Shown only when the site has no designs at all, which is now the one
        // case the picker cannot offer a way out of: any published template
        // draws this domain, so having built one anywhere is enough.
        $notice = $domain_id > 0
            ? sprintf(
                '<p>%s <a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>',
                \esc_html__('No templates exist yet, so this domain renders the standard single page. Build one, then assign it under Settings → Assign Template — designs are shared, not owned by one domain.', 'domain-for-sale'),
                \esc_url($create_url),
                \esc_html__('Create a template', 'domain-for-sale')
            )
            : sprintf(
                '<p>%s</p>',
                \esc_html__('Template design needs a template to draw. Save the domain first, then pick one here — until then its page renders the standard single page.', 'domain-for-sale')
            );

        $walk = function (array $fields) use (&$walk, $templates, $desc, $notice) {
            foreach ($fields as $index => $field) {
                // Tabs and accordions carry their own nested field lists.
                foreach (['fields', 'nested_fields'] as $nested) {
                    if (! empty($field[$nested]) && \is_array($field[$nested])) {
                        $fields[$index][$nested] = $walk($field[$nested]);
                    }
                }

                if (! empty($field['tabs']) && \is_array($field['tabs'])) {
                    foreach ($field['tabs'] as $tab_index => $tab) {
                        if (! empty($tab['fields']) && \is_array($tab['fields'])) {
                            $fields[$index]['tabs'][$tab_index]['fields'] = $walk($tab['fields']);
                        }
                    }
                }

                $id = $field['id'] ?? '';

                if ($id === DomainModel::LANDING_TEMPLATE_KEY) {
                    if (empty($templates)) {
                        unset($fields[$index]);
                        continue;
                    }

                    $fields[$index]['options'] = $templates;
                    $fields[$index]['desc']    = $desc;
                }

                if ($id === 'landing_template_missing') {
                    if (! empty($templates)) {
                        unset($fields[$index]);
                        continue;
                    }

                    $fields[$index]['content'] = $notice;
                }
            }

            return \array_values($fields);
        };

        foreach ($sections as $index => $section) {
            if (! empty($section['fields']) && \is_array($section['fields'])) {
                $sections[$index]['fields'] = $walk($section['fields']);
            }
        }

        return $sections;
    }

    /**
     * GET /domain-options — id + name for the domain picker, searched in SQL.
     *
     * Domain names live inside a serialized options blob, so the query
     * pre-filters on the blob with a LIKE and the exact name match is applied
     * afterwards in PHP. That keeps the row count bounded on a site with
     * thousands of domains instead of unserializing all of them.
     *
     * @param WP_REST_Request $request REST request.
     * @return WP_REST_Response
     */
    public function list_domain_options(WP_REST_Request $request): WP_REST_Response
    {
        global $wpdb;

        $search   = \trim(\sanitize_text_field((string) $request->get_param('search')));
        $per_page = (int) ($request->get_param('per_page') ?: 50);
        $per_page = \max(1, \min(200, $per_page));

        // `include` asks for specific domains by id, whatever the search or the
        // page size. The picker uses it to label the domain a template already
        // points at: that domain need not be in the first page of results, and
        // an answer of "no rows" is what tells the editor the reference is
        // dangling rather than merely further down the list.
        $include = \array_values(\array_filter(\array_map(
            'intval',
            \preg_split('/[^0-9]+/', (string) $request->get_param('include'), -1, PREG_SPLIT_NO_EMPTY) ?: []
        )));

        $statuses = ['publish', 'draft', 'pending', 'future', 'private'];
        $in       = \implode(',', \array_fill(0, \count($statuses), '%s'));

        // Over-fetch a little: the LIKE can match a description rather than the
        // name, and those rows are dropped below.
        $limit = $search !== '' ? $per_page * 4 : $per_page;
        $where = $search !== '' ? ' AND pm.meta_value LIKE %s' : '';

        if ($include) {
            $ids     = \implode(',', \array_fill(0, \count($include), '%d'));
            $where   = " AND p.ID IN ({$ids})";
            $search  = '';
            $limit   = \count($include);
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID, p.post_title, pm.meta_value
               FROM {$wpdb->posts} p
               JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
              WHERE p.post_type = %s
                AND p.post_status IN ({$in})
                {$where}
              ORDER BY p.post_title ASC
              LIMIT %d",
            \array_merge(
                [DomainModel::DOMAIN_OPTIONS_KEY, DomainModel::POST_TYPE],
                $statuses,
                $include ?: ($search !== '' ? ['%' . $wpdb->esc_like($search) . '%'] : []),
                [$limit]
            )
        ));

        $items  = [];
        $needle = \strtolower($search);

        foreach ((array) $rows as $row) {
            $options = \maybe_unserialize($row->meta_value);
            $name    = \is_array($options) ? \trim((string) ($options['domain_name'] ?? '')) : '';

            if ($name === '') {
                $name = $row->post_title !== '' ? $row->post_title : '#' . (int) $row->ID;
            }

            // The LIKE matched the whole blob; keep only real name matches.
            if ($needle !== '' && \strpos(\strtolower($name), $needle) === false) {
                continue;
            }

            $items[] = ['id' => (int) $row->ID, 'name' => $name];

            if (\count($items) >= $per_page) {
                break;
            }
        }

        return \rest_ensure_response([
            'items'    => $items,
            'has_more' => \count($items) >= $per_page,
        ]);
    }

    /**
     * Transient key for a user's unsaved preview of a given post.
     */
    public static function preview_transient_key(int $post_id, int $user_id): string
    {
        return 'dfs_preview_' . $post_id . '_' . $user_id;
    }

    /**
     * GET /posts/{type} — paginated list with search + status filter + counts.
     */
    public function list_posts(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => 'Unknown type.'], 404);
        }

        $per_page   = (int) ($request->get_param('per_page') ?: 20);
        $page       = (int) ($request->get_param('page') ?: 1);
        $search     = \sanitize_text_field((string) $request->get_param('search'));
        $status     = \sanitize_key((string) $request->get_param('status'));
        $date_start = \sanitize_text_field((string) $request->get_param('date_start'));
        $date_end   = \sanitize_text_field((string) $request->get_param('date_end'));
        $extension  = \sanitize_text_field((string) $request->get_param('extension'));

        // Sale method, on the one type that has one. Checked against the model's
        // own map rather than taken as given, so an unknown value filters
        // nothing out instead of silently matching nothing.
        $sale_method = \sanitize_key((string) $request->get_param('sale_method'));
        if ($cfg['post_type'] !== DomainModel::POST_TYPE || ! isset(DomainModel::sale_methods()[$sale_method])) {
            $sale_method = '';
        }

        // Sale status — whether the domain is still for sale — checked against
        // the model's map on the same terms as the sale method above.
        $sale_status = \sanitize_key((string) $request->get_param('sale_status'));
        if ($cfg['post_type'] !== DomainModel::POST_TYPE || ! isset(DomainModel::sale_statuses()[$sale_status])) {
            $sale_status = '';
        }

        $allowed_orderby = ['date', 'title', 'modified'];
        $req_orderby     = \sanitize_key((string) $request->get_param('orderby'));
        $req_order       = \strtoupper(\sanitize_key((string) $request->get_param('order')));
        $orderby         = \in_array($req_orderby, $allowed_orderby, true) ? $req_orderby : 'date';
        $order           = \in_array($req_order, ['ASC', 'DESC'], true) ? $req_order : 'DESC';

        $query_status = ($status && $status !== 'all')
            ? $status
            : ['publish', 'draft', 'pending', 'future', 'private'];

        $args = [
            'post_type'      => $cfg['post_type'],
            'post_status'    => $query_status,
            'orderby'        => $orderby,
            'order'          => $order,
        ];

        if ($date_start || $date_end) {
            $date_query = [];
            if ($date_start) {
                $date_query['after'] = $date_start;
            }
            if ($date_end) {
                $date_query['before'] = $date_end . ' 23:59:59';
            }
            $date_query['inclusive'] = true;
            $args['date_query'] = [$date_query];
        }

        // Category, the taxonomy both domain types share.
        //
        // Applied as a real tax_query on the args every path below shares,
        // rather than by filtering the rows in PHP afterwards: WP_Query does
        // the join, so found_posts and max_num_pages stay right and the filter
        // composes with search, sorting, the extension and sale filters and
        // paging without any of them needing to know about it.
        $category = \sanitize_title((string) $request->get_param('category'));

        if ($category !== '' && \in_array($cfg['post_type'], [DomainModel::TEMPLATE_POST_TYPE, DomainModel::POST_TYPE], true)) {
            $term = \get_term_by('slug', $category, DomainModel::TAXONOMY);

            if ($term instanceof \WP_Term) {
                $args['tax_query'] = [
                    [
                        'taxonomy' => DomainModel::TAXONOMY,
                        'field'    => 'term_id',
                        'terms'    => [$term->term_id],
                    ],
                ];
            } else {
                // A slug that names no term matches nothing, rather than
                // quietly falling through and listing every domain — which
                // would read as "the filter is broken", not "no such category".
                $args['post__in'] = [0];
            }
        }

        // A search term, an extension or a sale method all need PHP-side work
        // that the DB query can't do accurately (relevance ranking against the
        // real domain name, and the extension and sale method which live inside
        // serialized meta), so fetch all candidate matches and
        // filter/rank/paginate in PHP.
        if ($search !== '' || $extension !== '' || $sale_method !== '' || $sale_status !== '') {
            $args['posts_per_page'] = -1;
            $query = $this->run_search_query($args, $cfg, $search);
            $posts = $query->posts;

            // Extension filter (domain_name lives inside serialized meta).
            if ($extension !== '') {
                $posts = \array_values(\array_filter($posts, function ($post) use ($cfg, $extension) {
                    $options = \get_post_meta($post->ID, $cfg['options'], true);
                    $domain  = \is_array($options) ? (string) ($options['domain_name'] ?? '') : '';
                    $ext     = \strtolower((string) \pathinfo($domain, PATHINFO_EXTENSION));
                    return $ext === \strtolower($extension);
                }));
            }

            // Sale method filter. Read through DomainModel::sale_method() rather
            // than compared raw, so a domain saved before the field existed —
            // or with a value no longer offered — is matched as the fixed price
            // the rest of the plugin already treats it as.
            if ($sale_method !== '') {
                $posts = \array_values(\array_filter($posts, function ($post) use ($cfg, $sale_method) {
                    $options = \get_post_meta($post->ID, $cfg['options'], true);
                    $stored  = \is_array($options) ? ($options['sale_method'] ?? '') : '';
                    return DomainModel::sale_method($stored) === $sale_method;
                }));
            }

            // Sale status filter, read through the model for the same reason:
            // a domain saved before the field existed is the "available" the
            // rest of the plugin already treats it as.
            if ($sale_status !== '') {
                $posts = \array_values(\array_filter($posts, function ($post) use ($cfg, $sale_status) {
                    $options = \get_post_meta($post->ID, $cfg['options'], true);
                    $stored  = \is_array($options) ? ($options['sale_status'] ?? '') : '';
                    return DomainModel::sale_status($stored) === $sale_status;
                }));
            }

            // Relevance: keep only genuine domain/title matches (drop posts that
            // matched only because the term appears elsewhere in the options
            // blob) and order them by match priority.
            if ($search !== '') {
                $posts = $this->rank_search_results($posts, $cfg, $search);
            }

            $total = \count($posts);
            $pages = (int) \max(1, \ceil($total / $per_page));
            $slice = \array_slice($posts, ($page - 1) * $per_page, $per_page);

            $items = [];
            foreach ($slice as $post) {
                $items[] = $this->format_post_row($post, $cfg);
            }

            return \rest_ensure_response([
                'items'  => $items,
                'total'  => $total,
                'pages'  => $pages,
                'counts' => $this->status_counts($cfg['post_type']),
            ]);
        }

        $args['posts_per_page'] = $per_page;
        $args['paged']          = $page;
        $query = new \WP_Query($args);

        $items = [];
        foreach ($query->posts as $post) {
            $items[] = $this->format_post_row($post, $cfg);
        }

        return \rest_ensure_response([
            'items'  => $items,
            'total'  => (int) $query->found_posts,
            'pages'  => (int) $query->max_num_pages,
            'counts' => $this->status_counts($cfg['post_type']),
        ]);
    }

    /**
     * Normalize a domain for comparison: lowercase, strip protocol, any path and
     * a leading "www." so "https://www.Example.com/x" === "example.com".
     */
    private function normalize_domain($value): string
    {
        $value = \strtolower(\trim((string) $value));
        $value = \preg_replace('#^https?://#', '', $value);
        $value = \preg_replace('#/.*$#', '', $value);
        $value = \preg_replace('#^www\.#', '', $value);
        return (string) $value;
    }

    /**
     * Filter + rank search candidates by relevance against the real fields, so
     * unrelated domains (that only matched because the term appears elsewhere in
     * the serialized options) never leak into results. Priority:
     *   1) exact domain match, 2) exact title match,
     *   3) partial domain match, 4) partial title match.
     * Posts matching none of these are dropped. Ties keep the incoming order
     * (date DESC).
     *
     * @param \WP_Post[] $posts
     * @return \WP_Post[]
     */
    private function rank_search_results(array $posts, array $cfg, string $search): array
    {
        $term      = \strtolower(\trim($search));
        $term_norm = $this->normalize_domain($search);

        $scored = [];
        foreach ($posts as $i => $post) {
            $options = \get_post_meta($post->ID, $cfg['options'], true);
            $domain  = \is_array($options) ? (string) ($options['domain_name'] ?? '') : '';
            $domain_norm = $this->normalize_domain($domain);
            $title   = \strtolower((string) $post->post_title);

            $score = 0;
            if ($domain_norm !== '' && $term_norm !== '' && $domain_norm === $term_norm) {
                $score = 1; // exact domain
            } elseif ($title !== '' && $title === $term) {
                $score = 2; // exact title
            } elseif ($domain_norm !== '' && $term_norm !== '' && \strpos($domain_norm, $term_norm) !== false) {
                $score = 3; // partial domain
            } elseif ($term !== '' && \strpos($title, $term) !== false) {
                $score = 4; // partial title
            }

            if ($score > 0) {
                $scored[] = ['post' => $post, 'score' => $score, 'i' => $i];
            }
        }

        \usort($scored, static function ($a, $b) {
            return $a['score'] <=> $b['score'] ?: $a['i'] <=> $b['i'];
        });

        return \array_map(static fn($row) => $row['post'], $scored);
    }

    /**
     * Run a list query that searches by post title OR domain name.
     *
     * When a search term is present, temporary SQL clause filters widen the
     * query to also match the domain name (stored inside the serialized options
     * meta). With no term, this is a plain WP_Query so pagination/counts behave
     * exactly as before.
     */
    private function run_search_query(array $args, array $cfg, string $search): \WP_Query
    {
        if ($search === '') {
            return new \WP_Query($args);
        }

        $remove = $this->add_search_filters($cfg, $search);
        $query  = new \WP_Query($args);
        $remove();

        return $query;
    }

    /**
     * Register posts_join/posts_where/posts_distinct filters that make a search
     * match either the post title or the domain name. Returns a callable that
     * removes them again (so the filters never leak into other queries).
     *
     * The domain name is part of the serialized options meta, so the WHERE
     * clause LIKE-matches that meta value joined onto the post.
     */
    private function add_search_filters(array $cfg, string $search): callable
    {
        global $wpdb;

        $like = '%' . $wpdb->esc_like($search) . '%';

        $join = static function ($join) use ($wpdb, $cfg) {
            $join .= $wpdb->prepare(
                " LEFT JOIN {$wpdb->postmeta} AS dfs_search ON ({$wpdb->posts}.ID = dfs_search.post_id AND dfs_search.meta_key = %s) ",
                $cfg['options']
            );
            return $join;
        };

        $where = static function ($where) use ($wpdb, $like) {
            $where .= $wpdb->prepare(
                " AND ( {$wpdb->posts}.post_title LIKE %s OR dfs_search.meta_value LIKE %s ) ",
                $like,
                $like
            );
            return $where;
        };

        $distinct = static function () {
            return 'DISTINCT';
        };

        \add_filter('posts_join', $join);
        \add_filter('posts_where', $where);
        \add_filter('posts_distinct', $distinct);

        return static function () use ($join, $where, $distinct) {
            \remove_filter('posts_join', $join);
            \remove_filter('posts_where', $where);
            \remove_filter('posts_distinct', $distinct);
        };
    }

    /**
     * GET /taxonomy/{taxonomy} — every term name in a taxonomy, so the editor's
     * category field can offer existing terms while still accepting new ones.
     */
    public function list_terms(WP_REST_Request $request): WP_REST_Response
    {
        $taxonomy = \sanitize_key((string) $request['taxonomy']);

        if (! \taxonomy_exists($taxonomy)) {
            return new WP_REST_Response(['message' => 'Unknown taxonomy.'], 404);
        }

        $terms = \get_terms([
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
            'orderby'    => 'name',
        ]);

        if (\is_wp_error($terms)) {
            return \rest_ensure_response(['terms' => []]);
        }

        // How many *domains* each term actually holds. WordPress's own `count`
        // is not usable here: the taxonomy is shared with templates, and it
        // excludes trashed posts, so a term left over from a deleted template
        // reports 0 while still appearing in the list. A category the picker
        // offers but no domain carries can only ever produce an empty section,
        // so the editor shows this alongside the name.
        $domain_counts = Categories::domain_counts();

        return \rest_ensure_response([
            'terms' => \array_map(static function ($term) use ($domain_counts) {
                return [
                    'id'      => (int) $term->term_id,
                    'name'    => $term->name,
                    'slug'    => $term->slug,
                    'count'   => $term->count,
                    'parent'  => (int) $term->parent,
                    'domains' => (int) ($domain_counts[$term->term_id] ?? 0),
                ];
            }, $terms),
        ]);
    }


    /**
     * Replace the stored term names in an options blob with the post's real
     * assigned terms, so the editor never shows a stale copy.
     */
    private function hydrate_terms(int $post_id, array $cfg, array $options): array
    {
        foreach (PostStore::OPTION_TAXONOMIES[$cfg['post_type']] ?? [] as $option_id => $taxonomy) {
            // Term ids, not names. Once the taxonomy is hierarchical a name is
            // no longer a unique handle — two "Shoes" under different parents
            // are different categories — so the editor round-trips ids and
            // renders the names it already has from the term list.
            $terms = \wp_get_object_terms($post_id, $taxonomy, ['fields' => 'ids']);
            $options[$option_id] = \is_wp_error($terms) ? [] : \array_map('intval', \array_values($terms));
        }

        return $options;
    }

    /**
     * Name and slug for each of a row's category term ids, in the order given.
     *
     * The list prints the names and links each one to its own filtered view,
     * which is addressed by slug — the same handle the public taxonomy archive
     * uses. Ids are resolved rather than queried again so the labels always
     * describe the very terms the editor round-trips, and get_term() reads the
     * term cache WP_Query has already primed for this page.
     *
     * @param array<int,int> $term_ids Term ids.
     * @return array<int,array{name:string,slug:string}>
     */
    private function category_terms(array $term_ids): array
    {
        $terms = [];

        foreach ($term_ids as $term_id) {
            $term = \get_term((int) $term_id, DomainModel::TAXONOMY);

            // A term deleted since it was assigned resolves to null or a
            // WP_Error; the row simply does not name it rather than printing
            // an id or a link that leads nowhere.
            if ($term instanceof \WP_Term) {
                $terms[] = [
                    'name' => $term->name,
                    'slug' => $term->slug,
                    'link' => (string) \get_term_link($term),
                ];
            }
        }

        return $terms;
    }

    /**
     * GET /posts/{type}/extensions — distinct domain extensions currently in use,
     * derived from the domain_name meta field across all non-trashed posts.
     */
    public function list_extensions(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => 'Unknown type.'], 404);
        }

        $posts = \get_posts([
            'post_type'      => $cfg['post_type'],
            'post_status'    => ['publish', 'draft', 'pending', 'future', 'private'],
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ]);

        $extensions = [];
        foreach ($posts as $post_id) {
            $options = \get_post_meta($post_id, $cfg['options'], true);
            $domain  = \is_array($options) ? (string) ($options['domain_name'] ?? '') : '';
            $ext     = \strtolower((string) \pathinfo($domain, PATHINFO_EXTENSION));
            if ($ext !== '') {
                $extensions[$ext] = true;
            }
        }

        $extensions = \array_keys($extensions);
        \sort($extensions);

        return \rest_ensure_response(['extensions' => $extensions]);
    }

    /**
     * Build the row payload the React list table needs.
     */
    private function format_post_row(\WP_Post $post, array $cfg): array
    {
        $options = \get_post_meta($post->ID, $cfg['options'], true);
        $layouts = \get_post_meta($post->ID, $cfg['layouts'], true);
        $options = \is_array($options) ? $options : [];
        $layouts = \is_array($layouts) ? $layouts : [];

        $apply_on = isset($options['dfs_apply_on']) ? \ucwords(\str_replace('_', ' ', $options['dfs_apply_on'])) : '';
        // "Choose Template" now lives in the options blob; fall back to the legacy
        // dfs_layouts location for posts not yet migrated.
        $preset_raw = $options['dfs_layout_preset'] ?? ($layouts['dfs_layout_preset'] ?? '');
        $preset   = $preset_raw !== '' ? \ucwords(\str_replace(['_layout', '_'], [' ', ' '], $preset_raw)) : '';

        // Raw layout preset key, used by the list table to pick a per-row icon
        // (e.g. listings: grid_layout -> grid icon, list_layout -> list icon).
        // No `listing_layout_preset` fallback: that option was removed and every
        // listing renders as a grid now, so reading the stale stored value would
        // still badge old rows with a list icon for a layout they no longer use.
        $layout_type = $options['dfs_layout_preset']
            ?? $layouts['dfs_layout_preset']
            ?? '';

        // Which domain this row is about. A template no longer owns a domain
        // name — it points at a domain record — so the list resolves the
        // relation rather than printing the copy left in its own blob, which
        // is pre-split history and goes stale the moment the selection changes.
        // DomainResolver falls back to that blob when nothing is selected yet.
        $domain_name = $options['domain_name'] ?? '';
        if ($cfg['post_type'] === DomainModel::TEMPLATE_POST_TYPE) {
            $merged      = DomainResolver::merged_for_template((int) $post->ID);
            $domain_name = (string) ($merged['domain_name'] ?? $domain_name);
        }

        $row = [
            'id'          => $post->ID,
            'title'       => $post->post_title ?: \__('(no title)', 'domain-for-sale'),
            'status'      => $post->post_status,
            'date'        => \get_the_date('M j, Y', $post),
            'shortcode'   => $this->shortcode_for((int) $post->ID, $cfg),
            'domain_name' => $domain_name,
            'apply_on'      => $apply_on,
            'apply_on_raw'  => $options['dfs_apply_on'] ?? 'shortcode',
            'layout'      => $preset,
            'layout_type' => $layout_type,
            'offers'      => $this->submission_count($cfg, (int) $post->ID, $domain_name),
            'thumbnail'   => \get_the_post_thumbnail_url($post->ID, 'full') ?: '',
            'view_url'    => $this->view_url($post, $cfg),
        ];

        // Sale-model columns the domains table renders as badges.
        //
        // Both post types, since the 3.7.0 split: the sale model belongs to the
        // domain record now, and a template still reports the one it resolves
        // to. Gated on the template type alone — as it was when the template
        // *was* the domain — these keys went missing from the rows of the very
        // screen the comment above names.
        if (in_array($cfg['post_type'], [DomainModel::TEMPLATE_POST_TYPE, DomainModel::POST_TYPE], true)) {
            $row['tagline']       = $options['listing_tagline'] ?? '';
            $row['sale_method']   = DomainModel::sale_method($options['sale_method'] ?? '');
            $row['sale_status']   = DomainModel::sale_status($options['sale_status'] ?? '');
            $row['featured']      = ! empty($options['featured']);
            $row['price_reduced'] = DomainModel::is_price_reduced($options);
            $row['price']         = DomainModel::effective_price($options);
            $dfs_category_ids      = $this->hydrate_terms($post->ID, $cfg, [])['domain_categories'] ?? [];
            $row['categories']     = $dfs_category_ids;
            // Readable names alongside the ids. The editor selects by id, but
            // the list needs something to print under each row's name, and
            // deriving both from the same call keeps the two from disagreeing.
            $row['category_terms'] = $this->category_terms($dfs_category_ids);
        }

        return $row;
    }

    /**
     * How many buyer submissions a domain has received.
     *
     * Offers only. Pro counts bids alongside them, because there its Offers
     * panel merges the two into one table and a count drawn from the offers
     * table alone would contradict the page it links to. There are no bids
     * here — auctions ship with Pro, along with the table that stores them —
     * so the offers count is the whole answer.
     *
     * Offers carry the domain *name* inside a serialized payload with no
     * foreign key, so they are matched by name.
     *
     * Only meaningful for domains and the templates that render them; a listing
     * receives neither and returns 0.
     *
     * @param array  $cfg         Type config.
     * @param int    $post_id     The post this row is about.
     * @param string $domain_name Domain name to match offers on.
     * @return int
     */
    private function submission_count(array $cfg, int $post_id, string $domain_name): int
    {
        $counts_submissions = in_array(
            $cfg['post_type'],
            array('dfs_template', DomainModel::POST_TYPE),
            true
        );

        if (! $counts_submissions) {
            return 0;
        }

        // Normalizing and the missing-table check both live in DomainOffers, so
        // the count here is by construction the same set a delete would remove.
        return '' !== $domain_name ? DomainOffers::count_for_domain($domain_name) : 0;
    }

    /**
     * Status counts for the list tabs.
     */
    private function status_counts(string $post_type): array
    {
        $counts = \wp_count_posts($post_type);
        $all = (int) ($counts->publish ?? 0)
            + (int) ($counts->draft ?? 0)
            + (int) ($counts->pending ?? 0)
            + (int) ($counts->future ?? 0)
            + (int) ($counts->private ?? 0);

        return [
            'all'     => $all,
            'publish' => (int) ($counts->publish ?? 0),
            'draft'   => (int) ($counts->draft ?? 0),
            'trash'   => (int) ($counts->trash ?? 0),
        ];
    }

    /**
     * DELETE /posts/{type}/{id} — trash, or delete for good when already
     * trashed or ?force=1.
     */
    public function delete_post(WP_REST_Request $request): WP_REST_Response
    {
        return $this->store_response(
            $this->store()->delete((string) $request['type'], (int) $request['id'], (bool) $request->get_param('force'))
        );
    }

    /**
     * POST /posts/{type}/{id}/restore — untrash.
     */
    public function restore_post(WP_REST_Request $request): WP_REST_Response
    {
        return $this->store_response($this->store()->restore((string) $request['type'], (int) $request['id']));
    }

    /**
     * POST /posts/{type}/{id}/duplicate — clone a post (title + all meta) as a draft.
     */
    public function duplicate_post(WP_REST_Request $request): WP_REST_Response
    {
        $new_id = $this->store()->duplicate((string) $request['type'], (int) $request['id']);
        if (\is_wp_error($new_id)) {
            return $this->store_error($new_id);
        }

        return \rest_ensure_response(['duplicated' => true, 'id' => $new_id]);
    }

    /**
     * GET /posts/{type}/bulk-edit-fields — the editable fields, as schema.
     *
     * Whole field definitions rather than a list of ids: the dialog renders
     * each one with the same renderer the editor uses, so it needs the control
     * type, its options and its labels. Pulled out of the type's own schema, so
     * a field reworded or re-optioned there is reworded here too.
     *
     * Returned in the order BULK_EDITABLE names them, not the order the schema
     * happens to declare them — that list is grouped by what the fields are
     * about, and the dropdown reads better for it.
     *
     * @param WP_REST_Request $request REST request.
     * @return WP_REST_Response
     */
    public function bulk_edit_fields(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => 'Unknown type.'], 404);
        }

        $allowed = PostStore::BULK_EDITABLE[$cfg['post_type']] ?? [];
        if (! $allowed) {
            return \rest_ensure_response(['fields' => []]);
        }

        $found = [];

        $walk = function (array $fields) use (&$walk, $allowed, &$found) {
            foreach ($fields as $field) {
                foreach (['fields', 'nested_fields'] as $nested) {
                    if (! empty($field[$nested]) && \is_array($field[$nested])) {
                        $walk($field[$nested]);
                    }
                }

                if (! empty($field['tabs']) && \is_array($field['tabs'])) {
                    foreach ($field['tabs'] as $tab) {
                        if (! empty($tab['fields']) && \is_array($tab['fields'])) {
                            $walk($tab['fields']);
                        }
                    }
                }

                $id = $field['id'] ?? '';

                if ($id !== '' && \in_array($id, $allowed, true)) {
                    // The dialog sets one value for every selected record, so a
                    // rule about *this* record's other fields cannot be
                    // evaluated and would only hide the control.
                    unset($field['dependency'], $field['disabled_when']);

                    // Layout and prose belong to the editor this was lifted
                    // from. `row_layout` in particular claims a 250px label
                    // column of its own, which inside the dialog's own two
                    // columns overflows into the field picker beside it; the
                    // rest is context the dialog states once in its own words.
                    unset(
                        $field['row_layout'],
                        $field['inline_control'],
                        $field['hint_only'],
                        $field['title_help'],
                        $field['subtitle'],
                        $field['desc'],
                        $field['badge'],
                        $field['nested'],
                        $field['nested_fields']
                    );

                    $found[$id] = $field;
                }
            }
        };

        foreach ($this->normalize_sections($this->get_registered_sections($cfg['options'])) as $tab) {
            $walk($tab['fields'] ?? []);

            foreach ($tab['subs'] ?? [] as $sub) {
                $walk($sub['fields'] ?? []);
            }
        }

        $ordered = [];
        foreach ($allowed as $id) {
            if (isset($found[$id])) {
                $ordered[] = $found[$id];
            }
        }

        // The landing-template picker's options are the site's designs, which
        // only a live request can name — the same reason the editor fills them
        // per request rather than in the schema.
        foreach ($ordered as $index => $field) {
            if (($field['id'] ?? '') === DomainModel::LANDING_TEMPLATE_KEY) {
                $ordered[$index]['options'] = $this->bulk_template_choices();
            }
        }

        return \rest_ensure_response(['fields' => $ordered]);
    }

    /**
     * Published designs, as id => name, for the bulk landing-template picker.
     *
     * @return array<string,string>
     */
    private function bulk_template_choices(): array
    {
        $choices = [];

        foreach (\get_posts([
            'post_type'      => DomainModel::TEMPLATE_POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]) as $template) {
            $choices[(string) $template->ID] = $template->post_title !== ''
                ? $template->post_title
                : sprintf(
                    /* translators: %d: template post id. */
                    \__('Template #%d', 'domain-for-sale'),
                    $template->ID
                );
        }

        return $choices;
    }

    /**
     * POST /posts/{type}/bulk-edit — Pro only.
     *
     * The dialog is shipped and shown, blurred behind the upgrade card, because
     * a locked feature a seller cannot see is one they cannot want. The write
     * lives in Pro; this route exists so a client that gets past the interface
     * — an older build, a direct request — is refused by the server rather than
     * by a disabled button.
     *
     * bulk-edit-fields above stays open on purpose: it returns field
     * definitions and no site data, and it is what the blurred teaser renders.
     *
     * @return WP_REST_Response
     */
    public function bulk_edit_posts(): WP_REST_Response
    {
        return new WP_REST_Response(
            ['message' => \__('Editing many domains at once is available in the Pro version.', 'domain-for-sale')],
            403
        );
    }

    /**
     * POST /posts/{type}/bulk — { action: trash|restore|delete, ids: [] }.
     */
    public function bulk_posts(WP_REST_Request $request): WP_REST_Response
    {
        return $this->store_response($this->store()->bulk_action(
            (string) $request['type'],
            \sanitize_key((string) $request->get_param('action')),
            (array) $request->get_param('ids')
        ));
    }

    /**
     * The shared save path (lazily, so only routes that write pay for it).
     *
     * @return PostStore
     */
    private function store(): PostStore
    {
        if (null === $this->store) {
            $this->store = new PostStore();
        }
        return $this->store;
    }

    /**
     * A store result as a REST response.
     *
     * @param array|\WP_Error $result What the store returned.
     * @return WP_REST_Response
     */
    private function store_response($result): WP_REST_Response
    {
        return \is_wp_error($result) ? $this->store_error($result) : \rest_ensure_response($result);
    }

    /**
     * A store error as the body the editor reads: code, message and field
     * when the error belongs to a field, otherwise just the message.
     *
     * @param \WP_Error $error The error.
     * @return WP_REST_Response
     */
    private function store_error(\WP_Error $error): WP_REST_Response
    {
        $data = (array) $error->get_error_data();
        $body = isset($data['field'])
            ? ['code' => $error->get_error_code(), 'message' => $error->get_error_message(), 'field' => $data['field']]
            : ['message' => $error->get_error_message()];

        return new WP_REST_Response($body, (int) ($data['status'] ?? 500));
    }

    /**
     * Remove the records a permanently-deleted post leaves behind.
     *
     * Hooked on `before_delete_post`, so the post's meta is still readable —
     * the domain name has to be looked up before it goes. Covers every
     * permanent-deletion path: single delete, bulk delete, and force-delete of
     * an already-trashed post. Trashing alone removes nothing; a trashed post
     * can be restored, and its offers with it.
     *
     * The two record types belong to different posts, which is why they are
     * handled separately:
     *
     * - **Offers** are keyed by domain name and belong to the domain. They are
     *   deleted with the `dfs_domain`. Before 3.7.0 this ran for `dfs_template`
     *   instead, which since the split meant deleting a domain left its offers
     *   orphaned, while deleting a *template* destroyed the offers of a domain
     *   that still existed and might still be rendered by another template.
     * - **View records** are keyed by post id, and the id recorded is the
     *   template's (see Frontend::track_domain_impression, which counts views
     *   of `dfs_template`). They are deleted with the template.
     *
     * @param int      $post_id ID of the post being permanently deleted.
     * @param \WP_Post $post    The post object.
     */
    public function cascade_delete_domain_offers(int $post_id, \WP_Post $post): void
    {
        if ($post->post_type === DomainModel::POST_TYPE) {
            $options = \get_post_meta($post_id, DomainModel::DOMAIN_OPTIONS_KEY, true);
            $name    = \is_array($options) ? (string) ($options['domain_name'] ?? '') : '';

            // A domain with no name in its blob still shows its post title in
            // the admin, and offers may have been recorded against that.
            if ('' === \trim($name)) {
                $name = (string) $post->post_title;
            }

            if ('' !== \trim($name)) {
                DomainOffers::delete_for_domain($name);
            }

            return;
        }

        if ($post->post_type !== DomainModel::TEMPLATE_POST_TYPE) {
            return;
        }

        global $wpdb;

        $views_table = $wpdb->prefix . 'dfs_domain_views';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->get_var("SHOW TABLES LIKE '{$views_table}'") === $views_table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->delete($views_table, ['domain_id' => $post_id], ['%d']);
        }
    }

    /**
     * GET /schema/{type} — schema + defaults for a fresh (new) post.
     */
    public function get_post_schema(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => 'Unknown type.'], 404);
        }

        $schema = $this->full_schema($cfg);

        // The "new domain" screen serves this, and a domain that does not exist
        // yet can have no template pointing at it. Resolved the same way as a
        // saved one, which drops the picker instead of drawing an empty
        // dropdown beside an empty notice.
        if ($cfg['post_type'] === DomainModel::POST_TYPE) {
            $schema['options']['schema'] = $this->fill_landing_template_field(
                $schema['options']['schema'],
                0,
                []
            );
        }

        return \rest_ensure_response($schema);
    }

    /**
     * GET /posts/{type}/{id} — post fields, meta values (merged with defaults),
     * schema and a preview URL for the editor.
     */
    public function get_post_item(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        $id  = (int) $request['id'];
        $post = \get_post($id);
        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => 'Not found.'], 404);
        }

        $schema = $this->full_schema($cfg);

        $layouts = \get_post_meta($id, $cfg['layouts'], true);
        $options = \get_post_meta($id, $cfg['options'], true);
        $layouts = \is_array($layouts) ? $layouts : [];
        $options = \is_array($options) ? $options : [];

        // "Choose Template" moved from the layouts blob to the options blob in
        // 3.6.0. Backfill from the legacy location for any post not yet migrated
        // so the editor (and its dependency rules) always see the real value
        // rather than the schema default.
        if (! isset($options['dfs_layout_preset']) && isset($layouts['dfs_layout_preset'])) {
            $options['dfs_layout_preset'] = $layouts['dfs_layout_preset'];
        }

        // Both of this domain's landing-page fields are left exactly as stored,
        // blank included. They used to be pre-filled with the answer the domain
        // currently resolves to, so the editor showed something rather than an
        // empty control — but the editor writes back what it is given, so
        // opening a domain and saving it turned an unstated answer into a
        // stated one. Once assignment rules existed that was no longer
        // cosmetic: a domain stamped with 'global' opts out of every rule, and
        // one stamped with a template id is pinned to whichever design the
        // rules happened to give it that day.
        //
        // What the domain actually renders, and where that came from, is said
        // in the picker's description instead — see fill_landing_template_field().
        if ($cfg['post_type'] === DomainModel::POST_TYPE) {
            $schema['options']['schema'] = $this->fill_landing_template_field(
                $schema['options']['schema'],
                $id,
                $options
            );
        }

        $options = $this->hydrate_terms($id, $cfg, $options);

        return \rest_ensure_response([
            'post'   => [
                'id'     => $post->ID,
                'title'  => $post->post_title,
                'status' => $post->post_status,
                'slug'   => $post->post_name,
            ],
            'values' => [
                'layouts' => \array_merge($schema['layouts']['defaults'], $layouts),
                'options' => \array_merge($schema['options']['defaults'], $options),
            ],
            'shortcode'   => $this->shortcode_for((int) $post->ID, $cfg),
            'schema'      => $schema,
            'preview_url' => $this->preview_url($post, $cfg),
            'page_url'    => $this->page_url($post, $cfg),
        ]);
    }

    /**
     * POST /posts/{type} — create a domain, template or listing.
     */
    public function create_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        $id  = $this->store()->create((string) $request['type'], $request->get_params());
        if (\is_wp_error($id)) {
            return $this->store_error($id);
        }

        $post = \get_post($id);

        return \rest_ensure_response([
            'id'          => $id,
            'slug'        => $post ? $post->post_name : '',
            'shortcode'   => $this->shortcode_for((int) $id, $cfg),
            'preview_url' => $this->preview_url($post, $cfg),
            'page_url'    => $this->page_url($post, $cfg),
        ]);
    }

    /**
     * PUT /posts/{type}/{id} — update title/status + meta blobs.
     */
    public function update_post(WP_REST_Request $request): WP_REST_Response
    {
        $id = $this->store()->update((string) $request['type'], (int) $request['id'], $request->get_params());
        if (\is_wp_error($id)) {
            return $this->store_error($id);
        }

        $saved = \get_post($id);

        return \rest_ensure_response([
            'saved' => true,
            'id'    => $id,
            'slug'  => $saved ? $saved->post_name : '',
        ]);
    }

    /**
     * The public page this post is reachable at, or '' when it has none yet.
     *
     * A `dfs_domain` is not publicly queryable — it records what is for sale,
     * and the page a buyer lands on is the template that renders it. So a
     * domain's URL is that template's, and a domain nothing points at yet
     * genuinely has no page rather than a broken one.
     *
     * Everything else is reachable at its own permalink.
     *
     * @param \WP_Post|null $post The post being described.
     * @param array         $cfg  Its type config.
     * @return string
     */
    private function page_url($post, array $cfg): string
    {
        if (! $post) {
            return '';
        }

        if ($cfg['post_type'] === DomainModel::POST_TYPE) {
            return DomainResolver::permalink_for_domain((int) $post->ID);
        }

        return (string) (\get_permalink($post) ?: '');
    }

    /**
     * POST /posts/{type}/{id}/set-replace-theme
     */
    public function set_replace_theme(WP_REST_Request $request)
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $post || $post->post_type !== $cfg['post_type']) {
            return new \WP_REST_Response(['message' => 'Post not found'], 404);
        }

        if ($post->post_status !== 'publish') {
            return new \WP_REST_Response(['message' => 'Only published domains can be set as Replace Theme'], 400);
        }

        $opts = \get_post_meta($id, $cfg['options'], true);
        $opts = \is_array($opts) ? $opts : [];
        $opts['dfs_apply_on'] = 'replace_theme';
        \update_post_meta($id, $cfg['options'], $opts);

        $this->store()->demote_other_replace_theme($id);

        return \rest_ensure_response(['message' => 'Replace Theme set successfully']);
    }

    /**
     * POST /posts/{type}/{id}/remove-replace-theme
     */
    public function remove_replace_theme(WP_REST_Request $request)
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $post || $post->post_type !== $cfg['post_type']) {
            return new \WP_REST_Response(['message' => 'Post not found'], 404);
        }

        $opts = \get_post_meta($id, $cfg['options'], true);
        if (\is_array($opts) && ($opts['dfs_apply_on'] ?? '') === 'replace_theme') {
            $opts['dfs_apply_on'] = 'shortcode';
            \update_post_meta($id, $cfg['options'], $opts);
        }

        return \rest_ensure_response(['message' => 'Replace Theme removed successfully']);
    }

}
