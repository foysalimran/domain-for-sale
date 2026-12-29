<?php

/**
 * Standalone field-schema registry.
 *
 * Replaces the Codestar-style framework's section store. The plugin's config
 * classes register their field sections here, and the REST layer
 * (AbstractRestController and its SettingsRest/PostsRest subclasses) reads them
 * to build the schema served to the React admin. This keeps the
 * field definitions intact while removing the framework dependency.
 *
 * @package domain-for-sale
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\Schema;

if (! defined('ABSPATH')) {
    die;
}

class SchemaRegistry
{
    /**
     * Registered sections keyed by unique id (e.g. 'dfs-opt', 'dfs_layouts').
     *
     * @var array<string,array<int,array>>
     */
    public static $sections = array();

    /**
     * Register one section config under a unique key.
     *
     * @param string $id      The unique key the section belongs to.
     * @param array  $section The section config (title, icon, fields, …).
     * @return void
     */
    public static function createSection($id, $section)
    {
        self::$sections[$id][] = $section;
    }

    /**
     * Compatibility no-ops. The legacy framework used these to build its own
     * admin/metabox UI screens, which the React admin has fully replaced. They
     * are retained so existing config classes keep calling a stable API.
     */
    public static function createOptions($id, $args = array()) {}

    public static function createMetabox($id, $args = array()) {}
}
