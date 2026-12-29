<?php

/**
 * The save path for domains, templates and listings.
 *
 * Every write the admin editor makes — create, update, trash, restore,
 * delete, duplicate, bulk actions — runs through this class, so any
 * other caller (the MCP tools) saves exactly the way the editor does: the same
 * sanitizing, required-field and duplicate-name checks, category terms, Pro
 * gate, indexed meta and replace-theme rule. PostsRest keeps the routes and
 * turns what this returns into REST responses.
 *
 * Moved out of PostsRest without a change in behaviour; the check is
 * tools/tests/post-store-parity.sh.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Data
 */

namespace ThemeAtelier\DomainForSale\Admin\Data;

use ThemeAtelier\DomainForSale\Admin\Rest\AbstractRestController;
use ThemeAtelier\DomainForSale\Admin\Rest\PostsRest;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\DomainRegistry;
use ThemeAtelier\DomainForSale\Includes\DomainResolver;
use ThemeAtelier\DomainForSale\Includes\DomainLogo;
use ThemeAtelier\DomainForSale\Includes\MarketplaceLinks;
use ThemeAtelier\DomainForSale\Admin\Views\Metabox\BuyerControls;
use ThemeAtelier\DomainForSale\Admin\Views\Metabox\DomainForSalePageOptions;
use ThemeAtelier\DomainForSale\Admin\Views\Metabox\DomainOptions;

if (! defined('ABSPATH')) {
    die;
}

class PostStore extends AbstractRestController
{
    /**
     * The taxonomy each post type exposes in its editor, keyed by the option id
     * that holds the selected term names.
     *
     * Terms are real taxonomy terms (so listings can query them) but they are
     * edited as part of the options blob, so they are translated in both
     * directions around every read and write.
     */
    public const OPTION_TAXONOMIES = [
        'dfs_template'         => ['domain_categories' => DomainModel::TAXONOMY],
        DomainModel::POST_TYPE => ['domain_categories' => DomainModel::TAXONOMY],
    ];

    /**
     * Fields a bulk edit may write, per post type.
     *
     * An allowlist, not "whatever the schema has". Two reasons: a bulk write
     * skips the single-record editor's own guards, and some fields are identity
     * — setting forty domains to one name would collide with the uniqueness
     * rule and leave the catalogue unusable. Anything absent here is edited one
     * record at a time, deliberately.
     */
    public const BULK_EDITABLE = [
        DomainModel::POST_TYPE => [
            // Sale terms.
            'sale_method',
            'asking_price',
            'reduced_price',
            'accept_below_asking',
            'enable_escrow_buy_now',
            'purchase_method',
            'minimum_offer',
            // Auction configuration.
            'bid_deadline',
            'minimum_bid',
            'bid_increment',
            'reserve_price',
            'show_countdown',
            'show_bid_count',
            'show_highest_bid',
            'show_bidders',
            // Availability and presentation.
            'sale_status',
            'sold_date',
            'featured',
            'listing_tagline',
            'domain_categories',
            // Which page each one renders.
            'single_page_display',
            DomainModel::LANDING_TEMPLATE_KEY,
        ],
    ];

    /**
     * The one field each post type cannot be saved without.
     *
     * A domain with no name is not a domain: it is what offers are recorded
     * against, what templates resolve by, and what the duplicate check keys on.
     * A template with no domain selected renders an empty page — it has nothing
     * to advertise.
     *
     * @var array<string,string> post type => option key
     */
    private const REQUIRED_OPTION = [
        DomainModel::POST_TYPE => 'domain_name',
        // A template no longer has to name a domain. It is a design, and which
        // domains render it is answered under Settings → Assign Template — a
        // design shared by a portfolio names none of them. The field survives
        // as the preview subject; see DomainForSalePageOptions.
    ];

    /**
     * The store is not a controller: it registers no routes and hooks nothing.
     * It extends the base controller only for the schema and sanitizing
     * helpers the save path shares with the editor (type_config,
     * get_registered_sections, collect_field_types, sanitize_values).
     */
    public function __construct()
    {
    }

    public function register_routes(): void
    {
    }

