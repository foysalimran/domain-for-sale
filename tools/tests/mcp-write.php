<?php
/**
 * MCP write tools: create and change domains, sale status, import, bulk
 * changes (Pro), categories, listings, trash and restore. Checks dry runs
 * save nothing, changes keep the other fields, duplicates are refused, the
 * free edition's Pro gate holds, and no tool sends mail or makes an HTTP
 * request. Run by tools/tests/mcp-write.sh for each edition.
 *
 * Everything runs inside a transaction that is rolled back.
 *
 * @package domain-for-sale
 */

if (! defined('ABSPATH')) {
    exit;
}

use ThemeAtelier\DomainForSaleMcp\Host;
use ThemeAtelier\DomainForSaleMcp\Writer;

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
if (! $edition) {
    echo "0 passed, 1 failed (no edition)\n";
    return;
}
$ed  = $edition->edition();
$pro = 'pro' === $ed;
echo "edition: {$ed} {$edition->version()}\n";

global $wpdb;
$wpdb->query('START TRANSACTION');
wp_cache_flush();
$mail = 0;
add_filter('pre_wp_mail', static function () use (&$mail) {
    $mail++;
    return false;
});
$http = 0;
add_filter('pre_http_request', static function ($pre, $args) use (&$http) {
    // The site's own cache purge on publish (mu-plugin, URLPURGE) is not ours.
    if ('URLPURGE' !== ($args['method'] ?? '')) {
        $http++;
    }
    return new WP_Error('blocked', 'Outbound HTTP is blocked in this test.');
}, 1, 2);

$admin = (int) (get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1])[0] ?? 0);
wp_set_current_user($admin);

$run = static function (string $tool, $input = null) {
    $ability = wp_get_ability('domain-for-sale/' . $tool);
    if (! $ability) {
        return new WP_Error('missing', "no ability {$tool}");
    }
    return $ability->execute($input);
};
$code = static function ($result): string {
    if (! is_wp_error($result)) {
        return '';
    }
    $data = json_decode($result->get_error_message(), true);
    return (string) ($data['error']['code'] ?? $result->get_error_code());
};
$err = static function ($result): string {
    return is_wp_error($result) ? $result->get_error_message() : '';
};
$type    = (string) Host::constant('Includes\DomainModel', 'POST_TYPE', 'domain_for_sale');
$count   = static function () use ($wpdb, $type): int {
    return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", $type));
};
$options = static function (int $id): array {
    return ThemeAtelier\DomainForSaleMcp\Tools\Domain_Tools::options($id);
};

// ─── Registry ──────────────────────────────────────────────────────────────
$writes = ['upsert-domain', 'set-sale-status', 'import-domains', 'upsert-category', 'upsert-listing', 'trash-items', 'restore-items'];
foreach ($writes as $name) {
    $ability = wp_get_ability('domain-for-sale/' . $name);
    $t("registered: {$name}", (bool) $ability);
    $ann = $ability ? (array) ($ability->get_meta()['annotations'] ?? []) : [];
    $t("{$name}: not read only", empty($ann['readonly']));
}
$t('bulk-update-domains only on Pro', $pro === (bool) wp_get_ability('domain-for-sale/bulk-update-domains'));
$trash_ann = (array) (wp_get_ability('domain-for-sale/trash-items')->get_meta()['annotations'] ?? []);
$t('trash-items: destructive', ! empty($trash_ann['destructive']));
$ctx   = $run('get-context');
$first = [];
foreach ((array) ($ctx['tools'] ?? []) as $tool) {
    if (! empty($tool['confirm_first'])) {
        $first[] = $tool['name'];
    }
}
$t('context: trash, import and sale status are confirm_first', ! array_diff(['domain-for-sale/trash-items', 'domain-for-sale/import-domains', 'domain-for-sale/set-sale-status'], $first), implode(',', $first));

// ─── upsert-domain ─────────────────────────────────────────────────────────
$before = $count();
$r      = $run('upsert-domain', ['domain' => 'zq-write-alpha.test', 'asking_price' => 4200, 'tagline' => 'Short and sharp', 'dry_run' => true]);
$t('create dry run: no post', is_array($r) && 'create' === ($r['action'] ?? '') && $before === $count(), $err($r));
$t('create dry run: lists changes', isset($r['changes']['asking_price'], $r['changes']['listing_tagline']));

