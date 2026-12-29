<?php

/**
 * Single source of truth for the React admin SPA's localized UI strings.
 *
 * Every translatable string the SPA reads lives here, grouped by feature
 * (offers, transactions, tools). Previously these were scattered across the
 * `domain_for_sale_string()` methods; centralizing them here keeps all the
 * copy in one place and the feature controllers focused on their domain logic.
 * Assets aggregates these into the SPA's `window.*String` globals.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/src/Admin
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin;

if (! defined('ABSPATH')) {
    die;
}

class Strings
{
    /**
     * Localized strings for the Offers admin UI.
     *
     * @return array
     */
    public static function offers(): array
    {
        return [
            'contact_form_offers' => esc_html__('Offers', 'domain-for-sale'),
            'all_email' => esc_html__('All Email', 'domain-for-sale'),
            'pending_verification' => esc_html__('Pending Verification', 'domain-for-sale'),
            'verified' => esc_html__('Verified', 'domain-for-sale'),
            'resend' => esc_html__('Resend', 'domain-for-sale'),
            'you_can_resend_again_within' => esc_html__('You can resend again within', 'domain-for-sale'),
            'all_domain' => esc_html__('All Domain', 'domain-for-sale'),
            'all_extension' => esc_html__('All Extension', 'domain-for-sale'),
            'search' => esc_html__('Search', 'domain-for-sale'),
            'loading' => esc_html__('Loading...', 'domain-for-sale'),
            'delete_offer' => esc_html__('Delete Offer', 'domain-for-sale'),
            'are_you_sure_you_want_to_delete_this_offer' => esc_html__('Are you sure you want to delete this offer?', 'domain-for-sale'),
            'cancel' => esc_html__('Cancel', 'domain-for-sale'),
            'yes_delete' => esc_html__('Yes, Delete', 'domain-for-sale'),
            'offers_deleted_successful' => esc_html__('Offer(s) deleted successfully!', 'domain-for-sale'),
            'delete_failed' => esc_html__('Delete failed!', 'domain-for-sale'),
            'failed_to_delete_offer' => esc_html__('Failed to delete offer', 'domain-for-sale'),
            'export' => esc_html__('Export', 'domain-for-sale'),
            'action' => esc_html__('Action', 'domain-for-sale'),
            'date' => esc_html__('Date', 'domain-for-sale'),
            'showing' => esc_html__('Showing', 'domain-for-sale'),
            'per_page' => esc_html__('Per page', 'domain-for-sale'),
            'page' => esc_html__('Page', 'domain-for-sale'),
            'others_information' => esc_html__('Others Information', 'domain-for-sale'),
            'form_submitted_data' => esc_html__('Form Submitted Data', 'domain-for-sale'),
            'show_more' => esc_html__('Show More', 'domain-for-sale'),
            'show_less' => esc_html__('Show Less', 'domain-for-sale'),
            'all' => esc_html__('All', 'domain-for-sale'),
            'of' => esc_html__('of', 'domain-for-sale'),
            'copied' => esc_html__('Copied!', 'domain-for-sale'),
            'no_offers_to_export' => esc_html__('No offers to export', 'domain-for-sale'),
            'no_offers_found' => esc_html__('No offers found.', 'domain-for-sale'),
            'congratulate_bidder' => __('Congratulate Bidder', 'domain-for-sale'),
            'send_purchase_link' => esc_html__('Invite to Buy via Escrow', 'domain-for-sale'),
            'payment_settings' => esc_html__('Configure your Escrow.com payment settings', 'domain-for-sale'),
        ];
    }

    /**
     * Localized strings for the Tools (Import/Export) admin UI.
     *
     * @return array
     */
    public static function tools(): array
    {
        return [
            'import_export' => esc_html__('Tools', 'domain-for-sale'),
            'import' => esc_html__('Import', 'domain-for-sale'),
            'export' => esc_html__('Export', 'domain-for-sale'),
            'import_domain' => esc_html__('Import Domain', 'domain-for-sale'),
            'import_listing' => esc_html__('Import Listing', 'domain-for-sale'),
            'import_settings' => esc_html__('Import Settings', 'domain-for-sale'),
            'export_domain' => esc_html__('Export Domain', 'domain-for-sale'),
            'export_listing' => esc_html__('Export Listing', 'domain-for-sale'),
            'export_settings' => esc_html__('Export Settings', 'domain-for-sale'),
            'drag_drop' => __('Drag & drop a file here, or click to select', 'domain-for-sale'),
            'supports_csv_xml' => esc_html__('Supports CSV, XML, and JSON', 'domain-for-sale'),
            'import_your_domains' => esc_html__('To import your Domains, please upload the .xml, .csv, and .json file here.', 'domain-for-sale'),
            'download_sample_csv' => esc_html__('Download sample csv file', 'domain-for-sale'),
            'import_your_listings' => esc_html__('To import your Domain Listing, please upload the .xml, .csv, and .json file here.', 'domain-for-sale'),
            'drag_drop_settings' => __('Drag & drop settings file or click to select', 'domain-for-sale'),
            'only_json_file_supported' => esc_html__('Only .json file supported', 'domain-for-sale'),
            'upload_settings' => esc_html__('Upload previously exported settings file (.json)', 'domain-for-sale'),
            'select_domain' => esc_html__('Select Domain', 'domain-for-sale'),
            'all' => esc_html__('All', 'domain-for-sale'),
            'selected_domain_included' => esc_html__('Selected domain will be included in the export.', 'domain-for-sale'),
            'all_domain_included' => esc_html__('All domain will be included in the export.', 'domain-for-sale'),
            'selected_listing_included' => esc_html__('Selected listing will be included in the export.', 'domain-for-sale'),
            'all_listing_included' => esc_html__('All listing will be included in the export.', 'domain-for-sale'),
            'select_file_type' => esc_html__('Select File Type', 'domain-for-sale'),
            'settings_export_info' => esc_html__('Simply click on “Export Settings” button to download your Domain For Sale settings in .json format', 'domain-for-sale'),
            'imported_successfully' => esc_html__('Imported successfully ✅', 'domain-for-sale'),
            'import_failed' => esc_html__('Import failed ❌', 'domain-for-sale'),
            'uploading' => esc_html__('Uploading...', 'domain-for-sale'),
            'drop_the_file_here' => esc_html__('Drop the file here...', 'domain-for-sale'),
            'some_domains_exist_notice' => esc_html__('Some domains with same slug already exist. What would you like to do?', 'domain-for-sale'),
            'some_listings_exist_notice' => esc_html__('Some listings with same slug already exist. What would you like to do?', 'domain-for-sale'),
            'ignore' => esc_html__('Ignore', 'domain-for-sale'),
            'keep_both' => esc_html__('Keep Both', 'domain-for-sale'),
            'replace' => esc_html__('Replace', 'domain-for-sale'),
            'importing' => esc_html__('Importing...', 'domain-for-sale'),
            'import_listings_info' => esc_html__('To import your Listing, please upload the .xml, .csv, and .json file here.', 'domain-for-sale'),
            'drop_json_file_here' => esc_html__('Drop JSON file here...', 'domain-for-sale'),
            'select_listing' => esc_html__('Select Listing', 'domain-for-sale'),
            'no_domain_found' => esc_html__('No Domain Found', 'domain-for-sale'),
            'no_listing_found' => esc_html__('No Listing Found', 'domain-for-sale'),
            'import_export_settings' => esc_html__('Import and Export Domains, Templates, Listings, and Settings.', 'domain-for-sale'),
            'see_docs' => esc_html__('See Docs', 'domain-for-sale'),

            // Templates became their own entity in 3.7.0 and have their own
            // import/export, so they need their own labels rather than
            // borrowing the domain ones.
            'import_template' => esc_html__('Import Templates', 'domain-for-sale'),
            'export_template' => esc_html__('Export Templates', 'domain-for-sale'),
            'select_template' => esc_html__('Select Template', 'domain-for-sale'),
            'no_template_found' => esc_html__('No Template Found', 'domain-for-sale'),
            'selected_template_included' => esc_html__('Selected template will be included in the export.', 'domain-for-sale'),
            'all_template_included' => esc_html__('All templates will be included in the export.', 'domain-for-sale'),
            'import_your_templates' => esc_html__('To import your Templates, please upload the .xml, .csv, and .json file here.', 'domain-for-sale'),
            'some_templates_exist_notice' => esc_html__('Some templates with the same slug already exist. What would you like to do?', 'domain-for-sale'),
        ];
    }
}
