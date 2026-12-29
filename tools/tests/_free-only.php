<?php
/**
 * Loaded with --require: run Domain For Sale (free) as if Pro were inactive.
 *
 * @package domain-for-sale
 */

WP_CLI::add_wp_hook('option_active_plugins', static function ($plugins) {
    $plugins = array_values(array_diff((array) $plugins, ['domain-for-sale-pro/domain-for-sale-pro.php']));
    if (! in_array('domain-for-sale/domain-for-sale.php', $plugins, true)) {
        $plugins[] = 'domain-for-sale/domain-for-sale.php';
    }
    return $plugins;
});