$r = $run('upsert-domain', ['domain' => 'https://ZQ-Write-Alpha.test/', 'asking_price' => 4200, 'tagline' => 'Short and sharp', 'description' => '<p>Brandable.</p><script>x</script>']);
$a = (int) ($r['domain']['id'] ?? 0);
$t('create: saved', $a > 0 && 'create' === ($r['action'] ?? ''), $err($r));
$t('create: draft by default', 'draft' === get_post_status($a));
$o = $a ? $options($a) : [];
$t('create: name cleaned', 'zq-write-alpha.test' === ($o['domain_name'] ?? ''), (string) ($o['domain_name'] ?? ''));
$t('create: price stored as a number', 4200 === (int) ($o['asking_price'] ?? 0));
$t('create: tagline stored', 'Short and sharp' === ($o['listing_tagline'] ?? ''));
$t('create: description sanitized', false === strpos((string) ($o['domain_description'] ?? ''), '<script'));
$t('create: defaults filled in', array_key_exists('sale_method', $o) && array_key_exists('minimum_offer', $o));

$r = $run('upsert-domain', ['domain_id' => $a, 'reduced_price' => 3900]);
$o = $options($a);
$t('update: saved', is_array($r) && 'update' === ($r['action'] ?? ''), $err($r));
$t('update: other fields kept', 4200 === (int) ($o['asking_price'] ?? 0) && 'Short and sharp' === ($o['listing_tagline'] ?? '') && 3900 === (int) ($o['reduced_price'] ?? 0));
$t('update: still a draft', 'draft' === get_post_status($a));
$t('update: only the change reported', ['reduced_price'] === array_keys($r['changes'] ?? []), wp_json_encode($r['changes'] ?? null));

$r = $run('upsert-domain', ['domain_id' => $a, 'reduced_price' => 3900]);
$t('update with no change: action none', 'none' === ($r['action'] ?? ''), wp_json_encode($r));

$r = $run('upsert-domain', ['domain_id' => $a, 'asking_price' => 1, 'dry_run' => true]);
$t('update dry run: nothing saved', 4200 === (int) ($options($a)['asking_price'] ?? 0) && isset($r['changes']['asking_price']));

$r = $run('upsert-domain', ['domain' => 'zq-write-alpha.test']);
$t('duplicate name: conflict', 'conflict' === $code($r), $code($r));
$data = is_wp_error($r) ? json_decode($r->get_error_message(), true) : [];
$t('duplicate name: existing id given', $a === (int) ($data['error']['details']['existing_id'] ?? 0));

$t('bad name: invalid_param', 'invalid_param' === $code($run('upsert-domain', ['domain' => 'not a domain'])));
$t('no name, no id: invalid_param', 'invalid_param' === $code($run('upsert-domain', ['asking_price' => 5])));
$t('unknown field: invalid_param', 'invalid_param' === $code($run('upsert-domain', ['domain_id' => $a, 'values' => ['zq_no_such_field' => 1]])));
$t('negative price: invalid_param', 'invalid_param' === $code($run('upsert-domain', ['domain_id' => $a, 'asking_price' => -5])));
$t('bad sale method: invalid_param', 'invalid_param' === $code($run('upsert-domain', ['domain_id' => $a, 'sale_method' => 'zq_nope'])));
$t('named and values twice: invalid_param', 'invalid_param' === $code($run('upsert-domain', ['domain_id' => $a, 'asking_price' => 5, 'values' => ['asking_price' => 6]])));
$t('missing id: not_found', 'not_found' === $code($run('upsert-domain', ['domain_id' => 999999999, 'asking_price' => 5])));
$t('bad status: invalid_param', 'invalid_param' === $code($run('upsert-domain', ['domain_id' => $a, 'status' => 'trash'])));
$t('unknown category: invalid_param', 'invalid_param' === $code($run('upsert-domain', ['domain_id' => $a, 'categories' => ['Zq No Such Category']])));

if ($pro) {
    $r = $run('upsert-domain', ['domain_id' => $a, 'sale_method' => 'accepting_bids']);
    $t('pro: auction allowed', is_array($r) && 'accepting_bids' === ($options($a)['sale_method'] ?? ''), $err($r));
    $run('upsert-domain', ['domain_id' => $a, 'sale_method' => 'fixed_price']);
} else {
    $t('free: auction is pro_only', 'pro_only' === $code($run('upsert-domain', ['domain_id' => $a, 'sale_method' => 'accepting_bids'])));
    $t('free: Pro field is pro_only', 'pro_only' === $code($run('upsert-domain', ['domain_id' => $a, 'values' => ['enable_escrow_buy_now' => true]])));
}

