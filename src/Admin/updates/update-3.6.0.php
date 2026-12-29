<?php

/**
 * 3.6.0 — the release that reshapes how a domain is stored.
 *
 * The work itself lives in Migrations\Migration_3_6_0, which is also hooked
 * unconditionally from the plugin bootstrap. This file exists so the version
 * ladder in DBUpdates has a rung for 3.6.0; it deliberately does nothing on its
 * own beyond making sure the migration is queued for this request.
 *
 * Nothing runs inline here. The migration needs the `domains` post type and the
 * `domain_category` taxonomy to be registered before it writes anything — at
 * `plugins_loaded` neither exists, so category writes would be rejected as an
 * invalid taxonomy while the source blob was deleted regardless. It therefore
 * runs on `init` at priority 99, after both registrations.
 *
 * @package domain-for-sale
 */

use ThemeAtelier\DomainForSale\Admin\Migrations\Migration_3_6_0;

if (! defined('ABSPATH')) {
    die;
}

/**
 * Update version.
 */
update_option('domain_for_sale_version', '3.6.0');
update_option('domain_for_sale_db_version', '3.6.0');

// `maybe_run` is guarded by the migration flag and every pass inside it is
// idempotent, so registering this alongside the bootstrap's own hook runs the
// migration once, not twice.
add_action('init', array(Migration_3_6_0::class, 'maybe_run'), 99);
