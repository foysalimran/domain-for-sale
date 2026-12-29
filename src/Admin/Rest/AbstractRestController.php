<?php

/**
 * Base controller for the React admin SPA REST endpoints.
 *
 * Holds the shared namespace, capability gate and the schema/sanitization
 * helpers that read the standalone SchemaRegistry (the single source of truth
 * the field configs register into) and normalize it for React. The concrete
 * controllers (SettingsRest, PostsRest, LicenseRest) extend this and register
 * their own routes.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Rest
 */

namespace ThemeAtelier\DomainForSale\Admin\Rest;

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;
use ThemeAtelier\DomainForSale\Admin\Views\DomainForSaleSettings;
use ThemeAtelier\DomainForSale\Admin\Views\DomainForSaleMetaboxes;
use ThemeAtelier\DomainForSale\Admin\Views\ListingMetabox;
use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if (! defined('ABSPATH')) {
    die;
}

abstract class AbstractRestController
{
    /**
     * REST namespace shared with the rest of the plugin.
     */
    const NS = 'domain-for-sale/v1';

    /**
     * The settings option key.
     */
    const SETTINGS_KEY = 'dfs-opt';

    /**
     * Maps the REST `type` segment to its WordPress post type + shortcode + meta keys.
     */
    const TYPE_MAP = [
        'domain'  => [
            'post_type'  => 'dfs_template',
            'shortcode'  => 'dfs',
            'layouts'    => 'dfs_layouts',
            'options'    => 'dfs_template_options',
        ],
        'listing' => [
            'post_type'  => 'domain_listing',
            'shortcode'  => 'domain_listing',
            'layouts'    => 'listing_layouts',
            'options'    => 'listing_template_options',
        ],
        // The domain record itself, split out of 'domain' (which remains the
        // template, under its historical slug so no existing admin URL or
        // saved shortcode changes). A domain has no layouts of its own — it is
        // drawn by whichever template selects it — but the key is still
        // declared because the schema builder reads both halves.
        'domains' => [
            'post_type'  => \ThemeAtelier\DomainForSale\Includes\DomainModel::POST_TYPE,
            'shortcode'  => 'dfs',
            'layouts'    => 'dfs_domain_layouts',
            'options'    => \ThemeAtelier\DomainForSale\Includes\DomainModel::DOMAIN_OPTIONS_KEY,
        ],
    ];

    /**
     * Keys whose values React renders as raw HTML (via dangerouslySetInnerHTML)
     * and must NOT be entity-decoded.
     */
    const HTML_LABEL_KEYS = ['desc', 'help', 'title_help', 'content', 'before', 'after'];

    public function __construct()
    {
        \add_action('rest_api_init', [$this, 'register_routes']);
    }

    /**
     * Register this controller's routes. Called on `rest_api_init`.
     */
    abstract public function register_routes(): void;

    /**
     * Resolve a type slug to its config, or null when unknown.
     */
    protected function type_config(string $type): ?array
    {
        return self::TYPE_MAP[$type] ?? null;
    }

    /**
     * Permission gate for every admin route.
     *
     * @return bool
     */
    public function can_manage(): bool
    {
        return \current_user_can(Helpers::domain_for_sale_dashboard_capability());
    }

    /**
     * Returns the normalized layouts + options schema (with defaults) for a type.
     */
    public function full_schema(array $cfg): array
    {
        $layout_sections  = $this->get_registered_sections($cfg['layouts']);
        $option_sections  = $this->get_registered_sections($cfg['options']);

        return [
            'layouts' => [
                'schema'   => $this->normalize_sections($layout_sections),
                'defaults' => $this->collect_defaults($layout_sections),
            ],
            'options' => [
                'schema'   => $this->normalize_sections($option_sections),
                'defaults' => $this->collect_defaults($option_sections),
            ],
        ];
    }

    // ─── Schema helpers ─────────────────────────────────────────────────────────

