<?php
/**
 * Before/after test for the domain, template and listing save paths.
 *
 * Drives the admin REST routes (create, update, required and duplicate
 * checks, duplicate, bulk edit, bulk actions, trash, restore, delete,
 * replace-theme) and prints what each call returned and what it stored, as
 * JSON with every id the run created replaced by a placeholder. Run it before
 * and after a refactor of the save code and diff the two outputs: any
 * difference is a change in behaviour.
 *
 * Everything runs inside a transaction that is rolled back, with mail and
 * outbound HTTP blocked, so the site is left as it was.
 *
 *   wp eval-file tools/tests/post-store-parity.php
 *   (free edition: add --require=tools/tests/_free-only.php)
 *
 * @package domain-for-sale
 */

if (! defined('ABSPATH')) {
    exit;
}

$dfs_pro = class_exists('ThemeAtelier\\DomainForSalePro\\Admin\\Rest\\PostsRest');
$dfs_ns  = $dfs_pro ? 'domain-for-sale-pro/v1' : 'domain-for-sale/v1';

global $wpdb;
$wpdb->query('START TRANSACTION');
wp_cache_flush();

add_filter('pre_wp_mail', '__return_false');
add_filter('pre_http_request', static function () {
    return new WP_Error('blocked', 'Outbound HTTP is blocked in this test.');
}, 1);

$admin = get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1]);
wp_set_current_user((int) ($admin[0] ?? 0));

// Every post and term this run creates, in creation order, for the placeholders.
$dfs_new_posts = [];
$dfs_new_terms = [];
add_action('wp_insert_post', static function ($id, $post, $update) use (&$dfs_new_posts) {
    if (! $update && 'revision' !== $post->post_type && ! in_array((int) $id, $dfs_new_posts, true)) {
        $dfs_new_posts[] = (int) $id;
    }
}, 1, 3);
add_action('created_term', static function ($term_id) use (&$dfs_new_terms) {
    $dfs_new_terms[] = (int) $term_id;
}, 1);

$dfs_log = [];

$dfs_call = static function (string $label, string $method, string $path, array $body = [], array $query = []) use ($dfs_ns, &$dfs_log) {
    $request = new WP_REST_Request($method, '/' . $dfs_ns . $path);
    if ($body) {
        $request->set_header('content-type', 'application/json');
        $request->set_body(wp_json_encode($body));
    }
    if ($query) {
        $request->set_query_params($query);
    }
    $response = rest_do_request($request);
    $data     = $response->get_data();
    $dfs_log[] = ['step' => $label, 'status' => $response->get_status(), 'data' => $data];
    return is_array($data) ? $data : [];
};

$dfs_state = static function (int $id): array {
    $post = get_post($id);
    if (! $post) {
        return ['missing' => true];
    }
    $meta = [];
    foreach (get_post_meta($id) as $key => $values) {
        if (in_array($key, ['_edit_lock', '_edit_last'], true)) {
            continue;
        }
        $meta[$key] = array_map('maybe_unserialize', $values);
    }
    ksort($meta);
    $terms = wp_get_object_terms($id, 'domain_category', ['fields' => 'names']);
    return [
        'type'      => $post->post_type,
        'title'     => $post->post_title,
        'status'    => $post->post_status,
        'name'      => $post->post_name,
        'content'   => $post->post_content,
        'excerpt'   => $post->post_excerpt,
        'meta'      => $meta,
        'terms'     => is_wp_error($terms) ? [] : $terms,
        'preview'   => get_transient('dfs_preview_' . $id . '_' . get_current_user_id()) ?: null,
    ];
};

$name_a = 'zq-parity-alpha.test';
$name_b = 'zq-parity-bravo.test';

// Unknown type, missing name.
$dfs_call('create unknown type', 'POST', '/posts/nosuchtype', ['title' => 'x']);
$dfs_call('create domain without a name', 'POST', '/posts/domains', ['title' => 'x', 'options' => ['domain_name' => '  ']]);

// A domain with categories (one new by name), a pro-only method and a pro-only field.
$a = $dfs_call('create domain A', 'POST', '/posts/domains', [
    'status'  => 'publish',
    'slug'    => 'zq-parity-alpha',
    'options' => [
        'domain_name'           => $name_a,
        'asking_price'          => '777',
        'sale_method'           => 'bids',
        'enable_escrow_buy_now' => '1',
        'featured'              => '1',
        'domain_categories'     => ['ZqParity Cat One'],
        'listing_tagline'       => '<b>Short</b> and <script>x</script> clean',
    ],
]);
$id_a = (int) ($a['id'] ?? 0);

