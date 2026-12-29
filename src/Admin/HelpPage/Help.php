<?php

namespace ThemeAtelier\DomainForSale\Admin\HelpPage;

if (! defined('ABSPATH')) {
    exit;
}

class Help
{

    protected static $_instance = null;

    protected static $plugins = array(
        'greet-bubble'              => 'greet-bubble.php',
        'domain-for-sale'           => 'domain-for-sale.php',
        'ask-faq'                   => 'ask-faq.php',
        'attentive-security'        => 'attentive-security.php',
        'better-chat-support'       => 'messenger-chat-support.php',
        'bizreview'                 => 'bizreview.php',
        'booklet-booking-system'    => 'booklet.php',
        'skype-chat'                => 'skype-chat.php',
        'chat-help'                 => 'chat-whatsapp.php',
        'chat-telegram'             => 'telegram-chat.php',
        'chat-viber'                => 'chat-viber-lite.php',
        'click-to-dial'             => 'click-to-dial.php',
        'click-to-mail'             => 'click-to-mail.php',
        'darkify'                   => 'darkify.php',
        'eventful-for-elementor'    => 'eventful-for-elementor.php',
        'postify'                   => 'postify.php',
        'idonate'                   => 'idonate.php',
    );

    public $pages = array(
        'dfs-help',
    );

    protected static $not_show_plugin_list = array('domain-for-sale', 'chat-viber', 'chat-telegram', 'click-to-dial', 'chat-skype', 'click-to-mail', 'ask-faq,', 'attentive-security', 'booklet-booking-system', 'postify', 'ask-faq', 'idonate', 'bizreview');

    public function __construct()
    {
        add_action('dfs_recommended_page_menu', array($this, 'help_admin_menu'), 80);
        add_action('rest_api_init', array($this, 'register_rest_routes'));
    }

    public static function instance()
    {
        if (is_null(self::$_instance)) {
            self::$_instance = new self();
        }

        return self::$_instance;
    }

    public function help_admin_menu()
    {
        add_submenu_page(
            'domain-for-sale',
            __('Get Help', 'domain-for-sale'),
            __('Get Help', 'domain-for-sale'),
            'manage_options',
            'domain-for-sale#/help',
            array($this, 'help_page_callback')
        );
    }

    public function help_page_callback()
    {
        echo '<div id="domain_for_sale_offers">' . \ThemeAtelier\DomainForSale\Admin\Assets::pre_react_html() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre_react_html() returns trusted static markup with all dynamic values already escaped.
    }

    public function register_rest_routes()
    {
        register_rest_route('domain-for-sale/v1', '/help/recommended-plugins', array(
            'methods'             => 'GET',
            'callback'            => array($this, 'get_recommended_plugins'),
            'permission_callback' => function () {
                return current_user_can('manage_options');
            },
        ));

        register_rest_route('domain-for-sale/v1', '/help/install-plugin', array(
            'methods'             => 'POST',
            'callback'            => array($this, 'install_plugin'),
            'permission_callback' => function () {
                return current_user_can('install_plugins');
            },
        ));

        register_rest_route('domain-for-sale/v1', '/help/activate-plugin', array(
            'methods'             => 'POST',
            'callback'            => array($this, 'activate_plugin_handler'),
            'permission_callback' => function () {
                return current_user_can('activate_plugins');
            },
        ));
    }

    public function install_plugin(\WP_REST_Request $request)
    {
        $slug = sanitize_key($request->get_param('slug'));
        if (! $slug) {
            return new \WP_REST_Response(array('success' => false, 'message' => __('Invalid plugin slug.', 'domain-for-sale')), 400);
        }

        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';

        $api = plugins_api('plugin_information', array('slug' => $slug, 'fields' => array('sections' => false)));
        if (is_wp_error($api)) {
            return new \WP_REST_Response(array('success' => false, 'message' => $api->get_error_message()), 400);
        }

        $skin     = new \WP_Ajax_Upgrader_Skin();
        $upgrader = new \Plugin_Upgrader($skin);
        $result   = $upgrader->install($api->download_link);

        if (is_wp_error($result)) {
            return new \WP_REST_Response(array('success' => false, 'message' => $result->get_error_message()), 400);
        }

        if (false === $result) {
            return new \WP_REST_Response(array('success' => false, 'message' => $skin->get_error_messages()), 400);
        }

        return new \WP_REST_Response(array('success' => true), 200);
    }

    public function activate_plugin_handler(\WP_REST_Request $request)
    {
        $slug = sanitize_key($request->get_param('slug'));
        if (! $slug) {
            return new \WP_REST_Response(array('success' => false, 'message' => __('Invalid plugin slug.', 'domain-for-sale')), 400);
        }

        if (isset(self::$plugins[$slug])) {
            $plugin_file = $slug . '/' . self::$plugins[$slug];
        } else {
            $plugin_file = $slug . '/' . $slug . '.php';
        }

        if (! file_exists(WP_PLUGIN_DIR . '/' . $plugin_file)) {
            return new \WP_REST_Response(array('success' => false, 'message' => __('Plugin file not found.', 'domain-for-sale')), 400);
        }

        $result = activate_plugin($plugin_file);
        if (is_wp_error($result)) {
            return new \WP_REST_Response(array('success' => false, 'message' => $result->get_error_message()), 400);
        }

        return new \WP_REST_Response(array('success' => true), 200);
    }