    /**
     * Returns the raw registered section arrays for a framework unique key,
     * lazily triggering registration if the configs haven't been built yet.
     */
    public static function get_registered_sections(string $unique): array
    {
        if (empty(SchemaRegistry::$sections[$unique])) {
            // Fallback: register the configs for this key directly. The guard
            // above prevents duplicate registration when the normal
            // after_setup_theme pass already populated the registry.
            switch ($unique) {
                case self::SETTINGS_KEY:
                    DomainForSaleSettings::settings($unique);
                    break;
                case 'dfs_template_options':
                    DomainForSaleMetaboxes::option_metabox($unique);
                    break;
                case 'dfs_layouts':
                    DomainForSaleMetaboxes::layout_metabox($unique);
                    break;
                case 'dfs_domain_options':
                    \ThemeAtelier\DomainForSale\Admin\Views\Metabox\DomainOptions::options($unique);
                    break;
                case 'listing_template_options':
                    ListingMetabox::option_metabox($unique);
                    break;
                case 'listing_layouts':
                    ListingMetabox::layout_metabox($unique);
                    break;
            }
        }

        $sections = SchemaRegistry::$sections[$unique] ?? [];
        return \is_array($sections) ? $sections : [];
    }

    /**
     * Normalizes the flat section list into a tab tree:
     * top-level sections become tabs; sections with `parent` become sub-tabs.
     *
     * @return array<int,array>
     */
    public function normalize_sections(array $sections): array
    {
        $tabs    = [];
        $index   = [];

        foreach ($sections as $section) {
            if (! empty($section['parent'])) {
                continue;
            }
            $id   = $section['id'] ?? \sanitize_title($section['title'] ?? \uniqid('sec_'));
            $node = [
                'id'       => $id,
                'title'    => $section['title'] ?? '',
                'icon'     => $section['icon'] ?? '',
                'fields'   => $this->clean_fields($section['fields'] ?? []),
                'subs'     => [],
                // Lists this section's children as top-level entries in the
                // nav under a plain caption, rather than as a collapsible
                // group — for an area whose sections are destinations in their
                // own right. Purely how the rail draws them: the panels, ids
                // and stored values are identical either way.
                'flat'     => ! empty($section['flat']),
                'pro_only' => !empty($section['pro_only']),
            ];
            $tabs[]      = $node;
            $index[$id]  = count($tabs) - 1;
        }

        foreach ($sections as $section) {
            if (empty($section['parent'])) {
                continue;
            }
            $parent = $section['parent'];
            $sub    = [
                'id'       => $section['id'] ?? \sanitize_title($section['title'] ?? \uniqid('sub_')),
                'title'    => $section['title'] ?? '',
                'icon'     => $section['icon'] ?? '',
                'fields'   => $this->clean_fields($section['fields'] ?? []),
                'pro_only' => !empty($section['pro_only']),
            ];
            if (isset($index[$parent])) {
                $tabs[$index[$parent]]['subs'][] = $sub;
            } else {
                // Orphan child — promote to a top-level tab so it isn't lost.
                $tabs[] = [
                    'id'       => $sub['id'],
                    'title'    => $sub['title'],
                    'icon'     => $sub['icon'],
                    'fields'   => $sub['fields'],
                    'pro_only' => $sub['pro_only'],
                    'subs'     => [],
                ];
            }
        }

        // Decode HTML entities in plain-text labels (titles, placeholders,
        // option labels, …) so React, which renders them as text, shows
        // "Contact Information's" instead of "Contact Information&#039;s".
        // HTML keys (desc/help/title_help/content/before/after) are left intact
        // since React renders those as markup.
        return $this->decode_labels($tabs);
    }

    /**
     * Recursively HTML-entity-decode plain-text label strings in a config tree,
     * skipping keys that hold trusted HTML markup. The configs come from PHP
     * (trusted source) and React escapes text nodes on render, so decoding here
     * introduces no XSS surface.
     *
     * @param mixed  $value The value to process.
     * @param string $key   The array key $value was found under.
     * @return mixed
     */
    protected function decode_labels($value, string $key = '')
    {
        if (\is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->decode_labels($v, (string) $k);
            }
            return $out;
        }

        if (\is_string($value) && ! \in_array($key, self::HTML_LABEL_KEYS, true)) {
            return \html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $value;
    }

