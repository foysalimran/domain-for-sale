<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// Defaults to an array: a template with no contact rows saved stores
// an empty string, and foreach() over that warns on every render.
$contact_infos    = isset($template_options['contact_infos']) && is_array($template_options['contact_infos'])
    ? $template_options['contact_infos']
    : array();
?>
<div class="dfs__contact_info">
    <?php if ($contact_title) : ?>
        <div class="dfs__contact_info__title">
            <p><?php echo esc_attr($contact_title); ?></p>
        </div>
        <?php
    endif;
    foreach ($contact_infos as $contact) {
        $dfs_contact_info_label = isset($contact['contactinfos-label']) ? $contact['contactinfos-label'] : '';
        $dfs_contact_info_text = isset($contact['contactinfos-text']) ? $contact['contactinfos-text'] : '';
        if ($dfs_contact_info_text) {
        ?>
            <p><?php if ($dfs_contact_info_label) : ?><span class="dfs__contact_info__label"><?php echo esc_html($dfs_contact_info_label); ?></span> <?php endif; ?><?php echo esc_html($dfs_contact_info_text); ?></p>
    <?php }
    } ?>
</div>