$dfs_call('create duplicate of A', 'POST', '/posts/domains', ['options' => ['domain_name' => strtoupper($name_a)]]);

$b = $dfs_call('create domain B (draft, title from name)', 'POST', '/posts/domains', [
    'status'  => 'bogus',
    'options' => ['domain_name' => $name_b, 'asking_price' => '888', 'sale_method' => 'offer'],
]);
$id_b = (int) ($b['id'] ?? 0);

// Updates.
$dfs_call('update A: title, draft, price, second category', 'PUT', '/posts/domains/' . $id_a, [
    'title'   => 'Alpha renamed',
    'status'  => 'draft',
    'options' => [
        'domain_name'       => $name_a,
        'asking_price'      => '779',
        'domain_categories' => ['ZqParity Cat One', 'ZqParity Cat Two'],
    ],
]);
$dfs_call('update A: status only', 'PUT', '/posts/domains/' . $id_a, ['status' => 'publish']);
$dfs_call('update B to the name of A', 'PUT', '/posts/domains/' . $id_b, ['options' => ['domain_name' => $name_a]]);
$dfs_call('update B with an empty name', 'PUT', '/posts/domains/' . $id_b, ['options' => ['domain_name' => '']]);
$dfs_call('update missing post', 'PUT', '/posts/domains/999999999', ['title' => 'x']);
$dfs_call('update A through the wrong type', 'PUT', '/posts/listing/' . $id_a, ['title' => 'x']);

// Templates and the single replace_theme rule.
$t1 = $dfs_call('create draft template asking for replace_theme', 'POST', '/posts/domain', [
    'title'   => 'Parity template one',
    'status'  => 'draft',
    'options' => ['dfs_apply_on' => 'replace_theme'],
]);
$id_t1 = (int) ($t1['id'] ?? 0);
$t2 = $dfs_call('create published template with replace_theme', 'POST', '/posts/domain', [
    'title'   => 'Parity template two',
    'status'  => 'publish',
    'options' => ['dfs_apply_on' => 'replace_theme', 'domain_name' => $name_a],
]);
$id_t2 = (int) ($t2['id'] ?? 0);
$dfs_call('unpublish template two', 'PUT', '/posts/domain/' . $id_t2, ['status' => 'draft']);
$dfs_call('set replace theme on draft template', 'POST', '/posts/domain/' . $id_t1 . '/set-replace-theme');
$dfs_call('publish template one', 'PUT', '/posts/domain/' . $id_t1, ['status' => 'publish']);
$dfs_call('set replace theme on template one', 'POST', '/posts/domain/' . $id_t1 . '/set-replace-theme');
$dfs_call('remove replace theme on template one', 'POST', '/posts/domain/' . $id_t1 . '/remove-replace-theme');
$dfs_call('set replace theme again', 'POST', '/posts/domain/' . $id_t1 . '/set-replace-theme');
$t3 = $dfs_call('duplicate template one', 'POST', '/posts/domain/' . $id_t1 . '/duplicate');

// A listing.
$l = $dfs_call('create listing', 'POST', '/posts/listing', ['title' => 'Parity listing', 'status' => 'publish', 'layouts' => ['nonsense_key' => 'x']]);
$id_l = (int) ($l['id'] ?? 0);

// Duplicate, bulk edit, bulk actions.
$c = $dfs_call('duplicate A', 'POST', '/posts/domains/' . $id_a . '/duplicate');
$id_c = (int) ($c['id'] ?? 0);
$dfs_call('duplicate missing', 'POST', '/posts/domains/999999999/duplicate');

$dfs_call('bulk edit: no fields', 'POST', '/posts/domains/bulk-edit', ['ids' => [$id_a, $id_b]]);
$dfs_call('bulk edit: not allowed field only', 'POST', '/posts/domains/bulk-edit', ['ids' => [$id_a], 'fields' => ['domain_name' => 'x.test']]);
$dfs_call('bulk edit listing type', 'POST', '/posts/listing/bulk-edit', ['ids' => [$id_l], 'fields' => ['asking_price' => '1']]);
$dfs_call('bulk edit: price and add category', 'POST', '/posts/domains/bulk-edit', [
    'ids'           => [$id_a, $id_b, $id_l, 999999999],
    'fields'        => ['asking_price' => '901', 'domain_categories' => ['ZqParity Cat Three'], 'domain_name' => 'ignored.test'],
    'taxonomy_mode' => 'add',
]);
$dfs_call('bulk edit: remove category', 'POST', '/posts/domains/bulk-edit', [
    'ids'           => [$id_a],
    'fields'        => ['domain_categories' => ['ZqParity Cat One']],
    'taxonomy_mode' => 'remove',
]);