    /**
     * Strips non-serializable bits from field configs (callbacks etc.) and keeps
     * the presentation/behavior keys React needs.
     */
    protected function clean_fields(array $fields): array
    {
        $keep = [
            'id', 'type', 'title', 'subtitle', 'desc', 'help', 'title_help', 'default',
            'options', 'placeholder', 'dependency', 'text_on', 'text_off', 'text_width',
            'inline', 'columns', 'content', 'style', 'attributes', 'unit', 'min', 'max', 'step',
            'empty_message',
            // `hint_only` puts a field's explanation behind the ⓘ beside its
            // label instead of printing it under the label and the control —
            // the treatment the sidebar's Status row uses. Without it in this
            // allowlist the flag never reaches the client and the field keeps
            // printing both lines.
            'hint_only',
            'class', 'library', 'preview', 'multiple', 'fields', 'button_title',
            'add_button', 'settings', 'before', 'after', 'prepend', 'append',
            // Free build: surface the Pro-only marker so React renders the
            // control locked with a Pro badge instead of an editable input.
            'pro_only',
            // Disclosure labels for the collapsible "accordion" field.
            'button', 'button_hide',
            // `create` distinguishes a taxonomy field that assigns categories
            // (and may invent new ones) from one that only filters by existing
            // categories. Without it in this allowlist the flag never reaches
            // the client and every taxonomy field behaves as a tag creator.
            'all', 'units', 'max_length', 'taxonomy', 'create', 'search',
            // A repeater's row limit, and the line shown where its Add button
            // was. Without `max_notice` here a limited list just loses its
            // button, which reads as a broken screen rather than a gated one.
            'max', 'max_notice',
            // How one field occupies its settings row: 'split' puts the label
            // in a column beside the control, 'half' pairs the field with the
            // next 'half' field so the two share a row. Without it here the
            // key never reaches the client and every field falls back to a
            // full-width stacked row.
            'row_layout',
            // Presentation flags for notices and grouped/nested fields.
            'badge', 'inset', 'optional', 'disabled_when', 'disabled_desc',
            'nested', 'nested_fields', 'required',
            // Typography sub-option flags (control which controls render).
            'color', 'hover_color', 'text_align', 'letter_spacing', 'subset',
            // The {tokens} a field accepts, and the human names of every field
            // they work in. Drives the Shortcode menu and the sidebar reference.
            // `placeholder_reference` is the opt-out: false keeps the field's
            // own menu but withholds the sidebar card, for a screen where one
            // field accepts tokens and the full list would only be clutter.
            'placeholders', 'placeholder_fields', 'placeholder_reference',
            // Opts a field out of (false) or into (true) saving itself the
            // moment it changes, overriding the Settings screen's own rule.
            'autosave',
            // The {tags} an email setting accepts, grouped, shown as chips under
            // the field that insert the tag at the cursor. See MailTags.
            'tags',
        ];

        $out = [];
        foreach ($fields as $field) {
            if (! \is_array($field)) {
                continue;
            }
            $clean = [];
            foreach ($keep as $k) {
                if (\array_key_exists($k, $field)) {
                    $clean[$k] = $field[$k];
                }
            }
            // Resolve dynamic option sources (e.g. 'posts', 'pages') into a real
            // {value => label} map so React can render the choices. The legacy
            // framework resolved these server-side; React only sees plain data.
            if (isset($clean['options']) && \is_string($clean['options'])) {
                $clean['options'] = $this->resolve_options($field);
            }
            // Recurse into nested fields (repeater/group/column).
            if (! empty($field['fields']) && \is_array($field['fields'])) {
                $clean['fields'] = $this->clean_fields($field['fields']);
            }
            // Follow-up fields revealed by this one (e.g. a sold date under the
            // sale status) are real fields and get the same treatment.
            if (! empty($field['nested_fields']) && \is_array($field['nested_fields'])) {
                $clean['nested_fields'] = $this->clean_fields($field['nested_fields']);
            }
            // Recurse into section_tab sub-sections. Each tab is a {title, icon,
            // fields} group rendered behind a left-hand nav in the editor; its
            // fields keep their own top-level ids (so they save flat).
            if (! empty($field['tabs']) && \is_array($field['tabs'])) {
                $clean['tabs'] = \array_map(function ($tab) {
                    return [
                        'id'     => $tab['id'] ?? \sanitize_title($tab['title'] ?? \uniqid('tab_')),
                        'title'  => $tab['title'] ?? '',
                        'icon'   => $tab['icon'] ?? '',
                        'fields' => $this->clean_fields($tab['fields'] ?? []),
                    ];
                }, \array_values($field['tabs']));
            }
            $out[] = $clean;
        }
        return $out;
    }

