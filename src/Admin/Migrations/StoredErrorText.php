<?php

/**
 * Replace the placeholder address older versions stored in the form error text.
 *
 * Settings → Sales Forms → Messages & Errors → Form Error Description is shown
 * to a buyer whenever a submission fails. Its default used to end with a
 * hard-coded placeholder, "info@yourdomain.com"; the default has said
 * "{adminEmail}" since, but every site that saved its settings under an older
 * version kept the old text, so buyers were told to write to an address that
 * belongs to nobody.
 *
 * - A stored value equal to one of the old English defaults becomes the
 *   current default.
 * - Any other stored value that contains the placeholder address (customised
 *   or translated wording) keeps its wording; only the address becomes
 *   {adminEmail}.
 * - Anything else is left alone.
 *
 * Runs once (option flag), on every request until it has, so it does not wait
 * for WP-Cron or for an admin to visit. Idempotent: a second pass finds
 * nothing to change.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Migrations
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\Migrations;

if (! defined('ABSPATH')) {
    die;
}

final class StoredErrorText
{
    /** Option flag, so this runs once. */
    const FLAG = 'dfs_stored_error_text_v1';

    /** The placeholder address the old defaults carried. */
    const PLACEHOLDER = 'info@yourdomain.com';

    /**
     * The old defaults of `dfs-opt[dfs-error-description]`, as shipped.
     *
     * @var string[]
     */
    const OLD_DEFAULTS = array(
        'There might be an error with server instead please send us a direct message at: info@yourdomain.com',
        'There might me an error with server instead please send us a direct message at: info@yourdomain.com',
        'There might be an error with the server. Instead, please send us a direct message at: info@yourdomain.com',
    );

    /** The current default (see DomainForSaleForm, `dfs-error-description`). */
    const CURRENT_DEFAULT = 'There might be an error with server instead please send us a direct message at: {adminEmail}';

    /**
     * Fix the stored text, unless that has already happened.
     *
     * @return string|null What was done ('default', 'address', 'none'), or null when nothing was due.
     */
    public static function maybe_run(): ?string
    {
        if (get_option(self::FLAG)) {
            return null;
        }

        $options = get_option('dfs-opt');
        $result  = 'none';

        if (is_array($options) && isset($options['dfs-error-description']) && is_string($options['dfs-error-description'])) {
            $fixed = self::fix($options['dfs-error-description']);
            if ($fixed !== $options['dfs-error-description']) {
                $result                           = in_array(trim($options['dfs-error-description']), self::OLD_DEFAULTS, true) ? 'default' : 'address';
                $options['dfs-error-description'] = $fixed;
                update_option('dfs-opt', $options);
            }
        }

        update_option(self::FLAG, '1', false);

        return $result;
    }

    /**
     * The corrected text for one stored value.
     *
     * @param string $value Stored text.
     * @return string
     */
    public static function fix(string $value): string
    {
        if (in_array(trim($value), self::OLD_DEFAULTS, true)) {
            return __('There might be an error with server instead please send us a direct message at: {adminEmail}', 'domain-for-sale');
        }

        if (false !== stripos($value, self::PLACEHOLDER)) {
            return (string) str_ireplace(self::PLACEHOLDER, '{adminEmail}', $value);
        }

        return $value;
    }
}