// ─── upsert-category ───────────────────────────────────────────────────────
$r = $run('upsert-category', ['name' => 'Zq Write Category', 'dry_run' => true]);
$t('category dry run: not created', is_array($r) && ! term_exists('Zq Write Category', 'domain_category'), $err($r));
$r   = $run('upsert-category', ['name' => 'Zq Write Category', 'description' => 'Short names']);
$cat = (int) ($r['category']['id'] ?? $r['term_id'] ?? 0);
if (! $cat) {
    $term = term_exists('Zq Write Category', 'domain_category');
    $cat  = (int) ($term['term_id'] ?? 0);
}
$t('category: created', $cat > 0, wp_json_encode($r));
$t('category: duplicate is conflict', 'conflict' === $code($run('upsert-category', ['name' => 'Zq Write Category'])));
$r = $run('upsert-category', ['term_id' => $cat, 'description' => 'Short, brandable names']);
$t('category: updated', is_array($r) && 'Short, brandable names' === get_term($cat)->description, $err($r));
$t('category: own parent refused', 'invalid_param' === $code($run('upsert-category', ['term_id' => $cat, 'parent' => $cat])));

$r = $run('upsert-domain', ['domain_id' => $a, 'categories' => ['Zq Write Category']]);
$cats = wp_get_object_terms($a, 'domain_category', ['fields' => 'ids']);
$t('domain: category set by name', is_array($r) && [$cat] === array_map('intval', (array) $cats), $err($r));
$run('upsert-domain', ['domain_id' => $a, 'asking_price' => 4300]);
$cats = wp_get_object_terms($a, 'domain_category', ['fields' => 'ids']);
$t('domain: category kept when not sent', [$cat] === array_map('intval', (array) $cats));

// ─── set-sale-status ───────────────────────────────────────────────────────
$r = $run('set-sale-status', ['domain_id' => $a, 'sale_status' => 'sold', 'dry_run' => true]);
$t('sold dry run: not saved', is_array($r) && 'sold' !== ($options($a)['sale_status'] ?? ''), $err($r));
$r = $run('set-sale-status', ['domain' => 'zq-write-alpha.test', 'sale_status' => 'sold']);
$o = $options($a);
$t('sold: saved', is_array($r) && 'sold' === ($o['sale_status'] ?? ''), $err($r));
$t('sold: date is today', wp_date('Y-m-d') === ($o['sold_date'] ?? ''), (string) ($o['sold_date'] ?? ''));
$t('sold: price kept', 4300 === (int) ($o['asking_price'] ?? 0));
$t('sold_date without sold: invalid_param', 'invalid_param' === $code($run('set-sale-status', ['domain_id' => $a, 'sale_status' => 'available', 'sold_date' => '2026-01-01'])));
$t('bad sold date: invalid_param', 'invalid_param' === $code($run('set-sale-status', ['domain_id' => $a, 'sale_status' => 'sold', 'sold_date' => '2026-13-40'])));
$t('bad sale status: invalid_param', 'invalid_param' === $code($run('set-sale-status', ['domain_id' => $a, 'sale_status' => 'zq_gone'])));
$r = $run('set-sale-status', ['domain_id' => $a, 'sale_status' => 'available']);
$t('available again', is_array($r) && 'available' === ($options($a)['sale_status'] ?? ''), $err($r));

// ─── import-domains ────────────────────────────────────────────────────────
$text   = "# my list\nzq-import-one.test, \$1200\nzq-import-two.test\nzq-write-alpha.test 99\nnot a domain\nzq-import-one.test 5\n";
$before = $count();
$r      = $run('import-domains', ['text' => $text, 'category' => $cat]);
$t('import: dry run by default', is_array($r) && true === ($r['dry_run'] ?? null) && $before === $count(), $err($r));
$t('import: 2 to create', 2 === ($r['counts']['create'] ?? 0), wp_json_encode($r['counts'] ?? null));
$reasons = array_column((array) ($r['skipped'] ?? []), 'reason', 'domain');
$t('import: existing skipped', 'already exists' === ($reasons['zq-write-alpha.test'] ?? ''));
$t('import: twice skipped', 'twice in the list' === ($reasons['zq-import-one.test'] ?? ''));
$t('import: bad line skipped, whole line shown', 'not a domain name' === ($reasons['not a domain'] ?? ''));
$would = array_column((array) ($r['would_create'] ?? []), null, 'domain');
$t('import: price means fixed price', 'fixed_price' === ($would['zq-import-one.test']['sale_method'] ?? '') && 1200 === (int) ($would['zq-import-one.test']['price'] ?? 0));
$t('import: no price means offers', 'make_offer' === ($would['zq-import-two.test']['sale_method'] ?? ''));