$dfs_call('bulk draft', 'POST', '/posts/domains/bulk', ['action' => 'draft', 'ids' => [$id_a, $id_b, $id_l]]);
$dfs_call('bulk publish', 'POST', '/posts/domains/bulk', ['action' => 'publish', 'ids' => [$id_a]]);
$dfs_call('bulk duplicate', 'POST', '/posts/domains/bulk', ['action' => 'duplicate', 'ids' => [$id_b]]);
$dfs_call('bulk duplicate templates', 'POST', '/posts/domain/bulk', ['action' => 'duplicate', 'ids' => [$id_t1]]);
$dfs_call('bulk unknown action trashes', 'POST', '/posts/domains/bulk', ['action' => 'whatever', 'ids' => [$id_c]]);
$dfs_call('bulk restore', 'POST', '/posts/domains/bulk', ['action' => 'restore', 'ids' => [$id_c]]);
$dfs_call('bulk unknown type', 'POST', '/posts/nosuchtype/bulk', ['action' => 'trash', 'ids' => [$id_c]]);

// Trash, restore, delete.
$dfs_call('trash B', 'DELETE', '/posts/domains/' . $id_b);
$dfs_call('restore B', 'POST', '/posts/domains/' . $id_b . '/restore');
$dfs_call('restore through the wrong type', 'POST', '/posts/listing/' . $id_b . '/restore');
$dfs_call('trash C', 'DELETE', '/posts/domains/' . $id_c);
$dfs_call('delete trashed C', 'DELETE', '/posts/domains/' . $id_c);
$dfs_call('force delete listing', 'DELETE', '/posts/listing/' . $id_l, [], ['force' => '1']);
$dfs_call('delete missing', 'DELETE', '/posts/domains/999999999');

// What every created post holds at the end, plus the read view of A.
$dfs_call('get A', 'GET', '/posts/domains/' . $id_a);
$final = [];
foreach ($dfs_new_posts as $id) {
    $final[] = $dfs_state($id);
}
$replace_theme = get_posts([
    'post_type'      => 'dfs_template',
    'post_status'    => 'any',
    'posts_per_page' => -1,
    'fields'         => 'ids',
    'orderby'        => 'ID',
    'order'          => 'ASC',
    'meta_query'     => [[
        'key'     => 'dfs_template_options',
        'value'   => '"dfs_apply_on";s:13:"replace_theme"',
        'compare' => 'LIKE',
    ]],
]);

$out = [
    'edition'       => $dfs_pro ? 'pro' : 'free',
    'calls'         => $dfs_log,
    'posts'         => $final,
    'replace_theme' => array_map('intval', $replace_theme),
];

$wpdb->query('ROLLBACK');
wp_cache_flush();

// Placeholders: created posts #P1.., created terms #T1.., longest id first so
// 1234 is not rewritten inside 12345.
$map = [];
foreach ($dfs_new_posts as $i => $id) {
    $map[$id] = '#P' . ($i + 1);
}
foreach ($dfs_new_terms as $i => $id) {
    $map[$id] = '#T' . ($i + 1);
}
uksort($map, static function ($x, $y) {
    return strlen((string) $y) <=> strlen((string) $x);
});

$dfs_norm = static function ($value) use (&$dfs_norm, $map) {
    if (is_array($value)) {
        $clean = [];
        foreach ($value as $k => $v) {
            // Arrays keyed by post id (template choices) have int keys.
            $clean[(is_int($k) && ! isset($map[$k])) ? $k : $dfs_norm(is_int($k) ? $k : (string) $k)] = $dfs_norm($v);
        }
        return $clean;
    }
    if (is_int($value) && isset($map[$value])) {
        return $map[$value];
    }
    if (is_string($value)) {
        if (ctype_digit($value) && isset($map[(int) $value])) {
            return $map[(int) $value];
        }
        foreach ($map as $id => $tag) {
            $value = preg_replace('/(?<![0-9])' . $id . '(?![0-9])/', $tag, $value);
        }
        // Nonces and dates change between runs and say nothing about behaviour.
        $value = preg_replace('/(_wpnonce|nonce)=[0-9a-f]+/', '$1=NONCE', $value);
        $value = preg_replace('/\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}/', 'DATE', $value);
    }
    return $value;
};

echo wp_json_encode($dfs_norm($out), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
