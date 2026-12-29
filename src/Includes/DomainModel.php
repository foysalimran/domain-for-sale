<?php

/**
 * Shared vocabulary for a domain listing.
 *
 * The admin schema, the REST layer and the front-end templates all need to agree
 * on how a domain is sold, whether it is still available, and which prices apply
 * to the chosen sale method. Those rules live here so there is exactly one place
 * to change them.
 *
 * @package domain-for-sale
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Includes;

if (! defined('ABSPATH')) {
    die;
}

class DomainModel
{
    /**
     * The taxonomy domains are categorised with.
     */
    const TAXONOMY = 'domain_category';

    /**
     * Post meta key holding the serialized domain options blob.
     *
     * This is the *legacy* location: until 3.7.0 a `dfs_template` post carried
     * both the domain and the design that renders it. It is still read (and
     * still written by the template editor) so existing installs are unaffected
     * — see DomainResolver for the order the two are consulted in.
     */
    const OPTIONS_KEY = 'dfs_template_options';

    // ─── Post types ─────────────────────────────────────────────────────────

    /**
     * The template post type — presentation only from 3.7.0 on.
     */
    const TEMPLATE_POST_TYPE = 'dfs_template';

    /**
     * The domain post type, introduced in 3.7.0.
     *
     * A domain is what is being sold; a template is one way of drawing it. They
     * were the same post until 3.7.0, which is why every key below is additive
     * — nothing is moved off `dfs_template`, so rolling the code back restores
     * the previous behaviour without touching the database.
     */
    const POST_TYPE = 'domains';

    /**
     * Post meta key holding a `dfs_domain` post's options blob.
     */
    const DOMAIN_OPTIONS_KEY = 'dfs_domain_options';

    // ─── Template → domain relation ─────────────────────────────────────────

    /**
     * The "Select Domain" field id inside a template's options blob.
     */
    const SELECTED_DOMAIN_KEY = 'selected_domain';

    /**
     * Flat mirror of SELECTED_DOMAIN_KEY, so "which templates point at this
     * domain?" is a meta query rather than a scan of serialized blobs. Kept in
     * sync on save, exactly as FEATURED_KEY is.
     */
    const SELECTED_DOMAIN_META = '_dfs_selected_domain_id';

    // ─── Migration bookkeeping (written by the 3.7.0 migration) ─────────────

    /** On a `dfs_template`: the `dfs_domain` post copied out of it. */
    const MIGRATED_DOMAIN_ID = '_dfs_migrated_domain_id';

    /** On a `dfs_domain`: the `dfs_template` post it was copied from. */
    const MIGRATED_FROM_TEMPLATE_ID = '_dfs_migrated_from_template_id';

    /**
     * The view a domain resolved to when "Single page display" was removed.
     *
     * The setting is gone from the UI, but dropping it outright would have
     * re-pointed every install that had chosen the non-default: pre-3.6.0
     * domains were all pinned to PAGE_TEMPLATE by that release, while domains
     * created since default to PAGE_GLOBAL. Freezing the resolved answer per
     * domain means the control disappears without any site changing how it
     * renders.
     */
    const FROZEN_VIEW_KEY = '_dfs_frozen_view';

    /**
     * Query arg pinning a request to one specific template post.
     *
     * A template and its domain routinely share a slug, and
     * dfs_route_domain_slug() gives the domain the shared URL — so a template's
     * own permalink resolves to the domain, and the editor's preview pane would
     * show the domain's page instead of the template being edited. The pin says
     * "this URL means the template, id N", and the router steps aside for it.
     *
     * Read-only: it selects which post answers the request, and nothing else.
     */
    const TEMPLATE_PIN_ARG = 'dfs_template_id';

    /**
     * The template a domain names as its landing page, inside its own blob.
     *
     * Only meaningful alongside `single_page_display` = PAGE_TEMPLATE, and only
     * when the domain has more than one design to choose between. Empty means
     * "whichever template selects this domain", which is what every domain
     * saved before the picker existed says.
     */
    const LANDING_TEMPLATE_KEY = 'landing_template';

    /**
     * Flat mirror of LANDING_TEMPLATE_KEY, so "which domains use this design"
     * is a meta query rather than a LIKE against every serialized blob.
     *
     * The domain-side counterpart of SELECTED_DOMAIN_META, and kept in step
     * with the blob by sync_indexed_meta() on every save.
     */
    const LANDING_TEMPLATE_META = '_dfs_landing_template_id';

    /**
     * Post meta marking a domain as having been through the assignment
     * snapshot — see the AssignTemplateRules migration.
     *
     * Per domain, not a site-wide option, and that distinction is the whole
     * point. A single "this site is done" flag latches the first time it runs
     * and never looks again, so every domain that arrives *after* it — an
     * import, a restored backup, a WordPress export from an older site — is
     * skipped permanently.
     *
     * Written for every domain the pass considers, including the ones it
     * decides need nothing, so "looked at" and "changed" stay separate
     * questions.
     */
    const SNAPSHOT_MARKER = '_dfs_assignment_snapshot';

    /**
     * Whether this domain's assignment has been written down explicitly.
     *
     * The resolver asks per domain rather than per site: until a domain has
     * been through the snapshot, a template naming it still assigns, which is
     * what keeps it rendering correctly in the window between the code updating
     * and the conversion reaching it.
     *
     * @param int $domain_id Domain post id.
     * @return bool
     */
    public static function snapshot_taken(int $domain_id): bool
    {
        return $domain_id > 0 && get_post_meta($domain_id, self::SNAPSHOT_MARKER, true) !== '';
    }

    /**
     * The "featured" flag, mirrored out of the options blob into its own meta
     * key so listing queries can sort on it (a serialized blob cannot be).
     */
    const FEATURED_KEY = '_dfs_featured';

    /**
     * The option flag the 3.7.0 migration sets once it has run to completion.
     */
    const MIGRATION_FLAG = 'dfs_migration_3_7_0';

    /**
     * Whether every template on this site has had its domain split out yet.
     *
     * Decides which post type owns domain identity, and nothing else — see
     * DomainRegistry::source_post_type(). Rendering deliberately does not
     * consult this: DomainResolver follows each template's own relation, so a
     * half-finished or never-run migration degrades per template rather than
     * flipping the whole site at once.
     *
     * @return bool
     */
    public static function migration_complete(): bool
    {
        return (bool) get_option(self::MIGRATION_FLAG, false);
    }

    /**
     * The option keys a domain owns, as opposed to the template drawing it.
     *
     * The split rule: a domain owns the facts a buyer transacts on — what it is
     * called, what it costs, whether it is still for sale. Everything that
     * *presents* those facts stays with the template.
     *
     * The sale copy sits on the presentation side. Sale Title, Sale Content,
     * the price/offer tags and the Layout 03 attributes are
     * written to suit the layout showing them, are edited beside the contact
     * block, and are styled by that template's typography — so they live in
     * Page Options → Content Options, where they always have.
     *
     * Everything absent from this list stays with the template: the sale copy,
     * contact_infos, colour scheme, layout preset, typography, container widths.
     *
     * @return string[]
     */
    public static function domain_fields(): array
    {
        return array(
            // Identity.
            'domain_name',
            'listing_tagline',
            'domain_description',
            'domain_logo',

            // Sale terms.
            'sale_method',
            'asking_price',
            'reduced_price',
            'accept_below_asking',
            'enable_escrow_buy_now',
            'purchase_method',
            'purchase_embed_code',
            'minimum_offer',

            // Where else the domain is listed (MarketplaceLinks).
            'marketplace_links',

            // Auction configuration.
            'bid_deadline',
            'minimum_bid',
            'bid_increment',
            'reserve_price',
            'show_countdown',
            'show_bid_count',
            'show_highest_bid',
            'show_bidders',

            // Availability.
            'sale_status',
            'sold_date',
            'featured',
            'domain_categories',

            // Which page the domain's own URL renders. Listed here so it
            // exports and imports with the domain — it is the domain's answer,
            // not the template's — but excluded from the template overlay; see
            // template_overlay_fields().
            'single_page_display',
        );
    }

    /**
     * The domain fields a template inherits when one is attached.
     *
     * Every domain field except `single_page_display`. That key decides which
     * page the *domain's* URL renders, so laying it over a template's blob
     * would leave a copy of the answer on the post that is not being asked the
     * question — and the template editor would round-trip it back on save.
     *
     * @return string[]
     */
    public static function template_overlay_fields(): array
    {
        return array_values(array_diff(self::domain_fields(), array('single_page_display')));
    }

    /**
     * Mirror the derived, queryable meta a domain's options imply.
     *
     * Called on every save so the flat keys never drift from the blob.
     *
     * @param int   $domain_id Domain post id.
     * @param array $options   The domain options blob.
     * @return void
     */
    public static function sync_indexed_meta(int $domain_id, array $options): void
    {
        update_post_meta($domain_id, self::FEATURED_KEY, empty($options['featured']) ? 0 : 1);

        // The named design, mirrored flat. Written only for a template that
        // still exists: a design the seller deleted must drop out of the index
        // rather than keep counting as a user of a post that is gone.
        $template_id = (int) ($options[self::LANDING_TEMPLATE_KEY] ?? 0);

        if ($template_id > 0 && get_post_type($template_id) === self::TEMPLATE_POST_TYPE) {
            update_post_meta($domain_id, self::LANDING_TEMPLATE_META, $template_id);
        } else {
            delete_post_meta($domain_id, self::LANDING_TEMPLATE_META);
        }
    }

    // ─── Sale methods ───────────────────────────────────────────────────────

    /** Get proposal or directly sale your domain. */
    const SALE_FIXED = 'fixed_price';

    /** No price shown; buyers submit offers. */
    const SALE_OFFER = 'make_offer';

    /** Open bidding until a deadline. */
    const SALE_BIDS = 'accepting_bids';

    // ─── Purchase methods ───────────────────────────────────────────────────
    //
    // How a buyer completes the purchase, which is a separate question from how
    // the domain is priced. The plugin's own forms are one answer; a button
    // pasted from a payment provider is the other.

    /** The plugin's own offer / escrow forms. Everything before 3.9.0. */
    const PURCHASE_PROPOSAL = 'proposal_form';

    /** A payment button pasted from the seller's own provider. */
    const PURCHASE_EMBED = 'embeddable';

    // ─── Sale statuses ──────────────────────────────────────────────────────

    const STATUS_AVAILABLE = 'available';
    const STATUS_RESERVED  = 'reserved';
    const STATUS_SOLD      = 'sold';

    // ─── Single page display ────────────────────────────────────────────────

    /** Render the site-wide global single page (default). */
    const PAGE_GLOBAL = 'global';

    /** Render the template picked in Page Options. */
    const PAGE_TEMPLATE = 'template';

    // ─── Render contexts ────────────────────────────────────────────────────

    /** The domain's own URL. */
    const VIEW_SINGLE = 'single';

    /** A [dfs] / [domain_for_sale] embed inside someone else's page. */
    const VIEW_SHORTCODE = 'shortcode';

    /** A page this domain has taken over via "Apply Landing Page With". */
    const VIEW_APPLIED = 'applied';

    /**
     * Decide which view renders a domain.
     *
     * The single source of truth for that question — the single page, shortcode
     * embeds, page replacements and the admin preview all resolve through here,
     * so they cannot disagree.
     *
     * The rules, in order of precedence:
     *
     *  1. The admin preview may pin a view, so editing Page Options shows the
     *     template being edited rather than whatever the front end would pick.
     *  2. Anything that is not the domain's own URL — an embed, or a page the
     *     domain has replaced — renders the Page Options template. Those are
     *     placements the seller designed deliberately.
     *  3. The domain's own URL follows its "Single page display" setting.
     *
     * @param array  $options The domain options blob.
     * @param string $context One of the VIEW_* constants.
     * @param int    $post_id The post the options came from, when known. Only a
     *                        stored post can carry a frozen view; an unsaved
     *                        editor preview passes 0 and resolves live.
     * @return string PAGE_GLOBAL or PAGE_TEMPLATE.
     */
    public static function resolve_view(array $options, string $context = self::VIEW_SINGLE, int $post_id = 0): string
    {
        $override = self::preview_view();
        if ($override !== '') {
            return $override;
        }

        if ($context !== self::VIEW_SINGLE) {
            return self::PAGE_TEMPLATE;
        }

        return self::frozen_view($post_id, $options);
    }

    /**
     * The single-page view a domain is pinned to.
     *
     * "Single page display" no longer exists as a control. What it last
     * resolved to still does: a stored answer wins, and anything without one
     * falls through to the pre-3.7.0 rules so a site that has not been migrated
     * yet renders identically. The fall-through is what makes removing the
     * setting safe to ship ahead of the migration.
     *
     * @param int   $post_id Domain or template post id, 0 when unsaved.
     * @param array $options The options blob to read the legacy choice from.
     * @return string PAGE_GLOBAL or PAGE_TEMPLATE.
     */
    public static function frozen_view(int $post_id, array $options = array()): string
    {
        if ($post_id > 0) {
            $frozen = get_post_meta($post_id, self::FROZEN_VIEW_KEY, true);
            if ($frozen === self::PAGE_TEMPLATE || $frozen === self::PAGE_GLOBAL) {
                return $frozen;
            }
        }

        // Legacy resolution, unchanged. The site-wide "Per-domain template"
        // commitment still outranks a per-domain value saved before it.
        if (self::domain_display_locked()) {
            return self::PAGE_TEMPLATE;
        }

        $display = $options['single_page_display'] ?? self::PAGE_GLOBAL;

        return $display === self::PAGE_TEMPLATE ? self::PAGE_TEMPLATE : self::PAGE_GLOBAL;
    }

    /**
     * Write the frozen view for a post, if it does not already have one.
     *
     * Called by the 3.7.0 migration for every existing domain, and on first
     * save of a domain created after it. Never overwrites — the whole point is
     * that the answer is decided once, from the rules that were in force when
     * the setting still existed.
     *
     * @param int   $post_id Domain or template post id.
     * @param array $options The options blob to resolve from.
     * @return string The frozen view.
     */
    public static function freeze_view(int $post_id, array $options = array()): string
    {
        $existing = get_post_meta($post_id, self::FROZEN_VIEW_KEY, true);
        if ($existing === self::PAGE_TEMPLATE || $existing === self::PAGE_GLOBAL) {
            return $existing;
        }

        $view = self::frozen_view(0, $options);
        update_post_meta($post_id, self::FROZEN_VIEW_KEY, $view);

        return $view;
    }

    /**
     * The three answers a domain can give about its landing page.
     *
     * The empty one is the important one, and the reason this is not
     * single_page_displays(): a domain has to be able to say *nothing*, so the
     * assignment rules can answer for it. A two-way control had no way back —
     * pick either side once and the domain was excluded from every rule
     * thereafter, with no way to undo it short of editing the database.
     *
     * Empty first, because it is the default and the state most domains should
     * be in.
     *
     * @return array<string,string>
     */
    public static function domain_landing_choices(): array
    {
        // One word each. The control lives in the 360px sidebar card, where
        // "Standard page" and "Template design" wrapped onto a second line and
        // the segmented row stopped reading as one control. The card's own
        // title says these are landing pages and the ⓘ carries the detail, so
        // the second word was repeating context the reader already had.
        return array(
            ''                  => esc_html__('Automatic', 'domain-for-sale'),
            self::PAGE_GLOBAL   => esc_html__('Standard', 'domain-for-sale'),
            self::PAGE_TEMPLATE => esc_html__('Template', 'domain-for-sale'),
        );
    }

    /**
     * The two landing pages a domain can render, as a value => label map.
     *
     * One list for the per-domain control and the site-wide default, so the
     * two cannot describe the same choice in different words.
     *
     * @return array<string,string>
     */
    public static function single_page_displays(): array
    {
        return array(
            self::PAGE_GLOBAL   => esc_html__('Standard page', 'domain-for-sale'),
            self::PAGE_TEMPLATE => esc_html__('Template design', 'domain-for-sale'),
        );
    }

    /**
     * The site-wide "Single page display" mode from Settings → General.
     *
     * @return string PAGE_GLOBAL or PAGE_TEMPLATE.
     */
    public static function global_display(): string
    {
        $settings = get_option('dfs-opt', array());
        $display  = is_array($settings) ? ($settings['single_page_display'] ?? '') : '';

        return $display === self::PAGE_TEMPLATE ? self::PAGE_TEMPLATE : self::PAGE_GLOBAL;
    }

    /**
     * Whether the per-domain "Single page display" choice is being overridden
     * site-wide, and so should be neither shown nor honoured.
     *
     * The admin reads this to drop the field from a domain's schema; the
     * renderer reads it to ignore whatever that field last saved. One answer,
     * so the editor cannot show a control the front end does not obey.
     *
     * @return bool
     */
    public static function domain_display_locked(): bool
    {
        return self::global_display() === self::PAGE_TEMPLATE;
    }

    /**
     * A view pinned by the admin preview, or '' when none is.
     *
     * The editor appends this while the Page Options tab is open so the preview
     * shows the template the seller is editing. Read-only and preview-scoped —
     * it never affects a public request, which carries no such flag.
     *
     * @return string PAGE_GLOBAL, PAGE_TEMPLATE, or '' when unset.
     */
    public static function preview_view(): string
    {
        // Read-only display flag (no state change), so no nonce is required.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (empty($_GET['dfs_preview']) || empty($_GET['dfs_preview_view'])) {
            return '';
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $view = sanitize_key(wp_unslash($_GET['dfs_preview_view']));

        return in_array($view, array(self::PAGE_GLOBAL, self::PAGE_TEMPLATE), true) ? $view : '';
    }

    /**
     * Sale methods with their labels, one-line descriptions and live demos, in
     * display order.
     *
     * `demo` is a page showing what a buyer sees under that method — the same
     * affordance the layout chooser offers, since the sale method changes the
     * landing page as visibly as the layout does. Optional: a method without
     * one simply shows no demo icon on its card.
     *
     * @return array<string,array{label:string,desc:string,demo:string}>
     */
    public static function sale_methods(): array
    {
        return array(
            self::SALE_FIXED => array(
                'label' => esc_html__('Fixed price', 'domain-for-sale'),
                'desc'  => esc_html__('Get proposal or directly sale your domain.', 'domain-for-sale'),
                'demo'  => DOMAIN_FOR_SALE_DEMO_URL . 'fixed-price/',
            ),
            self::SALE_OFFER => array(
                'label' => esc_html__('Make an offer', 'domain-for-sale'),
                'desc'  => esc_html__('No price shown; buyers submit offers.', 'domain-for-sale'),
                'demo'  => DOMAIN_FOR_SALE_DEMO_URL . 'make-an-offer/',
            ),
            self::SALE_BIDS => array(
                'label' => esc_html__('Accepting bids', 'domain-for-sale'),
                'desc'  => esc_html__('Open bidding until a deadline.', 'domain-for-sale'),
                'demo'  => DOMAIN_FOR_SALE_DEMO_URL . 'accepting-bids/',
            ),
        );
    }

    /**
     * Sale statuses as a value => label map.
     *
     * @return array<string,string>
     */
    public static function sale_statuses(): array
    {
        return array(
            self::STATUS_AVAILABLE => esc_html__('Available', 'domain-for-sale'),
            self::STATUS_RESERVED  => esc_html__('Reserved', 'domain-for-sale'),
            self::STATUS_SOLD      => esc_html__('Sold', 'domain-for-sale'),
        );
    }

    /**
     * Normalize a stored sale method, falling back to the default.
     *
     * @param mixed $value Raw stored value.
     * @return string
     */
    public static function sale_method($value): string
    {
        $value = is_string($value) ? $value : '';
        return isset(self::sale_methods()[$value]) ? $value : self::SALE_FIXED;
    }

    /**
     * Normalize a stored sale status, falling back to "available".
     *
     * @param mixed $value Raw stored value.
     * @return string
     */
    public static function sale_status($value): string
    {
        $value = is_string($value) ? $value : '';
        return isset(self::sale_statuses()[$value]) ? $value : self::STATUS_AVAILABLE;
    }

    /**
     * Whether a domain is still open to buyer action (offers, bids, checkout).
     *
     * Reserved and sold domains keep their listing page but stop accepting money
     * and offers, so every front-end form gates on this.
     *
     * @param array $options The domain options blob.
     * @return bool
     */
    public static function accepts_action(array $options): bool
    {
        return self::sale_status($options['sale_status'] ?? '') === self::STATUS_AVAILABLE;
    }

    /**
     * The price a buyer is asked to pay, or 0 when the method has no set price.
     *
     * @param array $options The domain options blob.
     * @return float
     */
    public static function effective_price(array $options): float
    {
        if (self::sale_method($options['sale_method'] ?? '') !== self::SALE_FIXED) {
            return 0.0;
        }

        $asking  = (float) ($options['asking_price'] ?? 0);
        $reduced = (float) ($options['reduced_price'] ?? 0);

        // A reduced price only counts when it actually undercuts the asking price.
        return ($reduced > 0 && $reduced < $asking) ? $reduced : $asking;
    }

    /**
     * The amount an Escrow.com Buy now transacts at.
     *
     * Deliberately separate from effective_price(). That answers "what price do
     * buyers see?", and for Make an offer the answer is none — the whole point
     * of the method is that no price is shown, and the listing cards, price
     * label and {price} token all depend on it staying zero. This answers a
     * different question: "if someone clicks Buy now, what do they pay?" On a
     * Make an offer domain that is the asking price the editor collects
     * precisely for this purpose, which is why it becomes required the moment
     * escrow is switched on.
     *
     * An auction has no such number until it closes, so it has none here.
     *
     * @param array $options The domain options blob.
     * @return float
     */
    public static function escrow_price(array $options): float
    {
        $method = self::sale_method($options['sale_method'] ?? '');

        if ($method === self::SALE_FIXED) {
            return self::effective_price($options);
        }

        if ($method === self::SALE_OFFER) {
            return (float) ($options['asking_price'] ?? 0);
        }

        return 0.0;
    }

    /**
     * Whether the listing should show a "Price Reduced" badge.
     *
     * @param array $options The domain options blob.
     * @return bool
     */
    public static function is_price_reduced(array $options): bool
    {
        if (self::sale_method($options['sale_method'] ?? '') !== self::SALE_FIXED) {
            return false;
        }

        $asking  = (float) ($options['asking_price'] ?? 0);
        $reduced = (float) ($options['reduced_price'] ?? 0);

        return $reduced > 0 && $asking > 0 && $reduced < $asking;
    }

    /**
     * How a buyer completes the purchase on this domain.
     *
     * Read so that anything other than an explicit "embeddable" is the proposal
     * form. That is what makes the setting safe to add to a plugin already in
     * the field: every existing domain has no value stored, and every one of
     * them keeps behaving exactly as it did.
     *
     * Fixed price only. The other two methods have no purchase to embed a
     * button for: an auction's transaction is the bid panel, and Make an offer
     * deliberately shows no price, so there is no figure a payment button could
     * charge. The editor only offers the choice under Fixed price, and this
     * mirrors it — a domain switched away from Fixed price keeps its stored
     * value but stops acting on it, rather than going on rendering a button
     * behind a control its seller can no longer see.
     *
     * @param array $options The domain options blob.
     * @return string One of the PURCHASE_* constants.
     */
    public static function purchase_method(array $options): string
    {
        if (self::sale_method($options['sale_method'] ?? '') !== self::SALE_FIXED) {
            return self::PURCHASE_PROPOSAL;
        }

        return ($options['purchase_method'] ?? '') === self::PURCHASE_EMBED
            ? self::PURCHASE_EMBED
            : self::PURCHASE_PROPOSAL;
    }

    /**
     * Whether this domain sells through a pasted payment button.
     *
     * Always false in the Free build. The embeddable purchase button ships with
     * Pro — `purchase_method` and `purchase_embed_code` are listed in
     * {@see \ThemeAtelier\DomainForSale\Admin\Views\Metabox\DomainOptions::pro_only_ids()}
     * and stripped on save — so there is no renderer here to hand a button to.
     *
     * Answered here rather than at the call sites so a domain carried over from
     * Pro, or restored from a Pro export, still falls back to the proposal form
     * instead of silently losing its only way to buy. The stored keys are left
     * untouched; this only stops them being acted on.
     *
     * @param array $options The domain options blob.
     * @return bool
     */
    public static function uses_embedded_purchase(array $options): bool
    {
        return false;
    }

    /**
     * Whether Escrow.com checkout is available for this domain — the sale method
     * must expose a price, the per-domain toggle must be on, and the site-wide
     * Escrow credentials must be configured.
     *
     * @param array $options The domain options blob.
     * @return bool
     */
    public static function escrow_enabled(array $options): bool
    {
        $method = self::sale_method($options['sale_method'] ?? '');

        // Fixed price and Make an offer both support escrow checkout; an
        // auction cannot, because the price is not settled until it closes.
        if ($method !== self::SALE_FIXED && $method !== self::SALE_OFFER) {
            return false;
        }
        // Deliberately not gated on the purchase method. Escrow.com checkout
        // and a pasted payment button are two independent routes, and a seller
        // may legitimately offer both — the embed replaces the *proposal form*,
        // which is what "Purchase method" chooses between, not every other way
        // of paying. Both then render on the card, each under its own heading.
        if (empty($options['enable_escrow_buy_now'])) {
            return false;
        }
        if (self::escrow_price($options) <= 0) {
            return false;
        }

        return self::escrow_configured();
    }

    /**
     * Whether this site can transact through Escrow.com at all.
     *
     * Two things have to be true: the seller switched the feature on under
     * Settings → Payments → Escrow Settings, and credentials are saved behind
     * it. The switch alone would give a buyer a Buy now button that fails at
     * the point of payment; credentials alone would turn checkout on for a
     * seller who only saved an API key to have it on file. Requiring both means
     * neither half can speak for the other.
     *
     * Always false in the Free build. Escrow.com checkout ships with Pro: the
     * whole Payments panel is registered `pro_only` and SettingsRest strips
     * those ids on save, so the credentials this used to read can never be
     * stored here — and the API client that would spend them is not part of
     * this build either.
     *
     * The check is answered here, not at the call sites, because a site that
     * downgraded from Pro still has `enable_escrow_payment` and its keys sitting
     * in `dfs-opt`. Reading them would have let Free go on advertising Buy now
     * against a transaction flow it cannot complete. Returning false makes every
     * escrow branch — the buy-now card, the listing badge, the single page —
     * take its non-escrow path, and leaves the stored values alone so an upgrade
     * finds them intact.
     *
     * @param array|null $settings Unused; kept so the signature matches Pro.
     * @return bool
     */
    public static function escrow_configured(?array $settings = null): bool
    {
        return false;
    }

    /**
     * Whether buyers may submit a free-form offer on this domain.
     *
     * Always true for "Make an offer"; true for a fixed price only when the
     * seller opted into below-asking offers. Never true where the seller's own
     * payment button has replaced the plugin's forms — which is why "Also
     * accept offers below the asking price" is hidden in the editor there.
     *
     * @param array $options The domain options blob.
     * @return bool
     */
    public static function accepts_offers(array $options): bool
    {
        $method = self::sale_method($options['sale_method'] ?? '');

        if (self::uses_embedded_purchase($options)) {
            return false;
        }

        if ($method === self::SALE_OFFER) {
            return true;
        }

        return $method === self::SALE_FIXED && ! empty($options['accept_below_asking']);
    }

    /**
     * The body copy a single-domain page shows for this domain.
     *
     * The domain's own Description wins wherever it has one: it is the copy
     * written about *this* name, and it is the field the domain editor points
     * a seller at. Sale Content is the fallback, and is what every layout used
     * to render unconditionally — it starts life as the boilerplate
     * default_sale_content(), so a portfolio of domains all showed the same
     * paragraph however much had been written on each one.
     *
     * Both fields are rich editor content stored the same way and escaped the
     * same way at the point of output (wp_kses_post()), so which of the two
     * fills the slot changes nothing about how the copy is treated. Emptiness
     * is judged on the text rather than the markup: a `<p>&nbsp;</p>` left
     * behind by the editor is not a description.
     *
     * @param array $options The domain options blob.
     * @return string Raw (unescaped) HTML, exactly as stored.
     */
    public static function description(array $options): string
    {
        $description = (string) ($options['domain_description'] ?? '');

        if ('' !== trim(str_replace('&nbsp;', ' ', wp_strip_all_tags($description)))) {
            return $description;
        }

        return (string) ($options['sale_content'] ?? '');
    }

    /**
     * Whether the proposal form a page renders is genuinely an offer form.
     *
     * The layouts reach the offer form by two different routes. On a "Make an
     * offer" domain, and on a fixed-price domain whose seller opted into
     * below-asking offers, it is what it says it is. On a plain fixed-price
     * domain it is simply the only route to the seller this build has — and
     * heading it "Make an Offer" contradicted the asking price printed
     * directly above it.
     *
     * Answered here rather than in each layout because all four single-domain
     * pages ask it, and the standard page's card already behaves this way.
     *
     * @param array $options The domain options blob.
     * @return bool True when the form should be presented as an offer.
     */
    public static function proposal_takes_offers(array $options): bool
    {
        if (self::sale_method($options['sale_method'] ?? '') === self::SALE_FIXED) {
            return self::accepts_offers($options);
        }

        return true;
    }

    /**
     * Bid deadline as a UTC timestamp, or 0 when none is set.
     *
     * The admin stores a local datetime string ("Y-m-d\TH:i"), so it is read back
     * through the site's timezone rather than the server's.
     *
     * @param array $options The domain options blob.
     * @return int
     */
    public static function bid_deadline(array $options): int
    {
        $raw = trim((string) ($options['bid_deadline'] ?? ''));
        if ($raw === '') {
            return 0;
        }

        if (is_numeric($raw)) {
            return (int) $raw;
        }

        try {
            $normalized = str_replace('T', ' ', $raw);
            $date       = new \DateTimeImmutable($normalized, wp_timezone());
            return $date->getTimestamp();
        } catch (\Exception $e) {
            return 0;
        }
    }

    /**
     * Whether bidding is currently open on this domain.
     *
     * Always false in the Free build. Auctions ship with Pro — there is no
     * AuctionPanel to render one, no bids table to record one, and no bid
     * endpoint to accept one — so nothing here can be open for bidding.
     *
     * `SALE_BIDS` remains part of the shared sale model on purpose: the choice
     * is shown in the editor as a locked Pro option, and a domain carried over
     * from Pro keeps the method it was saved with. This is what stops that
     * method being *acted* on, so such a domain renders as an ordinary listing
     * rather than as an auction whose form goes nowhere.
     *
     * @param array $options The domain options blob.
     * @return bool
     */
    public static function bidding_open(array $options): bool
    {
        return false;
    }

    /**
     * Whether a domain should be left out of listings entirely.
     *
     * Sold domains stay listed (muted, with a Sold badge) unless "Hide sold
     * domains" is on. Their own pages remain reachable either way.
     *
     * For output that belongs to a listing, ask ListingModel::sold_hidden()
     * instead: that switch moved onto the listing itself in 3.8.0. This reads
     * the site-wide value it left behind, and remains the answer where there is
     * no listing to ask — the related-domains section on a single domain page.
     *
     * @param array $options The domain options blob.
     * @return bool
     */
    public static function hidden_from_listings(array $options): bool
    {
        if (self::sale_status($options['sale_status'] ?? '') !== self::STATUS_SOLD) {
            return false;
        }

        $settings = get_option('dfs-opt', array());
        if (! is_array($settings)) {
            return false;
        }

        // Settings → General briefly carried an inverted "Show sold domains"
        // switch alongside this one. That field is gone, so `show_sold_domains`
        // is deliberately not read: a value left in the option row from when it
        // existed would otherwise keep overriding the toggle the site can still
        // see, with no way to clear it.
        return ! empty($settings['hide_sold_domains']);
    }

    /**
     * The lowest amount the first bid on an auction may be.
     *
     * @param array $options The domain options blob.
     * @return float
     */
    public static function minimum_bid(array $options): float
    {
        return (float) ($options['minimum_bid'] ?? 0);
    }

    /**
     * The smallest amount a "Make an offer" domain will accept.
     *
     * Stored under its own key rather than sharing the auction's `minimum_bid`.
     * The two are set in different places for different reasons, and a domain
     * that used to run an auction still carries a `minimum_bid` — reusing it
     * would have silently imposed an old auction floor on a Make an offer
     * domain whose seller could no longer see or edit the number.
     *
     * @param array $options The domain options blob.
     * @return float Zero when unset, which means no floor.
     */
    public static function minimum_offer(array $options): float
    {
        if (self::sale_method($options['sale_method'] ?? '') !== self::SALE_OFFER) {
            return 0.0;
        }

        return max(0.0, (float) ($options['minimum_offer'] ?? 0));
    }

    /**
     * The floor the offer form enforces on this domain, whatever it sells by.
     *
     * One answer for the one form. An auction reads its minimum bid, a Make an
     * offer domain its minimum offer, and a fixed-price domain has none by
     * definition — the offer form only appears there when the seller has ticked
     * "Also accept offers below the asking price", so a floor would contradict
     * the option that put the form on the page.
     *
     * @param array $options The domain options blob.
     * @return float Zero when there is no floor.
     */
    public static function offer_floor(array $options): float
    {
        $method = self::sale_method($options['sale_method'] ?? '');

        if ($method === self::SALE_BIDS) {
            return max(0.0, self::minimum_bid($options));
        }

        if ($method === self::SALE_OFFER) {
            return self::minimum_offer($options);
        }

        return 0.0;
    }

    /**
     * Whether a buyer-visibility toggle is on for this auction.
     *
     * These all default to on — the defaults live in the schema, so an unset
     * value here means the domain was saved before the toggle existed and
     * should keep the schema behaviour.
     *
     * `anonymize_bidders` is deliberately absent: it used to be a per-domain
     * toggle and is now one site-wide setting, read through
     * Helpers::bidders_anonymized(). A blob saved before that move may still
     * carry the old key — it is simply no longer read.
     *
     * @param array  $options The domain options blob.
     * @param string $key     One of show_countdown, show_bid_count, show_highest_bid, show_bidders.
     * @return bool
     */
    public static function buyers_see(array $options, string $key): bool
    {
        $defaults = array(
            'show_countdown'   => true,
            'show_bid_count'   => true,
            'show_highest_bid' => true,
            'show_bidders'     => true,
        );

        if (! array_key_exists($key, $options)) {
            return $defaults[$key] ?? false;
        }

        $value = $options[$key];

        return ! ($value === false || $value === '0' || $value === 0 || $value === '');
    }

    /**
     * Translate the sale method into the form/price modes the layout_01–03
     * shortcode templates were built around.
     *
     * Those templates render embeds, not the single page, so they show the same
     * price tag and forms as before — they just read the new fields through this
     * adapter instead of the removed `form_options` / `price_options` meta.
     * Auctions have no embed form of their own, so they fall back to an offer
     * form and point buyers at the domain's own page.
     *
     * @param array $options The domain options blob.
     * @return array{form_options:string,price_options:string}
     */
    public static function legacy_form_mode(array $options): array
    {
        $method = self::sale_method($options['sale_method'] ?? '');

        if ($method === self::SALE_FIXED) {
            $escrow = self::escrow_enabled($options);
            // The proposal slot is filled either by the offer form the seller
            // opted into, or by a pasted payment button. Either way it needs
            // the slot, which beside Escrow is the one "both" provides — "sale"
            // would render the Escrow form alone and drop the button.
            $offers = ! empty($options['accept_below_asking'])
                || self::uses_embedded_purchase($options);

            if ($escrow && $offers) {
                $form = 'both';
            } elseif ($escrow) {
                $form = 'sale';
            } else {
                $form = 'get_proposal';
            }

            return array('form_options' => $form, 'price_options' => 'fixed_price');
        }

        // Make an offer with escrow enabled offers both routes: buy at the
        // asking price, or propose something else. `price_options` stays
        // "receive_offers" — the buyer gets a Buy now button, not a headline
        // price, because the method's contract is still that no price is shown.
        if ($method === self::SALE_OFFER && self::escrow_enabled($options)) {
            return array('form_options' => 'both', 'price_options' => 'receive_offers');
        }

        // An auction gets the bid panel. It used to fall back to an offer form,
        // which quietly took the buyer out of the auction: their number was
        // filed as an offer, under none of the rules — no minimum, no
        // increment, no deadline, and invisible to the bid standing everyone
        // else was competing against.
        if ($method === self::SALE_BIDS) {
            return array('form_options' => 'bid', 'price_options' => 'receive_offers');
        }

        return array('form_options' => 'get_proposal', 'price_options' => 'receive_offers');
    }

    /**
     * Read a domain's options blob.
     *
     * @param int $domain_id Domain post id.
     * @return array
     */
    public static function options(int $domain_id): array
    {
        if ($domain_id <= 0) {
            return array();
        }

        $type = get_post_type($domain_id);

        if ($type === self::POST_TYPE) {
            $options = get_post_meta($domain_id, self::DOMAIN_OPTIONS_KEY, true);
            return is_array($options) ? $options : array();
        }

        if ($type === self::TEMPLATE_POST_TYPE) {
            return DomainResolver::options_for_template($domain_id);
        }

        $options = get_post_meta($domain_id, self::DOMAIN_OPTIONS_KEY, true);
        if (is_array($options) && ! empty($options)) {
            return $options;
        }

        $legacy = get_post_meta($domain_id, self::OPTIONS_KEY, true);
        return is_array($legacy) ? $legacy : array();
    }
}