    /**
     * Type config for a REST type slug (domains, domain, listing), or null.
     *
     * @param string $type Type slug.
     * @return array|null
     */
    public function config(string $type): ?array
    {
        return $this->type_config($type);
    }

    /**
     * Create a domain, template or listing.
     *
     * @param string $type   Type slug.
     * @param array  $params title, status, slug, options, layouts, preview_draft.
     * @return int|\WP_Error The new post id.
     */
    public function create(string $type, array $params)
    {
        $cfg = $this->type_config($type);
        if (! $cfg) {
            return new \WP_Error('dfs_unknown_type', 'Unknown type.', ['status' => 404]);
        }

        $title  = \sanitize_text_field((string) ($params['title'] ?? ''));
        $status = $this->valid_status((string) ($params['status'] ?? ''));

        // Refuse before the post exists, so a rejected create leaves nothing
        // behind to clean up.
        $missing = $this->required_field_error($cfg, $params);
        if ($missing) {
            return $missing;
        }

        $conflict = $this->duplicate_domain_error($cfg, $params, 0);
        if ($conflict) {
            return $conflict;
        }

        // A domain saved without a title falls back to its name rather than to
        // "(no title)", which WordPress would turn into the slug "no-title" —
        // and "no-title-2" for the next one. The name is required on a domain,
        // so there is always something better to use.
        if ('' === $title && $cfg['post_type'] === DomainModel::POST_TYPE) {
            $options = $params['options'] ?? null;
            $title   = \is_array($options)
                ? \sanitize_text_field((string) ($options['domain_name'] ?? ''))
                : '';
        }

        $insert = [
            'post_type'   => $cfg['post_type'],
            'post_title'  => $title ?: \__('(no title)', 'domain-for-sale'),
            'post_status' => $status,
        ];

        // Left out when empty so WordPress names the post after its title, as
        // it does for anything created outside this editor.
        $slug = \sanitize_title((string) ($params['slug'] ?? ''));
        if ('' !== $slug) {
            $insert['post_name'] = $slug;
        }

        $id = \wp_insert_post($insert, true);

        if (\is_wp_error($id)) {
            return new \WP_Error('dfs_insert_failed', $id->get_error_message(), ['status' => 500]);
        }

        $this->persist_meta($id, $cfg, $params);

        return (int) $id;
    }

    /**
     * Update a post's title, status, slug and saved options/layouts.
     *
     * @param string $type   Type slug.
     * @param int    $id     Post id.
     * @param array  $params title, status, slug, options, layouts (each optional).
     * @return int|\WP_Error The post id.
     */
    public function update(string $type, int $id, array $params)
    {
        $cfg  = $this->type_config($type);
        $post = \get_post($id);
        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new \WP_Error('dfs_not_found', 'Not found.', ['status' => 404]);
        }

        $missing = $this->required_field_error($cfg, $params);
        if ($missing) {
            return $missing;
        }

        // Renaming a domain onto a name another one already holds is the same
        // conflict as creating a duplicate; a post keeps its own name freely.
        $conflict = $this->duplicate_domain_error($cfg, $params, $id);
        if ($conflict) {
            return $conflict;
        }

        $update = ['ID' => $id];
        if (($params['title'] ?? null) !== null) {
            $update['post_title'] = \sanitize_text_field((string) $params['title']);
        }
        if (($params['status'] ?? null) !== null) {
            $update['post_status'] = $this->valid_status((string) $params['status']);
        }
        // Only a non-empty slug is applied. An empty post_name tells WordPress
        // to regenerate the slug from the title, so honouring "" would silently
        // rewrite the permalink of every post whose editor does not offer the
        // field — a domain record has no URL of its own and always submits "".
        $slug = \sanitize_title((string) ($params['slug'] ?? ''));
        if ('' !== $slug && $slug !== $post->post_name) {
            $update['post_name'] = $slug;
        }
        if (count($update) > 1) {
            \wp_update_post($update);
        }

        $this->persist_meta($id, $cfg, $params);

        // When a domain leaves "publish" status, it cannot remain replace_theme.
        $this->maybe_demote_replace_theme($id, $cfg);

        // Re-read rather than echoing what was sent: WordPress dedupes slugs on
        // write ("about" → "about-2"), and the editor must show the name the
        // post actually ended up with.

