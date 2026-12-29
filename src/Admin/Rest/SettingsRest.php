<?php

/**
 * Settings REST controller for the React admin SPA.
 *
 * Exposes the normalized settings schema (read from the SchemaRegistry) plus
 * the current values, and persists changes back into the `dfs-opt` option the
 * front-end already reads.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Rest
 */

namespace ThemeAtelier\DomainForSale\Admin\Rest;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\DomainResolver;
use ThemeAtelier\DomainForSale\Includes\TemplateRules;
use ThemeAtelier\DomainForSale\Includes\OfferWebhook;
use ThemeAtelier\DomainForSale\Includes\Forms\FormSchema;

if (! defined('ABSPATH')) {
    die;
}

class SettingsRest extends AbstractRestController
{
    public function register_routes(): void
    {
        \register_rest_route(self::NS, '/settings', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_settings'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'save_settings'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);
        \register_rest_route(self::NS, '/offer-webhook/test', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'test_offer_webhook'],
            'permission_callback' => [$this, 'can_manage'],
            'args'                => [
                'url' => ['type' => 'string', 'required' => true],
            ],
        ]);
        // How many domains answer for themselves, and clearing those answers.
        // The rules cannot reach a domain that has stated its own design, and
        // on a site upgraded from per-domain templates that is most of them —
        // so the screen has to be able to say so, and to undo it.
        \register_rest_route(self::NS, '/template-overrides', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'template_override_count'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'clear_template_overrides'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);
    }

    /**
     * POST /offer-webhook/test — send a sample offer to the URL in the field.
     *
     * Takes the URL from the request rather than the saved settings, so the
     * seller can test before saving.
     *
     * @param WP_REST_Request $request Carries `url`.
     * @return WP_REST_Response
     */
    public function test_offer_webhook(WP_REST_Request $request): WP_REST_Response
    {
        $result = OfferWebhook::test((string) $request->get_param('url'));
        $result['last'] = OfferWebhook::last_result_text();

        return new WP_REST_Response($result, 200);
    }

    /**
     * GET /template-overrides — how many domains the rules cannot reach.
     *
     * @return WP_REST_Response
     */
    public function template_override_count(): WP_REST_Response
    {
        return \rest_ensure_response(['total' => \count($this->override_ids())]);
    }

    /**
     * POST /template-overrides — hand those domains back to the rules.
     *
     * Clears the per-domain design and sets the landing page to Automatic. The
     * templates themselves are untouched, so this is undone by picking the
     * design again on the few domains that wanted one.
     *
     * @return WP_REST_Response
     */
    public function clear_template_overrides(): WP_REST_Response
    {
        $ids     = $this->override_ids();
        $cleared = 0;

        foreach ($ids as $domain_id) {
            $options = \get_post_meta($domain_id, DomainModel::DOMAIN_OPTIONS_KEY, true);
            $options = \is_array($options) ? $options : [];

            unset($options[DomainModel::LANDING_TEMPLATE_KEY]);

            // The mode goes with it. Left on "Template" with nothing named, the
            // domain would resolve through the rules anyway but the editor
            // would show a picker with no answer in it.
            $options['single_page_display'] = '';

            \update_post_meta($domain_id, DomainModel::DOMAIN_OPTIONS_KEY, $options);
            DomainModel::sync_indexed_meta($domain_id, $options);

            $cleared++;
        }

        DomainResolver::flush();
        TemplateRules::flush();

        return \rest_ensure_response(['cleared' => $cleared, 'total' => 0]);
    }

    /**
     * Domains carrying a design of their own.
     *
     * Read from the flat mirror rather than the blobs — that is what it is for
     * — so this stays one indexed query however large the catalogue is.
     *
     * @return int[]
     */
    private function override_ids(): array
    {
        return \array_map('intval', \get_posts([
            'post_type'      => DomainModel::POST_TYPE,
            'post_status'    => ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => DomainModel::LANDING_TEMPLATE_META,
            'meta_compare'   => 'EXISTS',
        ]));
    }

    /**
     * GET /settings — returns the normalized schema tree and current values.
     */
    public function get_settings(WP_REST_Request $request): WP_REST_Response
    {
        $sections = $this->get_registered_sections(self::SETTINGS_KEY);
        $tree     = $this->normalize_sections($sections);
        $tree     = $this->fill_template_options($tree);
        $defaults = $this->collect_defaults($sections);

        $saved  = \get_option(self::SETTINGS_KEY, []);
        $saved  = \is_array($saved) ? $saved : [];
        $values = \array_merge($defaults, $saved);

        $values = self::screen_rules($values, $saved);

        return \rest_ensure_response([
            'schema' => $tree,
            'values' => $values,
        ]);
    }

    /**
     * Every design that can be applied, as id => label.
     *
     * Published only. A draft renders nothing, so offering it as the answer for
     * a whole catalogue would blank every page on the site at once.
     *
     * @return array<string,string>
     */
    private function template_choices(): array
    {
        $choices = [];

        $templates = \get_posts([
            'post_type'      => DomainModel::TEMPLATE_POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]);

        foreach ($templates as $template) {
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
     * The catalogue, as id => name, for a rule that names domains directly.
     *
     * Titled by the domain record's post title, which is its domain name —
     * the picker is searched by typing a domain, not a post id.
     *
     * @return array<string,string>
     */
    private function domain_choices(): array
    {
        $choices = [];

        $domains = \get_posts([
            'post_type'      => DomainModel::POST_TYPE,
            'post_status'    => ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]);

        foreach ($domains as $domain) {
            $choices[(string) $domain->ID] = $domain->post_title !== ''
                ? $domain->post_title
                : sprintf(
                    /* translators: %d: domain post id. */
                    \__('Domain #%d', 'domain-for-sale'),
                    $domain->ID
                );
        }

        return $choices;
    }

    /**
     * The category tree, as term id => name, indented by depth.
     *
     * Indented rather than flattened: a rule covers a category's children too,
     * so which categories sit under which is part of what the rule means.
     *
     * @return array<string,string>
     */
    private function category_choices(): array
    {
        if (! \taxonomy_exists(DomainModel::TAXONOMY)) {
            return [];
        }

        $terms = \get_terms([
            'taxonomy'   => DomainModel::TAXONOMY,
            'hide_empty' => false,
        ]);

        if (\is_wp_error($terms) || empty($terms)) {
            return [];
        }

        $choices = [];

        foreach ($terms as $term) {
            $depth = \count(\get_ancestors((int) $term->term_id, DomainModel::TAXONOMY, 'taxonomy'));

            $choices[(string) $term->term_id] = \str_repeat("\u{00A0}\u{00A0}", $depth)
                . ($depth ? "\u{221F} " : '')
                . $term->name;
        }

        return $choices;
    }

    /**
     * Put live data into the rule pickers: the designs, the catalogue and
     * the category tree.
     *
     * Walks the normalized tree — tabs, their subs, and any nested field lists
     * a field carries — because a schema is free to move these fields into a
     * sub-section later and a lookup by position would quietly stop finding
     * them.
     *
     * @param array $tree The normalized section tree.
     * @return array The tree, with template options filled in.
     */
    private function fill_template_options(array $tree): array
    {
        $choices    = $this->template_choices();
        $domains    = $this->domain_choices();
        $categories = $this->category_choices();

        $walk = function (array $fields) use (&$walk, $choices, $domains, $categories) {
            foreach ($fields as $index => $field) {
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

                // The Assign Template rules. Each row picks from live data —
                // the designs, the catalogue and the category tree — none of
                // which a static schema can name.
                if ($id === TemplateRules::ROW_TEMPLATE) {
                    $fields[$index]['options'] = $choices;
                }

                if ($id === TemplateRules::ROW_DOMAINS) {
                    $fields[$index]['options'] = $domains;
                }

                if ($id === TemplateRules::ROW_CATEGORIES) {
                    $fields[$index]['options'] = $categories;
                }
            }

            return \array_values($fields);
        };

        foreach ($tree as $t => $tab) {
            if (! empty($tab['fields']) && \is_array($tab['fields'])) {
                $tree[$t]['fields'] = $walk($tab['fields']);
            }

            foreach ($tab['subs'] ?? [] as $s => $sub) {
                if (! empty($sub['fields']) && \is_array($sub['fields'])) {
                    $tree[$t]['subs'][$s]['fields'] = $walk($sub['fields']);
                }
            }
        }

        return $tree;
    }

    /**
     * The rules this build is allowed to store: one, matching everything.
     *
     * Segmenting a catalogue by category or by named domains is Pro, and so is
     * a list of rules read top-down. Enforced here rather than trusted to the
     * disabled controls, on the same principle as every other gate in this
     * method — the interface is the pitch, the server is the rule.
     *
     * Merged rather than trimmed: a site that wrote rules by category or
     * domain under Pro keeps them stored, in their places, so they work again
     * when Pro is reactivated. This build does not apply them (see
     * TemplateRules::applicable()) and does not show them; the screen edits
     * only the all-domains rule, which replaces the first stored one or, if
     * there was none, is added at the end, where a catch-all belongs.
     *
     * The submitted rule is reduced here, before sanitizing; the stored rules
     * are merged back after it (merge_rules()), so they are kept exactly as
     * Pro wrote them.
     *
     * @param mixed $rules The submitted rule list.
     * @return array<int,array> At most one all-domains rule.
     */
    private function free_rules($rules): array
    {
        $first = \is_array($rules) && $rules ? \reset($rules) : null;

        if (! \is_array($first)) {
            return [];
        }

        return [[
            TemplateRules::ROW_MODE     => TemplateRules::MODE_ALL,
            TemplateRules::ROW_TEMPLATE => (string) ($first[TemplateRules::ROW_TEMPLATE] ?? ''),
        ]];
    }

    /**
     * The rules as the screen shows them: the one all-domains rule this build
     * applies. Rules kept for Pro (by category or domain) stay stored and are
     * merged back on save; see free_rules().
     *
     * @param array $values Values sent to the screen.
     * @param array $saved  The stored settings.
     * @return array
     */
    public static function screen_rules(array $values, array $saved): array
    {
        if (\array_key_exists(TemplateRules::OPTION_KEY, $saved)) {
            $rules = \is_array($saved[TemplateRules::OPTION_KEY]) ? $saved[TemplateRules::OPTION_KEY] : [];
            $rules = \array_values(\array_filter($rules, [TemplateRules::class, 'is_free_rule']));
            $values[TemplateRules::OPTION_KEY] = \array_slice($rules, 0, 1);
        }
        return $values;
    }

    /**
     * Put the submitted all-domains rule into the stored list.
     *
     * @param array      $stored    Stored rules, in order.
     * @param array|null $submitted The all-domains rule from the screen, or null to remove it.
     * @return array<int,array>
     */
    public static function merge_rules(array $stored, ?array $submitted): array
    {
        $out    = [];
        $placed = false;

        foreach ($stored as $rule) {
            if (! \is_array($rule)) {
                continue;
            }
            if (TemplateRules::is_free_rule($rule) && ! $placed) {
                // The rule the screen showed: replaced, or removed.
                $placed = true;
                if (null !== $submitted) {
                    $out[] = $submitted;
                }
                continue;
            }
            $out[] = $rule;
        }

        if (! $placed && null !== $submitted) {
            $out[] = $submitted;
        }

        return $out;
    }

    /**
     * Reduce a submitted Domain Attributes list to the rows this build draws.
     *
     * Character length and Extension are Free's; any other type ships with the
     * pro plugin, and its picker choices are locked. A row of another type
     * reaching here — sent around the interface, or left by a site that ran Pro
     * — is dropped rather than stored, so Free never saves a setting it has no
     * code to render.
     *
     * @param mixed $rows The submitted attribute rows.
     * @return array<int,array>
     */
    private function free_attributes($rows): array
    {
        if (! \is_array($rows)) {
            return [];
        }

        $free = [];

        foreach ($rows as $row) {
            if (\is_array($row) && \in_array($row['attributes_type'] ?? '', ['length', 'extension'], true)) {
                $free[] = $row;
            }
        }

        return $free;
    }

    /**
     * The settings sidebar, without any field data.
     *
     * The React settings screen builds its sidebar from the same schema its
     * fields come from, so the whole screen — nav included — had to wait for
     * GET /settings before it could paint anything but a skeleton. This is
     * that schema with the fields stripped out: a few hundred bytes, small
     * enough to inline into the page (see {@see Assets}), so the sidebar is
     * there on the first paint alongside the header and only the field column
     * is still loading.
     *
     * Derived from the same normalization the REST payload uses rather than
     * walked separately, so the ids the nav links to cannot drift from the
     * ids the panels are keyed on.
     *
     * @return array<int,array>
     */
    public static function nav_tree(): array
    {
        $tree = (new self())->normalize_sections(
            self::get_registered_sections(self::SETTINGS_KEY)
        );

        foreach ($tree as &$tab) {
            unset($tab['fields']);
            foreach ($tab['subs'] as &$sub) {
                unset($sub['fields']);
            }
            unset($sub);
        }
        unset($tab);

        return $tree;
    }

    /**
     * POST /settings — sanitizes by field type and persists to `dfs-opt`.
     */
    public function save_settings(WP_REST_Request $request): WP_REST_Response
    {
        $incoming = $request->get_param('values');
        if (! \is_array($incoming)) {
            return new WP_REST_Response(['saved' => false, 'message' => 'Invalid payload.'], 400);
        }

        $sections   = $this->get_registered_sections(self::SETTINGS_KEY);

        // Free build Pro gate: never persist values for Pro-only fields, even if
        // a forged request includes them. This keeps Pro-only behaviour (escrow,
        // email verification, …) from ever activating in the Free plugin.
        foreach ($this->collect_pro_only_ids($sections) as $pro_id) {
            unset($incoming[$pro_id]);
        }

        // The same gate one level down, for fields that are free to use but
        // carry a Pro choice among their options — `bidder_confirmations`, whose
        // Verification half ships with the Pro plugin. Dropping the whole field
        // here would take Confirmation with it, so only the locked choices are
        // removed and the rest of the selection is saved as sent.
        foreach ($this->collect_pro_only_options($sections) as $field_id => $locked) {
            if (! isset($incoming[$field_id])) {
                continue;
            }
            if (\is_array($incoming[$field_id])) {
                $incoming[$field_id] = \array_values(
                    \array_diff($incoming[$field_id], $locked)
                );
            } elseif (\in_array((string) $incoming[$field_id], $locked, true)) {
                unset($incoming[$field_id]);
            }
        }

        // The rules list, which the two gates above cannot reach: its locked
        // choices live inside a repeater row, not on a field of its own.
        if (isset($incoming[TemplateRules::OPTION_KEY])) {
            $incoming[TemplateRules::OPTION_KEY] = $this->free_rules($incoming[TemplateRules::OPTION_KEY]);
        }

        // Domain Attributes rows, for the same reason: the Pro-only types
        // (Age, Offer count, Custom) are a choice inside each row.
        if (isset($incoming['single_page_domain_attributes'])) {
            $incoming['single_page_domain_attributes'] = $this->free_attributes($incoming['single_page_domain_attributes']);
        }

        $type_map   = $this->collect_field_types($sections);
        $sanitized  = $this->sanitize_values($incoming, $type_map);

        // The form builder's layouts are nested lists of fields, which the
        // generic pass above flattens to strings — booleans included. They are
        // normalized instead, which is also what enforces the locked fields and
        // this build's limits on the way in.
        if (\array_key_exists(FormSchema::OPTION, $incoming)) {
            $sanitized[FormSchema::OPTION] = FormSchema::sanitize_option($incoming[FormSchema::OPTION]);
        }

        if (\array_key_exists(TemplateRules::OPTION_KEY, $sanitized)) {
            $rule = \is_array($sanitized[TemplateRules::OPTION_KEY]) ? \reset($sanitized[TemplateRules::OPTION_KEY]) : false;
            $sanitized[TemplateRules::OPTION_KEY] = self::merge_rules(TemplateRules::all(), \is_array($rule) ? $rule : null);
        }

        $existing = \get_option(self::SETTINGS_KEY, []);
        $existing = \is_array($existing) ? $existing : [];
        $data     = \array_merge($existing, $sanitized);

        \update_option(self::SETTINGS_KEY, $data);
        TemplateRules::flush();

        return \rest_ensure_response(['saved' => true, 'values' => self::screen_rules($data, $data)]);
    }
}
