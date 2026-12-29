<?php

/**
 * The global single page.
 *
 * One template renders every domain's own URL. Rather than asking the seller to
 * pick a layout, it reads the sale method and shows only what that method needs:
 * a price and a Buy now button, an offer form, or a live auction. Sellers who
 * want a bespoke design opt out per domain via "Single page display".
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Frontend/Templates
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Frontend\Templates;

use ThemeAtelier\DomainForSale\Frontend\Helpers\DomainListingLoopHtml;
use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Includes\DomainFacts;
use ThemeAtelier\DomainForSale\Includes\DomainLogo;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\MarketplaceLinks;
use ThemeAtelier\DomainForSale\Includes\DomainResolver;
use ThemeAtelier\DomainForSale\Includes\Placeholders;

if (! defined('ABSPATH')) {
    exit;
}

class GlobalSinglePage
{
    /**
     * Render the page for a domain.
     *
     * @param int   $domain_id Domain post id.
     * @param array $options   The domain options blob.
     * @return void
     */
    public static function render(int $domain_id, array $options): void
    {
        $settings = get_option('dfs-opt', array());
        $settings = is_array($settings) ? $settings : array();

        self::enqueue($options);

        $method   = DomainModel::sale_method($options['sale_method'] ?? '');
        $status   = DomainModel::sale_status($options['sale_status'] ?? '');
        $currency = Helpers::price_currency($settings['price_currency'] ?? 'usd');
        $code     = strtoupper((string) ($settings['price_currency'] ?? 'usd'));

        // Resolve {tokens} in every placeholder-aware field before anything
        // reads them, the same single pass the layouts run.
        $options = Placeholders::apply(
            $options,
            array('currency' => $settings['price_currency'] ?? 'usd')
        );

        $raw_name = (string) ($options['domain_name'] ?? get_the_title($domain_id));
        $domain   = Helpers::normalize_domain_name($raw_name) ?: $raw_name;
        $tagline  = (string) ($options['listing_tagline'] ?? '');
        $content  = (string) ($options['sale_content'] ?? '');

        // The body copy under the name. The domain's own Description wins where
        // it has one; Sale Content — the editable default — fills the slot
        // otherwise, so a domain nobody has written copy for still reads as a
        // finished page. One block, not two: printing both put the boilerplate
        // default above the paragraph the seller actually wrote. The same rule
        // every layout follows — see DomainModel::description().
        $description = DomainModel::description($options);

        // The seller's Domain Attributes, as the phrases of the summary line.
        // Only facts the domain actually has come back. See facts().
        $facts    = self::facts($domain, $settings);

        $accent    = Helpers::brand_accent();
        $secondary = Helpers::brand_secondary();
        $width     = ! empty($settings['single_page_width']) ? (int) $settings['single_page_width'] : 1120;

        $root_style = sprintf(
            '--dfs-accent: %s; --dfs-accent-hover: %s; --dfs-width: %dpx;',
            esc_attr($accent),
            esc_attr($secondary),
            $width
        );
        ?>
        <?php /* The `dfs` class is what the shared front-end script binds its
                 form handling to; the `dfs-single` classes are for styling. */ ?>
        <div class="dfs dfs-single dfs-single--<?php echo esc_attr($method); ?> dfs-single--<?php echo esc_attr($status); ?>"
            style="<?php echo esc_attr($root_style); ?>"
            <?php /* Pro also publishes an escrow flag and an escrow price here for
                     its Buy now form to post back. Neither is emitted in this
                     build: there is no such form, and `enable_escrow_payment`
                     was read straight back out of this blob by the submit
                     handler — a value the browser could edit on its way to a
                     Pro-only endpoint. */ ?>
            data-template="<?php echo esc_attr(wp_json_encode(array(
                                'domain_name'    => $domain,
                                'sel_price'      => DomainModel::effective_price($options),
                                'price_currency' => $settings['price_currency'] ?? 'usd',
                                'domain_content' => $content,
                            ))); ?>">


            <div class="dfs-single__container">
                <div class="dfs-single__grid">

                    <?php /* ── Main column ─────────────────────────────── */ ?>
                    <main class="dfs-single__main">
                        <div class="dfs-single__meta">
                            <span class="dfs-pill dfs-pill--<?php echo esc_attr($status); ?>">
                                <span class="dfs-pill__dot" aria-hidden="true"></span>
                                <?php echo esc_html(DomainModel::sale_statuses()[$status]); ?>
                            </span>
                            <span class="dfs-single__method">
                                <?php echo esc_html(DomainModel::sale_methods()[$method]['label']); ?>
                            </span>
                            <?php if (! empty($options['featured'])) : ?>
                                <span class="dfs-single__method dfs-single__method--featured">
                                    <?php esc_html_e('Featured', 'domain-for-sale'); ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <h1 class="dfs-single__title"><?php echo esc_html($domain); ?></h1>

                        <?php if ($tagline) : ?>
                            <p class="dfs-single__tagline"><?php echo esc_html($tagline); ?></p>
                        <?php endif; ?>

                        <?php self::render_logo($domain_id, $options, $domain); ?>

                        <hr class="dfs-single__rule" />

                        <?php /* Both class names, because this one block replaced the
                                 separate content and description blocks that used to sit
                                 here — a theme or a site's custom CSS may be targeting
                                 either of them. The two carry identical rules. */ ?>
                        <?php if ($description) : ?>
                            <div class="dfs-single__content dfs-single__description"><?php echo wp_kses_post(wpautop($description)); ?></div>
                        <?php endif; ?>

                        <?php /* Summary line: "15 characters, .com". The pro
                                 plugin can draw these as info boxes instead. */ ?>
                        <?php if ($facts) : ?>
                            <p class="dfs-single__facts-line"><?php echo esc_html(implode(', ', $facts)); ?></p>
                        <?php endif; ?>
                        <?php self::render_categories($domain_id); ?>
                    </main>

                    <?php /* ── Sidebar ─────────────────────────────────── */ ?>
                    <aside class="dfs-single__aside">
                        <div class="dfs-card">
                            <?php self::render_card_body($domain_id, $options, $settings, $method, $status, $currency, $code); ?>
                            <?php // Where else this domain is for sale; nothing when there is nowhere else, or while a buyer is paying an accepted offer. ?>
                            <?php MarketplaceLinks::render($options, 'single'); ?>
                        </div>

                        <?php // The "Transfer note" panel that sat here was
                              // removed in 3.8.0, along with its setting and
                              // its `.dfs-note` styles. It restated what the
                              // price card's own checkout note already says,
                              // one panel lower down. ?>
                    </aside>
                </div>

                <?php self::render_related($domain_id, $settings); ?>
            </div>
        </div>
        <?php
    }

    /**
     * The action card's contents.
     *
     * The card carries the whole transaction: what the domain costs, and the
     * form a buyer completes to act on it. Nothing is deferred to a button that
     * scrolls elsewhere, so the sidebar is self-contained on every screen size.
     * A reserved or sold domain shows its status instead of any form.
     *
     * @param int    $domain_id Domain post id.
     * @param array  $options   The domain options blob.
     * @param array  $settings  Plugin settings.
     * @param string $method    Sale method.
     * @param string $status    Sale status.
     * @param string $currency  Currency symbol.
     * @param string $code      Currency code.
     * @return void
     */
    private static function render_card_body(int $domain_id, array $options, array $settings, string $method, string $status, string $currency, string $code): void
    {
        // A reserved or sold domain keeps its page but stops selling.
        if ($status !== DomainModel::STATUS_AVAILABLE) {
            $note = $status === DomainModel::STATUS_SOLD
                ? ($settings['single_page_sold_note'] ?? __('This domain has been sold and is no longer available.', 'domain-for-sale'))
                : ($settings['single_page_reserved_note'] ?? __('This domain is reserved pending a sale in progress.', 'domain-for-sale'));
            ?>
            <div class="dfs-card__head">
                <p class="dfs-card__label"><?php echo esc_html(DomainModel::sale_statuses()[$status]); ?></p>
                <p class="dfs-card__closed"><?php echo esc_html($note); ?></p>
            </div>
            <?php
            return;
        }

        // Auctions ship with Pro, which renders its AuctionPanel here. The sale
        // method stays part of the shared model, so a domain carried over from
        // Pro can still hold it — such a domain is shown as "Make an offer"
        // rather than falling through to the fixed-price branch below, which
        // would have advertised an auction's (deliberately absent) price as an
        // asking price of zero.
        if ($method === DomainModel::SALE_OFFER || $method === DomainModel::SALE_BIDS) {
            // An offer-only domain leads with the ask itself rather than a
            // price it does not have, so the card opens on a headline instead
            // of the eyebrow-and-note pairing the priced variants use.
            $heading = array_key_exists('single_page_offer_heading', $settings)
                ? (string) $settings['single_page_offer_heading']
                : __('Name your price', 'domain-for-sale');
            $intro = array_key_exists('single_page_offer_intro', $settings)
                ? (string) $settings['single_page_offer_intro']
                : __('The owner reviews every offer personally. Serious offers usually get a reply the same day.', 'domain-for-sale');
            ?>
            <div class="dfs-card__head">
                <p class="dfs-card__label"><?php echo esc_html($settings['offer_form_title'] ?? __('Make an Offer', 'domain-for-sale')); ?></p>
                <?php if ('' !== trim($heading)) : ?>
                    <h2 class="dfs-card__title"><?php echo esc_html($heading); ?></h2>
                <?php endif; ?>
                <?php if ('' !== trim($intro)) : ?>
                    <p class="dfs-card__intro"><?php echo esc_html($intro); ?></p>
                <?php endif; ?>
            </div>
            <?php
            // Pro pairs this with an Escrow.com buy-now form, stacked above the
            // offer form or toggled against it. Escrow checkout ships with Pro,
            // so the offer form is the whole card here and needs no divider
            // heading to separate it from a second form that cannot appear.
            self::render_offer_block($options, $settings, false);

            return;
        }

        // Fixed price.
        $price     = DomainModel::effective_price($options);
        $asking    = (float) ($options['asking_price'] ?? 0);
        $reduced   = DomainModel::is_price_reduced($options);
        $formatted = $currency . number_format_i18n($price, 0);

        // Read through array_key_exists rather than ??, the convention every
        // other label on this page follows: a seller who clears this to lead
        // with the figure alone gets an empty string back, not the default
        // quietly restored.
        $price_label = array_key_exists('single_page_asking_price_label', $settings)
            ? (string) $settings['single_page_asking_price_label']
            : __('Asking price', 'domain-for-sale');
        ?>
        <div class="dfs-card__head">
            <?php if ('' !== trim($price_label)) : ?>
                <p class="dfs-card__label"><?php echo esc_html($price_label); ?></p>
            <?php endif; ?>
            <p class="dfs-card__price">
                <?php if ($reduced) : ?>
                    <del class="dfs-card__was"><?php echo esc_html($currency . number_format_i18n($asking, 0)); ?></del>
                <?php endif; ?>
                <span class="dfs-card__amount"><?php echo esc_html($formatted); ?></span>
                <span class="dfs-card__code"><?php echo esc_html($code); ?></span>
            </p>
            <?php if (! empty($settings['single_page_price_note'])) : ?>
                <p class="dfs-card__note"><?php echo esc_html($settings['single_page_price_note']); ?></p>
            <?php endif; ?>
        </div>

        <?php
        // The offer form is the only way to reach the seller on a fixed-price
        // domain here, so it always renders and needs no divider heading.
        //
        // Pro has three shapes to choose between at this point — buy now alone,
        // buy now stacked above the offer form, or the two toggled — and picks
        // between them on whether Escrow.com checkout is configured. All of
        // that belongs to Escrow, which ships with Pro.
        //
        // Note this deliberately ignores accepts_offers(). That returns false
        // beside Escrow, where the offer form is the opt-in "below asking"
        // route rather than the way the domain sells; with no Escrow form on
        // the card, honouring it would leave a fixed-price domain with no form
        // at all.
        self::render_offer_block($options, $settings, false);

        // No footnote is printed here. Each form carries its own — the payment
        // form prints the fixed-price note under the Buy now button, the offer
        // form prints the offer note under Send proposal — so the card adding
        // one of its own put two fine-print lines under a single button on a
        // fixed-price domain without Escrow, where the offer form stands alone.
        // The rule the whole card follows: one form, one footnote, printed by
        // the form itself.
    }

    /**
     * The offer form's heading. Empty on an embedded-purchase domain, where the
     * slot holds the seller's payment button rather than an offer form.
     *
     * @param array $options  The domain options blob.
     * @param array $settings Plugin settings.
     * @return string
     */
    private static function offer_title(array $options, array $settings): string
    {
        if (DomainModel::uses_embedded_purchase($options)) {
            return '';
        }

        return array_key_exists('offer_form_title', $settings)
            ? (string) $settings['offer_form_title']
            : __('Make an Offer', 'domain-for-sale');
    }

    /**
     * The offer form, with its heading.
     *
     * The footnote under the submit button is printed by the form helper
     * itself, from the offer form's own setting — so it appears wherever this
     * form does, including as the "or make an offer" route on a fixed-price
     * card, where this block used to pass an empty string and print nothing.
     *
     * @param array  $options  The domain options blob.
     * @param array  $settings Plugin settings.
     * @param bool   $divided  Prefix the heading with the divider text, when
     *                         this block follows another form. When false the
     *                         form is the only one on the card and needs no
     *                         heading — the card head has already named it.
     * @return void
     */
    private static function render_offer_block(array $options, array $settings, bool $divided): void
    {
        // What fills this slot on an embeddable domain is the seller's payment
        // button, not an offer form, so it must not be announced as one — "Or
        // Make an Offer" above a Buy now button misdescribes what it does. The
        // divider word alone still separates it from the block above.
        $title = self::offer_title($options, $settings);

        if ($divided) {
            $title = trim(self::divider_text($settings) . ' ' . $title);
        }
        ?>
        <div class="dfs-card__form dfs-card__form--flush">
            <?php if ($divided && '' !== trim($title)) : ?>
                <p class="dfs-card__subhead"><?php echo esc_html($title); ?></p>
            <?php endif; ?>
            <?php Helpers::dfs_offers_form($options, 0); ?>
        </div>
        <?php
    }

    /**
     * The word joining the two forms when the card carries both — "Or", by
     * default, giving "Or Make an Offer" under the buy-now block.
     *
     * @param array $settings Plugin settings.
     * @return string
     */
    private static function divider_text(array $settings): string
    {
        return array_key_exists('divider_text', $settings)
            ? trim((string) $settings['divider_text'])
            : __('Or', 'domain-for-sale');
    }


    /**
     * Other domains sharing a category with this one, shown at the foot of the
     * page, drawn as the listing's own cards.
     *
     * Whether a sold sibling appears is the listing's call, not this section's:
     * it honours Hide sold domains exactly as a listing does, and a sold card
     * that does appear is muted and uncallable, again as in a listing. The
     * section renders nothing when the domain has no categories, no siblings in
     * them, or nothing left after those rules, so it never appears as an empty
     * shell.
     *
     * @param int   $domain_id Domain post id.
     * @param array $settings  Plugin settings.
     * @return void
     */
    private static function render_related(int $domain_id, array $settings): void
    {
        // Unset means a site upgrading from before this setting existed; the
        // section is on by default, matching the schema.
        if (array_key_exists('single_page_related', $settings) && empty($settings['single_page_related'])) {
            return;
        }

        // $domain_id is the post being rendered, which is the template. The
        // categories — and everything else this section shows — belong to the
        // domain it points at, so both are read from there. Reading them from
        // the template found no terms and the section never appeared.
        $self = DomainResolver::domain_id_for_template($domain_id) ?: $domain_id;

        $terms = wp_get_object_terms($self, DomainModel::TAXONOMY, array('fields' => 'ids'));
        if (is_wp_error($terms) || empty($terms)) {
            return;
        }

        $count = ! empty($settings['single_page_related_count'])
            ? max(1, (int) $settings['single_page_related_count'])
            : 3;

        // Over-fetched on purpose. Whether a domain is listable is decided by
        // the listing rules, which read a serialized options blob that
        // meta_query cannot match — so the filtering happens after the query,
        // and asking for exactly $count returned fewer than $count whenever a
        // sold or hidden sibling came back. The cap keeps that from becoming an
        // unbounded query on a large category.
        $candidates = get_posts(array(
            'post_type'        => DomainModel::POST_TYPE,
            'post_status'      => 'publish',
            'posts_per_page'   => min(60, $count * 4),
            'fields'           => 'ids',
            'post__not_in'     => array($self),
            'ignore_sticky_posts' => true,
            'no_found_rows'    => true,
            'tax_query'        => array(
                array(
                    'taxonomy' => DomainModel::TAXONOMY,
                    'field'    => 'term_id',
                    'terms'    => $terms,
                ),
            ),
        ));

        if (! $candidates) {
            return;
        }

        // The listing's own cards, so a domain reads the same here as it does
        // in a listing or an archive — logo, badges, chips, price line, escrow
        // note and call to action all included. See
        // DomainListingLoopHtml::related_listing(); it drops anything the
        // listing rules would drop, which is why the slice comes after.
        $listing = DomainListingLoopHtml::related_listing(array_map('intval', $candidates));

        if (empty($listing['cards'])) {
            return;
        }

        $listing['cards'] = array_slice($listing['cards'], 0, $count);

        $heading = ! empty($settings['single_page_related_title'])
            ? $settings['single_page_related_title']
            : __('Related domains', 'domain-for-sale');
        ?>
        <section class="dfs-related">
            <h2 class="dfs-related__title"><?php echo esc_html($heading); ?></h2>
            <?php /* The listing's own shell, minus the parts a related strip has
                     no use for: no filter bar, no sort, no pagination, and no
                     list-view column headings. `.dfs_listing` is what carries the
                     card styling and the style variables, so the cards inside are
                     byte-identical to a listing's. */ ?>
            <div class="dfs_listing dfs_listing--<?php echo esc_attr($listing['preset']); ?>"
                style="<?php echo esc_attr($listing['style_vars']); ?>">
                <div class="dfs_domains dfs_domains--grid">
                    <?php foreach ($listing['cards'] as $dfs_card) : ?>
                        <?php DomainListingLoopHtml::render_card($dfs_card, $listing); ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php
    }

    /**
     * Render the domain's logo, under the tagline.
     *
     * The logo is the domain's mark, so it sits with the name and tagline it
     * belongs to rather than in the action card. A domain without one renders
     * nothing at all — an empty frame reads as a broken image.
     *
     * @param int    $post_id The post being rendered (a template, on the single
     *                        page; the logo follows its selected domain).
     * @param array  $options The resolved options blob.
     * @param string $domain  Normalized domain name, for the alt text.
     * @return void
     */
    private static function render_logo(int $post_id, array $options, string $domain): void
    {
        $attachment_id = get_post_type($post_id) === DomainModel::TEMPLATE_POST_TYPE
            ? DomainLogo::for_template($post_id, $options)
            : DomainLogo::for_domain($post_id, $options);

        if ($attachment_id <= 0) {
            return;
        }

        $image = wp_get_attachment_image(
            $attachment_id,
            'full',
            false,
            array(
                'class'   => 'dfs-single__logo-img',
                /* translators: %s: domain name. */
                'alt'     => sprintf(__('%s logo', 'domain-for-sale'), $domain),
                'loading' => 'lazy',
            )
        );

        if (! $image) {
            return;
        }
        ?>
        <div class="dfs-single__logo">
            <?php echo wp_kses_post($image); ?>
        </div>
        <?php
    }

    /**
     * Render the domain's categories as chips, when it has any.
     *
     * Terms live on the `dfs_domain`, so a template resolves to its selected
     * domain first — reading them off the template would show nothing for any
     * domain whose page carries no categories of its own.
     *
     * @param int $domain_id Domain post id, or the template rendering it.
     * @return void
     */
    private static function render_categories(int $domain_id): void
    {
        $domain_id = DomainResolver::domain_id_for_template($domain_id) ?: $domain_id;

        $terms = wp_get_object_terms($domain_id, DomainModel::TAXONOMY, array('fields' => 'names'));
        if (is_wp_error($terms) || empty($terms)) {
            return;
        }
        ?>
        <div class="dfs-single__tags">
            <?php foreach ($terms as $term) : ?>
                <span class="dfs-tag"><?php echo esc_html($term); ?></span>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /**
     * The Domain Attributes summary line's phrases, in the seller's order.
     *
     * This build draws Character length and Extension; Age, Offer count and
     * Custom ship with the pro plugin, so a row of those types — left by a site
     * that ran Pro — is skipped rather than half-rendered. A fact the domain
     * does not have is absent, and a domain with nothing to say drops the line.
     *
     * @param string $domain   Normalized domain name.
     * @param array  $settings Plugin settings.
     * @return array<int,string> e.g. ["15 characters", ".com"].
     */
    private static function facts(string $domain, array $settings): array
    {
        // Unset means a site upgrading from before this setting existed; the
        // line is on by default, matching the schema.
        if (array_key_exists('single_page_facts', $settings) && empty($settings['single_page_facts'])) {
            return array();
        }

        if ($domain === '') {
            return array();
        }

        // array_key_exists, not ??: an emptied list is the seller's choice,
        // and ?? would quietly restore the defaults.
        $attributes = array_key_exists('single_page_domain_attributes', $settings)
            ? $settings['single_page_domain_attributes']
            : array(array('attributes_type' => 'length'), array('attributes_type' => 'extension'));

        if (! is_array($attributes)) {
            return array();
        }

        $phrases = array();

        foreach ($attributes as $attr) {
            $type = is_array($attr) ? (string) ($attr['attributes_type'] ?? '') : '';

            if ('length' === $type) {
                $length = DomainFacts::length($domain);
                $phrase = $length > 0
                    ? sprintf(
                        /* translators: %s: number of characters */
                        _n('%s character', '%s characters', $length, 'domain-for-sale'),
                        number_format_i18n($length)
                    )
                    : '';
            } elseif ('extension' === $type) {
                $phrase = DomainFacts::extension($domain);
            } else {
                continue;
            }

            if ('' !== $phrase) {
                $phrases[] = $phrase;
            }
        }

        return $phrases;
    }

    /**
     * Enqueue the assets this page needs.
     *
     * @param array $options The domain options blob.
     * @return void
     */
    private static function enqueue(array $options): void
    {
        Helpers::ShortCodeScripts($options);
        wp_enqueue_style('domain-for-sale-page');
    }
}
