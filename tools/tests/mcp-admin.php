<?php
/**
 * The "AI & MCP" settings routes (mcp/src/Admin_Rest.php): they load with
 * MCP off, report what MCP needs, save the two switches, and refuse anyone
 * but administrators. Run by tools/tests/mcp-admin.sh for each edition.
 *
 * Runs in a transaction that is rolled back.
 *
 * @package domain-for-sale
 */

if (! defined('ABSPATH')) {
    exit;
}

use ThemeAtelier\DomainForSaleMcp\Bootstrap;
use ThemeAtelier\DomainForSaleMcp\Helper;
use ThemeAtelier\DomainForSaleMcp\Host;

$pass = 0;
$fail = 0;
$t    = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        return;
    }
    $fail++;
    echo 'FAIL ', $label, '' !== $detail ? ' — ' . $detail : '', "\n";
};

$edition = Host::edition();
$pro     = $edition && 'pro' === $edition->edition();
echo 'edition: ', $edition ? $edition->edition() . ' ' . $edition->version() : 'none', "\n";

global $wpdb;
$wpdb->query('START TRANSACTION');
delete_option(Bootstrap::OPTION_ENABLED);
delete_option(Helper::OPTION_SHARE_CONTACT);
wp_cache_flush();
$http = 0;
add_filter('pre_http_request', static function () use (&$http) {
    $http++;
    return new WP_Error('blocked', 'blocked');
}, 1);

$req = static function (string $method, string $path, ?array $body = null) {
    $r = new WP_REST_Request($method, '/domain-for-sale/v1' . $path);
    if (null !== $body) {
        $r->set_header('Content-Type', 'application/json');
        $r->set_body(wp_json_encode($body));
    }
    $res = rest_do_request($r);
    return [$res->get_status(), $res->get_data()];
};
$autoload = static function (string $name) use ($wpdb): string {
    return (string) $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name));
};

$admin = (int) (get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1])[0] ?? 0);
wp_set_current_user($admin);

// ─── MCP off: the screen still works, nothing else loads ───────────────────
$t('MCP off by default', ! Bootstrap::enabled());
$t('off: no abilities', ! wp_get_ability('domain-for-sale/get-context'));
$routes = rest_get_server()->get_routes();
$t('off: settings route', isset($routes['/domain-for-sale/v1/admin/mcp']));
$t('off: no MCP server route', ! isset($routes['/domain-for-sale/mcp']));

[$code, $s] = $req('GET', '/admin/mcp');
$t('GET: 200', 200 === $code, (string) $code);
$t('GET: off, not ready', false === ($s['enabled'] ?? null) && false === ($s['ready'] ?? null));
$t('GET: contact not shared', false === ($s['share_contact'] ?? null));
$t('GET: edition', ($pro ? 'pro' : 'free') === ($s['edition'] ?? ''));
$t('GET: WordPress has the Abilities API', true === ($s['wordpress']['abilities_api'] ?? null) && '6.9' === ($s['wordpress']['needs'] ?? ''));
$t('GET: adapter active', 'active' === ($s['adapter']['state'] ?? ''), (string) ($s['adapter']['state'] ?? ''));
$t('GET: server address', rest_url('domain-for-sale/mcp') === ($s['server']['url'] ?? ''));
$t('GET: client name', 0 === strpos((string) ($s['server']['name'] ?? ''), 'dfs-'));
$names  = array_column((array) ($s['tools'] ?? []), 'name');
$writes = array_column(array_filter((array) ($s['tools'] ?? []), static function ($x) {
    return $x['write'];
}), 'name');
// Pro adds list-bids, set-bid-status and get-domain-report (src/Mcp).
$t('GET: tools listed', ($pro ? 25 : 21) === count($names), (string) count($names));
$t('GET: tool names as AI apps show them', in_array('domain-for-sale-list-domains', $names, true));
$t('GET: write tools marked', ($pro ? 9 : 7) === count($writes) && in_array('domain-for-sale-trash-items', $writes, true) && ! in_array('domain-for-sale-get-context', $writes, true), implode(',', $writes));
$t('GET: prompts listed', 4 === count($s['prompts'] ?? []));
$t('GET: app passwords url', false !== strpos((string) ($s['app_passwords']['url'] ?? ''), 'profile.php'));
$t('GET: current user', wp_get_current_user()->user_login === ($s['user'] ?? ''));