$r = $run('import-domains', ['text' => $text, 'category' => $cat, 'dry_run' => false]);
$t('import: created 2', is_array($r) && 2 === count($r['created'] ?? []) && $before + 2 === $count(), $err($r));
$ids = array_column((array) ($r['created'] ?? []), 'id', 'domain');
$one = (int) ($ids['zq-import-one.test'] ?? 0);
$two = (int) ($ids['zq-import-two.test'] ?? 0);
$t('import: drafts', 'draft' === get_post_status($one) && 'draft' === get_post_status($two));
$t('import: category set', [$cat] === array_map('intval', (array) wp_get_object_terms($one, 'domain_category', ['fields' => 'ids'])));
$t('import: price stored', 1200 === (int) ($options($one)['asking_price'] ?? 0));
$r = $run('import-domains', ['text' => $text, 'dry_run' => false]);
$t('import again: nothing new', is_array($r) && 0 === ($r['counts']['create'] ?? -1) && $before + 2 === $count());
$t('import: over 100 refused', in_array($code($run('import-domains', ['items' => array_fill(0, 101, ['domain' => 'zq-x.test'])])), ['too_many', 'invalid_param'], true));
$t('import: nothing sent', 'invalid_param' === $code($run('import-domains', [])));
if (! $pro) {
    $r = $run('import-domains', ['items' => [['domain' => 'zq-import-bid.test', 'sale_method' => 'accepting_bids']]]);
    $t('free import: auction skipped', 1 === ($r['counts']['skipped'] ?? 0) && 0 === ($r['counts']['create'] ?? -1), wp_json_encode($r));
}

// ─── bulk-update-domains ───────────────────────────────────────────────────
if ($pro) {
    $r = $run('bulk-update-domains', ['domain_ids' => [$one, $two], 'set' => ['minimum_offer' => 300], 'status' => 'publish']);
    $t('bulk: dry run by default', is_array($r) && true === ($r['dry_run'] ?? null) && 'draft' === get_post_status($one), $err($r));
    $t('bulk: 2 changing', 2 === ($r['counts']['changing'] ?? 0));
    $r = $run('bulk-update-domains', ['domain_ids' => [$one, $two, 999999999], 'set' => ['minimum_offer' => 300], 'remove_categories' => [$cat], 'status' => 'publish', 'dry_run' => false]);
    $t('bulk: saved', is_array($r) && 300 === (int) ($options($one)['minimum_offer'] ?? 0) && 300 === (int) ($options($two)['minimum_offer'] ?? 0), $err($r));
    $t('bulk: other fields kept', 1200 === (int) ($options($one)['asking_price'] ?? 0));
    $t('bulk: published', 'publish' === get_post_status($one) && 'publish' === get_post_status($two));
    $t('bulk: category removed', [] === (array) wp_get_object_terms($one, 'domain_category', ['fields' => 'ids']));
    $t('bulk: missing id skipped', 1 === ($r['counts']['skipped'] ?? 0));
    $t('bulk: field outside the list refused', 'invalid_param' === $code($run('bulk-update-domains', ['domain_ids' => [$one], 'set' => ['domain_name' => 'x.test']])));
    $t('bulk: over 100 refused', in_array($code($run('bulk-update-domains', ['domain_ids' => range(1, 101), 'set' => ['featured' => true]])), ['too_many', 'invalid_param'], true));
    $t('bulk: nothing to change', 'invalid_param' === $code($run('bulk-update-domains', ['domain_ids' => [$one]])));
}

