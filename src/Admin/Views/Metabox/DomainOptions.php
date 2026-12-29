<?php

/**
 * The field schema for a domain — the thing being sold.
 *
 * Every field here used to live on `dfs_template`, mixed in with the colour
 * scheme and typography that draw it. They are defined once, in this class, and
 * rendered into two places:
 *
 *   - the `dfs_domain` editor, always;
 *   - the `dfs_template` editor, only while the site has not migrated yet, so
 *     an install that updates the plugin before running the 3.7.0 migration can
 *     still edit the domain data sitting in its legacy blob.
 *
 * One definition, two placements — the alternative was two copies that would
 * drift the first time a default changed.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Views/Metabox
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\Views\Metabox;

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\MarketplaceLinks;
use ThemeAtelier\DomainForSale\Includes\Placeholders;

if (! defined('ABSPATH')) {
    die;
}

class DomainOptions
{
    /**
     * Build a title_help tooltip body with a description + "Open Docs" link.
     *
     * @param string $desc   Plain-text help description.
     * @param string $anchor Docs anchor for the field.
     * @return string
     */
    private static function help($desc, $anchor = '#domain-options')
    {
        $url = DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/' . $anchor;

        return '<div class="domain-for-sale-info-label">' . esc_html($desc) . '</div>'
            . '<a class="tooltip_btn_primary" target="_blank" href="' . esc_url($url) . '">'
            . esc_html__('Open Docs', 'domain-for-sale') . '</a>';
    }

    /**
     * The currency code shown as a prefix on every price input, taken from
     * Settings → Form so the editor never contradicts what buyers are charged.
     *
     * @return string
     */
    private static function currency_code()
    {
        $settings = get_option('dfs-opt', array());
        $code     = is_array($settings) && ! empty($settings['price_currency']) ? $settings['price_currency'] : 'usd';

        return strtoupper((string) $code);
    }

    /**
     * The site's UTC offset as a short label ("UTC+2", "UTC-5:30", "UTC").
     *
     * @return string
     */
    private static function site_utc_offset()
    {
        $seconds = wp_timezone()->getOffset(new \DateTime('now', new \DateTimeZone('UTC')));

        if (0 === $seconds) {
            return 'UTC';
        }

        $sign    = $seconds < 0 ? '-' : '+';
        $seconds = abs($seconds);
        $hours   = (int) floor($seconds / HOUR_IN_SECONDS);
        $minutes = (int) floor(($seconds % HOUR_IN_SECONDS) / MINUTE_IN_SECONDS);

        return 'UTC' . $sign . $hours . ($minutes ? sprintf(':%02d', $minutes) : '');
    }

    /**
     * Sale-method choices in the shape the radio_cards field expects.
     *
     * @return array<string,array{title:string,desc:string}>
     */
    private static function sale_method_options()
    {
        $options = array();
        foreach (DomainModel::sale_methods() as $value => $method) {
            $options[$value] = array(
                'title' => $method['label'],
                'desc'  => $method['desc'],
            );

            // Same key the layout chooser uses, so the renderer's demo icon is
            // one affordance rather than two that happen to look alike.
            if (! empty($method['demo'])) {
                $options[$value]['option_demo_url'] = esc_url($method['demo']);
            }
        }

        return $options;
    }

    /**
     * Identity, sale terms and availability.
     *
     * @return array The field list.
     */
    public static function identity_fields()
    {
        $currency = self::currency_code();

        // Described rather than demonstrated. A code sample here would date the
        // moment a provider changed their embed format, and invites copying the
        // sample instead of the real thing from the provider's dashboard. The
        // list names the shapes; the closing line says where the code ends up.
        //
        // Tailwind's reset strips list styling, so the markers are set inline
        // — this string is printed into the React admin, not a themed page.
        $embed_desc = '<p style="margin:0;">'
            . esc_html__('Works with any payment service. Paste whatever they give you:', 'domain-for-sale')
            . '</p>'
            . '<ul style="list-style:disc;margin:6px 0 0;padding-left:1.15em;">'
            . '<li>' . esc_html__('Payment provider HTML or button code', 'domain-for-sale') . '</li>'
            . '<li>' . esc_html__('Embed codes and payment widgets', 'domain-for-sale') . '</li>'
            . '<li>' . esc_html__('JavaScript-based payment integrations and provider scripts', 'domain-for-sale') . '</li>'
            . '<li>' . esc_html__('Custom payment or checkout buttons from your payment service', 'domain-for-sale') . '</li>'
            . '</ul>'
            . '<p style="margin:6px 0 0;">'
            . esc_html__('The code you enter is shown on this domain\'s page as its purchase option, in place of the proposal form, exactly as your provider designed it.', 'domain-for-sale')
            . '</p>'
            . '<p style="margin:6px 0 0;"><strong>' . esc_html__('Tip:', 'domain-for-sale') . '</strong> '
            . esc_html__('copy the snippet straight from your provider\'s dashboard without editing it, and try their sandbox or test keys before going live.', 'domain-for-sale')
            . '</p>';

        // Pro adds a line here for authors without `unfiltered_html`, warning
        // that their snippet will be reduced to a provider allowlist on save.
        // It is omitted in this build: the field is locked, nothing is saved
        // through it, and a caveat about how a paste would be filtered only
        // reads as though pasting were possible.

        // Only what a seller cannot read off the two option labels: where the
        // money and the submissions go, and the below-asking option that
        // disappears with the form that carried it. The opening line this had
        // ("a separate question from the price… only on a fixed-price domain")
        // is gone — the field is only ever on screen for a fixed price, so it
        // described the situation the reader is already in.
        //
        // The escrow line stays: Buy now via Escrow.com is not one of these two
        // and neither switches it off, so a domain can carry a pasted button and
        // an escrow button at once. See DomainModel::escrow_enabled().
        $purchase_method_desc = '<ul style="list-style:disc;margin:0;padding-left:1.15em;">'
            . '<li><strong>' . esc_html__('Proposal Form', 'domain-for-sale') . '</strong> — '
            . esc_html__('the plugin\'s own form. Submissions arrive as offers under Offers, and you settle payment yourself. Keeps the below-asking option.', 'domain-for-sale')
            . '</li>'
            . '<li><strong>' . esc_html__('Embeddable Purchase', 'domain-for-sale') . '</strong> — '
            . esc_html__('your provider\'s button replaces that form and buyers pay them directly, so nothing reaches Offers and below-asking offers are unavailable.', 'domain-for-sale')
            . '</li>'
            . '</ul>'
            . '<p style="margin:6px 0 0;">'
            . esc_html__('Buy now via Escrow.com is separate from this choice and works alongside either.', 'domain-for-sale')
            . '</p>';

        $fields = array(

            // ── Basics ──────────────────────────────────────────────────────
            // No heading here: the panel's own title ("Domain Options") is
            // already directly above this card, and "Basics" repeated
            // immediately under it read as two titles for one thing.
            array(
                'id'          => 'domain_name',
                'type'        => 'domain_name',
                'title'       => esc_html__('Domain name', 'domain-for-sale'),
                'subtitle'    => esc_html__('Shown as the page headline.', 'domain-for-sale'),
                'default'     => '',
                'placeholder' => 'example.com',
                'title_help'  => self::help(__('The domain being sold. Its extension and character count are derived from this value and shown on the listing.', 'domain-for-sale')),
            ),

            // ── Landing page ────────────────────────────────────────────────
            // Which page this domain's own URL renders. Sits here, under the
            // name, because it decides what a visitor sees before any of the
            // detail below matters.
            //
            // No default, deliberately. An empty value means "nothing stated
            // here", which is what lets a domain fall through to its frozen
            // answer and then to the site-wide default — see
            // DomainResolver::template_for_domain() for the full order. The
            // editor is served the resolved answer instead of this blank, so
            // saving a domain never silently changes the page it renders.
            array(
                'id'         => 'single_page_display',
                'type'       => 'button_set',
                'title'      => esc_html__('Landing page', 'domain-for-sale'),
                'options'    => DomainModel::domain_landing_choices(),
                'default'    => '',
                // Both sentences ride the ⓘ rather than printing under the
                // label and under the control: this sits in a 360px sidebar
                // card beside Status, which explains itself the same way.
                'hint_only'  => true,
                'title_help' => self::help(
                    __('Automatic follows the rules under Settings → Assign Template, which is where a catalogue should be decided — leave it there unless this domain is an exception. The other two answer for this domain alone and outrank every rule: Standard renders the single page styled under Settings → Single Page, Template renders the design picked below.', 'domain-for-sale')
                ),
            ),

            // Which of them, when the domain has more than one design. The
            // options are not listed here: they are this domain's own
            // templates, so PostsRest fills them in per post — a static schema
            // has no domain to ask. Same for `desc`, which carries the edit and
            // create links for whatever is selected.
            array(
                'id'         => DomainModel::LANDING_TEMPLATE_KEY,
                'type'       => 'select',
                'title'      => esc_html__('Template override', 'domain-for-sale'),
                'options'    => array(),
                'default'    => '',
                'dependency' => array('single_page_display', '==', DomainModel::PAGE_TEMPLATE),
            ),

            // Shown in its place when nothing selects this domain yet, so
            // choosing Template design explains itself instead of silently
            // rendering the standard page.
            array(
                'id'         => 'landing_template_missing',
                'type'       => 'notice',
                'style'      => 'warning',
                'content'    => '',
                'dependency' => array('single_page_display', '==', DomainModel::PAGE_TEMPLATE),
            ),

            // ── Domain logo ─────────────────────────────────────────────────
            // Restored in 3.7.0, and now a property of the domain rather than
            // of a template: the same mark should appear whichever layout is
            // rendering it. 3.6.0 had moved the old per-template logo into the
            // post's featured image, so DomainLogo reconnects both that and any
            // never-migrated `domain_logo` value.
            array(
                'id'         => 'domain_logo',
                'type'       => 'media',
                'title'      => esc_html__('Domain logo', 'domain-for-sale'),
                'subtitle'   => esc_html__('Optional.', 'domain-for-sale'),
                'library'    => 'image',
                'default'    => array(),
                'desc'       => esc_html__('Shown above the domain name on the landing page and on listing cards.', 'domain-for-sale'),
                'title_help' => self::help(__('Belongs to the domain, so every template that renders it shows the same logo. Leave empty to show the domain name as text alone.', 'domain-for-sale')),
            ),

            array(
                'id'         => 'listing_tagline',
                // One line, so a one-line control. A textarea invited the
                // paragraph the field explicitly is not — and the places that
                // read it print it as a single line whatever is typed.
                'type'       => 'text',
                'title'      => esc_html__('Listing tagline', 'domain-for-sale'),
                'subtitle'   => esc_html__('One line, no full stop needed.', 'domain-for-sale'),
                'max_length' => 140,
                'default'    => '',
                'desc'       => esc_html__('Shown on listing cards, and under the domain name on the standard page. Used whichever landing page this domain renders.', 'domain-for-sale'),
                'title_help' => self::help(__('A short pitch for the domain. Keep it to one line — it is truncated on smaller listing cards. Also fills the {tagline} placeholder in template copy.', 'domain-for-sale')),
            ),

            // The same rich editor Sale Content uses. This is body copy a buyer
            // reads — it wants headings, lists and links as much as the sale
            // content does, and the single page has always rendered it through
            // wp_kses_post()/wpautop(), so the plain textarea was the only thing
            // standing between the two.
            array(
                'id'          => 'domain_description',
                'type'        => 'wp_editor',
                'title'       => esc_html__('Description', 'domain-for-sale'),
                'subtitle'    => esc_html__('Optional.', 'domain-for-sale'),
                // Scoped to this field: it is where {description} comes from,
                // so the picker withholds that token and {tagline} rather than
                // offering copy that quotes itself.
                'placeholders' => Placeholders::for_editor('domain_description'),
                // Menu only. The sidebar reference card belongs on the template
                // editor, where the bulk of the token-bearing copy is written;
                // repeating the whole list here would crowd the domain form for
                // the sake of one field that already has the picker.
                'placeholder_reference' => false,
                'default'     => '',
                'placeholder' => esc_html__('Anything else a buyer should know about this domain…', 'domain-for-sale'),
                // Named in full for the same reason as the tagline above: the
                // Landing page choice does not govern this field, and a seller
                // on Template design would otherwise reasonably assume it does.
                // Pro also renders this as Layout 02's body copy; this build
                // has no Layout 02, so its consumers are the standard page, the
                // listing cards and the {description} token.
                'desc'        => esc_html__('Shown on the standard page after the sale content, and on listing cards. Used whichever landing page this domain renders.', 'domain-for-sale'),
                'title_help'  => self::help(__('Extra detail about this specific domain — history, traffic, trademark status. The sale content is shared boilerplate; this is where the per-domain story goes. Also fills the {description} placeholder in template copy.', 'domain-for-sale')),
            ),

            // ── Sale method ─────────────────────────────────────────────────
            array(
                'id'       => 'sale_method',
                'type'     => 'radio_cards',
                'title'    => esc_html__('How are you selling this domain?', 'domain-for-sale'),
                'subtitle' => esc_html__('Pick one. Only the fields that apply to your choice are shown.', 'domain-for-sale'),
                'options'  => self::sale_method_options(),
                'default'  => DomainModel::SALE_FIXED,
            ),

            // ── Fixed price ─────────────────────────────────────────────────
            // One group, two columns. They are two readings of one number —
            // what the domain costs, and what it costs today — so a row showing
            // both at once reads better than two full-width fields apart.
            //
            // The struck-through note belongs to the pair rather than to either
            // field, which is why it is the group's `desc`: a field_group draws
            // its children's captions but not their descriptions.
            array(
                'id'         => 'fixed_price_amounts',
                'type'       => 'field_group',
                // The currency is stated once, on the group, instead of being
                // prepended to each input: both fields are in the same
                // currency, so two chips beside two boxes repeated a fact the
                // row can state once.
                'title'      => sprintf(
                    /* translators: %s: currency code, e.g. USD. */
                    esc_html__('Price (%s)', 'domain-for-sale'),
                    $currency
                ),
                'columns'    => 2,
                'dependency' => array('sale_method', '==', DomainModel::SALE_FIXED),
                'desc'       => esc_html__('Setting a reduced price shows the asking price struck through with a', 'domain-for-sale')
                    . ' <strong>' . esc_html__('Price Reduced', 'domain-for-sale') . '</strong> '
                    . esc_html__('badge on the listing card.', 'domain-for-sale'),
                'fields'     => array(
                    array(
                        'id'         => 'asking_price',
                        'type'       => 'number',
                        'title'      => esc_html__('Asking price', 'domain-for-sale'),
                        'min'        => 0,
                        'default'    => '',
                        'title_help' => esc_html__('The price buyers pay through the Buy now button.', 'domain-for-sale'),
                    ),
                    array(
                        'id'         => 'reduced_price',
                        'type'       => 'number',
                        'title'      => esc_html__('Reduced price', 'domain-for-sale'),
                        // Renders as "(optional)" beside the label instead of
                        // spending the caption line on the word "Optional."
                        'optional'   => true,
                        'min'        => 0,
                        'default'    => '',
                        'title_help' => esc_html__('A lower price that replaces the asking price at checkout. Ignored unless it is below the asking price.', 'domain-for-sale'),
                    ),
                ),
            ),

            // ── Purchase method ─────────────────────────────────────────────
            // How a buyer completes the purchase, which is a different question
            // from how the domain is priced — hence its own control rather than
            // a fourth sale method. Everything the plugin did before 3.9.0 is
            // "Proposal form"; the alternative hands the transaction to the
            // seller's own payment provider.
            //
            // Read with `!=` rather than `==` wherever it gates something. Every
            // domain that already exists has no value stored, and `!=` is what
            // makes those read as the proposal form instead of vanishing.
            array(
                'id'         => 'purchase_method',
                'type'       => 'radio',
                'exclusive'  => true,
                'inline'     => true,
                'title'      => esc_html__('Purchase method', 'domain-for-sale'),
                'subtitle'   => esc_html__('How the buyer pays.', 'domain-for-sale'),
                'desc'       => $purchase_method_desc,
                'options'    => array(
                    DomainModel::PURCHASE_PROPOSAL => esc_html__('Proposal Form', 'domain-for-sale'),
                    DomainModel::PURCHASE_EMBED    => esc_html__('Embeddable Purchase', 'domain-for-sale'),
                ),
                'default'    => DomainModel::PURCHASE_PROPOSAL,
                'dependency' => array('sale_method', '==', DomainModel::SALE_FIXED),
                'title_help' => self::help(__('Proposal form is the plugin\'s own offer and Escrow.com checkout. Embeddable purchase replaces them with a payment button or widget you paste from whichever provider you use.', 'domain-for-sale')),
            ),

            array(
                'id'          => 'purchase_embed_code',
                'type'        => 'payment_embed',
                'title'       => esc_html__('Payment embed code', 'domain-for-sale'),
                'subtitle'    => esc_html__('Any payment provider.', 'domain-for-sale'),
                'default'     => '',
                'placeholder' => esc_html__('Paste your provider\'s HTML, embed code, script or widget here…', 'domain-for-sale'),
                'dependency'  => array('sale_method|purchase_method', '==|==', DomainModel::SALE_FIXED . '|' . DomainModel::PURCHASE_EMBED),
                'desc'        => $embed_desc,
                'title_help'  => self::help(__('Whatever your provider gives you — a hosted button, a checkout widget, a payment link, a form. The code is stored against this domain only, and is printed unchanged so the provider\'s own script can do its work.', 'domain-for-sale')),
            ),

            // A worked code sample used to sit here. It was removed: a snippet
            // in the editor dates the moment a provider changes their embed
            // format, and reads as a template to copy rather than as the
            // illustration it was. The field's own description carries the
            // guidance instead.

            // Selected but empty is a dead card — no form, no button — so it is
            // called out here. The front end falls back to the proposal form
            // rather than rendering nothing, but the seller should know that is
            // what they are getting.
            array(
                'type'       => 'notice',
                'style'      => 'error',
                'content'    => '<p>' . esc_html__('Embeddable purchase is selected but no button code has been added, so buyers still see the proposal form. Paste your provider\'s code above, or switch back to Proposal form.', 'domain-for-sale') . '</p>',
                'dependency' => array('sale_method|purchase_method|purchase_embed_code', '==|==|empty', DomainModel::SALE_FIXED . '|' . DomainModel::PURCHASE_EMBED . '|1'),
            ),

            // A floor for the offer form, without putting a price on the page.
            // Its own key, not the auction's `minimum_bid`: a domain that once
            // ran an auction still carries that value, and reading it here
            // would impose an old floor its seller can no longer see.
            //
            // Placed above Additional options rather than with the rest of the
            // Make an offer fields below it. On a Make an offer domain it is the
            // floor for the very form that screen is about, while Additional
            // options is where escrow adds a second, fixed-price route out of
            // it — so the ordinary case reads first and the bolt-on second. It
            // cannot sit *inside* that group, which renders checkboxes only.
            array(
                'id'          => 'minimum_offer',
                'type'        => 'number',
                'title'       => esc_html__('Minimum offer', 'domain-for-sale'),
                'subtitle'    => esc_html__('Optional.', 'domain-for-sale'),
                'prepend'     => $currency,
                'min'         => 0,
                'default'     => '',
                'placeholder' => '0',
                'dependency'  => array('sale_method', '==', DomainModel::SALE_OFFER),
                'desc'        => esc_html__('The lowest amount the Offer field will accept. Leave empty to accept any amount.', 'domain-for-sale'),
                'title_help'  => self::help(__('Filters out offers below a figure worth your time. The amount is never displayed as a price — buyers only meet it if they try to offer less, and it is enforced when the form is submitted as well as in the browser.', 'domain-for-sale')),
            ),

            array(
                'id'         => 'additional_options',
                'type'       => 'checkbox_group',
                'title'      => esc_html__('Additional options', 'domain-for-sale'),
                'dependency' => array('sale_method', 'any', DomainModel::SALE_FIXED . ',' . DomainModel::SALE_OFFER),
                'fields'     => array(
                    array(
                        'id'         => 'accept_below_asking',
                        'type'       => 'checkbox',
                        'title'      => esc_html__('Also accept offers below the asking price', 'domain-for-sale'),
                        'desc'       => esc_html__('Adds an offer form beneath the Buy now button.', 'domain-for-sale'),
                        'default'    => false,
                        // The only option here the purchase method touches: an
                        // embeddable domain has no offer form for this to add a
                        // route to. Escrow below is untouched by the choice and
                        // stays available to both.
                        'dependency' => array('sale_method|purchase_method', '==|!=', DomainModel::SALE_FIXED . '|' . DomainModel::PURCHASE_EMBED),
                    ),
                    array(
                        'id'      => 'enable_escrow_buy_now',
                        'type'    => 'checkbox',
                        'title'   => esc_html__('Enable Buy now via Escrow.com', 'domain-for-sale'),
                        'desc'    => esc_html__('An escrow purchase needs a fixed price, so an asking price becomes required.', 'domain-for-sale'),
                        'default' => false,
                    ),
                ),
                'nested_fields' => array(
                    array(
                        'id'          => 'asking_price',
                        'type'        => 'number',
                        'title'       => esc_html__('Asking price', 'domain-for-sale'),
                        'required'    => true,
                        'prepend'     => $currency,
                        'min'         => 0,
                        'placeholder' => '0',
                        'dependency'  => array('sale_method|enable_escrow_buy_now', '==', DomainModel::SALE_OFFER . '|true'),
                    ),
                    array(
                        'type'       => 'notice',
                        'style'      => 'error',
                        'nested'     => true,
                        'content'    => '<p>' . sprintf(
                            /* translators: %s: link to the payment settings screen. */
                            esc_html__('Escrow purchases are enabled but no asking price is set. Add a price, or turn escrow off. Also confirm your Escrow.com credentials in %s.', 'domain-for-sale'),
                            '<a href="' . esc_url(admin_url('admin.php?page=domain-for-sale#/settings?section=escrow-settings')) . '" target="_blank">'
                                . esc_html__('Settings → Payments', 'domain-for-sale') . '</a>'
                        ) . '</p>',
                        'dependency' => array('enable_escrow_buy_now|asking_price', '==|empty', 'true|1'),
                    ),
                ),
            ),

            array(
                'type'       => 'notice',
                'style'      => 'warning',
                // Dropped from the schema once escrow is switched on and
                // credentials are saved — see the filter at the end of this
                // method. Both halves are site-wide, so the notice names the
                // screen that owns them rather than asking for either by name.
                'when'       => 'escrow_unconfigured',
                'content'    => '<p>' . sprintf(
                    /* translators: %s: link to the payment settings screen. */
                    esc_html__('Escrow.com checkout is not set up for this site. Turn it on and add your API credentials under %s.', 'domain-for-sale'),
                    '<a href="' . esc_url(admin_url('admin.php?page=domain-for-sale#/settings?section=escrow-settings')) . '" target="_blank"><em>'
                        . esc_html__('Domain for Sale → Settings → Payments', 'domain-for-sale') . '</em></a>'
                ) . '</p>',
                'dependency' => array('sale_method|enable_escrow_buy_now', '==', DomainModel::SALE_FIXED . '|true'),
            ),

            // ── Make an offer ───────────────────────────────────────────────
            // The "Pricing" notice that stood here — explaining that no price
            // is shown and listing cards read "Make an offer" — was removed.
            // The sale-method card directly above says the same thing in its
            // own description, so the panel was stating it twice.
            //
            // "Minimum offer" belongs to this group but is registered further
            // up, above Additional options — see the note there.

            // ── Accepting bids ──────────────────────────────────────────────
            array(
                'id'         => 'bid_deadline',
                'type'       => 'datetime',
                'title'      => esc_html__('Bid deadline', 'domain-for-sale'),
                'default'    => '',
                'dependency' => array('sale_method', '==', DomainModel::SALE_BIDS),
                'desc'       => sprintf(
                    /* translators: %s: the site's UTC offset, e.g. "UTC+2". */
                    esc_html__('Bidding closes at this time in your site timezone (%s). The deadline is not extended by late bids.', 'domain-for-sale'),
                    esc_html(self::site_utc_offset())
                ),
                'title_help' => self::help(__('When the deadline passes the form closes, the highest bidder is marked as the winner and both of you are notified. Leave empty to keep bidding open indefinitely.', 'domain-for-sale')),
            ),

            array(
                'id'         => 'bid_amounts',
                'type'       => 'field_group',
                'title'      => esc_html__('Bid amounts', 'domain-for-sale'),
                'dependency' => array('sale_method', '==', DomainModel::SALE_BIDS),
                'fields'     => array(
                    array(
                        'id'         => 'minimum_bid',
                        'type'       => 'number',
                        'title'      => esc_html__('Minimum bid', 'domain-for-sale'),
                        'min'        => 0,
                        'default'    => '',
                        'title_help' => esc_html__('The lowest amount the first bid may be.', 'domain-for-sale'),
                    ),
                    array(
                        'id'         => 'bid_increment',
                        'type'       => 'number',
                        'title'      => esc_html__('Bid increment', 'domain-for-sale'),
                        'optional'   => true,
                        'min'        => 0,
                        'default'    => '',
                        'title_help' => esc_html__('How much a new bid must exceed the current highest bid by.', 'domain-for-sale'),
                    ),
                    array(
                        'id'         => 'reserve_price',
                        'type'       => 'number',
                        'title'      => esc_html__('Reserve price', 'domain-for-sale'),
                        'optional'   => true,
                        'min'        => 0,
                        'default'    => '',
                        'title_help' => esc_html__('The auction only counts as won if the highest bid reaches this amount.', 'domain-for-sale'),
                    ),
                ),
            ),

            array(
                'id'         => 'buyer_visibility',
                'type'       => 'toggle_group',
                'title'      => esc_html__('What buyers see', 'domain-for-sale'),
                'dependency' => array('sale_method', '==', DomainModel::SALE_BIDS),
                'fields'     => array(
                    array(
                        'id'      => 'show_countdown',
                        'type'    => 'switcher',
                        'title'   => esc_html__('Show countdown timer', 'domain-for-sale'),
                        'desc'    => esc_html__('Off shows the closing time as a single line instead of the clock.', 'domain-for-sale'),
                        'default' => true,
                    ),
                    array(
                        'id'      => 'show_bid_count',
                        'type'    => 'switcher',
                        'title'   => esc_html__('Show bid count', 'domain-for-sale'),
                        'default' => true,
                    ),
                    array(
                        'id'      => 'show_highest_bid',
                        'type'    => 'switcher',
                        'title'   => esc_html__('Show current highest bid', 'domain-for-sale'),
                        'default' => true,
                    ),
                    // Whether the recent-bids list is printed at all. How the
                    // bidders in it are named is a separate, site-wide question,
                    // answered once under Settings → Sales Forms → Form
                    // Builder → Accepting bids by
                    // "Anonymize bidders" — one seller rarely wants real names
                    // on one auction and pseudonyms on the next, but they do
                    // want the list itself off on a particular domain.
                    array(
                        'id'         => 'show_bidders',
                        'type'       => 'switcher',
                        'title'      => esc_html__('Show bidders', 'domain-for-sale'),
                        'desc'       => esc_html__('Off hides the recent bidding activity list entirely.', 'domain-for-sale'),
                        'default'    => true,
                        'title_help' => self::help(
                            __('Controls whether the list of recent bids appears on this domain. Whether the bidders in it are named or shown as "Bidder 3" is set site-wide under Settings → Sales Forms → Form Builder → Accepting bids.', 'domain-for-sale')
                        ),
                    ),
                ),
            ),

            array(
                'id'            => 'sale_status',
                'type'          => 'button_set',
                'title'         => esc_html__('Sale status', 'domain-for-sale'),
                'options'       => DomainModel::sale_statuses(),
                'default'       => DomainModel::STATUS_AVAILABLE,
                'title_help'    => self::help(__('Reserved and Sold keep the page online but close every form and checkout button.', 'domain-for-sale')),
                'nested_fields' => array(
                    array(
                        'id'         => 'sold_date',
                        'type'       => 'date',
                        'title'      => esc_html__('Sold date', 'domain-for-sale'),
                        'default'    => '',
                        'desc'       => sprintf(
                            /* translators: %s: link to the settings screen. */
                            esc_html__('Sold listings stay visible but muted, unless hidden in %s.', 'domain-for-sale'),
                            '<a href="' . esc_url(admin_url('admin.php?page=domain-for-sale#/settings')) . '" target="_blank">'
                                . esc_html__('Settings', 'domain-for-sale') . '</a>'
                        ),
                        'dependency' => array('sale_status', '==', DomainModel::STATUS_SOLD),
                    ),
                ),
            ),

            // ── Also available on ───────────────────────────────────────────
            // The seller's listings of this domain on other marketplaces, shown
            // as buttons under the buy / offer options while it is available.
            // The URL comes first so a collapsed row is summarised by it, and
            // the marketplace defaults to being worked out from that URL.
            array(
                'id'            => MarketplaceLinks::KEY,
                'type'          => 'repeater',
                'title'         => esc_html__('Also available on', 'domain-for-sale'),
                'subtitle'      => esc_html__('Optional.', 'domain-for-sale'),
                'button_title'  => esc_html__('Add marketplace link', 'domain-for-sale'),
                'empty_message' => esc_html__('Listed on Afternic, Sedo or another marketplace too? Add the listing links and buyers can choose where to buy.', 'domain-for-sale'),
                'max'           => MarketplaceLinks::MAX,
                'default'       => array(),
                'desc'          => esc_html__('Shown as buttons below the buy and offer options while the domain is available. Links open in a new tab.', 'domain-for-sale'),
                'title_help'    => self::help(__('Clicks on these buttons are counted in the domain\'s report on the Dashboard. Hidden automatically when the domain is reserved or sold.', 'domain-for-sale')),
                'fields'        => array(
                    array(
                        'id'          => 'url',
                        'type'        => 'text',
                        'title'       => esc_html__('Listing URL', 'domain-for-sale'),
                        'placeholder' => 'https://www.afternic.com/domain/example.com',
                    ),
                    array(
                        'id'      => 'marketplace',
                        'type'    => 'select',
                        'title'   => esc_html__('Marketplace', 'domain-for-sale'),
                        'options' => array('auto' => esc_html__('Detect from URL', 'domain-for-sale')) + MarketplaceLinks::select_options(),
                        'default' => 'auto',
                    ),
                ),
            ),

            array(
                'id'         => 'featured',
                'type'       => 'switcher',
                'title'      => esc_html__('Featured', 'domain-for-sale'),
                'default'    => false,
                'desc'       => esc_html__('Pins the domain to the top of the listing and adds a Featured badge.', 'domain-for-sale'),
                'title_help' => self::help(__('Featured domains sort above everything else in listings, regardless of the listing\'s own order setting.', 'domain-for-sale')),
            ),

            array(
                'id'          => 'domain_categories',
                'type'        => 'taxonomy',
                'taxonomy'    => DomainModel::TAXONOMY,
                'title'       => esc_html__('Category', 'domain-for-sale'),
                'placeholder' => esc_html__('Add category…', 'domain-for-sale'),
                'default'     => array(),
                'title_help'  => self::help(__('Group domains so listings can be filtered by category. Type a new name and press Enter to create one.', 'domain-for-sale')),
            ),
        );

        // Escrow.com credentials are a site-wide setting, not a per-domain one,
        // so the notice about them is answered by a job already done or not
        // done — nothing on this screen. A `dependency` cannot express that,
        // since the credentials are not fields here, so a configured site had
        // the warning shown on every fixed-price domain it opened, telling it
        // to go and do something it had already done.
        //
        // Dropped from the schema rather than hidden in the client: a notice
        // that never applies has no business being sent.
        if (DomainModel::escrow_configured()) {
            $fields = array_values(array_filter($fields, function ($field) {
                return ! isset($field['when']) || 'escrow_unconfigured' !== $field['when'];
            }));
        }

        // ── Free build: features that belong to the pro plugin ──────────────
        //
        // The model layer is shared verbatim with pro, so DomainModel still
        // knows how to describe an auction, an Escrow.com purchase and a pasted
        // payment button. This build cannot run any of them — there is no
        // AuctionPanel, no Escrow REST controller and no PaymentEmbed rendering
        // behind them — so the editor shows them locked rather than editable.
        //
        // Marked rather than removed. They were stripped from the schema
        // entirely up to now, which left the Domain editor silently missing the
        // three sale features the plugin advertises in its own "Additional
        // Features in PRO" sidebar two columns away: a seller reading that list
        // had no way to see what any of it referred to. Listing them locked
        // says what Pro adds, in the place where it would be used.
        //
        // The lock is not enforced here. `PostsRest::persist_meta()` drops
        // every id this marks before writing post meta, so a forged request
        // cannot configure an auction the front end would then have to render.
        $fields = self::mark_pro_only($fields);

        return $fields;
    }

    /**
     * Ids whose feature ships with the pro plugin.
     *
     * Each is a whole branch of the sale model rather than a single control —
     * an auction brings a deadline, three bid amounts and four visibility
     * toggles with it — so anything depending on one of these is locked with
     * it, and so is anything keyed to the "accepting bids" sale method.
     *
     * @return array<int,string>
     */
    public static function pro_only_ids(): array
    {
        return array(
            // Escrow.com checkout.
            'enable_escrow_buy_now',
            // Embeddable purchase — the seller's own payment button.
            'purchase_method',
            'purchase_embed_code',
            // Auctions.
            'bid_deadline',
            'bid_amounts',
            'buyer_visibility',
            // Choosing *which* of several templates draws the domain. The
            // Landing page toggle beside it stays free: it is the control for
            // the page a domain renders at all, and every free domain has one.
            DomainModel::LANDING_TEMPLATE_KEY,
        );
    }

    /**
     * Mark the pro-only branches of the sale model as locked.
     *
     * Adds the `pro_only` class the React renderer reads (lib/pro.js), leaving
     * the fields, their ids and their defaults otherwise exactly as pro sends
     * them — so a site that upgrades finds its editor already laid out the way
     * it expects, with nothing to re-enter.
     *
     * @param array $fields The assembled field list.
     * @return array
     */
    private static function mark_pro_only(array $fields): array
    {
        $pro_field_ids = self::pro_only_ids();

        $lock = function (array $field) {
            $class = isset($field['class']) ? (string) $field['class'] : '';
            $tokens = preg_split('/\s+/', $class, -1, PREG_SPLIT_NO_EMPTY);

            // `switcher_pro_only` is the marker for a switcher, so the renderer
            // dims the control rather than the whole row.
            $token = (isset($field['type']) && 'switcher' === $field['type'])
                ? 'switcher_pro_only'
                : 'pro_only';

            if (! in_array($token, $tokens, true)) {
                $tokens[] = $token;
            }

            $field['class'] = implode(' ', $tokens);

            return $field;
        };

        $walk = function (array $list) use (&$walk, $pro_field_ids, $lock) {
            $out = array();

            foreach ($list as $field) {
                $locked = isset($field['id']) && in_array($field['id'], $pro_field_ids, true);

                // A notice has no id; it is identified by what it depends on.
                // Anything conditioned on a locked field belongs to the same
                // feature, so it is locked with it — but only where it needs
                // that field switched ON.
                //
                // The operator matters. "Also accept offers below the asking
                // price" is a free feature that happens to name a pro field in
                // its dependency as `purchase_method != embed` — it is hidden
                // for an embedded purchase and shown for every other one. Since
                // purchase_method is locked to its own default here, that test
                // passes, the field is perfectly reachable, and locking it took
                // a working free feature away. Matching on the key alone is
                // what the old strip did, which is why free could never accept
                // below-asking offers at all.
                if (! $locked && isset($field['dependency'][0], $field['dependency'][1])) {
                    $keys = explode('|', (string) $field['dependency'][0]);
                    $ops  = explode('|', (string) $field['dependency'][1]);

                    foreach ($keys as $i => $key) {
                        if (! in_array($key, $pro_field_ids, true)) {
                            continue;
                        }
                        // A single operator applies to every key; otherwise
                        // they pair up positionally.
                        $op = $ops[$i] ?? $ops[0] ?? '==';
                        if (in_array($op, array('!=', 'not', 'not-any'), true)) {
                            continue;
                        }
                        $locked = true;
                        break;
                    }
                }

                // Auctions are pro, so anything keyed to that sale method is too.
                if (! $locked
                    && isset($field['dependency'][2])
                    && false !== strpos((string) $field['dependency'][2], DomainModel::SALE_BIDS)) {
                    $locked = true;
                }

                if ($locked) {
                    $field = $lock($field);
                }

                // Recurse into grouped fields (checkbox_group, field_group) so a
                // locked parent locks its children — a group renders its own
                // controls, and an unlocked child inside a locked group would
                // still be editable.
                foreach (array('fields', 'nested_fields') as $child_key) {
                    if (! empty($field[$child_key]) && is_array($field[$child_key])) {
                        $field[$child_key] = $locked
                            ? array_map($lock, $walk($field[$child_key]))
                            : $walk($field[$child_key]);
                    }
                }

                $out[] = $field;
            }

            return array_values($out);
        };

        $fields = $walk($fields);

        // "Accepting bids" is a pro sale method. Marked rather than removed, so
        // the card still shows what the third way of selling is; the renderer
        // draws it dimmed with a PRO pill and refuses the click.
        // DomainModel::sale_method() still resolves the stored value either way,
        // so a domain that carried it over from pro reads back as it did.
        foreach ($fields as &$field) {
            if (isset($field['id'], $field['options'])
                && 'sale_method' === $field['id']
                && is_array($field['options'])
                && isset($field['options'][DomainModel::SALE_BIDS])) {
                $option = $field['options'][DomainModel::SALE_BIDS];
                if (! is_array($option)) {
                    $option = array('title' => (string) $option);
                }
                $option['pro_only'] = true;
                $field['options'][DomainModel::SALE_BIDS] = $option;
            }
        }
        unset($field);

        return $fields;
    }

    /**
     * Register the `dfs_domain` editor schema.
     *
     * @param string $prefix Option setting key prefix.
     * @return void
     */
    public static function options($prefix)
    {
        SchemaRegistry::createMetabox(
            $prefix,
            array(
                'title'        => esc_html__('Domain Options', 'domain-for-sale'),
                'post_type'    => DomainModel::POST_TYPE,
                'show_restore' => false,
                'nav'          => 'inline',
                'theme'        => 'light',
            )
        );

        // A domain describes what is for sale — its name, how it is priced and
        // whether it is still available. The copy that pitches it (Sale Title,
        // Sale Content, the price/offer tags and the Layout 03
        // attributes) stays on the template, under Page Options → Content
        // Options, alongside the contact block and the typography that styles
        // it. Those fields read as part of a layout, not as facts about the
        // domain, and a seller writes them differently per design.
        SchemaRegistry::createSection(
            $prefix,
            array(
                'title'  => esc_html__('Domain Options', 'domain-for-sale'),
                'fields' => self::identity_fields(),
            )
        );
    }
}