// ─── Switches ──────────────────────────────────────────────────────────────
[$code, $s] = $req('POST', '/admin/mcp', ['enabled' => true]);
$t('POST enabled: saved', 200 === $code && true === ($s['enabled'] ?? null) && 'yes' === get_option(Bootstrap::OPTION_ENABLED));
$t('POST enabled: now ready', true === ($s['ready'] ?? null));
$t('POST enabled: autoloaded (read on every request)', in_array($autoload(Bootstrap::OPTION_ENABLED), ['yes', 'on'], true), $autoload(Bootstrap::OPTION_ENABLED));
$t('POST enabled: contact untouched', 'no' === get_option(Helper::OPTION_SHARE_CONTACT, 'no'));
[$code, $s] = $req('POST', '/admin/mcp', ['share_contact' => true]);
$t('POST share: saved', 200 === $code && true === ($s['share_contact'] ?? null) && 'yes' === get_option(Helper::OPTION_SHARE_CONTACT));
$t('POST share: not autoloaded', in_array($autoload(Helper::OPTION_SHARE_CONTACT), ['no', 'off'], true), $autoload(Helper::OPTION_SHARE_CONTACT));
$t('POST share: still enabled', 'yes' === get_option(Bootstrap::OPTION_ENABLED));
[$code] = $req('POST', '/admin/mcp', ['share_contact' => false, 'enabled' => false]);
$t('POST both off', 200 === $code && 'no' === get_option(Helper::OPTION_SHARE_CONTACT) && 'no' === get_option(Bootstrap::OPTION_ENABLED));
[$code] = $req('POST', '/admin/mcp', []);
$t('POST nothing: 400', 400 === $code, (string) $code);
[$code] = $req('POST', '/admin/mcp', ['enabled' => 'maybe']);
$t('POST not a boolean: 400', 400 === $code, (string) $code);

add_filter('domain_for_sale_mcp_enabled', '__return_false', 99);
update_option(Bootstrap::OPTION_ENABLED, 'yes');
[, $s] = $req('GET', '/admin/mcp');
$t('filter keeps it off: forced off', 'off' === ($s['forced'] ?? '') && false === ($s['ready'] ?? null));
remove_filter('domain_for_sale_mcp_enabled', '__return_false', 99);
add_filter('domain_for_sale_mcp_enabled', '__return_true', 99);
update_option(Bootstrap::OPTION_ENABLED, 'no');
[, $s] = $req('GET', '/admin/mcp');
$t('filter keeps it on: forced on', 'on' === ($s['forced'] ?? ''));
remove_filter('domain_for_sale_mcp_enabled', '__return_true', 99);

[$code, $s] = $req('POST', '/admin/mcp/adapter');
$t('activate when active: 200, no change', 200 === $code && 'active' === ($s['adapter']['state'] ?? ''));

// ─── Permissions ───────────────────────────────────────────────────────────
$editor = wp_insert_user(['user_login' => 'zq_mcp_admin_ed', 'user_pass' => wp_generate_password(), 'role' => 'editor', 'user_email' => 'zq_mcp_admin_ed@example.invalid']);
wp_set_current_user((int) $editor);
add_filter('domain_for_sale_dashboard_capability', static function () {
    return 'edit_others_posts';
});
[$code] = $req('GET', '/admin/mcp');
$t('editor with dashboard access: GET refused', 403 === $code, (string) $code);
[$code] = $req('POST', '/admin/mcp', ['share_contact' => true]);
$t('editor: POST refused', 403 === $code && 'no' === get_option(Helper::OPTION_SHARE_CONTACT), (string) $code);
[$code] = $req('POST', '/admin/mcp/adapter');
$t('editor: activate refused', 403 === $code, (string) $code);
wp_set_current_user(0);
[$code] = $req('GET', '/admin/mcp');
$t('logged out: refused', 401 === $code, (string) $code);
wp_set_current_user($admin);

$t('no outbound HTTP', 0 === $http, (string) $http);
$wpdb->query('ROLLBACK');
wp_cache_flush();

echo "{$pass} passed, {$fail} failed\n";