// ─── upsert-listing ────────────────────────────────────────────────────────
$switch = '';
foreach (Writer::fields('listing', 'options') as $fid => $field) {
    if (in_array($field['type'], ['switcher', 'checkbox'], true) && '' === $field['parent'] && ! in_array($fid, $edition->locked_fields('listing'), true)) {
        $switch = $fid;
        break;
    }
}
$t('listing: a switch field to test with', '' !== $switch);
$r = $run('upsert-listing', ['title' => 'Zq Write Listing', 'dry_run' => true]);
$t('listing dry run: not created', is_array($r) && 'create' === ($r['action'] ?? ''), $err($r));
$r  = $run('upsert-listing', ['title' => 'Zq Write Listing', 'options' => [$switch => false]]);
$li = (int) ($r['listing']['id'] ?? 0);
$t('listing: created', $li > 0, $err($r));
$t('listing: shortcode', '[domain_listing id="' . $li . '"]' === ($r['shortcode'] ?? ''));
$stored = get_post_meta($li, 'listing_template_options', true);
$t('listing: option saved', is_array($stored) && array_key_exists($switch, $stored) && ! $stored[$switch], wp_json_encode($stored[$switch] ?? null));
$t('listing: layouts stored as the editor does (an array of its defaults)', is_array(get_post_meta($li, 'listing_layouts', true)) && count(get_post_meta($li, 'listing_layouts', true)) === count(Writer::fields('listing', 'layouts')));
$count_keys = is_array($stored) ? count($stored) : 0;
$r = $run('upsert-listing', ['listing_id' => $li, 'options' => [$switch => true]]);
$stored = get_post_meta($li, 'listing_template_options', true);
$t('listing: updated, other options kept', is_array($r) && ! empty($stored[$switch]) && count($stored) === $count_keys, $err($r));
$t('listing: unknown option refused', 'invalid_param' === $code($run('upsert-listing', ['listing_id' => $li, 'options' => ['zq_no_such' => 1]])));
if (! $pro) {
    $t('free listing: Pro option is pro_only', 'pro_only' === $code($run('upsert-listing', ['listing_id' => $li, 'options' => ['show_result_count' => true]])));
}

// ─── trash-items / restore-items ───────────────────────────────────────────
$run('upsert-domain', ['domain_id' => $a, 'status' => 'publish']);
$r = $run('trash-items', ['items' => [['type' => 'domain', 'id' => $a], ['type' => 'listing', 'id' => $li]]]);
$t('trash: dry run by default', is_array($r) && true === ($r['dry_run'] ?? null) && 'publish' === get_post_status($a), $err($r));
$r = $run('trash-items', ['items' => [['type' => 'domain', 'id' => $a], ['type' => 'listing', 'id' => $li], ['type' => 'domain', 'id' => $li]], 'dry_run' => false]);
$t('trash: moved', is_array($r) && 'trash' === get_post_status($a) && 'trash' === get_post_status($li), $err($r));
$t('trash: wrong type skipped', 1 === ($r['counts']['skipped'] ?? 0));
$r = $run('trash-items', ['items' => [['type' => 'domain', 'id' => $a]], 'dry_run' => false]);
$t('trash again: skipped, not deleted', is_array($r) && 1 === ($r['counts']['skipped'] ?? 0) && get_post($a) && 'trash' === get_post_status($a));
$t('trash: over 100 refused', in_array($code($run('trash-items', ['items' => array_fill(0, 101, ['type' => 'domain', 'id' => $a])])), ['too_many', 'invalid_param'], true));

$r = $run('restore-items', ['items' => [['type' => 'domain', 'id' => $a]], 'dry_run' => true]);
$t('restore dry run: still in trash', is_array($r) && 'trash' === get_post_status($a));
$r = $run('restore-items', ['items' => [['type' => 'domain', 'id' => $a], ['type' => 'listing', 'id' => $li]]]);
$restored = (string) get_post_status($a);
$t('restore: back', is_array($r) && 'trash' !== $restored && 'trash' !== get_post_status($li), $err($r));
$t('restore: reports the status it came back as', $restored === ($r['items'][0]['status'] ?? ''), $restored);
$t('restore: fields kept', 4300 === (int) ($options($a)['asking_price'] ?? 0));
echo "(restored domain came back as: {$restored})\n";

// ─── Permissions ───────────────────────────────────────────────────────────
$sub = wp_insert_user(['user_login' => 'zq_write_sub', 'user_pass' => wp_generate_password(), 'role' => 'subscriber', 'user_email' => 'zq_write_sub@example.invalid']);
wp_set_current_user((int) $sub);
foreach (['upsert-domain' => ['domain' => 'zq-sub.test'], 'trash-items' => ['items' => [['type' => 'domain', 'id' => $one]], 'dry_run' => false], 'upsert-category' => ['name' => 'Zq Sub Cat']] as $tool => $input) {
    $r = $run($tool, $input);
    $t("subscriber refused: {$tool}", is_wp_error($r));
}
$t('subscriber: nothing changed', 'trash' !== get_post_status($one) && ! term_exists('Zq Sub Cat', 'domain_category'));
wp_set_current_user($admin);

$t('no mail sent', 0 === $mail, (string) $mail);
$t('no outbound HTTP', 0 === $http, (string) $http);

$wpdb->query('ROLLBACK');
wp_cache_flush();
$t('rolled back', ! get_post($a) && ! term_exists('Zq Write Category', 'domain_category'));

echo "{$pass} passed, {$fail} failed\n";