    /**
     * Resolve a dynamic-options token (string) into an id => label map.
     * Unknown tokens resolve to an empty list rather than leaking the token.
     *
     * @param array $field The raw field config (may carry `query_args`).
     * @return array<string,string>
     */
    protected function resolve_options(array $field): array
    {
        $token = $field['options'];
        $out   = [];

        switch ($token) {
            case 'posts': {
                $args = (isset($field['query_args']) && \is_array($field['query_args']))
                    ? $field['query_args']
                    : ['post_type' => 'post'];
                $args['posts_per_page'] = $args['posts_per_page'] ?? -1;
                $args['post_status']    = $args['post_status'] ?? 'publish';
                foreach (\get_posts($args) as $post) {
                    $out[(string) $post->ID] = ($post->post_title !== '')
                        ? $post->post_title
                        /* translators: %d: post ID of an untitled post. */
                        : \sprintf(\__('(no title) #%d', 'domain-for-sale'), $post->ID);
                }
                break;
            }

            // Registration happens on after_setup_theme, which runs *before*
            // init — so the taxonomy and post type do not exist yet and a
            // get_terms() there returns WP_Error. Resolving here instead means
            // these lists are read during the REST request, long after init.
            case 'domain_categories':
                $out = \ThemeAtelier\DomainForSale\Includes\ListingModel::known_categories();
                break;

            case 'domain_extensions':
                $out = \ThemeAtelier\DomainForSale\Includes\ListingModel::known_extensions();
                break;

            // Every domain a template may point at. Labelled by domain name
            // rather than post title — those match for migrated domains, but a
            // seller renaming the post should not lose track of which record
            // holds which name.
            case 'dfs_domains': {
                $domains = \get_posts([
                    'post_type'      => \ThemeAtelier\DomainForSale\Includes\DomainModel::POST_TYPE,
                    'post_status'    => ['publish', 'draft', 'pending', 'private', 'future'],
                    'posts_per_page' => -1,
                    'orderby'        => 'title',
                    'order'          => 'ASC',
                    'no_found_rows'  => true,
                ]);

                foreach ($domains as $domain) {
                    $options = \get_post_meta(
                        $domain->ID,
                        \ThemeAtelier\DomainForSale\Includes\DomainModel::DOMAIN_OPTIONS_KEY,
                        true
                    );
                    $name = \is_array($options) ? \trim((string) ($options['domain_name'] ?? '')) : '';

                    if ($name === '') {
                        $name = ($domain->post_title !== '')
                            ? $domain->post_title
                            /* translators: %d: post ID of an untitled domain. */
                            : \sprintf(\__('(untitled) #%d', 'domain-for-sale'), $domain->ID);
                    }

                    $out[(string) $domain->ID] = $name;
                }
                break;
            }

            case 'dfs_non_applied_pages':
            case 'pages': {
                foreach (\get_pages(['post_status' => 'publish']) as $page) {
                    $out[(string) $page->ID] = ($page->post_title !== '')
                        ? $page->post_title
                        /* translators: %d: post ID of an untitled page. */
                        : \sprintf(\__('(no title) #%d', 'domain-for-sale'), $page->ID);
                }
                break;
            }
        }

        return $out;
    }

    /**
     * Flatten all field defaults (id => default) across a section list.
     */
    public function collect_defaults(array $sections): array
    {
        $defaults = [];
        self::walk_fields($sections, function ($field) use (&$defaults) {
            if (! empty($field['id']) && \array_key_exists('default', $field)) {
                // Decode entities so escaped defaults (e.g. "Owner&#039;s")
                // display correctly in the editor inputs.
                $defaults[$field['id']] = $this->decode_labels($field['default']);
            }
        });
        return $defaults;
    }