    /**
     * Best available icon URL for one WordPress.org plugin result.
     *
     * The API returns `icons` as a map keyed by rendition — `svg` when the
     * plugin ships a vector, then `2x`/`1x` bitmaps, with `default` being the
     * directory's generic fallback. Preferred in that order; anything that is
     * not an https URL on WordPress.org's own asset host is dropped rather
     * than rendered, so a malformed API response cannot point an <img> at an
     * arbitrary third-party host.
     *
     * @param object $pl One entry from the query_plugins response.
     * @return string Icon URL, or '' when none is usable.
     */
    protected static function pick_icon($pl)
    {
        $icons = isset($pl->icons) ? (array) $pl->icons : array();

        foreach (array('svg', '2x', '1x', 'default') as $size) {
            if (empty($icons[$size]) || ! is_string($icons[$size])) {
                continue;
            }

            $url  = $icons[$size];
            $host = wp_parse_url($url, PHP_URL_HOST);

            if ('https' !== wp_parse_url($url, PHP_URL_SCHEME) || ! is_string($host)) {
                continue;
            }

            // substr rather than str_ends_with(): the plugin header declares
            // PHP 7.4 support, and str_ends_with() landed in 8.0.
            foreach (array('w.org', 'wordpress.org') as $allowed) {
                if ($host === $allowed || substr($host, - (strlen($allowed) + 1)) === '.' . $allowed) {
                    return esc_url_raw($url);
                }
            }
        }

        return '';
    }

    public function get_recommended_plugins()
    {
        $plugins_arr = get_transient('themeatelier_plugins_v2');
        if (false === $plugins_arr) {
            $args    = (object) array(
                'author'   => 'themeatelier',
                'per_page' => '120',
                'page'     => '1',
                'fields'   => array(
                    'slug'              => true,
                    'name'              => true,
                    'version'           => true,
                    'downloaded'        => true,
                    'active_installs'   => true,
                    'last_updated'      => true,
                    'rating'            => true,
                    'num_ratings'       => true,
                    'short_description' => true,
                    'author'            => true,
                    'icons'             => true,
                ),
            );
            $request = array(
                'action'  => 'query_plugins',
                'timeout' => 30,
                'request' => serialize($args),
            );
            $url      = 'https://api.wordpress.org/plugins/info/1.0/';
            $response = wp_remote_post($url, array('body' => $request));

            if (! is_wp_error($response)) {
                $plugins_arr = array();
                // Only stdClass is allowed (the WordPress.org API's own response
                // shape); blocks PHP object-injection via other classes.
                $plugins     = unserialize($response['body'], array('allowed_classes' => array('stdClass'))); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize

                if (isset($plugins->plugins) && (count($plugins->plugins) > 0)) {
                    foreach ($plugins->plugins as $pl) {
                        if (! in_array($pl->slug, self::$not_show_plugin_list, true)) {
                            $plugins_arr[] = array(
                                'slug'              => $pl->slug,
                                'name'              => html_entity_decode($pl->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                                'version'           => $pl->version,
                                'downloaded'        => $pl->downloaded,
                                'active_installs'   => $pl->active_installs,
                                'last_updated'      => strtotime($pl->last_updated),
                                'rating'            => $pl->rating,
                                'num_ratings'       => $pl->num_ratings,
                                'short_description' => html_entity_decode($pl->short_description, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                                'icon'              => self::pick_icon($pl),
                            );
                        }
                    }
                }

                set_transient('themeatelier_plugins_v2', $plugins_arr, 24 * HOUR_IN_SECONDS);
            }
        }

        if (! is_array($plugins_arr) || count($plugins_arr) === 0) {
            return new \WP_REST_Response([], 200);
        }

        array_multisort(array_column($plugins_arr, 'active_installs'), SORT_DESC, $plugins_arr);

        $result = array();
        foreach ($plugins_arr as $plugin) {
            $plugin_slug = $plugin['slug'];
            if (isset(self::$plugins[$plugin_slug])) {
                $plugin_file = self::$plugins[$plugin_slug];
            } else {
                $plugin_file = $plugin_slug . '.php';
            }

            $is_installed = file_exists(WP_PLUGIN_DIR . '/' . $plugin_slug . '/' . $plugin_file);
            $is_active    = $is_installed && is_plugin_active($plugin_slug . '/' . $plugin_file);

            $result[] = array(
                'slug'              => $plugin_slug,
                'name'              => html_entity_decode($plugin['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'version'           => $plugin['version'],
                'active_installs'   => $plugin['active_installs'],
                'rating'            => $plugin['rating'],
                'num_ratings'       => $plugin['num_ratings'],
                'short_description' => html_entity_decode($plugin['short_description'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                // The plugin's own icon from ps.w.org — the same directory assets
                // core's plugin-install screen renders. Only entries the API gave
                // no icon for fall back to the bundled placeholder.
                'icon'              => ! empty($plugin['icon']) ? $plugin['icon'] : DOMAIN_FOR_SALE_ADMIN . '/HelpPage/assets/images/plugin-placeholder.svg',
                'is_installed'      => $is_installed,
                'is_active'         => $is_active,
                'install_url'       => wp_nonce_url(self_admin_url('update.php?action=install-plugin&plugin=' . $plugin_slug), 'install-plugin_' . $plugin_slug),
                'activate_url'      => $is_installed ? wp_nonce_url(admin_url('plugins.php?action=activate&plugin=' . $plugin_slug . '/' . $plugin_file), 'activate-plugin_' . $plugin_slug . '/' . $plugin_file) : '',
                'details_url'       => network_admin_url('plugin-install.php?tab=plugin-information&plugin=' . $plugin_slug . '&TB_iframe=true&width=600&height=550'),
            );
        }

        return new \WP_REST_Response($result, 200);
    }
}
