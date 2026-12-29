<?php

/**
 * The Enqueue and Dequeue CSS and JS files setting configurations.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/admin
 */

namespace ThemeAtelier\DomainForSale\Admin\Views\Settings;

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;
use ThemeAtelier\DomainForSale\Includes\Forms\FormSchema;
use ThemeAtelier\DomainForSale\Includes\Forms\MailTags;

if (! defined('ABSPATH')) {
    die;
} // Cannot access pages directly.

/**
 * The Layout building class.
 */
class DomainForSalePayments
{
    /**
     * Payments setting section.
     *
     * Escrow.com checkout ships with the Pro plugin, so every field below is
     * locked here. They are listed rather than dropped for two reasons: the
     * settings rail then reads identically in both builds, which is what the
     * screenshots and the documentation describe; and the ids and defaults
     * match Pro exactly, so a site that upgrades finds its Payments screen
     * already laid out the way it expects.
     *
     * The lock is enforced server-side, not by the UI: every id here carries a
     * `pro_only` class, and SettingsRest::save_settings() strips those from the
     * payload before persisting. A forged request cannot switch escrow on.
     *
     * Previously this registered three empty sections (Escrow Settings,
     * Payments Form, Invitation Notification) with no fields at all. Pro folded
     * all three into one panel, because the payment form and its invitation
     * email are configuration for the account above them and are meaningless
     * without it — so the same single section is what Free registers now.
     *
     * @param string $prefix The settings.
     * @return void
     */
    public static function section($prefix)
    {
        // Everything Escrow Settings holds is configuration for one feature, so
        // the whole panel below the switch answers to it: with escrow off there
        // is no account to connect, no transaction terms to set, and no buy-now
        // form to write copy for.
        $escrow_on = array('enable_escrow_payment', '==', 'true');

        // Applied to every id in this section. See the class docblock: this is
        // the gate, and it is read by SettingsRest on save.
        $pro = 'pro_only';

        SchemaRegistry::createSection(
            $prefix,
            array(
                'id'        => 'payments',
                'title'       => esc_html__('Payments', 'domain-for-sale'),
                // Escrow Settings is a top-level entry in the nav, listed under
                // a "Payments" caption rather than folded into a group that has
                // to be opened first: it is a place a seller goes directly, and
                // behind a disclosure the API credentials could only be found by
                // someone who already knew to look under Payments for them.
                // Purely how the rail draws it — the section, its ids and its
                // stored values are the same either way.
                'flat'      => true,
            )
        );
        SchemaRegistry::createSection(
            $prefix,
            array(
                'parent'        => 'payments',
                'pro_only'      => true,
                'title'       => esc_html__('Escrow Settings', 'domain-for-sale'),
                'fields' => array(
                    // Intro line with a docs link, rendered plain above the section cards.
                    array(
                        'type'    => 'page_hint',
                        'content' => sprintf(
                            /* translators: %s: documentation link */
                            esc_html__('Connect your Escrow.com account so buyers can pay through escrow, and set how each transaction is handled. %s', 'domain-for-sale'),
                            '<a href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#escrow-settings') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View documentation', 'domain-for-sale') . '</a>'
                        ),
                    ),
                    // The master switch for the feature. It is the first thing on
                    // the panel and everything else here depends on it, so a
                    // seller who does not use escrow sees one control instead of
                    // a screenful of account fields they will never fill in.
                    //
                    // Off by default: a switch that arrived on would advertise
                    // Buy now on a site with no credentials behind it, and the
                    // buyer would only find out at the point of payment.
                    array(
                        'id'         => 'enable_escrow_payment',
                        'type'       => 'switcher',
                        'class'      => 'switcher_pro_only',
                        'title'      => esc_html__('Enable Escrow.com Payment', 'domain-for-sale'),
                        'default'    => false,
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Turn on Escrow.com checkout for this site. The account details and transaction terms below apply once it is on; each domain then chooses whether to offer it, under Enable Escrow Buy Now.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#escrow-settings') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    // The switch alone is not enough to transact: credentials
                    // that authenticate are still required, and this says so, so
                    // the state "switched on, nothing saved" reads as unfinished
                    // setup rather than as working escrow.
                    array(
                        'type'       => 'submessage',
                        'style'      => 'info',
                        'content'    => '<p>' . esc_html__('Checkout goes live once this is on and an email and API key are saved and verified below. Each domain still chooses whether to offer it, under Enable Escrow Buy Now.', 'domain-for-sale') . '</p>',
                        'dependency' => $escrow_on,
                    ),

                    array(
                        'id'         => 'escrow_email',
                        'class'      => $pro,
                        'dependency' => $escrow_on,
                        'type'       => 'text',
                        'title'      => esc_html__('Escrow Email', 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Enter the email address you use to login into Escrow.com.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#escrow-settings') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                        // Saved deliberately rather than the instant an edit
                        // stops: the pair is checked against Escrow.com on save,
                        // and autosaving each field on its own would send half a
                        // credential and answer the seller with a rejection they
                        // were already in the middle of fixing.
                        'autosave'   => false,
                    ),

                    array(
                        'id'         => 'escrow_api_key',
                        'class'      => $pro,
                        'dependency' => $escrow_on,
                        'type'       => 'api_key',
                        'title'      => esc_html__('Escrow API Key', 'domain-for-sale'),
                        // Says what saving actually does, and is honest about
                        // its limit: authenticating proves the key is real and
                        // matches the environment, not that the account is
                        // cleared to transact.
                        'desc'       => esc_html__('Checked against Escrow.com when you save. A successful check confirms the email and key authenticate against the selected API — it does not confirm your account is approved for transactions.', 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Enter your Escrow.com API Key for the configured environment. Use a production API Key for production or a sandbox key for testing.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#escrow-settings') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                        'autosave'   => false,
                    ),

                    // Each a short select — the label/description sits to its
                    // left and the control to its right (`row_layout: split`),
                    // rather than the full-width stacked layout most row-full
                    // fields use, which is tuned for controls large enough to
                    // want the whole row (a code editor, a textarea).
                    array(
                        'id'         => 'escrow_api_url',
                        'class'      => $pro,
                        'dependency' => $escrow_on,
                        'type'       => 'select',
                        'title'      => esc_html__('Escrow API URL', 'domain-for-sale'),
                        'subtitle'   => esc_html__('Use api.escrow.com for production, api.escrow-sandbox.com for testing.', 'domain-for-sale'),
                        'row_layout' => 'split',
                        'options'    => array(
                            'https://api.escrow.com/' => esc_html__('https://api.escrow.com/', 'domain-for-sale'),
                            'https://api.escrow-sandbox.com/' => esc_html__('https://api.escrow-sandbox.com/', 'domain-for-sale'),
                        ),
                        // Must match an option key exactly, trailing slash and
                        // all: the select had no option equal to the old
                        // slashless default, so a site that had never saved
                        // this rendered the control with nothing chosen.
                        'default'    => 'https://api.escrow.com/',
                        'autosave'   => false,
                    ),

                    array(
                        'id'         => 'escrow_fee_paid_by',
                        'class'      => $pro,
                        'dependency' => $escrow_on,
                        'autosave'   => true,
                        'type'       => 'select',
                        'title'      => esc_html__('Escrow Fee Paid By', 'domain-for-sale'),
                        'subtitle'   => esc_html__('Buyer, Seller, or split 50/50.', 'domain-for-sale'),
                        'row_layout' => 'split',
                        'options'    => array(
                            'buyer'  => esc_html__('Buyer', 'domain-for-sale'),
                            'seller' => esc_html__('Seller', 'domain-for-sale'),
                            'split' => esc_html__('Split 50/50', 'domain-for-sale'),
                        ),
                        'default'    => 'seller',
                    ),

                    array(
                        'id'         => 'inspection_period',
                        'class'      => $pro,
                        'dependency' => $escrow_on,
                        'autosave'   => true,
                        'type'       => 'select',
                        'title'      => esc_html__('Inspection Period', 'domain-for-sale'),
                        'subtitle'   => esc_html__('Applies to every transaction this plugin creates.', 'domain-for-sale'),
                        'row_layout' => 'split',
                        'options'    => array_combine(range(1, 20), array_map(function ($d) {
                            return esc_html($d . ' day');
                        }, range(1, 20))),
                        'default'    => '3',
                    ),

                    // ── Payment form ────────────────────────────────────────
                    // The buy-now form's own copy and field labels. It is the
                    // form the credentials above pay through, and it exists on
                    // a domain only once they are saved — so it is configured
                    // beside them rather than among the offer and bid forms on
                    // Sales Forms, which need no account behind them.
                    array(
                        'type'       => 'heading',
                        'title'      => esc_html__('Payment form', 'domain-for-sale'),
                        'dependency' => $escrow_on,
                    ),

                    array(
                        'type'       => 'submessage',
                        'style'      => 'info',
                        'content'    => '<p>' . esc_html__('Shown on fixed-price domains that enable Buy now via Escrow.com. Its fields and button are set in the builder below; its footnote is under Escrow form footnote.', 'domain-for-sale') . '</p>',
                        'dependency' => $escrow_on,
                    ),

                    array(
                        'id'         => 'direct_sale_title',
                        'class'      => $pro,
                        'dependency' => $escrow_on,
                        'type'       => 'text',
                        'title'      => esc_html__('Form Title', 'domain-for-sale'),
                        'default'    => esc_html__('Purchase Now', 'domain-for-sale'),
                        'desc'       => '<b>' . esc_html__('Use placeholders:', 'domain-for-sale') . '</b> {{price}}.',
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('The heading above the payment form. On the single page it introduces the buy-now block; on the shortcode templates it is the tab title. Leave empty to hide it.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#payments-form') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    // The escrow form's own fine print, and the only line it
                    // prints: it stands in place of the Fixed price footnote
                    // rather than joining it, so a buyer never reads two
                    // reassurance sentences stacked under one button.
                    array(
                        'id'         => 'escrow_form_note',
                        'class'      => $pro,
                        'dependency' => $escrow_on,
                        'type'       => 'textarea',
                        'title'      => esc_html__('Escrow form footnote', 'domain-for-sale'),
                        'default'    => esc_html__('All transactions are secure and handled by escrow.com', 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('The small reassurance line beneath the purchase button, on every layout that shows the Escrow.com payment form. Leave empty to hide it.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#payments-form') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    // The last two govern how the payment and offer forms sit
                    // together when a domain offers both, so they read as the
                    // pair's tail rather than either form's own setting.
                    array(
                        'id'         => 'divider_text',
                        'class'      => $pro,
                        'dependency' => $escrow_on,
                        'type'       => 'text',
                        'title'      => esc_html__('Divider Text', 'domain-for-sale'),
                        'default'    => esc_html__('Or', 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Joins the two forms when a domain offers both. It prefixes whichever form comes second, giving headings like “Or Make an Offer”.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#payments-form') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    // On a domain carrying both forms, this is what decides
                    // whether they are one toggle or two stacked blocks.
                    array(
                        'id'         => 'purchase_form_default',
                        'class'      => $pro,
                        'dependency' => $escrow_on,
                        'autosave'   => true,
                        'type'       => 'checkbox',
                        'title'      => esc_html__('Make as Toggle Form', 'domain-for-sale'),
                        'default'    => true,
                        'desc'       => esc_html__('Off stacks the two forms down the page, one after the other.', 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('On a domain that accepts both payment and offers, this puts the two forms behind the same toggle the shortcode templates use, so only one is on screen at a time and Purchase Now opens first. Clear it to stack them instead, payment form above the offer form. A domain with a single form — an auction, or a fixed price with no below-asking offers — has nothing to switch to and is unaffected.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#payments-form') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'type'       => 'heading',
                        'dependency' => $escrow_on,
                        'title'      => esc_html__('Buy now form fields', 'domain-for-sale'),
                    ),

                    // The Buy now form's fields and button, edited with the same builder
                    // as the sales forms and stored beside them in `sales_forms`. This
                    // builder is given only the Escrow.com form; the one under Form
                    // Builder edits the other three, and each saves only its own.
                    array(
                        'id'         => FormSchema::OPTION,
                        'type'       => 'form_builder',
                        'dependency' => $escrow_on,
                        'desc'       => esc_html__('Choose the fields on the Buy now form and word its button. Drag to reorder or pair fields side by side.', 'domain-for-sale'),
                        'default'    => FormSchema::admin_value(),
                        'settings'   => FormSchema::admin_config(['escrow']),
                    ),

                    // ── Invitation Notification ─────────────────────────────
                    // The email that carries the buyer to the escrow checkout
                    // the fields above configure. It was a section of its own
                    // beside Escrow Settings; it is the same panel's tail now,
                    // because it is written for one feature and is meaningless
                    // without it.
                    array(
                        'type'       => 'heading',
                        'title'      => esc_html__('Invitation Notification', 'domain-for-sale'),
                        'dependency' => $escrow_on,
                    ),

                    array(
                        'type'       => 'submessage',
                        'style'      => 'info',
                        'content'    => '<p>' . sprintf(
                            /* translators: %s: documentation link */
                            esc_html__('Write the email that invites a buyer to pay once their offer has been accepted. %s', 'domain-for-sale'),
                            '<a href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#invitation-notification-1') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View documentation', 'domain-for-sale') . '</a>'
                        ) . '</p>',
                        'dependency' => $escrow_on,
                    ),

                    array(
                        'id'    => 'purchase_email_form_name',
                        'tags'       => MailTags::groups(['naming']),
                        'row_layout' => 'half',
                        'class' => $pro,
                        'dependency' => $escrow_on,
                        'type'  => 'text',
                        'title' => esc_html__('From Name', 'domain-for-sale'),
                        'default' => esc_html__("{siteTitle}", 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('The name the invitation email is sent from.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#invitation-notification-1') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'    => 'purchase_email_form_email',
                        'tags'       => MailTags::groups(['admin']),
                        'row_layout' => 'half',
                        'class' => $pro,
                        'dependency' => $escrow_on,
                        'type'  => 'text',
                        'title' => esc_html__('From Email', 'domain-for-sale'),
                        'default' => esc_html__("{adminEmail}", 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('The address the invitation email is sent from. Use one on your own domain, or the one your SMTP plugin sends from, so it is not marked as spam.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#invitation-notification-1') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'    => 'purchase_subject',
                        'tags'       => MailTags::groups(['answers', 'purchase'], ['fixed', 'offer']),
                        'class' => $pro,
                        'dependency' => $escrow_on,
                        'type'  => 'text',
                        'title' => esc_html__('Subject', 'domain-for-sale'),
                        'default' => esc_html__("Congratulations! Your offer for {domain} has been accepted", 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('The subject line of the email that invites a buyer to pay.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#invitation-notification-1') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),

                    array(
                        'id'    => 'purchase_confirmation_message',
                        'tags'       => MailTags::groups(['answers', 'purchase'], ['fixed', 'offer']),
                        'class' => $pro,
                        'dependency' => $escrow_on,
                        'type'  => 'textarea',
                        'title' => esc_html__('Email Template', 'domain-for-sale'),
                        'default' => esc_html__("Hi {name},\n\nCongratulations! Your offer for {domain} has been accepted.\n\nYou can now securely complete your purchase via Escrow.com: {purchaseLink}\n\nOnce your payment is confirmed, the domain transfer will begin.\n\nBest regards,\nThe {siteTitle} Team", 'domain-for-sale'),
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('The body of the email that invites a buyer to pay. Include {purchaseLink}: it is their Escrow.com checkout link.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/payments/#invitation-notification-1') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),
                )
            )
        );
    }
}
