<?php

/**
 * Update routine for 3.5.0.
 *
 * 3.5.0 — "Choose Template" (dfs_layout_preset) moved from the layouts blob
 * (`dfs_layouts`) into the options blob (`dfs_template_options`) so it lives
 * under Content Options (mirrors the Pro plugin's 3.5.0 migration).
 *
 * This copies each domain template's saved preset forward into the options
 * blob. The legacy `dfs_layouts['dfs_layout_preset']` value is intentionally
 * left untouched so the change is fully reversible and nothing is lost — every
 * reader (editor + front-end templates) also falls back to the legacy location,
 * so rendering keeps working whether or not this migration has run.
 *
 * @package domain-for-sale
 */

if (! defined('ABSPATH')) {
    die;
}

/**
 * Forward-copy each domain template's saved layout preset into the options blob.
 *
 * Idempotent: a preset already present in the options blob is left as-is, so the
 * routine is safe to re-run.
 *
 * @return void
 */
function domain_for_sale_migrate_layout_preset_3_5_0()
{
    $query = new \WP_Query(
        array(
            'post_type'      => 'dfs_template',
            'posts_per_page' => -1,
            'post_status'    => 'any',
            'fields'         => 'ids',
            'no_found_rows'  => true,
        )
    );

    foreach ($query->posts as $post_id) {
        $options = get_post_meta($post_id, 'dfs_template_options', true);
        if (! is_array($options)) {
            $options = array();
        }

        // Already migrated — leave it as-is (idempotent / re-run safe).
        if (isset($options['dfs_layout_preset']) && '' !== $options['dfs_layout_preset']) {
            continue;
        }

        $layouts = get_post_meta($post_id, 'dfs_layouts', true);
        $preset  = (is_array($layouts) && ! empty($layouts['dfs_layout_preset']))
            ? $layouts['dfs_layout_preset']
            : 'layout_01';

        $options['dfs_layout_preset'] = $preset;
        update_post_meta($post_id, 'dfs_template_options', $options);
    }
}

domain_for_sale_migrate_layout_preset_3_5_0();
