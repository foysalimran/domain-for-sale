<?php

/**
 * The Enqueue and Dequeue CSS and JS files setting configurations.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/admin
 */

namespace ThemeAtelier\DomainForSale\Admin\Views\Settings;

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;
use ThemeAtelier\DomainForSale\Includes\Currency;
use ThemeAtelier\DomainForSale\Includes\Forms\FormSchema;
use ThemeAtelier\DomainForSale\Includes\Forms\MailTags;

if (! defined('ABSPATH')) {
    die;
} // Cannot access pages directly.

/**
 * The Layout building class.
 */
class DomainForSaleForm
{
    /**
     * Build a title_help tooltip body: a description plus an "Open Docs" link.
     *
     * @param string $desc Plain-text help description.
     * @param string $anchor Docs page/anchor, relative to the docs root.
     * @return string
     */
    private static function help($desc, $anchor = 'docs/offers/')
    {
        return '<div class="domain-for-sale-info-label">' . esc_html($desc) . '</div>'
            . '<a class="tooltip_btn_primary" target="_blank" href="'
            . esc_url(DOMAIN_FOR_SALE_DEMO_URL . $anchor) . '">'
            . esc_html__('Open Docs', 'domain-for-sale') . '</a>';
    }

    /**
     * Advanced setting section.
     *
     * @param string $prefix The settings.
     * @return void
     */
    public static function section($prefix)
    {
        SchemaRegistry::createSection(
            $prefix,
            array(
                'id'        => 'single_page',
                'title'       => esc_html__('General', 'domain-for-sale'),
                'fields' => array(
                    // Intro line with a docs link, rendered plain above the section cards.
                    array(
                        'type'    => 'page_hint',
                        'content' => sprintf(
                            /* translators: %s: documentation link */
                            esc_html__('Set the site-wide basics every listing inherits, such as currency and price formatting. %s', 'domain-for-sale'),
                            '<a href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/general/') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View documentation', 'domain-for-sale') . '</a>'
                        ),
                    ),
                    array(
                        'id'      => 'price_currency',
                        'type'    => 'select',
                        'title'   => esc_html__('Currency', 'domain-for-sale'),
                        'options' => array_map('esc_html', Currency::options()),
                        'default' => 'usd',
                        'title_help' => '<div class="domain-for-sale-info-desc">' . esc_html__('The currency every price on your domain pages, listings and offers is shown in.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/general/?ref=1') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                        'attributes' => array(
                            'style' => 'width: 250px;',
                        ),
                    ),

                    array(
                        'type'  => 'heading',
                        'title' => esc_html__('Brand colours', 'domain-for-sale'),
                    ),

                    array(
                        // One field holding both halves, so the pair reads and
                        // resets as the single decision it is. The values live
                        // under `brand_colors` rather than the old
                        // `single_page_accent` string: a group stores a map, and
                        // writing one over a key existing sites hold a plain
                        // colour in would have destroyed it on the first save.
                        // Helpers::brand_accent() still falls back to that key,
                        // and Admin::dfs_migrate_brand_colors() copies it across
                        // once, so nothing is lost and nothing is reset.
                        'id'         => 'brand_colors',
                        'type'       => 'color_group',
                        'title'      => esc_html__('Brand Colours', 'domain-for-sale'),
                        'options'    => array(
                            'primary'   => esc_html__('Primary', 'domain-for-sale'),
                            'secondary' => esc_html__('Secondary', 'domain-for-sale'),
                        ),
                        'default'    => array(
                            'primary'   => '#293951',
                            'secondary' => '#0f172a',
                        ),
                        'desc'       => esc_html__('Primary paints every button, link, badge and active control across the plugin. Secondary is what a brand button changes to on hover.', 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('The two colours the plugin brands itself with — the single page, domain listings, filters and pagination. Clear Secondary to darken Primary on hover instead, which is what the plugin did before this setting existed.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/general/?ref=1') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'type'  => 'heading',
                        'title' => esc_html__('Search engines', 'domain-for-sale'),
                    ),

                    // Product and ItemList markup ship with the pro plugin —
                    // this build has no DomainSchema or ListingSchema to print
                    // them — so the switch is listed rather than dropped: the
                    // rail reads the same in both builds, and the key stays put
                    // for a site that upgrades. Pro carries this same field
                    // under Settings → General, unlocked.
                    //
                    // `switcher_pro_only` is what the seller sees (dimmed, PRO
                    // pill on the label); SettingsRest::save_settings() is what
                    // actually refuses to store it, so the value never leaves
                    // the default and nothing reads it here either way.
                    array(
                        'id'         => 'single_page_schema',
                        'type'       => 'switcher',
                        'class'      => 'switcher_pro_only',
                        'title'      => esc_html__('Output Product structured data', 'domain-for-sale'),
                        'default'    => true,
                        'desc'       => esc_html__('Describes your domains to search engines as Products with Offers — each single page on its own, and every listing, archive, related strip and recommendation section as a list of them. Uses only the names, descriptions, logos and prices already shown on the page.', 'domain-for-sale'),
                        'title_help' => self::help(__('Turn this off if your SEO plugin or theme already outputs Product schema for these pages — two conflicting descriptions of one product are worse than none.', 'domain-for-sale'), 'docs/general/'),
                    ),
                )
            )
        );
        // "Offers" named only one of the three ways a domain sells. The tab now
        // carries the offer form, the bid form and the copy shared with the
        // fixed-price page, so it is named for what they have in common. The id
        // stays `proposal`: it is what every existing ?section= deep link and
        // remembered tab resolves against, and renaming it would strand them.
        SchemaRegistry::createSection(
            $prefix,
            array(
                'id'        => 'proposal',
                'title'       => esc_html__('Sales Forms', 'domain-for-sale'),
            )
        );
        SchemaRegistry::createSection(
            $prefix,
            array(
                'parent'      => 'proposal',
                // Explicit, because the id is otherwise derived from the title
                // — renaming this section would silently have moved its
                // permalink from ?section=offer-form to ?section=form-builder.
                // Pinned to the old value so existing links still land here.
                'id'          => 'offer-form',
                'title'       => esc_html__('Form Builder', 'domain-for-sale'),
                'fields' => array(
                    // Intro line with a docs link, rendered plain above the section cards.
                    array(
                        'type'    => 'page_hint',
                        'content' => sprintf(
                            /* translators: %s: documentation link */
                            esc_html__('Build the forms buyers use to buy, bid or make an offer. Choose the fields each form asks for first, then word the copy around each sale method, then the messages and spam protection guarding every form alike. %s', 'domain-for-sale'),
                            '<a href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#form-builder') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View documentation', 'domain-for-sale') . '</a>'
                        ),
                    ),
                    array(
                        'type'    => 'submessage',
                        'style'   => 'info',
                        'content' => '<p>' . esc_html__('Email Delivery Notice:', 'domain-for-sale') . ' ' . esc_html__('To ensure all confirmation and verification emails are reliably delivered, we recommend using a dedicated SMTP plugin (such as WP Mail SMTP, FluentSMTP, or Post SMTP). Without SMTP, emails may end up in spam or fail to send from some hosting providers.', 'domain-for-sale') . '</p>',
                    ),

                    // ── Form fields ─────────────────────────────────────────
                    // Which fields each sales form asks for, which are required, and
                    // how they pair up — one layout per form, edited visually. The
                    // value is the layout as it stands (see FormSchema::admin_value():
                    // on a site that has never saved one, it is built from the label
                    // settings this group replaced, so nothing is lost or reworded).
                    // `settings` carries what the builder needs besides the value:
                    // the field types, each form's locks and its default layout.
                    array(
                        'type'  => 'heading',
                        'title' => esc_html__('Form fields', 'domain-for-sale'),
                    ),

                    array(
                        'id'       => FormSchema::OPTION,
                        'type'     => 'form_builder',
                        'desc'     => esc_html__('Drag fields to reorder them or pair them side by side. Hide what you do not need, and choose which fields a buyer must fill in. Email and the amount stay on every form: confirmation mail and the minimum-offer check depend on them.', 'domain-for-sale'),
                        'default'  => FormSchema::admin_value(),
                        'settings' => FormSchema::admin_config(),
                    ),

                    // ── Fixed price ─────────────────────────────────────────
                    // The copy around a domain sold at a set price. The buy-now
                    // form's own title and button are under Payment form below,
                    // with the rest of that form; what lives here is the wording
                    // that frames the price itself.
                    array(
                        'type'  => 'heading',
                        'title' => esc_html__('Fixed price', 'domain-for-sale'),
                    ),

                    // In the order the card prints them: the eyebrow over the
                    // figure, the line under it, the button below the form, and
                    // the fine print under that.
                    array(
                        'id'         => 'single_page_asking_price_label',
                        'type'       => 'text',
                        'title'      => esc_html__('Asking price label', 'domain-for-sale'),
                        'default'    => esc_html__('Asking price', 'domain-for-sale'),
                        'title_help' => self::help(__('The small caption above the price on a fixed-price domain. Leave empty to hide it and lead with the figure alone.', 'domain-for-sale'), 'docs/offers/#form-builder'),
                    ),

                    array(
                        'id'         => 'single_page_price_note',
                        'type'       => 'text',
                        'title'      => esc_html__('Price note', 'domain-for-sale'),
                        'default'    => esc_html__('One-time payment · buyer covers transfer fees', 'domain-for-sale'),
                        'title_help' => self::help(__('The small line directly beneath the asking price, above the payment form. Leave empty to hide it.', 'domain-for-sale'), 'docs/offers/#form-builder'),
                    ),

                    // The fixed-price counterpart of the offer footnote and the
                    // bid footnote below — three separate settings, one per
                    // form, none of them sharing a value with another.
                    array(
                        'id'         => 'single_page_checkout_note',
                        'type'       => 'textarea',
                        'title'      => esc_html__('Fixed price footnote', 'domain-for-sale'),
                        'default'    => esc_html__('Confidential. No obligation. Response within 24 hours.', 'domain-for-sale'),
                        'title_help' => self::help(__('The small reassurance line beneath the Buy now button, on every layout that shows the payment form. Leave empty to hide it.', 'domain-for-sale'), 'docs/offers/#form-builder'),
                    ),

                    // ── Make an offer ───────────────────────────────────────
                    // The form a buyer names their own price in. It is the one
                    // shown on "Make an offer" domains, and the secondary "or
                    // make an offer" route on fixed-price ones.
                    array(
                        'type'  => 'heading',
                        'title' => esc_html__('Make an offer', 'domain-for-sale'),
                    ),

                    array(
                        'id'         => 'offer_form_title',
                        'type'       => 'text',
                        'title'      => esc_html__('Form Title', 'domain-for-sale'),
                        'default'    => esc_html__('Make an Offer', 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Displayed at the top of the form.', 'domain-for-sale') . ' ' . esc_html__('When you use form types as both, the title will become the tab title.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#form-builder') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'single_page_offer_heading',
                        'type'       => 'text',
                        'title'      => esc_html__('Offer heading', 'domain-for-sale'),
                        'default'    => esc_html__('Name your price', 'domain-for-sale'),
                        'title_help' => self::help(__('The headline on domains sold by offer, where there is no price to lead with. Leave empty to hide it.', 'domain-for-sale'), 'docs/offers/#form-builder'),
                    ),

                    array(
                        'id'         => 'single_page_offer_intro',
                        'type'       => 'textarea',
                        'title'      => esc_html__('Offer intro', 'domain-for-sale'),
                        'default'    => esc_html__('The owner reviews every offer personally. Serious offers usually get a reply the same day.', 'domain-for-sale'),
                        'title_help' => self::help(__('Sits under the offer heading, above the form. Leave empty to hide it.', 'domain-for-sale'), 'docs/offers/#form-builder'),
                    ),

                    array(
                        'id'         => 'single_page_offer_note',
                        'type'       => 'textarea',
                        'title'      => esc_html__('Offer footnote', 'domain-for-sale'),
                        'default'    => esc_html__('Confidential. No obligation. Response within 24 hours.', 'domain-for-sale'),
                        'title_help' => self::help(__('The small reassurance line beneath the submit button. Leave empty to hide it.', 'domain-for-sale'), 'docs/offers/#form-builder'),
                    ),

                    // ── Accepting bids ──────────────────────────────────────
                    // The auction panel's own wording. Auctions ship with the
                    // pro plugin — this build has no AuctionPanel to print them
                    // — so the whole block is locked. It is listed rather than
                    // dropped so the rail reads the same in both builds and the
                    // keys stay put for a site that upgrades.
                    //
                    // `pro_only` on the heading gates everything up to the next
                    // heading as one block, behind the same upgrade card a
                    // pro-only settings panel gets (Escrow Settings). Marked
                    // here rather than as its own section because Pro keeps
                    // these fields under a heading inside Form Builder, and the
                    // settings rail has to read the same in both builds.
                    //
                    // The per-field `pro_only` classes below stay: this is what
                    // the seller sees, SettingsRest::save_settings() is what
                    // actually refuses to store them.
                    array(
                        'type'     => 'heading',
                        'pro_only' => true,
                        'title'    => esc_html__('Accepting bids', 'domain-for-sale'),
                    ),

                    array(
                        'type'    => 'submessage',
                        'style'   => 'info',
                        'content' => '<p>' . esc_html__('Shown only on domains that are accepting bids. Its fields and button are set under Form fields at the top of this page, on the Accepting bids tab.', 'domain-for-sale') . '</p>',
                    ),

                    // The one privacy decision an auction makes about the people
                    // bidding in it, and it is a site-wide one: a seller who
                    // wants bidders named wants them named everywhere, and one
                    // who does not has a policy, not a per-listing preference.
                    array(
                        'id'         => 'anonymize_bidders',
                        'type'       => 'switcher',
                        'class'      => 'switcher_pro_only',
                        'title'      => esc_html__('Anonymize bidders', 'domain-for-sale'),
                        'default'    => true,
                        'desc'       => esc_html__('On, the activity list names bidders by position — "Bidder 3" — instead of by the name they bid under.', 'domain-for-sale'),
                        'title_help' => self::help(__('Applies to every domain accepting bids. It changes how bidders are named in the recent activity list, not whether that list is shown — each domain decides that for itself under Show bidders.', 'domain-for-sale'), 'docs/offers/#bidding'),
                    ),

                    array(
                        'id'         => 'bid_highest_label',
                        'type'       => 'text',
                        'class'      => 'pro_only',
                        'title'      => esc_html__('Highest bid title', 'domain-for-sale'),
                        'default'    => esc_html__('Highest bid', 'domain-for-sale'),
                        'title_help' => self::help(__('The label above the leading figure once at least one bid has been placed and the highest bid is visible to buyers.', 'domain-for-sale'), 'docs/offers/#bidding'),
                    ),

                    array(
                        'id'         => 'bid_minimum_label',
                        'type'       => 'text',
                        'class'      => 'pro_only',
                        'title'      => esc_html__('Minimum bid title', 'domain-for-sale'),
                        'default'    => esc_html__('Minimum bid', 'domain-for-sale'),
                        'title_help' => self::help(__('Shown in place of the highest bid title before any bids arrive, or when the domain hides its highest bid from buyers.', 'domain-for-sale'), 'docs/offers/#bidding'),
                    ),

                    array(
                        'id'         => 'bid_opening_label',
                        'type'       => 'text',
                        'class'      => 'pro_only',
                        'title'      => esc_html__('Opening bid title', 'domain-for-sale'),
                        'default'    => esc_html__('Opening bid', 'domain-for-sale'),
                        'title_help' => self::help(__('Labels the starting figure, shown beside the standing once bidding has moved past it.', 'domain-for-sale'), 'docs/offers/#bidding'),
                    ),

                    array(
                        'id'         => 'bid_countdown_label',
                        'type'       => 'text',
                        'class'      => 'pro_only',
                        'title'      => esc_html__('Countdown title', 'domain-for-sale'),
                        'default'    => esc_html__('Bidding closes in', 'domain-for-sale'),
                        'title_help' => self::help(__('Sits above the countdown clock. The clock itself is switched on per domain, under Bid visibility.', 'domain-for-sale'), 'docs/offers/#bidding'),
                    ),

                    array(
                        'id'         => 'single_page_bid_note',
                        'type'       => 'textarea',
                        'class'      => 'pro_only',
                        'title'      => esc_html__('Bid footnote', 'domain-for-sale'),
                        'default'    => esc_html__('Bids are binding for 7 days. You will be emailed if you are outbid.', 'domain-for-sale'),
                        'title_help' => self::help(__('The small print under the bid button. Leave empty to hide it.', 'domain-for-sale'), 'docs/offers/#bidding'),
                    ),

                    array(
                        'id'         => 'bid_closed_message',
                        'type'       => 'text',
                        'class'      => 'pro_only',
                        'title'      => esc_html__('Bidding closed message', 'domain-for-sale'),
                        'default'    => esc_html__('Bidding on this domain has closed.', 'domain-for-sale'),
                        'title_help' => self::help(__('Replaces the bid form once the deadline has passed. Leave empty to hide it.', 'domain-for-sale'), 'docs/offers/#bidding'),
                    ),

                    // ── Status messages ─────────────────────────────────────
                    // What stands in for the form once the domain has stopped
                    // selling. They belong with the form they replace, so they
                    // follow its copy directly. Both replace whichever form the
                    // domain was selling through — the offer form, the bid
                    // form or the payment form — not this one alone.
                    array(
                        'type'  => 'heading',
                        'title' => esc_html__('Status messages', 'domain-for-sale'),
                    ),

                    array(
                        'id'         => 'single_page_reserved_note',
                        'type'       => 'text',
                        'title'      => esc_html__('Reserved message', 'domain-for-sale'),
                        'default'    => esc_html__('This domain is reserved pending a sale in progress.', 'domain-for-sale'),
                        'title_help' => self::help(__('Replaces the form when a domain\'s sale status is set to Reserved. Applies to the offer, bid and payment forms alike.', 'domain-for-sale'), 'docs/offers/#status-labels'),
                    ),

                    array(
                        'id'         => 'single_page_sold_note',
                        'type'       => 'text',
                        'title'      => esc_html__('Sold message', 'domain-for-sale'),
                        'default'    => esc_html__('This domain has been sold and is no longer available.', 'domain-for-sale'),
                        'title_help' => self::help(__('Replaces the form when a domain\'s sale status is set to Sold. Applies to the offer, bid and payment forms alike.', 'domain-for-sale'), 'docs/offers/#status-labels'),
                    ),

                    // ── Spam protection ─────────────────────────────────────
                    // Offers are checked by OfferGuard: no settings, no
                    // external service. Google reCAPTCHA ships with Pro only,
                    // so it is named here as plain text, with no controls.
                    array(
                        'type'  => 'heading',
                        'title' => esc_html__('Spam protection', 'domain-for-sale'),
                    ),

                    array(
                        'type'    => 'submessage',
                        'style'   => 'info',
                        'content' => esc_html__('Offers are checked for spam automatically: a hidden honeypot field, a minimum time to fill in the form, automated browsers refused, at most 5 offers per visitor in 10 minutes, and repeated offers ignored. Nothing is sent to an outside service. Google reCAPTCHA is available in Domain For Sale Pro.', 'domain-for-sale'),
                    ),
                )

            )
        );
        SchemaRegistry::createSection(
            $prefix,
            array(
                'parent'      => 'proposal',
                'title'       => esc_html__('Notifications', 'domain-for-sale'),
                'fields' => array(
                    // Intro line with a docs link, rendered plain above the section cards.
                    array(
                        'type'    => 'page_hint',
                        'content' => sprintf(
                            /* translators: %s: documentation link */
                            esc_html__('Decide who is told when an offer arrives (by email or webhook), and what those emails say. %s', 'domain-for-sale'),
                            '<a href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View documentation', 'domain-for-sale') . '</a>'
                        ),
                    ),
                    array(
                        'id'         => 'email_notification',
                        'type'       => 'switcher',
                        'title'      => esc_html__('Get Email Notification', 'domain-for-sale'),
                        'text_on'    => esc_html__('Enabled', 'domain-for-sale'),
                        'text_off'   => esc_html__('Disabled', 'domain-for-sale'),
                        'text_width' => 100,
                        'default'    => true,
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Enable this option to receive notifications when someone submits an offer form.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'dfs-targetemail',
                        'tags'       => MailTags::groups(['admin']),
                        'type'       => 'text',
                        'title'      => esc_html__('Target Email Addresses', 'domain-for-sale'),
                        'default'    => esc_html__("{adminEmail}", 'domain-for-sale'),
                        'dependency' => array('email_notification', '==', 'true'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Write your email addresses to get notifications. Multiple emails can be separated by commas, e.g., info@domain.com, hi@domain.com.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'email_subject',
                        'tags'       => MailTags::groups(['answers', 'domain', 'site']),
                        'type'       => 'text',
                        'title'      => esc_html__('Email Subject', 'domain-for-sale'),
                        'default'    => esc_html__('New Domain Offer Received - {domain}', 'domain-for-sale'),
                        'dependency' => array('email_notification', '==', 'true'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Define the subject line of the email.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    // The envelope of the emails the seller receives (new offer, new bid,
                    // auction ended). From is the site, not the buyer: mail "from" a
                    // gmail.com address sent by this server fails SPF/DMARC and is rejected
                    // or filed as spam. The buyer goes in Reply-To instead.
                    array(
                        'id'          => 'email_from_name',
                        'tags'        => MailTags::groups(['naming']),
                        'type'        => 'text',
                        'row_layout'  => 'half',
                        'title'       => esc_html__('From Name', 'domain-for-sale'),
                        'default'     => '{siteTitle}',
                        'dependency'  => array('email_notification', '==', 'true'),
                        'title_help'  => '<div class="domain-for-sale-info-label">' . esc_html__('The sender name on the emails you receive about offers and bids. Replies go to the buyer.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'          => 'email_from_email',
                        'type'        => 'text',
                        'row_layout'  => 'half',
                        'title'       => esc_html__('From Email', 'domain-for-sale'),
                        'default'     => '',
                        'placeholder' => \ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers::default_sender_email(),
                        'dependency'  => array('email_notification', '==', 'true'),
                        'desc'        => esc_html__('Leave empty to use the address WordPress sends from. Use an address on your own domain, or the one your SMTP plugin sends from, so these emails are not marked as spam.', 'domain-for-sale'),
                    ),

                    array(
                        'id'         => 'email_template',
                        'tags'       => MailTags::groups(['answers', 'domain', 'site']),
                        'type'       => 'textarea',
                        'class'      => 'pro_only',
                        'title'      => esc_html__('Email Template', 'domain-for-sale'),
                        // Same text the notification falls back to when nothing is saved.
                        'default'    => esc_html(\ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers::default_seller_email_template()),
                        'dependency' => array('email_notification', '==', 'true'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Customize the body of the email. Use available tags to dynamically insert user details and submission data.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    // Offers posted to Slack, Discord, Google Chat, or as JSON
                    // to Zapier, Make, n8n or any URL. Independent of the email
                    // switch above: a seller can take webhooks instead of mail.
                    array(
                        'type'    => 'heading',
                        'content' => esc_html__('Webhook', 'domain-for-sale'),
                    ),

                    array(
                        'id'          => \ThemeAtelier\DomainForSale\Includes\OfferWebhook::OPTION,
                        'type'        => 'webhook_url',
                        'title'       => esc_html__('Webhook URL', 'domain-for-sale'),
                        'default'     => '',
                        'placeholder' => 'https://hooks.slack.com/services/…',
                        'desc'        => esc_html__('Each new offer is posted here as soon as it arrives. Paste a Slack, Discord or Google Chat incoming-webhook URL to get a short message in that channel, or a Zapier, Make or n8n webhook URL to receive the whole offer as JSON. Leave empty to send nothing.', 'domain-for-sale')
                            . ('' !== \ThemeAtelier\DomainForSale\Includes\OfferWebhook::last_result_text() ? '<br>' . esc_html(\ThemeAtelier\DomainForSale\Includes\OfferWebhook::last_result_text()) : ''),
                        'title_help'  => '<div class="domain-for-sale-info-label">' . esc_html__('The offer is stored and emailed first, so a webhook that is down never loses an offer. Use Send test to check the URL before saving.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#webhook') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'type'    => 'heading',
                        'content' => esc_html__('Bidder Confirmation & Verification', 'domain-for-sale'),
                    ),

                    array(
                        'id'         => 'bidder_confirmations',
                        'type'       => 'checkbox',
                        // Only the Verification half is gated — the option
                        // itself carries the lock, so Confirmation stays usable.
                        'class'      => 'verification_pro_only',
                        'title'      => esc_html__('Features', 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Enable automatic bidder confirmation emails and/or email verification.', 'domain-for-sale') . '</div>' . esc_html__('Confirmation sends an acknowledgment message, while verification requires users to confirm their email before the offer is accepted.', 'domain-for-sale') . '<br><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                        'inline'     => true,
                        'options'    => array(
                            'confirmation' => esc_html__('Confirmation', 'domain-for-sale'),
                            'verification' => array(
                                'text'     => esc_html__('Verification', 'domain-for-sale'),
                                'pro_only' => true,
                            ),
                        ),
                        'default'    => array('confirmation'),
                    ),

                    // Titled for what they are on the envelope — From, and the
                    // Reply-to pair below. The ids are unchanged, so wording
                    // a site already saved carries over untouched.
                    array(
                        'id'         => 'bidder_confirmation_form_name',
                        'tags'       => MailTags::groups(['naming']),
                        'type'       => 'text',
                        'row_layout' => 'half',
                        'title'      => esc_html__('From Name', 'domain-for-sale'),
                        'default'    => esc_html__("{siteTitle}", 'domain-for-sale'),
                        'dependency' => array('bidder_confirmations', 'any', 'confirmation,verification'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Set the “From Name” shown in bidder confirmation emails.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'bidder_confirmation_form_email',
                        'tags'       => MailTags::groups(['admin']),
                        'type'       => 'text',
                        'row_layout' => 'half',
                        'title'      => esc_html__('From Email', 'domain-for-sale'),
                        'dependency' => array('bidder_confirmations', 'any', 'confirmation,verification'),
                        'default'    => esc_html__("{adminEmail}", 'domain-for-sale'),
                        'desc'       => esc_html__('Use an address on your own domain, or the one your SMTP plugin sends from, so the email is not marked as spam.', 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Set the “From Email” address used for sending bidder confirmation emails.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    // Optional on purpose, and left empty by default: with no
                    // Reply-to header at all a mail client replies to the From
                    // address, which is the behaviour every site had before
                    // these two fields existed.
                    array(
                        'id'         => 'bidder_confirmation_reply_name',
                        'tags'       => MailTags::groups(['naming']),
                        'type'       => 'text',
                        'row_layout' => 'half',
                        'title'      => esc_html__('Reply to name (Optional)', 'domain-for-sale'),
                        'default'    => '',
                        'dependency' => array('bidder_confirmations', 'any', 'confirmation,verification'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('The name shown beside the reply-to address. Only used when a reply-to email is set.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'bidder_confirmation_reply_email',
                        'tags'       => MailTags::groups(['admin']),
                        'type'       => 'text',
                        'row_layout' => 'half',
                        'title'      => esc_html__('Reply to email (Optional)', 'domain-for-sale'),
                        'default'    => '',
                        'dependency' => array('bidder_confirmations', 'any', 'confirmation,verification'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Where replies to bidder confirmation and verification emails are delivered. Leave empty to have replies go to the From address.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'bidder_confirmation_subject',
                        'tags'       => MailTags::groups(['answers', 'domain', 'site']),
                        'type'       => 'text',
                        'title'      => esc_html__('Bidder Confirmation Subject', 'domain-for-sale'),
                        'default'    => esc_html__("We Received Your Offer for {domain}", 'domain-for-sale'),
                        'dependency' => array('bidder_confirmations', 'any', 'confirmation'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Customize the subject line of the bidder confirmation email.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'bidder_confirmation_message',
                        'tags'       => MailTags::groups(['answers', 'domain', 'site']),
                        'type'       => 'textarea',
                        'class'      => 'pro_only',
                        'title'      => esc_html__('Bidder Confirmation Template', 'domain-for-sale'),
                        'default'    => esc_html__("Hello {name},\n\nThank you for submitting your offer for {domain}.\nWe have received your information and will review it shortly. Our team will get back to you as soon as possible.\n\nHere is a summary of your submission:\n\nDomain: {domain}\nOffer: {{offer}}\nName: {name}\nEmail: {email}\nPhone: {phone}\nProposal: {proposal}\nDate: {date}\nPage: {currentTitle} ({currentURL})\n\nIf you did not make this submission or believe this was sent in error, please ignore this message.\nBest regards,\n\n{siteTitle} Team", 'domain-for-sale'),
                        'dependency' => array('bidder_confirmations', 'any', 'confirmation'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Customize the body of the bidder confirmation email.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    // Email verification is the pro half of the Features pair
                    // above, so the four fields it drives are locked to match.
                    // Keys and defaults are pro's, so a site that upgrades finds
                    // its wording already where it expects it.
                    array(
                        'id'         => 'email_verification_subject',
                        'type'       => 'text',
                        'class'      => 'pro_only',
                        'title'      => esc_html__('Verification Subject', 'domain-for-sale'),
                        'default'    => esc_html__("Action Needed: Verify Your Email to Complete Your Submission", 'domain-for-sale'),
                        'dependency' => array('bidder_confirmations', 'any', 'verification'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('This subject line will be used for the email verification message when confirmation is required. Customize it to match your brand tone.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('View Documentation', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'email_verification_message',
                        'tags'       => MailTags::groups(['verify']),
                        'type'       => 'textarea',
                        'class'      => 'pro_only',
                        'title'      => esc_html__('Verification Text', 'domain-for-sale'),
                        'default'    => esc_html__("To complete your submission, please confirm your email address by clicking the link below:\n{verifyLink}", 'domain-for-sale'),
                        'dependency' => array('bidder_confirmations', 'any', 'verification'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('This text is added below the confirmation template if email verification is enabled.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'email_verification_success_notice',
                        'type'       => 'text',
                        'class'      => 'pro_only',
                        'title'      => esc_html__('Email Verification Success Notice', 'domain-for-sale'),
                        'default'    => esc_html__("Your email has been verified!", 'domain-for-sale'),
                        'dependency' => array('bidder_confirmations', 'any', 'verification'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Set email verification success notice to show in the top left corner so users know their email was successfully verified.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'email_verification_error_notice',
                        'type'       => 'text',
                        'class'      => 'pro_only',
                        'title'      => esc_html__('Email Verification Error Notice', 'domain-for-sale'),
                        'default'    => esc_html__("Invalid or already verified token.", 'domain-for-sale'),
                        'dependency' => array('bidder_confirmations', 'any', 'verification'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Set email verification error notice to show in the top left corner so users know if their email was not verified.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#notifications') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),
                )
            )
        );
        SchemaRegistry::createSection(
            $prefix,
            array(
                'parent'      => 'proposal',
                'title'       => esc_html__('Messages & Errors', 'domain-for-sale'),
                'fields' => array(
                    // Intro line with a docs link, rendered plain above the section cards.
                    array(
                        'type'    => 'page_hint',
                        'content' => sprintf(
                            /* translators: %s: documentation link */
                            esc_html__('Reword the confirmations and validation errors buyers see after submitting the offer form. %s', 'domain-for-sale'),
                            '<a href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#messages-errors') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View documentation', 'domain-for-sale') . '</a>'
                        ),
                    ),
                    array(
                        'id'         => 'dfs-success-title',
                        'type'       => 'text',
                        'title'      => esc_html__('Form Success Title', 'domain-for-sale'),
                        'default'    => esc_html__("Thank You for your proposal!", 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Set the title shown after a form is submitted successfully.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#messages-errors') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'dfs-success-description',
                        'type'       => 'text',
                        'title'      => esc_html__('Form Success Description', 'domain-for-sale'),
                        'default'    => esc_html__("Your message has already arrived! We will contact you shortly.", 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Set the description shown after successful form submission.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#messages-errors') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'dfs-error-title',
                        'type'       => 'text',
                        'title'      => esc_html__('Form Error Title', 'domain-for-sale'),
                        'default'    => esc_html__("Email not submitted.", 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Set the title shown when the form fails to submit.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#messages-errors') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'dfs-error-description',
                        'tags'       => MailTags::groups(['admin']),
                        'type'       => 'text',
                        'title'      => esc_html__('Form Error Description', 'domain-for-sale'),
                        'default'    => esc_html__("There might be an error with server instead please send us a direct message at: {adminEmail}", 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Set the description message shown when a submission error occurs. {adminEmail} is replaced with the site admin address.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#messages-errors') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'         => 'dfs-error-okay',
                        'type'       => 'text',
                        'title'      => esc_html__('Form Okay Button Value', 'domain-for-sale'),
                        'default'    => esc_html__("Okay", 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Set the text for the “Okay” button displayed in error messages.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/offers/#messages-errors') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),
                    // The two errors the server gives when a submission does not match
                    // the form's layout. {field} is the field as the buyer knows it.
                    array(
                        'id'         => 'form_required_error',
                        'tags'       => MailTags::groups(['field']),
                        'type'       => 'text',
                        'title'      => esc_html__('Required Field Error', 'domain-for-sale'),
                        'default'    => esc_html__('Please fill in {field}.', 'domain-for-sale'),
                        'title_help' => self::help(__('Shown when a buyer leaves out a field the form requires — under the field as they type, and again if the server catches it. A field can word its own under Form Builder → Form fields.', 'domain-for-sale'), 'docs/offers/#messages-errors'),
                    ),

                    array(
                        'id'         => 'form_invalid_error',
                        'tags'       => MailTags::groups(['field']),
                        'type'       => 'text',
                        'title'      => esc_html__('Invalid Field Error', 'domain-for-sale'),
                        'default'    => esc_html__('{field} doesn\'t look right. Please check it and try again.', 'domain-for-sale'),
                        'title_help' => self::help(__('Shown when an answer is not in a form the field accepts — an email address without an @, a phone number made of letters. Applies in the browser and on the server; a field can word its own under Form Builder → Form fields.', 'domain-for-sale'), 'docs/offers/#messages-errors'),
                    ),

                )
            )
        );
    }
}