        return $id;
    }

    /**
     * Move a post to the Trash, or delete it for good when it is already
     * there or $force is set.
     *
     * @param string $type  Type slug.
     * @param int    $id    Post id.
     * @param bool   $force Delete permanently.
     * @return array|\WP_Error trashed|deleted and id.
     */
    public function delete(string $type, int $id, bool $force = false)
    {
        $cfg = $this->type_config($type);
        if (! $cfg || \get_post_type($id) !== $cfg['post_type']) {
            return new \WP_Error('dfs_not_found', 'Not found.', ['status' => 404]);
        }

        // Deleting a post deletes that post. A domain and the templates that
        // render it are separate records with separate lifecycles: removing a
        // domain must never take a template with it, and removing a template
        // must not be undone by regenerating one in its place.
        if ($force || \get_post_status($id) === 'trash') {
            \wp_delete_post($id, true);
            return ['deleted' => true, 'id' => $id];
        }

        \wp_trash_post($id);
        return ['trashed' => true, 'id' => $id];
    }

    /**
     * Take a post out of the Trash.
     *
     * @param string $type Type slug.
     * @param int    $id   Post id.
     * @return array|\WP_Error restored and id.
     */
    public function restore(string $type, int $id)
    {
        $cfg = $this->type_config($type);
        if (! $cfg || \get_post_type($id) !== $cfg['post_type']) {
            return new \WP_Error('dfs_not_found', 'Not found.', ['status' => 404]);
        }
        \wp_untrash_post($id);
        return ['restored' => true, 'id' => $id];
    }

    /**
     * Clone a post (title + all meta) as a draft.
     *
     * @param string $type Type slug.
     * @param int    $id   Post id.
     * @return int|\WP_Error The new post id.
     */
    public function duplicate(string $type, int $id)
    {
        $cfg  = $this->type_config($type);
        $post = \get_post($id);
        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new \WP_Error('dfs_not_found', 'Not found.', ['status' => 404]);
        }

        return $this->clone_post($post, $cfg);
    }

    /**
     * Run one action on many posts of a type: trash (also any unknown
     * action), restore, delete, publish, draft, duplicate.
     *
     * @param string $type   Type slug.
     * @param string $action The action.
     * @param array  $ids    Post ids; ids of another type are skipped.
     * @return array|\WP_Error action and the ids it ran on.
     */
    public function bulk_action(string $type, string $action, array $ids)
    {
        $cfg = $this->type_config($type);
        if (! $cfg) {
            return new \WP_Error('dfs_unknown_type', 'Unknown type.', ['status' => 404]);
        }

        $ids  = \array_map('intval', $ids);
        $done = [];

        foreach ($ids as $id) {
            if (\get_post_type($id) !== $cfg['post_type']) {
                continue;
            }
            switch ($action) {
                case 'delete':
                    \wp_delete_post($id, true);
                    break;
                case 'restore':
                    \wp_untrash_post($id);
                    break;
                case 'publish':
                    \wp_update_post(['ID' => $id, 'post_status' => 'publish']);
                    break;
                case 'draft':
                    \wp_update_post(['ID' => $id, 'post_status' => 'draft']);
                    break;
                case 'duplicate':
                    $post = \get_post($id);
                    if (! $post) break;
                    $this->clone_post($post, $cfg);
                    break;
                case 'trash':
                default:
                    \wp_trash_post($id);
                    break;
            }

            $done[] = $id;
        }

        return ['action' => $action, 'ids' => $done];
    }

    /**
     * Insert the draft copy of a post. Shared by the single and the bulk
     * duplicate, which used to carry a copy each.
     *
     * @param \WP_Post $post The source.
     * @param array    $cfg  Its type config.
     * @return int|\WP_Error The new post id.
     */
    private function clone_post(\WP_Post $post, array $cfg)
    {
        $new_id = \wp_insert_post([
            'post_type'    => $cfg['post_type'],
            /* translators: %s: original post title. */
            'post_title'   => \sprintf(\__('%s (Copy)', 'domain-for-sale'), $post->post_title),
            'post_status'  => 'draft',
            'post_content' => $post->post_content,
            'post_excerpt' => $post->post_excerpt,
        ], true);

        if (\is_wp_error($new_id)) {
            return new \WP_Error('dfs_insert_failed', $new_id->get_error_message(), ['status' => 500]);
        }

        // Copy every meta key/value from the source post to the clone.
        $meta = \get_post_meta($post->ID);
        foreach ($meta as $key => $values) {
            // Skip internal/protected keys WordPress manages itself.
            if (\in_array($key, ['_edit_lock', '_edit_last', '_wp_old_slug'], true)) {
                continue;
            }
            foreach ($values as $value) {
                \update_post_meta($new_id, $key, \maybe_unserialize($value));
            }
        }

        // Never let a duplicate hijack the single "replace_theme" template — the
        // clone falls back to shortcode so the original keeps the theme override.
        if ($cfg['post_type'] === 'dfs_template') {
            $opts = \get_post_meta($new_id, $cfg['options'], true);
            if (\is_array($opts) && ($opts['dfs_apply_on'] ?? '') === 'replace_theme') {
                $opts['dfs_apply_on'] = 'shortcode';
                \update_post_meta($new_id, $cfg['options'], $opts);
            }
        }

        return (int) $new_id;
    }

    /**
     * Sanitize + persist the layouts/options meta blobs, then enforce the
     * single-"replace_theme" rule for domains (mirrors Admin::dfs_exclusive_replace_theme_template).
     */
    private function persist_meta(int $id, array $cfg, array $params): void
    {
        $layouts = $params['layouts'] ?? null;
        $options = $params['options'] ?? null;

        if (\is_array($layouts)) {
            $types = $this->collect_field_types($this->get_registered_sections($cfg['layouts']));
            \update_post_meta($id, $cfg['layouts'], $this->sanitize_values($layouts, $types));
        }

        if (\is_array($options)) {
            $types = $this->collect_field_types($this->get_registered_sections($cfg['options']));
            $clean = $this->sanitize_values($options, $types);

            // Marketplace links are stored only in their checked form: web
            // links, a known marketplace (worked out from the URL when the
            // editor says "Detect"), no empty or duplicate rows.
            if (array_key_exists(MarketplaceLinks::KEY, $clean)) {
                $clean[MarketplaceLinks::KEY] = MarketplaceLinks::sanitize($clean[MarketplaceLinks::KEY]);
            }

            // Free build Pro gate, the counterpart of SettingsRest's. Both Free
            // editors LIST their pro-only features so a seller can see what Pro
            // adds — the sale methods on a domain, the filter panel on a
            // listing — but listing them means the ids reach this endpoint, so
            // they are refused here before anything is written. Without this
            // the editors' own markup would be the only thing stopping a forged
            // request from configuring an auction this build has no AuctionPanel
            // to render, or a filter panel it has no facets to fill.
            //
            // Refused, not erased: the method puts any previously stored value
            // back, so editing an unrelated field on a post configured under Pro
            // does not destroy that configuration.
            $clean = $this->strip_pro_only_options($id, $clean, $cfg);

            // Only published domains may use replace_theme.
            $post_obj = \get_post($id);
            if ($cfg['post_type'] === 'dfs_template'
                && ($clean['dfs_apply_on'] ?? '') === 'replace_theme'
                && $post_obj && $post_obj->post_status !== 'publish'
            ) {
                $clean['dfs_apply_on'] = 'shortcode';
            }

            // Terms are written first, then the names are dropped from the
            // blob: the taxonomy is the store, and a second copy in post meta
            // could only ever drift out of step with it. hydrate_terms() puts
            // the names back on read, so the editor still sees them.
            $this->sync_terms($id, $cfg, $clean);
            foreach (self::OPTION_TAXONOMIES[$cfg['post_type']] ?? [] as $option_id => $taxonomy) {
                unset($clean[$option_id]);
            }

            // A save writes the whole blob, and the editor only sends fields
            // the current schema declares — so a key that has been retired from
            // the schema would be erased by the next save of an unrelated
            // field. The domain data on a `dfs_template` is exactly that: the
            // 3.7.0 split stopped offering it here, but it is still what an
            // unmigrated site renders from, and it is the copy that makes the
            // migration reversible by rolling back code alone. Carry any stored
            // key the schema no longer knows about through untouched.
            $clean = $this->preserve_retired_keys($id, $cfg, $clean, $types);

            \update_post_meta($id, $cfg['options'], $clean);

            // Keep the in-request index truthful so a second create in the same
            // request cannot slip a duplicate past the check above.
            if ($cfg['post_type'] === 'dfs_template' && isset($clean['domain_name'])) {
                DomainRegistry::remember((string) $clean['domain_name'], $id);
            }

            // The featured flag gets its own meta key so listings can order on
            // it — a serialized blob cannot be queried.
            if ($cfg['post_type'] === 'dfs_template' || $cfg['post_type'] === DomainModel::POST_TYPE) {
                DomainModel::sync_indexed_meta($id, $clean);
            }

            if ($cfg['post_type'] === DomainModel::POST_TYPE) {
                // Only record the name when domains are the side that owns
                // identity. Before migration the templates still are, and a
                // domain sharing a template's name is expected rather than a
                // clash — see DomainRegistry::source_post_type().
                if (isset($clean['domain_name'])
                    && DomainRegistry::source_post_type() === DomainModel::POST_TYPE
                ) {
                    DomainRegistry::remember((string) $clean['domain_name'], $id);
                }

                // Keep the logo's two homes agreeing: the blob is what the
                // editor round-trips, the featured image is where 3.6.0 left
                // legacy logos and what themes and feeds read.
                DomainLogo::sync($id, $clean);
            }

            if ($cfg['post_type'] === 'dfs_template') {
                // Mirror the Select Domain relation to its flat meta key so
                // "which templates use this domain?" stays a meta query.
                DomainResolver::sync_relation($id, $clean);

                // A template created after 3.7.0 never had a "Single page
                // display" control to set, so its view is pinned on first save
                // from the rules that replaced it.
                DomainModel::freeze_view($id, $clean);
            }

            if ($cfg['post_type'] === 'dfs_template' && ($clean['dfs_apply_on'] ?? '') === 'replace_theme') {
                $this->demote_other_replace_theme($id);
            }
        }

        // Keep the preview transient in sync with the just-saved data so the
        // preview iframe reflects saved state (not a stale unsaved snapshot).
        \set_transient(PostsRest::preview_transient_key($id, \get_current_user_id()), [
            'layouts_key' => $cfg['layouts'],
            'options_key' => $cfg['options'],
            'layouts'     => \get_post_meta($id, $cfg['layouts'], true) ?: [],
            'options'     => \get_post_meta($id, $cfg['options'], true) ?: [],
        ], 15 * MINUTE_IN_SECONDS);
    }

    /**
     * A 422 naming the required field this save left empty, else null.
     *
     * Skipped when the request carries no options at all — that is a partial
     * update (a status flip from the list screen, say), not someone clearing
     * the field — and when the editor is only creating the throwaway draft that
     * backs the preview pane, which by design happens before the user has
     * chosen anything.
     *
     * @param array $cfg    Type config.
     * @param array $params The save's parameters.
     * @return \WP_Error|null
     */
    private function required_field_error(array $cfg, array $params): ?\WP_Error
    {
        if (! empty($params['preview_draft'])) {
            return null;
        }

        $field = self::REQUIRED_OPTION[$cfg['post_type']] ?? '';
        if ('' === $field) {
            return null;
        }

        $options = $params['options'] ?? null;
        if (! \is_array($options)) {
            return null;
        }

        $value = $options[$field] ?? '';

        if ('' === \trim((string) $value)) {
            return $this->required_error($field, \__('Domain Name is required.', 'domain-for-sale'));
        }

        return null;
    }

    /**
     * The 422 body the editor reads to place a message against a field.
     *
     * @param string $field   Option id the message belongs to.
     * @param string $message Text shown to the user.
     * @return \WP_Error
     */
    private function required_error(string $field, string $message): \WP_Error
    {
        return new \WP_Error('dfs_required_field', $message, ['status' => 422, 'field' => $field]);
    }

    /**
     * A 409 error when the submitted domain name is already in use, else null.
     *
     * Only applies to domains — a listing has no domain name to clash on.
     *
     * @param array $cfg        Type config.
     * @param array $params     The save's parameters.
     * @param int   $exclude_id Post allowed to keep its own name.
     * @return \WP_Error|null
     */
    private function duplicate_domain_error(array $cfg, array $params, int $exclude_id): ?\WP_Error
    {
        // Checked on whichever type currently owns domain identity, so the
        // guard follows the data across the migration instead of going quiet
        // the moment domains move to their own post type.
        if ($cfg['post_type'] !== DomainRegistry::source_post_type()) {
            return null;
        }

        $options = $params['options'] ?? null;
        $name    = \is_array($options) ? (string) ($options['domain_name'] ?? '') : '';

        if ('' === \trim($name) || ! DomainRegistry::exists($name, $exclude_id)) {
            return null;
        }

        return new \WP_Error('dfs_duplicate_domain', DomainRegistry::duplicate_message(), ['status' => 409, 'field' => 'domain_name']);
    }

    /**
     * Persist the taxonomy-backed option ids as real terms, creating any the user
     * typed that don't exist yet.
     */
    private function sync_terms(int $post_id, array $cfg, array $options): void
    {
        foreach (self::OPTION_TAXONOMIES[$cfg['post_type']] ?? [] as $option_id => $taxonomy) {
            if (! \array_key_exists($option_id, $options)) {
                continue;
            }

            // Ids from the editor, names from anything older (a CSV import, a
            // stored value written before the switch). Resolving names here —
            // rather than letting wp_set_object_terms() do it — keeps the write
            // deterministic: passing a bare string to a hierarchical taxonomy
            // matches whichever term happens to be found first.
            $ids = [];
            foreach ((array) $options[$option_id] as $value) {
                if (\is_numeric($value)) {
                    $ids[] = (int) $value;
                    continue;
                }

                $name = \trim((string) $value);
                if ($name === '') {
                    continue;
                }

                $term = \get_term_by('name', $name, $taxonomy);
                if ($term && ! \is_wp_error($term)) {
                    $ids[] = (int) $term->term_id;
                    continue;
                }

                // A name nothing matches is a new top-level category, which is
                // how categories have always been created from the editor.
                $created = \wp_insert_term($name, $taxonomy);
                if (! \is_wp_error($created)) {
                    $ids[] = (int) $created['term_id'];
                }
            }

            // `false` replaces rather than appends, so pass the full desired set.
            \wp_set_object_terms($post_id, \array_values(\array_unique($ids)), $taxonomy, false);
        }
    }

    /**
     * Re-attach stored option keys the current schema no longer declares.
     *
     * Retiring a field from a schema should stop it being *edited*, not delete
     * what it already holds. Without this, removing the domain fields from the
     * template editor in 3.7.0 would mean the first save of any template — a
     * colour tweak, a layout change — quietly dropped that template's domain
     * data, which is the very copy the rollback story depends on.
     *
     * Only keys absent from the schema are carried over, so a field the editor
     * *did* send (including one deliberately cleared) still wins.
     *
     * @param int   $id    Post id.
     * @param array $cfg   Type config.
     * @param array $clean The sanitized incoming blob.
     * @param array $types id => field type for every field in the schema.
     * @return array
     */
    public function preserve_retired_keys(int $id, array $cfg, array $clean, array $types): array
    {
        $stored = \get_post_meta($id, $cfg['options'], true);
        if (! \is_array($stored)) {
            return $clean;
        }

        foreach ($stored as $key => $value) {
            if (! \array_key_exists($key, $types) && ! \array_key_exists($key, $clean)) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * Drop the pro-only options from an incoming blob.
     *
     * The Free editors list the pro features so a seller can see what Pro adds
     * — the sale methods on a domain (DomainOptions::mark_pro_only), the filter
     * panel on a listing (BuyerControls::filter_switches) — which means their
     * ids are part of the schema those editors post back. This is what stops
     * any of them being stored: the locked controls in the UI are presentation,
     * this is the gate.
     *
     * Both id sets are dropped regardless of post type. They cannot collide —
     * a domain blob has no `buyer_filter_*` and a listing has no
     * `enable_escrow_buy_now` — and unsetting a key that was never sent is a
     * no-op, so one pass is simpler than branching on the type and cannot be
     * wired to the wrong one.
     *
     * `sale_method` is handled separately from the rest: it is a free field
     * whose "accepting bids" *choice* is pro, so the key survives and only that
     * one value is refused.
     *
     * Whatever the post already had under these ids is put back afterwards, so
     * a save here refuses the incoming value without destroying the stored one.
     * That distinction matters on a site that has downgraded: editing a
     * listing's heading must not silently wipe the seven filter switches its
     * seller configured under Pro, which is what dropping the keys outright
     * would do — preserve_retired_keys() cannot cover them, because it only
     * restores keys the schema no longer declares and these are still declared,
     * just locked. The restored values stay inert while Pro is absent
     * (ListingModel::enabled_filters() and DomainModel::escrow_configured()
     * gate them on read) and come back intact if Pro is installed again.
     *
     * @param int   $id    Post id, for reading the stored blob.
     * @param array $clean The sanitized incoming blob.
     * @param array $cfg   Type config.
     * @return array
     */
    private function strip_pro_only_options(int $id, array $clean, array $cfg): array
    {
        $pro_ids = array_merge(
            DomainOptions::pro_only_ids(),
            BuyerControls::pro_only_ids()
        );

        $stored = \get_post_meta($id, $cfg['options'], true);
        $stored = \is_array($stored) ? $stored : array();

        foreach ($pro_ids as $pro_id) {
            unset($clean[$pro_id]);

            if (\array_key_exists($pro_id, $stored)) {
                $clean[$pro_id] = $stored[$pro_id];
            }
        }

        if (isset($clean['sale_method']) && DomainModel::SALE_BIDS === $clean['sale_method']) {
            unset($clean['sale_method']);

            if (isset($stored['sale_method'])) {
                $clean['sale_method'] = $stored['sale_method'];
            }
        }

        // `dfs_apply_on` is the same shape of problem as `sale_method`: a free
        // field with two pro-only *choices*. "Replace Specific Page" and
        // "Replace Multiple Pages" were selectable and were stored, and this
        // build's frontend applies neither — so the template claimed to have
        // taken a page over and the page carried on rendering itself. The key
        // survives and only those two values are refused, falling back to
        // whatever was already stored so a save cannot destroy a mode carried
        // over from Pro.
        if (isset($clean['dfs_apply_on']) && DomainForSalePageOptions::is_pro_apply_mode($clean['dfs_apply_on'])) {
            unset($clean['dfs_apply_on']);

            $clean['dfs_apply_on'] = isset($stored['dfs_apply_on'])
                ? $stored['dfs_apply_on']
                : 'shortcode';
        }

        return $clean;
    }

    private function maybe_demote_replace_theme(int $id, array $cfg): void
    {
        if ($cfg['post_type'] !== 'dfs_template') {
            return;
        }
        $post = \get_post($id);
        if (! $post || $post->post_status === 'publish') {
            return;
        }
        $opts = \get_post_meta($id, $cfg['options'], true);
        if (\is_array($opts) && ($opts['dfs_apply_on'] ?? '') === 'replace_theme') {
            $opts['dfs_apply_on'] = 'shortcode';
            \update_post_meta($id, $cfg['options'], $opts);
        }
    }

    /**
     * Ensures only one dfs_template uses the "replace_theme" apply mode.
     */
    public function demote_other_replace_theme(int $keep_id): void
    {
        $others = \get_posts([
            'post_type'      => 'dfs_template',
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'post__not_in'   => [$keep_id],
            'fields'         => 'ids',
            'meta_query'     => [[
                'key'     => 'dfs_template_options',
                'value'   => '"dfs_apply_on";s:13:"replace_theme"',
                'compare' => 'LIKE',
            ]],
        ]);

        foreach ($others as $other_id) {
            $opts = \get_post_meta($other_id, 'dfs_template_options', true);
            if (\is_array($opts) && ($opts['dfs_apply_on'] ?? '') === 'replace_theme') {
                $opts['dfs_apply_on'] = 'shortcode';
                \update_post_meta($other_id, 'dfs_template_options', $opts);
            }
        }
    }

    /**
     * Whitelist post statuses the editor may set.
     */
    public function valid_status(string $status): string
    {
        $allowed = ['publish', 'draft', 'pending', 'private'];
        return \in_array($status, $allowed, true) ? $status : 'draft';
    }
}