    /**
     * Collect the ids of all Pro-only fields across a section list.
     *
     * A field is Pro-only when it carries `'pro_only' => true` or one of the
     * exact class tokens `pro_only` / `switcher_pro_only`. The Free build uses
     * this to strip Pro-only values on save so locked options can never be
     * persisted — even via a forged request — and Pro logic never runs.
     *
     * The token match is exact, and deliberately so: a *prefixed* token such as
     * `verification_pro_only` marks a field only some of whose options are
     * gated, not the field itself. Matching those here stripped the whole field
     * on save — which is why the Confirmation half of `bidder_confirmations`
     * could never be persisted. Those are handled by
     * {@see collect_pro_only_options()} instead, one option at a time. The rule
     * is the same one the React admin applies in `lib/pro.js::isProField()`, so
     * a control the UI leaves editable is a control the server will store.
     *
     * @param array $sections Section list.
     * @return array<int,string> Field ids.
     */
    public static function collect_pro_only_ids(array $sections): array
    {
        $ids = [];
        self::walk_fields($sections, function ($field) use (&$ids) {
            if (empty($field['id'])) {
                return;
            }
            $is_pro = ! empty($field['pro_only']);
            if (! $is_pro && ! empty($field['class']) && \is_string($field['class'])) {
                $tokens = \preg_split('/\s+/', $field['class'], -1, PREG_SPLIT_NO_EMPTY);
                $is_pro = \in_array('pro_only', $tokens, true)
                    || \in_array('switcher_pro_only', $tokens, true);
            }
            if ($is_pro) {
                $ids[] = $field['id'];
            }
        });
        return \array_values(\array_unique($ids));
    }

    /**
     * Collect the Pro-only option keys of partly-gated fields.
     *
     * Some fields are free to use but carry individual Pro choices, written in
     * the schema as `'options' => ['key' => ['text' => …, 'pro_only' => true]]`
     * — `bidder_confirmations`, whose Verification half ships with the Pro
     * plugin, is the standing example. The field itself must stay saveable, so
     * the gate has to work per option rather than per field.
     *
     * @param array $sections Section list.
     * @return array<string,array<int,string>> Field id => locked option keys.
     */
    public static function collect_pro_only_options(array $sections): array
    {
        $map = [];
        self::walk_fields($sections, function ($field) use (&$map) {
            if (empty($field['id']) || empty($field['options']) || ! \is_array($field['options'])) {
                return;
            }
            foreach ($field['options'] as $key => $option) {
                if (\is_array($option) && ! empty($option['pro_only'])) {
                    $map[$field['id']][] = (string) $key;
                }
            }
        });
        return $map;
    }

    /**
     * Flatten id => type across a section list.
     */
    public function collect_field_types(array $sections): array
    {
        $types = [];
        self::walk_fields($sections, function ($field) use (&$types) {
            if (! empty($field['id']) && ! empty($field['type'])) {
                $types[$field['id']] = $field['type'];
            }
        });
        return $types;
    }

    /**
     * Recursively visit every field across sections (incl. nested fields).
     */
    protected static function walk_fields(array $sections, callable $cb): void
    {
        foreach ($sections as $section) {
            if (! empty($section['fields']) && \is_array($section['fields'])) {
                foreach ($section['fields'] as $field) {
                    if (! \is_array($field)) {
                        continue;
                    }
                    $cb($field);
                    if (! empty($field['fields']) && \is_array($field['fields'])) {
                        self::walk_fields([['fields' => $field['fields']]], $cb);
                    }
                    // Descend into section_tab sub-sections so their fields'
                    // defaults and types are collected (needed for seeding new
                    // posts and type-aware sanitization on save).
                    if (! empty($field['tabs']) && \is_array($field['tabs'])) {
                        foreach ($field['tabs'] as $tab) {
                            if (! empty($tab['fields']) && \is_array($tab['fields'])) {
                                self::walk_fields([['fields' => $tab['fields']]], $cb);
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * Type-aware sanitization of an incoming values map.
     */
    public function sanitize_values(array $values, array $type_map): array
    {
        $clean = [];
        foreach ($values as $key => $value) {
            $type = $type_map[$key] ?? '';
            $clean[$key] = $this->sanitize_value($value, $type);
        }
        return $clean;
    }

    protected function sanitize_value($value, string $type = '')
    {
        if (\is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[\sanitize_text_field((string) $k)] = $this->sanitize_value($v, '');
            }
            return $out;
        }

        switch ($type) {
            case 'textarea':
                return \sanitize_textarea_field((string) $value);
            case 'wp_editor':
            case 'code_editor':
                return \wp_kses_post((string) $value);
            case 'switcher':
            case 'checkbox':
                return $value; // booleans / arrays handled above
            case 'number':
            case 'slider':
            case 'spinner':
                return \is_numeric($value) ? $value + 0 : \sanitize_text_field((string) $value);
            default:
                return \sanitize_text_field((string) $value);
        }
    }
}
