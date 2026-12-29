<?php

/**
 * Import/Export REST controller for the React admin SPA.
 *
 * Migrated from admin-ajax to the plugin's REST namespace
 * (domain-for-sale/v1/tools/*) so the whole admin talks to one API surface.
 * The CSV/XML/JSON parsing and conflict-handling logic is unchanged — only the
 * transport wrapper differs (REST request/response instead of $_POST/$_FILES +
 * wp_send_json_*). File-streaming exports echo their payload and exit, which is
 * the standard pattern for binary REST downloads.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/src/Admin
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\Rest;

use ThemeAtelier\DomainForSale\Admin\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Admin\ImportExport\ColumnMap;
use ThemeAtelier\DomainForSale\Admin\ImportExport\Columns;
use ThemeAtelier\DomainForSale\Admin\ImportExport\MediaImporter;
use ThemeAtelier\DomainForSale\Admin\ImportExport\Portable;
use ThemeAtelier\DomainForSale\Includes\DomainRegistry;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\DomainLogo;
use ThemeAtelier\DomainForSale\Includes\DomainResolver;
use ThemeAtelier\DomainForSale\Includes\ListingModel;
use ThemeAtelier\DomainForSale\Includes\MarketplaceLinks;
use ThemeAtelier\DomainForSale\Admin\Views\Metabox\DomainForSalePageOptions;
use ThemeAtelier\DomainForSale\Admin\Views\Metabox\DomainOptions;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) {
    die;
}

/**
 * Handles import/export of domains, listings and settings.
 */
class ImportExport
{
    /**
     * REST namespace shared with the rest of the plugin.
     */
    const NS = 'domain-for-sale/v1';

    /**
     * The statuses a "does this slug already exist?" lookup has to span.
     *
     * `post_status => 'any'` cannot be used for these. Combined with `name` it
     * makes WP_Query treat the request as a single-post lookup and narrow it to
     * publicly readable statuses, so a draft sharing the slug is not found —
     * and the importer, believing the record to be new, inserts a second post
     * beside it on every run.
     *
     * Trash is left out deliberately: a trashed record is one the seller threw
     * away, so an import should make a new one rather than quietly revive it.
     */
    private const LOOKUP_STATUSES = ['publish', 'future', 'draft', 'pending', 'private'];

    /**
     * Constructor.
     *
     * @since 3.1.0
     */
    public function __construct()
    {
        add_action('rest_api_init', [$this, 'register_rest_routes']);

        // Capture any stray output (PHP notices/warnings from other plugins)
        // during our REST callbacks so it never corrupts the JSON response.
        add_filter('rest_pre_dispatch', function ($result, $server, $request) {
            if (strpos($request->get_route(), '/' . self::NS . '/') === 0) {
                ob_start();
            }
            return $result;
        }, 10, 3);

        add_filter('rest_post_dispatch', function ($response, $server, $request) {
            if (strpos($request->get_route(), '/' . self::NS . '/') === 0) {
                while (ob_get_level()) {
                    ob_end_clean();
                }
            }
            return $response;
        }, 10, 3);
    }

    /**
     * Permission gate for every tools route. Mirrors the manage_options check
     * the previous admin-ajax handlers enforced.
     *
     * @return bool
     */
    public function can_manage(): bool
    {
        // Use the same (filterable) capability as every other admin REST
        // controller, so the tools routes don't 403 on sites that remap the
        // dashboard capability while the rest of the SPA keeps working.
        return current_user_can(
            \ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers::domain_for_sale_dashboard_capability()
        );
    }

    /**
     * Registers the /tools/* REST routes.
     *
     * @since 3.5.0
     */
    public function register_rest_routes(): void
    {
        $auth = [$this, 'can_manage'];

        register_rest_route(self::NS, '/tools/domains', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_domains'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/tools/listings', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_listings'],
            'permission_callback' => $auth,
        ]);

        // Templates became their own entity in 3.7.0 and need the same three
        // routes every other type has: a picker list, an export, an import.
        register_rest_route(self::NS, '/tools/templates', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_templates'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/tools/export/templates', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'export_templates'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/tools/import/templates', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'import_templates'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/tools/conflicts/templates', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'check_template_conflicts'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/tools/import/domains', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'import_domains'],
            'permission_callback' => $auth,
        ]);

        // Reads a CSV's columns and suggests how to map them (ColumnMap).
        register_rest_route(self::NS, '/tools/import/domains/preview', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'preview_domain_csv'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/tools/import/listings', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'import_listings'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/tools/import/settings', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'import_settings'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/tools/sample/(?P<type>domains|listings|templates)', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_sample_csv'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/tools/conflicts/domains', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'check_domain_conflicts'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/tools/conflicts/listings', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'check_listing_conflicts'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/tools/export/domains', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'export_domains'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/tools/export/listings', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'export_listings'],
            'permission_callback' => $auth,
        ]);

        // Combined bundle: several kinds of data in one file, and one upload
        // field that works out for itself what it has been given.
        register_rest_route(self::NS, '/tools/export/bundle', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'export_bundle'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route(self::NS, '/tools/import/bundle', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'import_bundle'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route(self::NS, '/tools/export/settings', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'export_settings'],
            'permission_callback' => $auth,
        ]);
    }

    /**
     * Pull the uploaded file from a REST request's multipart body.
     *
     * @param WP_REST_Request $request REST request.
     * @return array|null The $_FILES-style entry, or null when absent.
     */
    /**
     * GET /tools/sample/{type} — returns the bundled sample CSV's contents.
     *
     * The CSV files live under the plugin's assets dir. Some servers don't serve
     * arbitrary static file types (e.g. .csv) and route them to WordPress, which
     * 404s — so "Add Dummy Domains/Listing" can't fetch them directly over
     * HTTP. Reading the file from disk via PHP and returning its text sidesteps
     * that entirely.
     *
     * @param WP_REST_Request $request REST request (provides {type}).
     * @return WP_REST_Response
     */
    public function get_sample_csv(WP_REST_Request $request)
    {
        $type = in_array($request['type'], ['listings', 'templates'], true) ? $request['type'] : 'domains';
        $path = self::sample_path($type);

        if ('' === $path) {
            return new WP_REST_Response(['message' => 'Sample file not found'], 404);
        }

        return rest_ensure_response(['csv' => (string) file_get_contents($path)]);
    }

    /**
     * The sample CSV shipped for a type, or '' when there is none.
     *
     * The bundled files have carried two naming conventions — `domains-demo.csv`
     * and `Domain-sample-data.csv` — so each type lists the names it may appear
     * under rather than assuming one. The directory scan behind that is what
     * makes the lookup survive a difference in capitalisation: macOS resolves
     * `Domain-sample-data.csv` and `domain-sample-data.csv` to the same file and
     * a Linux host does not, so a name that works in development can 404 in
     * production without the file having moved.
     *
     * @param string $type domains, templates or listings.
     * @return string Absolute path, or '' when nothing matches.
     */
    public static function sample_path(string $type): string
    {
        $candidates = [
            'domains'   => ['domain-sample-data.csv', 'Domain-sample-data.csv', 'domains-demo.csv'],
            'templates' => ['templates-demo.csv', 'Template-sample-data.csv'],
            'listings'  => ['listings-demo.csv', 'Listing-sample-data.csv'],
        ];

        $dir = DOMAIN_FOR_SALE_DIR_PATH . 'src/Admin/assets/';

        foreach ($candidates[$type] ?? [] as $name) {
            $path = $dir . $name;
            if (is_readable($path)) {
                return $path;
            }
        }

        // Nothing matched exactly; fall back to a case-insensitive match so a
        // renamed file still resolves instead of breaking "Add Dummy …".
        foreach ((array) glob($dir . '*.csv') as $path) {
            foreach ($candidates[$type] ?? [] as $name) {
                if (strcasecmp(basename($path), $name) === 0 && is_readable($path)) {
                    return $path;
                }
            }
        }

        return '';
    }

    /**
     * Marker set on a file array this class wrote itself.
     *
     * PHP builds `$_FILES` with a fixed set of keys, so a request from outside
     * cannot carry this — which is what keeps the exemption below from being a
     * way to hand the readers an arbitrary path.
     */
    private const INTERNAL_FILE = 'dfs_internal';

    private function uploaded_file(WP_REST_Request $request): ?array
    {
        $files = $request->get_file_params();
        if (empty($files['file']['tmp_name'])) {
            return null;
        }

        // A bundle hands each section to the importer that owns it by writing
        // that section to a temp file and synthesizing a request. Those bytes
        // are ours rather than an upload, so `is_uploaded_file()` refuses them —
        // and every bundle section was returning "No file uploaded" while the
        // bundle route still reported "Import complete." to the screen.
        if (! empty($files['file'][self::INTERNAL_FILE])) {
            return $files['file'];
        }

        // Only ever read a path PHP itself wrote as part of this upload. Without
        // this, any future caller that can influence the file array could point
        // the readers below at an arbitrary path on disk.
        if (! is_uploaded_file($files['file']['tmp_name'])) {
            return null;
        }

        return $files['file'];
    }

    /**
     * Neutralize a value that a spreadsheet would execute rather than display.
     *
     * Excel, LibreOffice and Sheets treat a cell beginning with `=`, `+`, `-`,
     * `@`, tab or carriage return as a formula. Offer proposals, domain names
     * and listing titles are all attacker-supplied on a public form, so an
     * export opened by the seller is a code path from a stranger's keyboard to
     * the seller's spreadsheet — `=HYPERLINK(...)` exfiltrating the rest of the
     * sheet, or a DDE payload. Prefixing with an apostrophe makes the cell a
     * literal string; the apostrophe is not shown by the spreadsheet.
     *
     * Numbers are passed through untouched, so a negative price still
     * re-imports as a number rather than as the text "'-500".
     *
     * @param mixed $value Cell value.
     * @return string
     */
    private static function csv_cell($value): string
    {
        $value = (string) $value;

        if ('' === $value || is_numeric($value)) {
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }

    /**
     * csv_cell() across a whole row, ready for fputcsv().
     *
     * @param array $row Row values.
     * @return array
     */
    private static function csv_row(array $row): array
    {
        return array_map([self::class, 'csv_cell'], $row);
    }

    /**
     * Undo csv_cell() when reading a cell back in.
     *
     * Without this the guard is one-way: exporting a tagline of "- Premium
     * domain" wrote "'- Premium domain", and importing that file stored the
     * apostrophe as part of the value, so a single export/import cycle silently
     * edited the seller's copy. Only an apostrophe directly in front of a
     * character the guard actually escapes is removed, so a value that merely
     * begins with a quote is left alone.
     *
     * @param string $value Raw cell as read from the file.
     * @return string
     */
    private static function csv_uncell(string $value): string
    {
        return preg_match("/^'[=+\-@\t\r]/", $value) ? substr($value, 1) : $value;
    }

    /**
     * Opens a PHP stream wrapper (php://temp, php://output).
     *
     * These wrappers are in-memory / output-buffer streams, not filesystem
     * paths: nothing is read from or written to disk, so the FTP-credential
     * concern behind WP_Filesystem does not apply and WP_Filesystem offers no
     * equivalent (it has no streaming or seekable-handle API at all). Uploaded
     * files are still read through WP_Filesystem — see open_csv_stream().
     *
     * @param string $wrapper Stream wrapper URL.
     * @param string $mode    self::open_php_stream() mode.
     * @return resource|false
     */
    private static function open_php_stream(string $wrapper, string $mode)
    {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php:// stream wrapper, not filesystem access.
        return fopen($wrapper, $mode);
    }

    /**
     * Writes to a PHP stream wrapper handle opened by open_php_stream().
     *
     * @param resource $stream Stream handle.
     * @param string   $data   Data to write.
     * @return int|false
     */
    private static function stream_write($stream, string $data)
    {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- php:// stream wrapper, not filesystem access.
        return fwrite($stream, $data);
    }

    /**
     * Closes a PHP stream wrapper handle opened by open_php_stream().
     *
     * @param resource $stream Stream handle.
     * @return bool
     */
    private static function stream_close($stream): bool
    {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php:// stream wrapper, not filesystem access.
        return fclose($stream);
    }

    /**
     * Opens an uploaded CSV file for fgetcsv() row streaming without touching
     * the filesystem directly: the upload is read once via WP_Filesystem and
     * buffered into a php://temp stream, which fgetcsv() can then walk exactly
     * like a real file handle (quoted/embedded-newline fields included).
     *
     * @param string $path Path to the uploaded tmp file.
     * @return resource|false A seekable stream handle, or false on read failure.
     */
    private function open_csv_stream(string $path)
    {
        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        $contents = $wp_filesystem->get_contents($path);
        if ($contents === false) {
            return false;
        }

        $stream = self::open_php_stream('php://temp', 'r+');
        self::stream_write($stream, $contents);
        rewind($stream);

        return $stream;
    }

    /**
     * The option key a normalized CSV heading refers to.
     *
     * @param string $key       Normalized heading from the file.
     * @param string $post_type Post type being imported.
     * @return string
     */
    private function alias_key(string $key, string $post_type = DomainModel::POST_TYPE): string
    {
        return Columns::key($key, $post_type);
    }

    private function normalize_csv_headers($headers)
    {
        return array_map(function ($h) {
            // Strip a UTF-8 BOM that spreadsheet apps prepend to the first cell,
            // otherwise the first column key becomes "﻿domain_title".
            $h = preg_replace('/^\xEF\xBB\xBF/', '', (string) $h);
            $h = strtolower($h);
            $h = trim($h);
            $h = str_replace([' ', '-'], ['_', '-'], $h);
            return $h;
        }, $headers);
    }

    /**
     * Resolve the selected-IDs param sent by the Export screen into a list of
     * post IDs to export, or null to export everything.
     *
     * The React multiselect sends a JSON array such as ["all"], [""] or
     * [12, 15]. "all", an empty list, or only-blank values all mean "no filter".
     *
     * @param WP_REST_Request $request REST request.
     * @param string          $param   Param name ("domains" or "listings").
     * @return int[]|null Post IDs to restrict to, or null for all.
     */
    private function selected_ids(WP_REST_Request $request, string $param): ?array
    {
        $raw = $request->get_param($param);

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($raw) || in_array('all', $raw, true)) {
            return null;
        }

        $ids = array_values(array_filter(array_map('intval', $raw)));

        // No concrete selection → export everything (back-compat with the
        // default [""] state the UI starts in).
        return $ids ?: null;
    }

    /**
     * POST /tools/import/domains/preview
     *
     * The column-mapping step of a CSV import: the file's headers, a few
     * sample values per column, the row count, which marketplace the file
     * looks like it came from, and the suggested mapping under every preset,
     * so switching presets in the UI needs no further request.
     *
     * Read-only: nothing is imported here.
     *
     * @param WP_REST_Request $request REST request.
     * @return WP_REST_Response
     */
    public function preview_domain_csv(WP_REST_Request $request)
    {
        $file = $this->uploaded_file($request);
        if (! $file) {
            return new WP_REST_Response(['message' => 'No file uploaded'], 400);
        }
        if ('csv' !== strtolower(pathinfo($file['name'], PATHINFO_EXTENSION))) {
            return new WP_REST_Response(['message' => esc_html__('Column mapping is only available for CSV files.', 'domain-for-sale')], 400);
        }

        $handle = $this->open_csv_stream($file['tmp_name']);
        if (! $handle) {
            return new WP_REST_Response(['message' => 'Cannot read file'], 400);
        }

        $headers = fgetcsv($handle, null, ',', '"', '\\');
        if (! is_array($headers) || $headers === [null]) {
            self::stream_close($handle);
            return new WP_REST_Response(['message' => 'Invalid CSV header'], 400);
        }
        $headers = array_map(static function ($h) {
            return trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h));
        }, $headers);

        $samples = array_fill(0, count($headers), []);
        $rows    = 0;
        while (($row = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
            if ($row === [null] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                continue;
            }
            $rows++;
            foreach ($headers as $i => $unused) {
                $cell = trim((string) ($row[$i] ?? ''));
                if ('' !== $cell && count($samples[$i]) < 3) {
                    $samples[$i][] = sanitize_text_field(mb_substr(self::csv_uncell($cell), 0, 80));
                }
            }
        }
        self::stream_close($handle);

        $presets = [];
        foreach (ColumnMap::presets() as $id => $preset) {
            $presets[] = [
                'id'      => $id,
                'label'   => $preset['label'],
                'note'    => $preset['note'],
                // JSON objects, not arrays: a mapping skips columns.
                'mapping' => (object) ColumnMap::suggest($headers, $id),
            ];
        }

        return rest_ensure_response([
            'headers'  => array_map('sanitize_text_field', $headers),
            'samples'  => $samples,
            'rows'     => $rows,
            'detected' => ColumnMap::detect($headers),
            'native'   => ColumnMap::NATIVE,
            'presets'  => $presets,
            'targets'  => ColumnMap::targets(),
        ]);
    }

    /**
     * POST /tools/import/domains
     *
     * A CSV may come with a `column_map` (from the mapping step): its rows are
     * then read through ColumnMap instead of by our own column headings.
     */
    public function import_domains(WP_REST_Request $request)
    {
        $file = $this->uploaded_file($request);
        if (! $file) {
            return new WP_REST_Response(['message' => 'No file uploaded'], 400);
        }

        $type = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (! in_array($type, ['csv', 'xml', 'json'], true)) {
            return new WP_REST_Response([
                'message' => esc_html__('Unsupported file type. Please upload a CSV, XML or JSON file.', 'domain-for-sale'),
            ], 400);
        }

        $conflict_action = sanitize_text_field($request->get_param('conflict_action') ?: 'ignore');

        $imported = 0;
        $failed   = 0;
        // Rows recognised as already present. Reported separately from failures
        // so "nothing imported" can say whether that was a problem or simply a
        // re-run over domains the site already has.
        $skipped  = 0;

        /**
         * =====================
         * JSON IMPORT
         * =====================
         */
        if ($type === 'json') {

            $rows = json_decode(file_get_contents($file['tmp_name']), true);

            if (!is_array($rows)) {
                return new WP_REST_Response(['message' => 'Invalid JSON file'], 400);
            }

            foreach ($rows as $data) {

                $slug = sanitize_title($data['domain_slug'] ?? '');
                if (!$slug) {
                    $failed++;
                    continue;
                }

                $incoming_name = (string) ($data['domain_name'] ?? $data['domain_title'] ?? '');
                $existing_id   = $this->existing_domain_id($incoming_name, $slug);

                $replace_id = 0;

                if ($existing_id) {
                    if ($conflict_action === 'ignore') {
                        $skipped++;
                        continue;
                    }
                    if ($conflict_action === 'replace') {
                        // Overwritten in place rather than deleted and re-created:
                        // the post id is what every template, offer and category
                        // assignment hangs off, and a delete would strand all of
                        // them on an id that no longer exists.
                        $replace_id = $existing_id;
                    }
                    if ($conflict_action === 'keepboth') {
                        $slug = wp_unique_post_slug($slug, 0, 'publish', DomainModel::POST_TYPE, 0);
                    }
                }

                $post_id = $this->upsert_domain(
                    $replace_id,
                    (string) ($data['domain_title'] ?? ''),
                    $slug,
                    (string) ($data['status'] ?? ''),
                    $incoming_name
                );

                if (is_wp_error($post_id)) {
                    $failed++;
                    continue;
                }

                // Without this the index is stale for the rest of the batch, and
                // a file listing the same domain twice would import it twice.
                DomainRegistry::remember($incoming_name, (int) $post_id);

                $options_meta = is_array($data['meta'] ?? null) ? $data['meta'] : [];

                $this->persist_domain((int) $post_id, $options_meta);

                $imported++;
            }
        }

        /**
         * =====================
         * XML IMPORT
         * =====================
         */
        if ($type === 'xml') {

            libxml_use_internal_errors(true);
            $xml = simplexml_load_file($file['tmp_name'], 'SimpleXMLElement', LIBXML_NOCDATA);

            if (!$xml) {
                return new WP_REST_Response(['message' => 'Invalid XML file'], 400);
            }

            foreach ($xml->domain as $item) {

                $slug = sanitize_title((string) $item->slug);
                if (!$slug) {
                    $failed++;
                    continue;
                }

                $incoming_name = (string) ($item->domain_name ?? $item->name ?? $item->title);
                $existing_id   = $this->existing_domain_id($incoming_name, $slug);

                $replace_id = 0;

                if ($existing_id) {
                    if ($conflict_action === 'ignore') {
                        $skipped++;
                        continue;
                    }
                    if ($conflict_action === 'replace') {
                        // Overwritten in place rather than deleted and re-created:
                        // the post id is what every template, offer and category
                        // assignment hangs off, and a delete would strand all of
                        // them on an id that no longer exists.
                        $replace_id = $existing_id;
                    }
                    if ($conflict_action === 'keepboth') {
                        $slug = wp_unique_post_slug($slug, 0, 'publish', DomainModel::POST_TYPE, 0);
                    }
                }

                $post_id = $this->upsert_domain(
                    $replace_id,
                    (string) $item->title,
                    $slug,
                    (string) ($item->status ?? ''),
                    $incoming_name
                );

                if (is_wp_error($post_id)) {
                    $failed++;
                    continue;
                }

                // Without this the index is stale for the rest of the batch, and
                // a file listing the same domain twice would import it twice.
                DomainRegistry::remember($incoming_name, (int) $post_id);

                $default_meta = Helpers::dfs_default_domain_meta();
                $mapped_meta  = [];

                if (isset($item->meta)) {
                    foreach ($item->meta->children() as $key => $value) {
                        $mapped_meta[(string) $key] = $this->decode_cell((string) $value, (string) $key);
                    }
                }

                // Merge default + imported
                $final_meta = array_replace_recursive($default_meta, $mapped_meta);

                $this->persist_domain((int) $post_id, $final_meta);

                $imported++;
            }
        }

        /**
         * =====================
         * CSV IMPORT
         * =====================
         */
        if ($type === 'csv') {

            $handle = $this->open_csv_stream($file['tmp_name']);

            if (!$handle) {
                return new WP_REST_Response(['message' => 'Cannot read file'], 400);
            }

            $header = $this->normalize_csv_headers(fgetcsv($handle, null, ',', '"', '\\'));

            // A file from another marketplace arrives with a mapping from the
            // import screen's column step; our own exports arrive without one.
            $column_map = ColumnMap::from_request($request->get_param('column_map'));

            // Columns handled as post fields rather than option meta.
            $reserved = ['domain_title', 'domain_slug', 'layout_preset', 'status'];

            while (($row = fgetcsv($handle, null, ',', '"', '\\')) !== false) {

                // Skip fully blank lines (e.g. a trailing newline or the gap row
                // in the bundled sample file) without counting them as failures.
                if ($row === [null] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                    continue;
                }

                // Pad/truncate to the header width so a minor column-count
                // mismatch doesn't discard an otherwise-valid row.
                if (count($row) !== count($header)) {
                    $row = array_slice(array_pad($row, count($header), ''), 0, count($header));
                }

                if ($column_map) {
                    $data = ColumnMap::apply($row, $column_map);
                    if (null === $data) {
                        // No usable domain name in the mapped column.
                        $failed++;
                        continue;
                    }
                } else {
                    $data = array_combine($header, $row);
                }

                // A file without a slug column — hand-made, or from another
                // marketplace — takes the slug from the domain name. Every such
                // row used to be refused.
                $slug = sanitize_title($data['domain_slug'] ?? '');
                if (!$slug) {
                    $slug = sanitize_title(self::csv_uncell((string) ($data['domain_name'] ?? $data['domain_title'] ?? '')));
                }
                if (!$slug) {
                    $failed++;
                    continue;
                }

                $incoming_name = self::csv_uncell((string) ($data['domain_name'] ?? $data['domain_title'] ?? ''));
                $existing_id   = $this->existing_domain_id($incoming_name, $slug);

                $replace_id = 0;

                if ($existing_id) {
                    if ($conflict_action === 'ignore') {
                        $skipped++;
                        continue;
                    }
                    if ($conflict_action === 'replace') {
                        // Overwritten in place rather than deleted and re-created:
                        // the post id is what every template, offer and category
                        // assignment hangs off, and a delete would strand all of
                        // them on an id that no longer exists.
                        $replace_id = $existing_id;
                    }
                    if ($conflict_action === 'keepboth') {
                        $slug = wp_unique_post_slug($slug, 0, 'publish', DomainModel::POST_TYPE, 0);
                    }
                }

                $post_id = $this->upsert_domain(
                    $replace_id,
                    self::csv_uncell((string) ($data['domain_title'] ?? '')),
                    $slug,
                    (string) ($data['status'] ?? ''),
                    $incoming_name
                );

                if (is_wp_error($post_id)) {
                    $failed++;
                    continue;
                }

                // Without this the index is stale for the rest of the batch, and
                // a file listing the same domain twice would import it twice.
                DomainRegistry::remember($incoming_name, (int) $post_id);

                // Map every non-reserved column into the options meta so the
                // full field set round-trips (parity with the listing importer).
                $mapped_meta = [];
                foreach ($data as $key => $value) {

                    if (in_array($key, $reserved, true)) {
                        continue;
                    }

                    $key = $this->alias_key($key, DomainModel::POST_TYPE);

                    $mapped_meta[$key] = $this->decode_cell(self::csv_uncell((string) $value), $key);
                }

                // Merge onto defaults so required keys always exist.
                $final_meta = array_replace_recursive(Helpers::dfs_default_domain_meta(), $mapped_meta);

                $this->persist_domain((int) $post_id, $final_meta);

                $imported++;
            }

            self::stream_close($handle);
        }

        // Surface genuine failures (every parsed row errored) as an error so the
        // UI can warn instead of showing a false "success". A run with nothing
        // imported AND nothing failed is a legitimate no-op (e.g. all rows
        // already exist and were ignored), so it stays a success.
        if ($imported === 0 && $failed > 0) {
            return new WP_REST_Response($this->with_media([
                'message'  => sprintf(
                    /* translators: %d: number of rows that could not be imported. */
                    _n('Import failed — %d row could not be imported.', 'Import failed — %d rows could not be imported.', $failed, 'domain-for-sale'),
                    $failed
                ),
                'imported' => 0,
                'failed'   => $failed,
            ]), 422);
        }

        if ($imported === 0) {
            return rest_ensure_response($this->with_media([
                'message'  => $skipped > 0
                    ? sprintf(
                        /* translators: %d: number of domains that already existed. */
                        _n(
                            '%d domain already exists and was skipped.',
                            '%d domains already exist and were skipped.',
                            $skipped,
                            'domain-for-sale'
                        ),
                        $skipped
                    )
                    : esc_html__('No new domains were imported.', 'domain-for-sale'),
                'imported' => 0,
                'skipped'  => $skipped,
                'failed'   => 0,
            ]));
        }

        return rest_ensure_response($this->with_media([
            'message'  => sprintf(
                /* translators: %d: number of domains imported. */
                _n('%d domain imported successfully.', '%d domains imported successfully.', $imported, 'domain-for-sale'),
                $imported
            ),
            'imported' => $imported,
            'skipped'  => $skipped,
            'failed'   => $failed,
        ]));
    }

    /**
     * Normalize an imported status value to an allowed post status, defaulting
     * to "publish" for blank/unknown values (mirrors the previous behaviour).
     *
     * @param string $status Raw status column value.
     * @return string
     */
    /**
     * The half of an imported row the domain actually owns.
     *
     * An import row describes a whole landing page, so it carries both halves.
     * Storing all of it on the domain would leave a second copy of the sale
     * copy and the colour scheme there — never read, but indistinguishable
     * from real data next time someone looks. The row is partitioned instead:
     * these keys to the domain, the remainder to the template built from it.
     *
     * Pro-only sale fields are dropped here as well. `PostsRest` strips them
     * from anything the editor posts back, but an import is a second way into
     * the same meta and it bypassed that gate entirely: a CSV naming
     * `enable_escrow_buy_now`, `purchase_embed_code` or the auction columns
     * would configure, on a Free site, features this build has no code to run.
     * One choke point for every format — CSV, JSON and XML all arrive here — so
     * the two writers cannot drift apart.
     *
     * The keys stay in `DomainModel::domain_fields()` on purpose: that list is
     * what an *export* enumerates, and a Free site holding values carried over
     * from Pro should still be able to export them intact.
     *
     * @param array $meta The full row meta.
     * @return array
     */
    private function domain_only(array $meta): array
    {
        $fields = array_flip(DomainModel::domain_fields());

        $domain_meta = array_intersect_key($meta, $fields);

        foreach (DomainOptions::pro_only_ids() as $pro_id) {
            unset($domain_meta[$pro_id]);
        }

        // Not in pro_only_ids() — those are the ids the *editor* locks, and the
        // auction's amounts are nested inside the locked `bid_amounts` group
        // there rather than being fields of their own. A CSV addresses them
        // flat, so they are named flat here.
        unset(
            $domain_meta['minimum_bid'],
            $domain_meta['bid_increment'],
            $domain_meta['reserve_price'],
            $domain_meta['show_countdown'],
            $domain_meta['show_bid_count'],
            $domain_meta['show_highest_bid'],
            $domain_meta['show_bidders']
        );

        // `sale_method` is a free field with one locked choice, so only that
        // value is refused — matching PostsRest::strip_pro_only_options().
        if (isset($domain_meta['sale_method']) && DomainModel::SALE_BIDS === $domain_meta['sale_method']) {
            unset($domain_meta['sale_method']);
        }

        return $domain_meta;
    }

    /**
     * Everything that happens to a domain post after its row has been parsed.
     *
     * The CSV, JSON and XML branches differ only in how they turn a row into an
     * array; from here on they must behave identically, so they share this. When
     * they each had their own copy the CSV branch had already drifted — it never
     * sideloaded its images — and a field added to one was silently missing from
     * the other two.
     *
     * @param int   $post_id The domain post just inserted or being replaced.
     * @param array $meta    The row's meta. Older files describe a whole landing
     *                       page; only the domain's own fields are kept.
     * @return void
     */
    private function persist_domain(int $post_id, array $meta): void
    {
        // Domain names and category paths from the file become local ids before
        // anything reads them.
        $meta = Portable::from_portable($meta);

        // Download external images and point the meta at the local copies.
        $meta = $this->sideload_domain_images($meta, $post_id);

        // A pre-3.7.0 row describes a whole landing page. Only the domain's own
        // fields are kept; the design half is discarded rather than written to
        // a template, because importing domains must produce domains and
        // nothing else. Templates come from the template importer.
        $domain_meta = $this->domain_only($meta);

        // Marketplace links arrive as a JSON cell, a list, or plain URLs typed
        // into a sheet. Stored only in their checked form: web links, known
        // marketplaces, no duplicates.
        if (array_key_exists(MarketplaceLinks::KEY, $domain_meta)) {
            $domain_meta[MarketplaceLinks::KEY] = MarketplaceLinks::sanitize($domain_meta[MarketplaceLinks::KEY]);
        }

        // Pro sanitizes `purchase_embed_code` here — it is the one imported
        // field that can carry script, and it is run through the same
        // capability check the editor's save applies. No sanitizer is needed in
        // this build because the key never survives domain_only(): the
        // embeddable purchase button ships with Pro, so the script it would
        // have carried has nowhere to be stored and nothing to render it.
        // "Landing Page" is a spreadsheet column people type into, so it is
        // read loosely: anything that says template means the template design,
        // an empty cell states nothing at all (and so keeps falling through to
        // the site default), and anything else means the standard page.
        if (array_key_exists('single_page_display', $domain_meta)) {
            $stated = strtolower(trim((string) $domain_meta['single_page_display']));

            if ($stated === '') {
                unset($domain_meta['single_page_display']);
            } else {
                $domain_meta['single_page_display'] = strpos($stated, 'template') !== false
                    ? DomainModel::PAGE_TEMPLATE
                    : DomainModel::PAGE_GLOBAL;
            }
        }

        update_post_meta($post_id, DomainModel::DOMAIN_OPTIONS_KEY, $domain_meta);

        // An imported domain must behave like one created in the editor: the
        // featured flag needs its queryable mirror (a serialized blob cannot be
        // sorted on), the logo needs to reach the featured image where templates
        // and themes read it, and the categories need to be real terms so the
        // Categories screen and "Related Domains" can query them.
        DomainModel::sync_indexed_meta($post_id, $domain_meta);
        DomainLogo::sync($post_id, $domain_meta);
        $this->sync_categories($post_id, $domain_meta);
    }

    /**
     * Write a post's `domain_categories` ids out as real taxonomy terms.
     *
     * The blob is only a mirror. Listings, the Categories screen and "Related
     * Domains by Category" all query the taxonomy, so a domain whose categories
     * exist only inside its serialized options is invisible to every one of
     * them — which is what importing did before.
     *
     * @param int   $post_id Domain or template post id.
     * @param array $meta    Its options blob, categories already resolved to ids.
     * @return void
     */
    private function sync_categories(int $post_id, array $meta): void
    {
        if (! array_key_exists('domain_categories', $meta)) {
            return;
        }

        $ids = array_values(array_filter(array_map('intval', (array) $meta['domain_categories'])));

        // `false` replaces rather than appends: re-importing a row must leave
        // the domain in exactly the categories the file names, not accumulate.
        wp_set_object_terms($post_id, $ids, DomainModel::TAXONOMY, false);
    }

    /**
     * Insert a domain, or overwrite the one this row replaces.
     *
     * A domain has no title of its own any more — the editor dropped the field,
     * and a domain is identified by its name everywhere else in the plugin — so
     * the name is what titles the post. `$title` is only the legacy "Domain
     * Title" column, still honoured when an older file carries one so a
     * pre-existing export re-imports unchanged; a file without it (including
     * the bundled sample "Add Dummy Domains" seeds from) is titled by its name,
     * matching what PostsRest does for a domain created through the UI.
     *
     * @param int    $existing_id Domain to overwrite, 0 to insert a new one.
     * @param string $title       Legacy Domain Title column, '' when absent.
     * @param string $slug        Post slug, already made unique where needed.
     * @param string $status      Raw status column.
     * @param string $name        The row's domain name.
     * @return int|\WP_Error The domain post id, or the failure.
     */
    private function upsert_domain(int $existing_id, string $title, string $slug, string $status, string $name = '')
    {
        $post_title = sanitize_text_field($title !== '' ? $title : $name);

        $postarr = [
            'post_type'   => DomainModel::POST_TYPE,
            'post_title'  => $post_title,
            'post_name'   => $slug,
            'post_status' => $this->normalize_status($status),
        ];

        if ($existing_id > 0) {
            $postarr['ID'] = $existing_id;
            $updated = wp_update_post($postarr, true);

            return is_wp_error($updated) ? $updated : $existing_id;
        }

        return wp_insert_post($postarr, true);
    }

    /**
     * The domain a template row points at, creating it when this site has none.
     *
     * A template file carries its domain as a name, not an id, so the same file
     * imported onto two sites must land on each site's own copy of that domain.
     * The name is matched first — that is what "the same domain" means here, and
     * it is the key offers are already stored against — so importing a template
     * whose domain is present reuses it instead of creating a second record
     * under the same name.
     *
     * When the domain genuinely is missing, a minimal one is created so the
     * template has something to render rather than importing unpointed. It
     * carries only the name, since a template file knows nothing about price or
     * sale terms; importing the matching domains file afterwards fills the rest
     * in, because that import matches on the same name and updates in place.
     *
     * @param mixed $value The row's selected_domain: a name, or an id on a
     *                     same-site re-import.
     * @return int Domain post id, or 0 when the row named no domain.
     */
    private function ensure_domain($value): int
    {
        // A numeric value is a same-site re-import; the id is already local.
        if (is_numeric($value)) {
            $id = (int) $value;

            return get_post_type($id) === DomainModel::POST_TYPE ? $id : 0;
        }

        $name = trim((string) $value);
        if ('' === $name) {
            return 0;
        }

        $existing = DomainRegistry::find($name);
        if ($existing) {
            return $existing;
        }

        $post_id = wp_insert_post([
            'post_type'   => DomainModel::POST_TYPE,
            'post_title'  => sanitize_text_field($name),
            'post_name'   => wp_unique_post_slug(
                sanitize_title($name),
                0,
                'publish',
                DomainModel::POST_TYPE,
                0
            ),
            'post_status' => 'publish',
        ], true);

        if (is_wp_error($post_id)) {
            return 0;
        }

        $post_id = (int) $post_id;

        $meta = [
            'domain_name' => $name,
            'sale_status' => DomainModel::STATUS_AVAILABLE,
        ];

        update_post_meta($post_id, DomainModel::DOMAIN_OPTIONS_KEY, $meta);
        DomainModel::sync_indexed_meta($post_id, $meta);

        // Without this the index is stale for the rest of the run, and a file
        // whose templates all point at one new domain would create it once per
        // template.
        DomainRegistry::remember($name, $post_id);

        return $post_id;
    }

    private function normalize_status($status): string
    {
        $status = sanitize_key((string) $status);
        $allowed = ['publish', 'draft', 'pending', 'private'];
        return in_array($status, $allowed, true) ? $status : 'publish';
    }

    /**
     * The image pipeline for this request.
     *
     * One instance for the whole request rather than one per section: a bundle
     * naming the same logo on a domain, on the template that renders it and in
     * the settings must download it once, and only an importer that outlives
     * the section can know that. It also means the counts a bundle reports are
     * the counts for the file, not for whichever section happened to run last.
     *
     * @var MediaImporter|null
     */
    private $media_importer = null;

    /**
     * The MediaImporter this request is using, created on first use.
     *
     * @return MediaImporter
     */
    private function media(): MediaImporter
    {
        if (null === $this->media_importer) {
            $this->media_importer = new MediaImporter();
        }

        return $this->media_importer;
    }

    /**
     * Add what happened to the images onto an import response.
     *
     * The counts go in their own `media` key for the screen to read, and the
     * sentence is appended to the message so a seller who only ever sees the
     * toast still learns that four images were downloaded — or that one of them
     * could not be.
     *
     * @param array $data The response body the importer built.
     * @return array
     */
    private function with_media(array $data): array
    {
        $media = $this->media();

        if (! $media->did_anything()) {
            return $data;
        }

        $data['media'] = $media->stats();

        // The same sentence twice, on purpose. Appended to `message` for any
        // caller that shows nothing else, and offered on its own so the screens
        // that build their own summary can add it without having to rebuild the
        // wording — which is how the two would drift.
        $notice = $media->notice();
        if ('' !== $notice) {
            $data['media_notice'] = $notice;
            $data['message']      = trim(rtrim((string) ($data['message'] ?? '')) . ' ' . $notice);
        }

        return $data;
    }

    /**
     * The single image pipeline shared by every domain import branch
     * (CSV / JSON / XML — which also covers "Add Dummy Domains", since that
     * posts a CSV to this same endpoint). Downloads any external images found in
     * the meta into the Media Library, rewrites the stored values to the new
     * local attachments, and sets the domain logo as the post's featured image.
     *
     * The whole meta blob is walked rather than a hand-written list of keys.
     * The list was the bug: it named `domain_image` and the background image, so
     * every other picture a domain can carry — and every one a later version
     * adds — was written to the database still pointing at the site the export
     * came from. Walking the blob means a field only has to *hold* an image to
     * be brought across; nothing has to be told about it.
     *
     * Failures are skipped (the original value is kept) so a bad/unreachable
     * image never aborts the rest of the import.
     *
     * @param array $meta    The domain's option meta.
     * @param int   $post_id The domain post.
     * @return array The meta with image URLs rewritten to local attachments.
     */
    private function sideload_domain_images(array $meta, int $post_id): array
    {
        // Every image anywhere in the blob, at any depth, in one pass.
        $meta = (array) $this->media()->localize($meta, $post_id);

        // The logo additionally becomes the post's featured image. The dedicated
        // logo column is gone; a `domain_image` column (or the legacy
        // `domain_logo` one) now only feeds that.
        $image  = $meta['domain_image'] ?? ($meta['domain_logo'] ?? null);
        $logo_id = $this->media()->attachment_id($image, $post_id);

        unset($meta['domain_image']);

        if ($logo_id) {
            set_post_thumbnail($post_id, $logo_id);
            // Stored on the blob as well as the featured image: DomainLogo
            // reads the blob first, and leaving it out made the editor's Domain
            // Logo field look empty on every imported domain.
            $meta['domain_logo'] = MediaImporter::media_array($logo_id);
        } else {
            unset($meta['domain_logo']);
        }

        return $meta;
    }

    /**
     * The fixed (non-meta) columns each export writes before the option keys,
     * and the XML element names that wrap them.
     *
     * Domains carry no layout preset: which layout draws a domain is the
     * template's decision since 3.7.0, so it belongs to the template export.
     * The domain importer still reads the column when an older file has one.
     */
    private const EXPORT_SPEC = [
        'domains' => [
            'root'   => 'domains',
            'item'   => 'domain',
            'fields' => [
                'domain_title' => 'title',
                'domain_slug'  => 'slug',
                'status'       => 'status',
            ],
        ],
        'templates' => [
            'root'   => 'templates',
            'item'   => 'template',
            'fields' => [
                'template_title' => 'title',
                'template_slug'  => 'slug',
                'status'         => 'status',
                'layout_preset'  => 'layout_preset',
            ],
        ],
    ];

    /**
     * Stream an export in the requested format and exit.
     *
     * One implementation for both types so a field cannot round-trip correctly
     * in a domain export and be dropped from a template one.
     *
     * The CSV header row carries readable headings ("Domain Description") since
     * that is the format people open in a spreadsheet; JSON and XML keep the raw
     * keys, which is what a machine-read format wants. Both directions of the
     * heading translation live in Columns, so a heading can never be prettified
     * on the way out and guessed at on the way back in.
     *
     * @param string $kind    'domains' or 'templates'.
     * @param string $format  'csv', 'json' or 'xml'.
     * @param array  $records List of ['fields' => [...], 'meta' => [...]].
     * @return void Never returns; streams and exits.
     */
    private function stream_export(string $kind, string $format, array $records): void
    {
        $spec   = self::EXPORT_SPEC[$kind];
        $fields = $spec['fields'];

        // Union of every option key across the batch, so a value present on one
        // record still gets a column when the first record lacks it.
        $meta_keys = [];
        foreach ($records as $record) {
            foreach (array_keys($record['meta']) as $key) {
                $meta_keys[$key] = $key;
            }
        }

        while (ob_get_level()) {
            ob_end_clean();
        }

        if ($format === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $kind . '.json"');

            $data = [];
            foreach ($records as $record) {
                $row = [];
                foreach ($fields as $json_key => $field_id) {
                    $row[$json_key] = $record['fields'][$field_id] ?? '';
                }
                $row['meta'] = $record['meta'];
                $data[]      = $row;
            }

            echo wp_json_encode($data);
            exit;
        }

        if ($format === 'xml') {
            header('Content-Type: text/xml; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $kind . '.xml"');

            echo '<?xml version="1.0" encoding="UTF-8"?>';
            echo '<' . esc_html($spec['root']) . '>';

            foreach ($records as $record) {
                echo '<' . esc_html($spec['item']) . '>';

                // XML uses the short element names the importers have always
                // read (<title>, <slug>), not the JSON/CSV column names.
                foreach ($fields as $json_key => $field_id) {
                    $tag = $field_id;
                    echo '<' . esc_html($tag) . '>'
                        . esc_xml((string) ($record['fields'][$field_id] ?? ''))
                        . '</' . esc_html($tag) . '>';
                }

                echo '<meta>';
                foreach ($meta_keys as $key) {
                    if (! array_key_exists($key, $record['meta'])) {
                        continue;
                    }
                    // sanitize_key() strips dashes, which would rename
                    // `dfs-background` on the way out and lose it on the way
                    // back in. Element names only need to be valid XML.
                    $tag = $this->xml_tag($key);
                    $val = $record['meta'][$key];
                    $val = is_array($val) ? wp_json_encode($val) : (string) $val;
                    echo '<' . esc_html($tag) . '>' . esc_xml($val) . '</' . esc_html($tag) . '>';
                }
                echo '</meta>';

                echo '</' . esc_html($spec['item']) . '>';
            }

            echo '</' . esc_html($spec['root']) . '>';
            exit;
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $kind . '.csv"');

        $post_type = $kind === 'templates'
            ? DomainModel::TEMPLATE_POST_TYPE
            : DomainModel::POST_TYPE;

        $output  = self::open_php_stream('php://output', 'w');
        $headers = array();
        foreach (array_merge(array_keys($fields), array_values($meta_keys)) as $key) {
            $headers[] = Columns::label($key, $post_type);
        }
        fputcsv($output, self::csv_row($headers), ',', '"', '\\');

        foreach ($records as $record) {
            $row = [];
            foreach ($fields as $field_id) {
                $row[] = $record['fields'][$field_id] ?? '';
            }
            foreach ($meta_keys as $key) {
                $value = $record['meta'][$key] ?? '';
                $row[] = is_array($value) ? wp_json_encode($value) : $value;
            }
            fputcsv($output, self::csv_row($row), ',', '"', '\\');
        }

        self::stream_close($output);
        exit;
    }

    /**
     * An option key as a legal XML element name, preserving dashes.
     *
     * @param string $key Option key.
     * @return string
     */
    private function xml_tag(string $key): string
    {
        $tag = preg_replace('/[^A-Za-z0-9_\-]/', '_', $key);

        // An element name may not start with a digit or a dash.
        return preg_match('/^[A-Za-z_]/', $tag) ? $tag : 'k_' . $tag;
    }

    /**
     * The post statuses an export includes. Trashed posts are left out — an
     * export is a backup of the site's content, not of its wastebasket.
     *
     * @var string[]
     */
    private const EXPORT_STATUSES = ['publish', 'draft', 'pending', 'future', 'private'];

    /**
     * GET /tools/domains
     */
    public function get_domains(WP_REST_Request $request)
    {
        // The same statuses export_domains() writes. On 'publish' this picker
        // could not offer a draft domain that the export would happily include.
        $posts = get_posts([
            'post_type'      => DomainModel::POST_TYPE,
            'posts_per_page' => -1,
            'post_status'    => self::EXPORT_STATUSES,
        ]);

        $data = array_map(function ($post) {
            return [
                'id'    => $post->ID,
                'label' => $post->post_title
            ];
        }, $posts);

        return rest_ensure_response($data);
    }

    /**
     * The half of a domain's stored blob that a domain export should carry.
     *
     * A domain's blob still holds keys the domain no longer owns: sale copy the
     * 3.7.0 split moved back to the template, and `domain_attributes`,
     * which describes a layout. Saves deliberately preserve
     * unknown keys so nothing is destroyed, which means those leftovers are
     * still sitting there — and an export that copied them would carry template
     * design into a file labelled "domains" and re-seed it on every import.
     *
     * The canonical field list decides instead, so the export says exactly what
     * a domain is regardless of what history left in the row.
     *
     * @param int   $domain_id The domain being exported.
     * @param array $options   Its stored options blob.
     * @return array
     */
    private function domain_export_meta(int $domain_id, array $options): array
    {
        $meta = array_intersect_key($options, array_flip(DomainModel::domain_fields()));

        // Categories as portable paths, read from the taxonomy itself.
        $meta['domain_categories'] = Portable::post_category_paths($domain_id);

        // The logo as a URL. It may live only on the featured image (that is
        // where 3.6.0 left it), and an attachment id means nothing on the site
        // importing this file — the importer sideloads the URL instead.
        $logo_id = DomainLogo::for_domain($domain_id, $options);
        $meta['domain_logo'] = $logo_id ? (string) wp_get_attachment_url($logo_id) : '';

        return $meta;
    }

    /**
     * POST /tools/export/domains — streams the export file and exits.
     */
    public function export_domains(WP_REST_Request $request)
    {
        $type = $request->get_param('file_type') ?: 'csv';

        // Restrict to the IDs chosen in the Export screen (null = all).
        $this->stream_export('domains', $type, $this->domain_records($this->selected_ids($request, 'domains')));
    }

    /**
     * Every domain as an export record, in the shape stream_export() writes.
     *
     * Split out from export_domains() so the combined bundle is built from the
     * same field list as the single-type export rather than a second copy of it
     * that can drift.
     *
     * @param int[]|null $ids Restrict to these post ids, or null for all.
     * @return array<int,array{fields:array,meta:array}>
     */
    private function domain_records(?array $ids): array
    {
        $args = [
            'post_type'      => DomainModel::POST_TYPE,
            'posts_per_page' => -1,
            'post_status'    => self::EXPORT_STATUSES,
        ];

        if ($ids !== null) {
            $args['post__in'] = $ids;
            $args['orderby']  = 'post__in';
        }

        $records = [];
        foreach (get_posts($args) as $post) {
            $options = get_post_meta($post->ID, DomainModel::DOMAIN_OPTIONS_KEY, true);
            $options = is_array($options) ? $options : [];

            $records[] = [
                'fields' => [
                    'title'  => $post->post_title,
                    'slug'   => $post->post_name,
                    'status' => $post->post_status,
                ],
                'meta'   => $this->domain_export_meta((int) $post->ID, $options),
            ];
        }

        return $records;
    }

    /**
     * GET /tools/templates — id + title for the export screen's picker.
     */
    public function get_templates(WP_REST_Request $request)
    {
        $posts = get_posts([
            'post_type'      => DomainModel::TEMPLATE_POST_TYPE,
            'posts_per_page' => -1,
            'post_status'    => self::EXPORT_STATUSES,
        ]);

        $data = array_map(function ($post) {
            return [
                'id'    => $post->ID,
                // A template's title is often blank (it is optional in the
                // editor); fall back to the domain it renders so the picker
                // never shows a list of empty rows.
                'label' => $post->post_title !== ''
                    ? $post->post_title
                    : $this->template_fallback_label((int) $post->ID),
            ];
        }, $posts);

        return rest_ensure_response($data);
    }

    /**
     * A readable name for a template with no title of its own.
     *
     * @param int $template_id Template post id.
     * @return string
     */
    private function template_fallback_label(int $template_id): string
    {
        $domain_id = DomainResolver::domain_id_for_template($template_id);
        $name      = $domain_id ? Portable::domain_name($domain_id) : '';

        return $name !== ''
            ? $name
            : sprintf(
                /* translators: %d: template post id. */
                esc_html__('Template #%d', 'domain-for-sale'),
                $template_id
            );
    }

    /**
     * POST /tools/export/templates — streams the export file and exits.
     *
     * A template export is the design half of a landing page: layout preset,
     * colour scheme, typography, container widths, the sale copy and contact
     * block, the More Domains list, and the recommendation settings. It carries
     * no prices or sale status — those belong to the domain it points at, which
     * it references by name so the link survives the move to another site.
     */
    public function export_templates(WP_REST_Request $request)
    {
        $type = $request->get_param('file_type') ?: 'csv';

        $this->stream_export('templates', $type, $this->template_records($this->selected_ids($request, 'templates')));
    }

    /**
     * Every template as an export record. See domain_records() for why this is
     * separate from the request handler.
     *
     * @param int[]|null $ids Restrict to these post ids, or null for all.
     * @return array<int,array{fields:array,meta:array}>
     */
    private function template_records(?array $ids): array
    {
        $args = [
            'post_type'      => DomainModel::TEMPLATE_POST_TYPE,
            'posts_per_page' => -1,
            'post_status'    => self::EXPORT_STATUSES,
        ];

        if ($ids !== null) {
            $args['post__in'] = $ids;
            $args['orderby']  = 'post__in';
        }

        $records = [];
        foreach (get_posts($args) as $post) {
            $options = get_post_meta($post->ID, DomainModel::OPTIONS_KEY, true);
            $options = is_array($options) ? $options : [];
            $layouts = get_post_meta($post->ID, 'dfs_layouts', true);
            $layouts = is_array($layouts) ? $layouts : [];

            $preset = $options['dfs_layout_preset']
                ?? ($layouts['dfs_layout_preset'] ?? 'layout_01');

            // Post ids and term ids become names and category paths.
            $meta = Portable::to_portable($options, (int) $post->ID);

            // The preset has its own column; keeping the duplicate inside the
            // meta would let the two disagree after a hand edit.
            unset($meta['dfs_layout_preset']);

            $records[] = [
                'fields' => [
                    'title'         => $post->post_title,
                    'slug'          => $post->post_name,
                    'status'        => $post->post_status,
                    'layout_preset' => $preset,
                ],
                'meta'   => $meta,
            ];
        }

        return $records;
    }

    /**
     * GET /tools/listings
     */
    public function get_listings(WP_REST_Request $request)
    {
        // As in get_domains(): match what the export includes.
        $posts = get_posts([
            'post_type'      => 'domain_listing',
            'posts_per_page' => -1,
            'post_status'    => self::EXPORT_STATUSES,
        ]);
        $data = array_map(function ($post) {
            return [
                'id'    => $post->ID,
                'label' => $post->post_title
            ];
        }, $posts);

        return rest_ensure_response($data);
    }

    /**
     * POST /tools/export/listings — streams the export file and exits.
     *
     * Built from listing_records() so a single-type export and a bundle cannot
     * disagree about what a listing is — the same reason domain_records() and
     * template_records() exist.
     */
    public function export_listings(WP_REST_Request $request)
    {
        $type    = $request->get_param('file_type') ?: 'csv';
        $records = $this->listing_records($this->selected_ids($request, 'listings'));

        // Union of every option key across the batch, so a value present on one
        // listing still gets a column when the first listing lacks it.
        $all_keys = [];
        foreach ($records as $record) {
            foreach (array_keys($record['meta']) as $key) {
                $all_keys[$key] = $key;
            }
        }

        while (ob_get_level()) {
            ob_end_clean();
        }

        if ($type === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="listings.json"');

            echo wp_json_encode($records);
            exit;
        }

        if ($type === 'xml') {
            header('Content-Type: text/xml; charset=utf-8');
            header('Content-Disposition: attachment; filename="listings.xml"');

            echo '<?xml version="1.0" encoding="UTF-8"?>';
            echo '<listings>';

            foreach ($records as $record) {
                echo '<listing>';
                echo '<title>' . esc_xml((string) $record['title']) . '</title>';
                echo '<slug>' . esc_xml((string) $record['slug']) . '</slug>';
                echo '<status>' . esc_xml((string) $record['status']) . '</status>';
                echo '<layout>' . esc_xml((string) $record['layout']) . '</layout>';

                echo '<meta>';
                foreach ($record['meta'] as $key => $val) {
                    // xml_tag() rather than sanitize_key(), which strips dashes
                    // and would rename any dashed option key on the way out so
                    // that it could never be read back in.
                    $tag = $this->xml_tag((string) $key);
                    $val = is_array($val) ? wp_json_encode($val) : (string) $val;
                    echo '<' . esc_html($tag) . '>' . esc_xml($val) . '</' . esc_html($tag) . '>';
                }
                echo '</meta>';

                echo '</listing>';
            }

            echo '</listings>';
            exit;
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="listings.csv"');

        $out = self::open_php_stream('php://output', 'w');

        $headers = ['Title', 'Slug', 'Status', 'Layout'];
        foreach ($all_keys as $key) {
            $headers[] = self::listing_label($key);
        }
        fputcsv($out, self::csv_row($headers), ',', '"', '\\');

        foreach ($records as $record) {
            $row = [
                $record['title'],
                $record['slug'],
                $record['status'],
                $record['layout'],
            ];

            foreach ($all_keys as $key) {
                $value = $record['meta'][$key] ?? '';
                $row[] = is_array($value) ? wp_json_encode($value) : $value;
            }

            fputcsv($out, self::csv_row($row), ',', '"', '\\');
        }

        self::stream_close($out);
        exit;
    }

    /**
     * The spreadsheet heading for a listing option key.
     *
     * Only underscores become spaces. Turning dashes into spaces as well read
     * better but was not reversible — `dfs-gap` and `dfs_gap` both became
     * "Dfs Gap", and the importer, which can only put underscores back, renamed
     * every dashed key on re-import and dropped whatever it had been set to.
     *
     * @param string $key Option key.
     * @return string
     */
    private static function listing_label(string $key): string
    {
        return ucwords(str_replace('_', ' ', $key));
    }

    /**
     * Columns a listing row carries as post fields rather than option meta.
     *
     * @var string[]
     */
    private const LISTING_RESERVED = ['title', 'slug', 'layout', 'status'];

    /**
     * POST /tools/import/listings
     *
     * Built the same way as the template importer: the three formats differ only
     * in how a file becomes rows, and everything after that is shared. They each
     * had their own copy of the conflict handling and the meta write, and the
     * copies had already drifted — only this one hard-deleted on "replace", none
     * of them counted a skipped row, and the CSV branch rejected any row whose
     * column count did not match the header exactly, so a trailing newline
     * counted as a failed import.
     */
    public function import_listings(WP_REST_Request $request)
    {
        $file = $this->uploaded_file($request);
        if (! $file) {
            return new WP_REST_Response(['message' => 'No file uploaded'], 400);
        }

        $type = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (! in_array($type, ['csv', 'xml', 'json'], true)) {
            return new WP_REST_Response([
                'message' => esc_html__('Unsupported file type. Please upload a CSV, XML or JSON file.', 'domain-for-sale'),
            ], 400);
        }

        $conflict_action = sanitize_text_field($request->get_param('conflict_action') ?: 'ignore');

        $rows = $this->parse_listing_rows($file, $type);
        if ($rows instanceof WP_REST_Response) {
            return $rows;
        }

        $imported = 0;
        $failed   = 0;
        $skipped  = 0;

        foreach ($rows as $row) {
            $title = (string) ($row['title'] ?? '');
            $slug  = sanitize_title($row['slug'] ?? '');

            // A listing's title is its handle in the UI, so a row naming one but
            // no slug is a usable row rather than a broken one.
            if ('' === $slug) {
                $slug = sanitize_title($title);
            }
            if ('' === $slug) {
                $failed++;
                continue;
            }

            $existing_id = $this->existing_listing_id($slug);
            $replace_id  = 0;

            if ($existing_id) {
                if ($conflict_action === 'ignore') {
                    $skipped++;
                    continue;
                }
                if ($conflict_action === 'replace') {
                    // In place, not delete-and-recreate: the listing's post id is
                    // what its shortcode, its page assignment and any menu link
                    // point at.
                    $replace_id = $existing_id;
                }
                if ($conflict_action === 'keepboth') {
                    $slug = wp_unique_post_slug($slug, 0, 'publish', 'domain_listing', 0);
                }
            }

            $postarr = [
                'post_type'   => 'domain_listing',
                'post_title'  => sanitize_text_field($title),
                'post_name'   => $slug,
                'post_status' => $this->normalize_status($row['status'] ?? ''),
            ];

            if ($replace_id > 0) {
                $postarr['ID'] = $replace_id;
                $updated       = wp_update_post($postarr, true);
                $post_id       = is_wp_error($updated) ? $updated : $replace_id;
            } else {
                $post_id = wp_insert_post($postarr, true);
            }

            if (is_wp_error($post_id) || ! $post_id) {
                $failed++;
                continue;
            }

            $layout = sanitize_text_field((string) ($row['layout'] ?? '')) ?: 'grid_layout';

            update_post_meta((int) $post_id, 'listing_layouts', ['listing_layout_preset' => $layout]);

            // A listing's blob carries its own artwork — a header image, an
            // empty-state graphic, whatever the layout in use stores — and none
            // of it was being brought across, so an imported listing rendered
            // out of the source site's uploads directory.
            $listing_meta = (array) $this->media()->localize(
                is_array($row['meta'] ?? null) ? $row['meta'] : [],
                (int) $post_id
            );

            update_post_meta(
                (int) $post_id,
                'listing_template_options',
                ListingModel::normalize_buyer_filters($listing_meta)
            );

            $imported++;
        }

        if ($imported === 0 && $failed > 0) {
            return new WP_REST_Response($this->with_media([
                'message'  => sprintf(
                    /* translators: %d: number of rows that could not be imported. */
                    _n('Import failed — %d row could not be imported.', 'Import failed — %d rows could not be imported.', $failed, 'domain-for-sale'),
                    $failed
                ),
                'imported' => 0,
                'failed'   => $failed,
            ]), 422);
        }

        if ($imported === 0) {
            return rest_ensure_response($this->with_media([
                'message'  => $skipped > 0
                    ? sprintf(
                        /* translators: %d: number of listings that already existed. */
                        _n(
                            '%d listing already exists and was skipped.',
                            '%d listings already exist and were skipped.',
                            $skipped,
                            'domain-for-sale'
                        ),
                        $skipped
                    )
                    : esc_html__('No new listings were imported.', 'domain-for-sale'),
                'imported' => 0,
                'skipped'  => $skipped,
                'failed'   => 0,
            ]));
        }

        return rest_ensure_response($this->with_media([
            'message'  => sprintf(
                /* translators: %d: number of listings imported. */
                _n('%d listing imported successfully.', '%d listings imported successfully.', $imported, 'domain-for-sale'),
                $imported
            ),
            'imported' => $imported,
            'skipped'  => $skipped,
            'failed'   => $failed,
        ]));
    }

    /**
     * The listing a row would collide with, or 0.
     *
     * @param string $slug Post slug from the row.
     * @return int
     */
    private function existing_listing_id(string $slug): int
    {
        if ('' === $slug) {
            return 0;
        }

        $found = get_posts([
            'post_type'   => 'domain_listing',
            'name'        => $slug,
            'post_status' => self::LOOKUP_STATUSES,
            'numberposts' => 1,
        ]);

        return $found ? (int) $found[0]->ID : 0;
    }

    /**
     * Normalize an uploaded listing file into plain rows.
     *
     * Each row is ['title', 'slug', 'status', 'layout', 'meta'], so the importer
     * above has one shape to deal with rather than three.
     *
     * @param array  $file The uploaded file entry.
     * @param string $type Extension: csv, json or xml.
     * @return array|WP_REST_Response Rows, or an error response.
     */
    private function parse_listing_rows(array $file, string $type)
    {
        $rows = [];

        if ($type === 'json') {
            $decoded = json_decode(file_get_contents($file['tmp_name']), true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            if (! is_array($decoded)) {
                return new WP_REST_Response(['message' => 'Invalid JSON file'], 400);
            }

            foreach ($decoded as $data) {
                if (! is_array($data)) {
                    continue;
                }
                $rows[] = [
                    'title'  => (string) ($data['title'] ?? ''),
                    'slug'   => (string) ($data['slug'] ?? ''),
                    'status' => (string) ($data['status'] ?? ''),
                    'layout' => (string) ($data['layout'] ?? ''),
                    'meta'   => is_array($data['meta'] ?? null) ? $data['meta'] : [],
                ];
            }

            return $rows;
        }

        if ($type === 'xml') {
            libxml_use_internal_errors(true);
            $xml = simplexml_load_file($file['tmp_name'], 'SimpleXMLElement', LIBXML_NOCDATA);
            if (! $xml) {
                return new WP_REST_Response(['message' => 'Invalid XML file'], 400);
            }

            foreach ($xml->listing as $item) {
                $meta = [];
                if (isset($item->meta)) {
                    foreach ($item->meta->children() as $key => $value) {
                        $meta[(string) $key] = $this->decode_cell((string) $value, (string) $key);
                    }
                }

                $rows[] = [
                    'title'  => (string) $item->title,
                    'slug'   => (string) $item->slug,
                    'status' => (string) ($item->status ?? ''),
                    'layout' => (string) ($item->layout ?? ''),
                    'meta'   => $meta,
                ];
            }

            return $rows;
        }

        $handle = $this->open_csv_stream($file['tmp_name']);
        if (! $handle) {
            return new WP_REST_Response(['message' => 'Cannot read file'], 400);
        }

        $header = $this->normalize_csv_headers(fgetcsv($handle, null, ',', '"', '\\'));
        if (empty($header)) {
            self::stream_close($handle);
            return new WP_REST_Response(['message' => 'Invalid CSV header'], 400);
        }

        while (($row = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
            // Blank lines (a trailing newline, a spacer row) are not failures.
            if ($row === [null] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                continue;
            }

            // Pad/truncate to the header width so a minor column-count mismatch
            // does not discard an otherwise-valid row, exactly as the domain and
            // template importers do.
            if (count($row) !== count($header)) {
                $row = array_slice(array_pad($row, count($header), ''), 0, count($header));
            }

            $data = array_combine($header, $row);
            $meta = [];

            foreach ($data as $key => $value) {
                if (in_array($key, self::LISTING_RESERVED, true)) {
                    continue;
                }
                $meta[$key] = $this->decode_cell(self::csv_uncell((string) $value), $key);
            }

            $rows[] = [
                'title'  => self::csv_uncell((string) ($data['title'] ?? '')),
                'slug'   => (string) ($data['slug'] ?? ''),
                'status' => (string) ($data['status'] ?? ''),
                'layout' => (string) ($data['layout'] ?? ''),
                'meta'   => $meta,
            ];
        }

        self::stream_close($handle);

        return $rows;
    }

    /**
     * Columns a template row carries as post fields rather than option meta.
     *
     * @var string[]
     */
    private const TEMPLATE_RESERVED = [
        'template_title',
        'template_slug',
        'layout_preset',
        'status',
        // Accepted so a domain export or a pre-3.7.0 file can be fed to the
        // template importer without those columns landing in the options blob.
        'domain_title',
        'domain_slug',
    ];

    /**
     * POST /tools/import/templates
     *
     * Accepts the same three formats as every other importer. A row is the
     * design half of a landing page; the domain it renders is referenced by
     * name, so importing templates onto a site whose domains are already there
     * reconnects them, and importing onto a site without them leaves the
     * template unpointed rather than pointing it at the wrong domain.
     */
    public function import_templates(WP_REST_Request $request)
    {
        $file = $this->uploaded_file($request);
        if (! $file) {
            return new WP_REST_Response(['message' => 'No file uploaded'], 400);
        }

        $type = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (! in_array($type, ['csv', 'xml', 'json'], true)) {
            return new WP_REST_Response([
                'message' => esc_html__('Unsupported file type. Please upload a CSV, XML or JSON file.', 'domain-for-sale'),
            ], 400);
        }

        $conflict_action = sanitize_text_field($request->get_param('conflict_action') ?: 'ignore');

        $rows = $this->parse_template_rows($file, $type);
        if ($rows instanceof WP_REST_Response) {
            return $rows;
        }

        $imported = 0;
        $failed   = 0;
        $skipped  = 0;

        foreach ($rows as $row) {
            $title = (string) ($row['title'] ?? '');
            $slug  = sanitize_title($row['slug'] ?? '');

            // A template's title is optional, so the slug is its handle. Derive
            // one from the title rather than rejecting the row outright.
            if ('' === $slug) {
                $slug = sanitize_title($title);
            }
            if ('' === $slug) {
                $failed++;
                continue;
            }

            $existing_id = $this->existing_template_id($slug);
            $replace_id  = 0;

            if ($existing_id) {
                if ($conflict_action === 'ignore') {
                    $skipped++;
                    continue;
                }
                if ($conflict_action === 'replace') {
                    // Overwritten in place rather than deleted and re-created,
                    // for the same reason the domain importer does it: the post
                    // id is what the domain↔template relation, the page
                    // assignment and any menu link hang off, and a delete would
                    // strand every one of them on an id that no longer exists.
                    $replace_id = $existing_id;
                }
                if ($conflict_action === 'keepboth') {
                    $slug = wp_unique_post_slug($slug, 0, 'publish', DomainModel::TEMPLATE_POST_TYPE, 0);
                }
            }

            $postarr = [
                'post_type'   => DomainModel::TEMPLATE_POST_TYPE,
                'post_title'  => sanitize_text_field($title),
                'post_name'   => $slug,
                'post_status' => $this->normalize_status($row['status'] ?? ''),
            ];

            if ($replace_id > 0) {
                $postarr['ID'] = $replace_id;
                $updated       = wp_update_post($postarr, true);
                $post_id       = is_wp_error($updated) ? $updated : $replace_id;
            } else {
                $post_id = wp_insert_post($postarr, true);
            }

            if (is_wp_error($post_id)) {
                $failed++;
                continue;
            }

            $this->persist_template((int) $post_id, $row['meta'], (string) ($row['layout_preset'] ?? ''));

            $imported++;
        }

        if ($imported === 0 && $failed > 0) {
            return new WP_REST_Response($this->with_media([
                'message'  => sprintf(
                    /* translators: %d: number of rows that could not be imported. */
                    _n('Import failed — %d row could not be imported.', 'Import failed — %d rows could not be imported.', $failed, 'domain-for-sale'),
                    $failed
                ),
                'imported' => 0,
                'failed'   => $failed,
            ]), 422);
        }

        if ($imported === 0) {
            return rest_ensure_response($this->with_media([
                'message'  => $skipped > 0
                    ? sprintf(
                        /* translators: %d: number of templates that already existed. */
                        _n(
                            '%d template already exists and was skipped.',
                            '%d templates already exist and were skipped.',
                            $skipped,
                            'domain-for-sale'
                        ),
                        $skipped
                    )
                    : esc_html__('No new templates were imported.', 'domain-for-sale'),
                'imported' => 0,
                'skipped'  => $skipped,
                'failed'   => 0,
            ]));
        }

        return rest_ensure_response($this->with_media([
            'message'  => sprintf(
                /* translators: %d: number of templates imported. */
                _n('%d template imported successfully.', '%d templates imported successfully.', $imported, 'domain-for-sale'),
                $imported
            ),
            'imported' => $imported,
            'skipped'  => $skipped,
            'failed'   => $failed,
        ]));
    }

    /**
     * Everything that happens to a template post after its row is parsed.
     *
     * @param int    $post_id       The template just inserted.
     * @param array  $meta          Its options, still holding portable refs.
     * @param string $layout_preset Layout preset column, '' to fall back.
     * @return void
     */
    private function persist_template(int $post_id, array $meta, string $layout_preset): void
    {
        // Resolved before from_portable(), which drops names it cannot match —
        // that is the right behaviour for a recommendation list, but for the
        // template's own domain it would leave the template rendering nothing.
        $domain_id = $this->ensure_domain($meta[DomainModel::SELECTED_DOMAIN_KEY] ?? '');

        // Domain names → post ids, category paths → term ids.
        $meta = Portable::from_portable($meta);

        $meta[DomainModel::SELECTED_DOMAIN_KEY] = $domain_id;

        $preset = sanitize_title($layout_preset ?: ($meta['dfs_layout_preset'] ?? 'layout_01'));
        $preset = $preset ?: 'layout_01';

        // The canonical home for the preset is the options blob; `dfs_layouts`
        // is kept in step for anything still reading the pre-3.6.0 location.
        $meta['dfs_layout_preset'] = $preset;

        // A file exported from a Pro site can name a page-replacement mode this
        // build has no code to apply. `PostsRest` refuses those two values on
        // save, but an import is a second way into the very same meta and it
        // bypassed that gate entirely — the template would be stored claiming
        // to have taken a page over while the page carried on rendering itself.
        // Reset to the mode that always works rather than dropped, so the
        // template is still usable via its shortcode.
        if (DomainForSalePageOptions::is_pro_apply_mode($meta['dfs_apply_on'] ?? '')) {
            $meta['dfs_apply_on'] = 'shortcode';
        }

        $meta = $this->sideload_template_images($meta, $post_id);

        update_post_meta($post_id, DomainModel::OPTIONS_KEY, $meta);
        update_post_meta($post_id, 'dfs_layouts', ['dfs_layout_preset' => $preset]);

        // The same three things a save does, so an imported template is
        // indistinguishable from one built in the editor.
        DomainResolver::sync_relation($post_id, $meta);
        DomainModel::freeze_view($post_id, $meta);
        $this->sync_categories($post_id, $meta);
    }

    /**
     * Download the images a template's design references into the Media Library.
     *
     * The background image is the one a template is guaranteed to have, but it
     * is no longer the only one this looks at: the whole design blob is walked,
     * so a section image, a decorative asset or anything a later layout adds is
     * brought across without this method having to be told it exists. The
     * previous version named `dfs-background` alone, which is why a template
     * importing cleanly could still be pulling half its artwork from the site
     * the file was exported from.
     *
     * The domain logo belongs to the domain and is handled by the domain
     * importer.
     *
     * @param array $meta    Template options.
     * @param int   $post_id The template post.
     * @return array
     */
    private function sideload_template_images(array $meta, int $post_id): array
    {
        return (array) $this->media()->localize($meta, $post_id);
    }

    /**
     * Normalize an uploaded template file into plain rows.
     *
     * Each row is ['title', 'slug', 'status', 'layout_preset', 'meta'], so the
     * importer above has one shape to deal with rather than three.
     *
     * @param array  $file The uploaded file entry.
     * @param string $type Extension: csv, json or xml.
     * @return array|WP_REST_Response Rows, or an error response.
     */
    private function parse_template_rows(array $file, string $type)
    {
        $rows = [];

        if ($type === 'json') {
            $decoded = json_decode(file_get_contents($file['tmp_name']), true);
            if (! is_array($decoded)) {
                return new WP_REST_Response(['message' => 'Invalid JSON file'], 400);
            }

            foreach ($decoded as $data) {
                if (! is_array($data)) {
                    continue;
                }
                $rows[] = [
                    'title'         => (string) ($data['template_title'] ?? $data['title'] ?? ''),
                    'slug'          => (string) ($data['template_slug'] ?? $data['slug'] ?? ''),
                    'status'        => (string) ($data['status'] ?? ''),
                    'layout_preset' => (string) ($data['layout_preset'] ?? ''),
                    'meta'          => is_array($data['meta'] ?? null) ? $data['meta'] : [],
                ];
            }

            return $rows;
        }

        if ($type === 'xml') {
            libxml_use_internal_errors(true);
            $xml = simplexml_load_file($file['tmp_name'], 'SimpleXMLElement', LIBXML_NOCDATA);
            if (! $xml) {
                return new WP_REST_Response(['message' => 'Invalid XML file'], 400);
            }

            foreach ($xml->template as $item) {
                $meta = [];
                if (isset($item->meta)) {
                    foreach ($item->meta->children() as $key => $value) {
                        $meta[(string) $key] = $this->decode_cell((string) $value, (string) $key);
                    }
                }

                $rows[] = [
                    'title'         => (string) $item->title,
                    'slug'          => (string) $item->slug,
                    'status'        => (string) ($item->status ?? ''),
                    'layout_preset' => (string) ($item->layout_preset ?? ''),
                    'meta'          => $meta,
                ];
            }

            return $rows;
        }

        $handle = $this->open_csv_stream($file['tmp_name']);
        if (! $handle) {
            return new WP_REST_Response(['message' => 'Cannot read file'], 400);
        }

        $header = $this->normalize_csv_headers(fgetcsv($handle, null, ',', '"', '\\'));
        if (empty($header)) {
            self::stream_close($handle);
            return new WP_REST_Response(['message' => 'Invalid CSV header'], 400);
        }

        while (($row = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
            // Blank lines (a trailing newline, a spacer row) are not failures.
            if ($row === [null] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                continue;
            }

            if (count($row) !== count($header)) {
                $row = array_slice(array_pad($row, count($header), ''), 0, count($header));
            }

            $data = array_combine($header, $row);
            $meta = [];

            foreach ($data as $key => $value) {
                if (in_array($key, self::TEMPLATE_RESERVED, true)) {
                    continue;
                }
                $alias = $this->alias_key($key, DomainModel::TEMPLATE_POST_TYPE);
                $meta[$alias] = $this->decode_cell(self::csv_uncell((string) $value), $alias);
            }

            $rows[] = [
                // A pre-3.7.0 file names the columns after domains; read those
                // as the template's title/slug so such a file still imports.
                'title'         => self::csv_uncell((string) ($data['template_title'] ?? $data['domain_title'] ?? '')),
                'slug'          => self::csv_uncell((string) ($data['template_slug'] ?? $data['domain_slug'] ?? '')),
                'status'        => (string) ($data['status'] ?? ''),
                'layout_preset' => (string) ($data['layout_preset'] ?? ''),
                'meta'          => $meta,
            ];
        }

        self::stream_close($handle);

        return $rows;
    }

    /**
     * Turn a cell into the value it represents: JSON where the column holds a
     * structure (typography, colour scheme, repeaters), plain text otherwise.
     *
     * @param string $value Raw cell.
     * @return mixed
     */
    private function decode_cell(string $value, string $key = '')
    {
        $decoded = json_decode($value, true);

        if (json_last_error() === JSON_ERROR_NONE && (is_array($decoded) || is_bool($decoded))) {
            return $decoded;
        }

        if (in_array($key, self::NUMERIC_KEYS, true) && is_numeric($value)) {
            return (float) $value;
        }

        // Rich text (Domain Description, Sale Content) must survive intact.
        // sanitize_text_field() strips every tag and collapses newlines, which
        // silently flattened multi-line descriptions on CSV and XML import
        // while JSON — which never took that path — kept them.
        return wp_kses_post($value);
    }

    /**
     * Option keys stored as numbers, so a price does not come back as a string.
     *
     * @var string[]
     */
    private const NUMERIC_KEYS = [
        'asking_price',
        'reduced_price',
        'minimum_bid',
        'bid_increment',
        'reserve_price',
    ];

    /**
     * The template a row would collide with, or 0. Templates have no unique
     * name of their own, so the slug is the handle.
     *
     * @param string $slug Post slug from the row.
     * @return int
     */
    private function existing_template_id(string $slug): int
    {
        if ('' === $slug) {
            return 0;
        }

        $found = get_posts([
            'post_type'   => DomainModel::TEMPLATE_POST_TYPE,
            'name'        => $slug,
            'post_status' => self::LOOKUP_STATUSES,
            'numberposts' => 1,
        ]);

        return $found ? (int) $found[0]->ID : 0;
    }

    /**
     * POST /tools/conflicts/templates
     */
    public function check_template_conflicts(WP_REST_Request $request)
    {
        $file = $this->uploaded_file($request);
        if (! $file) {
            return new WP_REST_Response(['message' => 'No file uploaded'], 400);
        }

        $type = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (! in_array($type, ['csv', 'xml', 'json'], true)) {
            return new WP_REST_Response(['message' => 'Unsupported file type'], 400);
        }

        $rows = $this->parse_template_rows($file, $type);
        if ($rows instanceof WP_REST_Response) {
            return $rows;
        }

        $conflicts = [];

        foreach ($rows as $row) {
            $slug = sanitize_title($row['slug'] ?? '') ?: sanitize_title($row['title'] ?? '');
            if ('' === $slug) {
                continue;
            }

            if ($this->existing_template_id($slug)) {
                // Report the title where there is one — that is what the dialog
                // asks the user to skip or replace.
                $conflicts[] = ($row['title'] ?? '') !== '' ? $row['title'] : $slug;
            }
        }

        return rest_ensure_response([
            'conflicts' => array_values(array_unique($conflicts)),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    // Combined bundle: every selected kind of data in one file.
    //
    // The per-kind routes above each stream one file, which meant "export
    // everything" was four downloads a visitor had to keep together by hand.
    // A bundle carries the same payloads, nested under the kind they belong to,
    // so one file restores a site.
    //
    // The payload is deliberately the *same* array each single-type JSON export
    // already produces. That is what makes the import side cheap: a section is
    // handed to the existing importer for its kind untouched, so bundles and
    // single files travel through one set of tested rules rather than two.
    // ─────────────────────────────────────────────────────────────────────

    /** The kinds a bundle can carry, in the order they are written and read. */
    private const BUNDLE_SECTIONS = ['domains', 'templates', 'listings', 'settings'];

    /**
     * Every listing as an export row, in the shape the JSON export writes.
     *
     * @param int[]|null $ids Restrict to these post ids, or null for all.
     * @return array<int,array>
     */
    private function listing_records(?array $ids): array
    {
        $args = [
            'post_type'      => 'domain_listing',
            'posts_per_page' => -1,
            // Drafts and private listings are part of the site's content, and
            // the domain and template exports have always carried theirs. This
            // one was left on get_posts()' 'publish' default, so a draft listing
            // was silently missing from its own export.
            'post_status'    => self::EXPORT_STATUSES,
        ];

        if ($ids !== null) {
            $args['post__in'] = $ids;
            $args['orderby']  = 'post__in';
        }

        $rows = [];
        foreach (get_posts($args) as $post) {
            $layouts = get_post_meta($post->ID, 'listing_layouts', true);
            $meta    = get_post_meta($post->ID, 'listing_template_options', true);

            $rows[] = [
                'title'  => $post->post_title,
                'slug'   => $post->post_name,
                'status' => $post->post_status,
                'layout' => is_array($layouts) ? ($layouts['listing_layout_preset'] ?? 'grid_layout') : 'grid_layout',
                'meta'   => is_array($meta) ? $meta : [],
            ];
        }

        return $rows;
    }

    /**
     * Which sections a bundle request asked for.
     *
     * Unknown names are dropped rather than trusted, and "all" (or nothing at
     * all) means every section — the same convention selected_ids() uses.
     *
     * @param WP_REST_Request $request REST request.
     * @return string[]
     */
    private function bundle_sections(WP_REST_Request $request): array
    {
        $raw = $request->get_param('sections');

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw     = is_array($decoded) ? $decoded : array_filter([$raw]);
        }

        if (! is_array($raw) || $raw === [] || in_array('all', $raw, true)) {
            return self::BUNDLE_SECTIONS;
        }

        $wanted = array_values(array_intersect(self::BUNDLE_SECTIONS, array_map('strval', $raw)));

        return $wanted ?: self::BUNDLE_SECTIONS;
    }

    /**
     * The bundle payload for the given sections.
     *
     * Each section holds exactly what that kind's own JSON export holds, so the
     * importer for it can read a section verbatim.
     *
     * @param string[] $sections Section names.
     * @return array<string,mixed>
     */
    private function collect_bundle(array $sections): array
    {
        $payload = [];

        if (in_array('domains', $sections, true)) {
            $payload['domains'] = array_map(static function ($record) {
                return [
                    'domain_title' => $record['fields']['title'] ?? '',
                    'domain_slug'  => $record['fields']['slug'] ?? '',
                    'status'       => $record['fields']['status'] ?? '',
                    'meta'         => $record['meta'],
                ];
            }, $this->domain_records(null));
        }

        if (in_array('templates', $sections, true)) {
            $payload['templates'] = array_map(static function ($record) {
                return [
                    'template_title' => $record['fields']['title'] ?? '',
                    'template_slug'  => $record['fields']['slug'] ?? '',
                    'status'         => $record['fields']['status'] ?? '',
                    'layout_preset'  => $record['fields']['layout_preset'] ?? 'layout_01',
                    'meta'           => $record['meta'],
                ];
            }, $this->template_records(null));
        }

        if (in_array('listings', $sections, true)) {
            $payload['listings'] = $this->listing_records(null);
        }

        if (in_array('settings', $sections, true)) {
            $settings = get_option('dfs-opt');
            $payload['settings'] = is_array($settings) ? $settings : [];
        }

        return $payload;
    }

    /**
     * POST /tools/export/bundle — the selected sections as one file.
     */
    public function export_bundle(WP_REST_Request $request)
    {
        $format = strtolower((string) ($request->get_param('file_type') ?: 'json'));
        if (! in_array($format, ['csv', 'xml', 'json'], true)) {
            $format = 'json';
        }

        $payload = $this->collect_bundle($this->bundle_sections($request));

        while (ob_get_level()) {
            ob_end_clean();
        }

        $filename = 'domain-for-sale-export-' . gmdate('d-m-Y') . '.' . $format;

        if ($format === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            echo wp_json_encode([
                'dfs_bundle' => 1,
                'generated'  => gmdate('c'),
                'sections'   => $payload,
            ]);
            exit;
        }

        if ($format === 'xml') {
            header('Content-Type: text/xml; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            echo '<?xml version="1.0" encoding="UTF-8"?>';
            echo '<dfs-bundle version="1">';

            foreach ($payload as $section => $rows) {
                echo '<' . esc_html($section) . '>';

                if ($section === 'settings') {
                    // A map, not a list of records: one element per option.
                    echo $this->bundle_xml_meta(is_array($rows) ? $rows : []); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped within.
                } else {
                    $item = rtrim($section, 's');
                    foreach ($rows as $row) {
                        echo '<' . esc_html($item) . '>';
                        foreach ($row as $key => $value) {
                            if ($key === 'meta') {
                                echo '<meta>';
                                echo $this->bundle_xml_meta(is_array($value) ? $value : []); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped within.
                                echo '</meta>';
                                continue;
                            }
                            $tag = $this->xml_tag((string) $key);
                            echo '<' . esc_html($tag) . '>' . esc_xml((string) $value) . '</' . esc_html($tag) . '>';
                        }
                        echo '</' . esc_html($item) . '>';
                    }
                }

                echo '</' . esc_html($section) . '>';
            }

            echo '</dfs-bundle>';
            exit;
        }

        // CSV. A spreadsheet is one table and a bundle is four different ones,
        // so every row names its section and carries its options as a single
        // JSON cell. Exploding those into columns instead would mean a header
        // row that is the union of every field of every kind — hundreds of
        // columns, nearly all blank on any given row.
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = self::open_php_stream('php://output', 'w');
        fputcsv($out, ['section', 'title', 'slug', 'status', 'layout_preset', 'data'], ',', '"', '\\');

        foreach ($payload as $section => $rows) {
            if ($section === 'settings') {
                fputcsv($out, ['settings', '', '', '', '', wp_json_encode($rows)], ',', '"', '\\');
                continue;
            }

            foreach ($rows as $row) {
                fputcsv($out, self::csv_row([
                    $section,
                    $row['domain_title'] ?? $row['template_title'] ?? $row['title'] ?? '',
                    $row['domain_slug'] ?? $row['template_slug'] ?? $row['slug'] ?? '',
                    $row['status'] ?? '',
                    $row['layout_preset'] ?? $row['layout'] ?? '',
                    wp_json_encode($row['meta'] ?? []),
                ]), ',', '"', '\\');
            }
        }

        self::stream_close($out);
        exit;
    }

    /**
     * An options map as XML elements, values JSON-encoded when they are arrays.
     *
     * @param array $meta Option map.
     * @return string
     */
    private function bundle_xml_meta(array $meta): string
    {
        $xml = '';
        foreach ($meta as $key => $value) {
            $tag   = $this->xml_tag((string) $key);
            $value = is_array($value) ? wp_json_encode($value) : (string) $value;
            $xml  .= '<' . esc_html($tag) . '>' . esc_xml($value) . '</' . esc_html($tag) . '>';
        }

        return $xml;
    }

    /** Which importer owns each section. */
    private const BUNDLE_HANDLERS = [
        'domains'   => 'import_domains',
        'templates' => 'import_templates',
        'listings'  => 'import_listings',
        'settings'  => 'import_settings',
    ];

    /**
     * POST /tools/import/bundle — one upload, whatever it happens to contain.
     *
     * The Settings screen has a single upload field, so this has to work out
     * both the format and the kind of data for itself.
     *
     * Two shapes arrive here. A bundle is split into sections and each is handed
     * to the importer that owns that kind. Anything else is a single-kind export
     * from one of the list screens — those are passed straight through to their
     * own importer, file untouched, so a CSV or XML written before bundles
     * existed still imports through exactly the parser it was written for.
     *
     * Either way nothing about how a domain, template or listing is persisted is
     * duplicated here; this route only works out where a file should go.
     *
     * The `sections` param narrows what is taken from the file. It is what the
     * seller chose on the Import screen, and it is applied to the parsed file
     * rather than to the upload: a bundle holding all four kinds imports only
     * the chosen one, and the other three are left exactly as they were.
     * Absent, or "all", means take whatever the file holds.
     */
    public function import_bundle(WP_REST_Request $request)
    {
        $file = $this->uploaded_file($request);
        if (! $file) {
            return new WP_REST_Response(['message' => esc_html__('No file uploaded', 'domain-for-sale')], 400);
        }

        $extension = strtolower((string) pathinfo($file['name'], PATHINFO_EXTENSION));
        if (! in_array($extension, ['csv', 'xml', 'json'], true)) {
            return new WP_REST_Response([
                'message' => esc_html__('Unsupported file type. Please upload a CSV, XML or JSON file.', 'domain-for-sale'),
            ], 400);
        }

        $contents = file_get_contents($file['tmp_name']); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if ($contents === false || trim($contents) === '') {
            return new WP_REST_Response(['message' => esc_html__('The file is empty.', 'domain-for-sale')], 400);
        }

        $conflict_action = sanitize_text_field((string) ($request->get_param('conflict_action') ?: 'ignore'));
        $wanted          = $this->bundle_sections($request);
        $sections        = $this->parse_bundle($contents, $extension);

        // Not a bundle: a single-kind export, delegated in its own dialect.
        if ($sections === null) {
            $kind = $this->sniff_single_kind($contents, $extension);

            if (! $kind) {
                return new WP_REST_Response([
                    'message' => esc_html__('Could not tell what this file contains. Please upload a Domain For Sale export.', 'domain-for-sale'),
                ], 400);
            }

            // Refused rather than quietly ignored: the seller picked a section
            // and handed over a file of something else, and one of the two is a
            // mistake worth hearing about before anything is written.
            if (! in_array($kind, $wanted, true)) {
                return new WP_REST_Response([
                    'message' => sprintf(
                        /* translators: 1: what the file holds, 2: what was selected. */
                        esc_html__('This file contains %1$s, but %2$s was selected for import. Choose the matching section, or select All.', 'domain-for-sale'),
                        $this->section_label($kind),
                        $this->section_list_label($wanted)
                    ),
                ], 400);
            }

            $sub = new WP_REST_Request('POST', '/' . self::NS . '/tools/import/' . $kind);
            $sub->set_file_params(['file' => $file]);
            $sub->set_param('conflict_action', $conflict_action);

            $response = $this->{self::BUNDLE_HANDLERS[$kind]}($sub);
            $data     = $response instanceof WP_REST_Response ? (array) $response->get_data() : (array) $response;

            if ($response instanceof WP_REST_Response && $response->get_status() >= 400) {
                return $response;
            }

            return rest_ensure_response(array_merge($data, [
                'sections' => [$kind],
                'results'  => [$kind => $data],
            ]));
        }

        if ($sections === []) {
            return new WP_REST_Response([
                'message' => esc_html__('No domains, templates, listings or settings were found in this file.', 'domain-for-sale'),
            ], 400);
        }

        // The seller's choice, applied to the file's contents. Everything not
        // asked for is dropped here, before a single row is written — which is
        // what keeps importing one section from touching the other three.
        $available = array_keys($sections);
        $sections  = array_intersect_key($sections, array_flip($wanted));

        if ($sections === []) {
            return new WP_REST_Response([
                'message' => sprintf(
                    /* translators: 1: what was selected, 2: what the file holds. */
                    esc_html__('No %1$s data was found in this file — it contains %2$s. Choose the matching section, or select All.', 'domain-for-sale'),
                    $this->section_list_label($wanted),
                    $this->section_list_label($available)
                ),
            ], 400);
        }

        $results  = [];
        $imported = 0;
        $failed   = 0;
        $skipped  = 0;
        $errors   = [];

        // Settings last: the content is the part worth having land first if a
        // later section fails.
        foreach (['domains', 'templates', 'listings', 'settings'] as $section) {
            if (! isset($sections[$section])) {
                continue;
            }

            $result = $this->import_bundle_section($section, $sections[$section], $conflict_action);

            // The image counts belong to the file, not to a section of it: one
            // MediaImporter serves the whole request, so each section reports
            // the running total rather than its own share. Dropped here and
            // reported once at the end, where the number means what it says.
            unset($result['media']);

            $results[$section] = $result;

            if (! empty($result['error'])) {
                $errors[$section] = (string) ($result['message'] ?? '');
                continue;
            }

            $imported += (int) ($result['imported'] ?? 0);
            $failed   += (int) ($result['failed'] ?? 0);
            $skipped  += (int) ($result['skipped'] ?? 0);
        }

        // Every section refused. Reported as a failure rather than as a success
        // with zeroes in it: a screen that says "Imported: Domains, Settings"
        // over a database nothing was written to is worse than an error.
        if ($errors && count($errors) === count($results)) {
            return new WP_REST_Response([
                'message'  => sprintf(
                    /* translators: 1: section names, 2: the reason the first one gave. */
                    esc_html__('Nothing could be imported from this file (%1$s): %2$s', 'domain-for-sale'),
                    $this->section_list_label(array_keys($errors)),
                    (string) reset($errors)
                ),
                'sections' => [],
                'results'  => $results,
                'imported' => 0,
                'failed'   => 0,
                'skipped'  => 0,
            ], 422);
        }

        return rest_ensure_response($this->with_media([
            'message'  => $errors
                ? sprintf(
                    /* translators: %s: the section names that could not be imported. */
                    esc_html__('Import complete, but %s could not be imported.', 'domain-for-sale'),
                    $this->section_list_label(array_keys($errors))
                )
                : esc_html__('Import complete.', 'domain-for-sale'),
            // Only what actually landed, so the screen never names a section it
            // failed to write.
            'sections' => array_values(array_diff(array_keys($results), array_keys($errors))),
            // What the file also held but was not asked for, so the screen can
            // say plainly that it was left alone rather than leaving the seller
            // to wonder whether it was quietly overwritten.
            'ignored'  => array_values(array_diff($available, array_keys($results))),
            'results'  => $results,
            'imported' => $imported,
            'failed'   => $failed,
            'skipped'  => $skipped,
        ]));
    }

    /**
     * The human name of a bundle section.
     *
     * @param string $section Section name.
     * @return string
     */
    private function section_label(string $section): string
    {
        $labels = [
            'domains'   => esc_html__('Domains', 'domain-for-sale'),
            'templates' => esc_html__('Templates', 'domain-for-sale'),
            'listings'  => esc_html__('Domain Listings', 'domain-for-sale'),
            'settings'  => esc_html__('Settings', 'domain-for-sale'),
        ];

        return $labels[$section] ?? $section;
    }

    /**
     * Several section names as one readable list, e.g. "Domains and Settings".
     *
     * @param string[] $sections Section names.
     * @return string
     */
    private function section_list_label(array $sections): string
    {
        $labels = array_map([$this, 'section_label'], $sections);

        if (count($labels) < 2) {
            return (string) reset($labels);
        }

        $last = array_pop($labels);

        return sprintf(
            /* translators: 1: a comma-separated list, 2: the final item. */
            esc_html__('%1$s and %2$s', 'domain-for-sale'),
            implode(esc_html__(', ', 'domain-for-sale'), $labels),
            $last
        );
    }

    /**
     * Hand one bundle section to the importer that owns that kind of data.
     *
     * The section is written to a temporary .json file and passed through a
     * synthesized request, because that is exactly the interface those handlers
     * already take — and a bundle section is, by construction, the same array
     * that kind's JSON export produces. Reaching into their internals instead
     * would mean a second path into the database that could drift from the
     * first.
     *
     * @param string $section         Section name.
     * @param mixed  $payload         Rows, or the settings map.
     * @param string $conflict_action What to do with rows that already exist.
     * @return array
     */
    private function import_bundle_section(string $section, $payload, string $conflict_action): array
    {
        if (! isset(self::BUNDLE_HANDLERS[$section])) {
            return ['message' => 'Unknown section.'];
        }

        if ($section !== 'settings' && ! $payload) {
            return ['imported' => 0, 'failed' => 0, 'skipped' => 0];
        }

        $path = wp_tempnam($section . '.json');
        if (! $path) {
            return [
                'message' => esc_html__('Could not create a temporary file.', 'domain-for-sale'),
                'error'   => true,
            ];
        }

        file_put_contents($path, wp_json_encode($payload)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

        // The importers read the kind of file from the name they are handed, and
        // wp_tempnam() produces a .tmp one — so the declared name ends in .json
        // even though the bytes live at $path.
        $sub = new WP_REST_Request('POST', '/' . self::NS . '/tools/import/' . $section);
        $sub->set_file_params([
            'file' => [
                'name'              => $section . '.json',
                'type'              => 'application/json',
                'tmp_name'          => $path,
                'error'             => 0,
                'size'              => (int) filesize($path),
                // This file is ours, not an upload — see uploaded_file().
                self::INTERNAL_FILE => true,
            ],
        ]);
        $sub->set_param('conflict_action', $conflict_action);

        $response = $this->{self::BUNDLE_HANDLERS[$section]}($sub);

        wp_delete_file($path);

        if ($response instanceof WP_REST_Response) {
            $data = (array) $response->get_data();

            // Carried up so import_bundle() can say a section failed instead of
            // reporting "Import complete." over four silent 400s.
            if ($response->get_status() >= 400) {
                $data['error'] = true;
            }

            return $data;
        }

        return is_array($response) ? $response : ['message' => 'Done.'];
    }

    /**
     * Read a bundle into per-section payloads.
     *
     * Returns null when the file is not a bundle at all — the caller treats that
     * as a single-kind export rather than as an error.
     *
     * @param string $contents  Raw file contents.
     * @param string $extension File extension, already validated.
     * @return array<string,mixed>|null
     */
    private function parse_bundle(string $contents, string $extension): ?array
    {
        if ($extension === 'json') {
            $data = json_decode($contents, true);

            // A bundle announces itself. Anything else is a single-kind export.
            if (! is_array($data) || ! isset($data['sections']) || ! is_array($data['sections'])) {
                return null;
            }

            return $this->known_sections($data['sections']);
        }

        if ($extension === 'xml') {
            $xml = $this->load_xml($contents);

            if ($xml === null || $xml->getName() !== 'dfs-bundle') {
                return null;
            }

            return $this->parse_bundle_xml($xml);
        }

        return $this->parse_bundle_csv($contents);
    }

    /**
     * Parse XML without letting a malformed document raise warnings.
     *
     * @param string $contents Raw XML.
     * @return \SimpleXMLElement|null
     */
    private function load_xml(string $contents)
    {
        $previous = libxml_use_internal_errors(true);
        $xml      = simplexml_load_string($contents);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $xml === false ? null : $xml;
    }

    /**
     * Drop anything that is not a section this plugin knows how to import.
     *
     * @param array $sections Raw section map.
     * @return array<string,mixed>
     */
    private function known_sections(array $sections): array
    {
        $known = [];
        foreach (self::BUNDLE_SECTIONS as $name) {
            if (isset($sections[$name]) && is_array($sections[$name])) {
                $known[$name] = $sections[$name];
            }
        }

        return $known;
    }

    /**
     * Which kind a single (non-bundle) export holds.
     *
     * Decided on what the file says about itself — its headings, root element or
     * column names — rather than on the filename, which a visitor is free to
     * change.
     *
     * @param string $contents  Raw file contents.
     * @param string $extension File extension.
     * @return string|null
     */
    private function sniff_single_kind(string $contents, string $extension): ?string
    {
        if ($extension === 'json') {
            $data = json_decode($contents, true);
            if (! is_array($data) || $data === []) {
                return null;
            }

            $first = reset($data);

            if (is_array($first)) {
                if (array_key_exists('domain_slug', $first) || array_key_exists('domain_title', $first)) {
                    return 'domains';
                }
                if (array_key_exists('template_slug', $first) || array_key_exists('template_title', $first)) {
                    return 'templates';
                }
                if (array_key_exists('layout', $first) && array_key_exists('slug', $first)) {
                    return 'listings';
                }
            }

            // Not a list of records — the settings export is a bare options map.
            return 'settings';
        }

        if ($extension === 'xml') {
            $xml = $this->load_xml($contents);
            if ($xml === null) {
                return null;
            }

            $root = $xml->getName();

            return in_array($root, ['domains', 'templates', 'listings'], true) ? $root : null;
        }

        $stream  = self::open_php_stream('php://temp', 'r+');
        self::stream_write($stream, $contents);
        rewind($stream);
        $headers = fgetcsv($stream, 0, ',', '"', '\\');
        self::stream_close($stream);

        if (! is_array($headers)) {
            return null;
        }

        return $this->sniff_csv_kind($this->normalize_csv_headers($headers));
    }

    /**
     * Read a bundle out of XML.
     *
     * @param \SimpleXMLElement $xml Parsed <dfs-bundle> document.
     * @return array<string,mixed>
     */
    private function parse_bundle_xml($xml): array
    {
        $sections = [];

        foreach ($xml->children() as $node) {
            $name = $node->getName();

            if (! in_array($name, self::BUNDLE_SECTIONS, true)) {
                continue;
            }

            if ($name === 'settings') {
                $sections['settings'] = $this->xml_meta_to_array($node);
                continue;
            }

            $rows = [];
            foreach ($node->children() as $item) {
                $row = [];
                foreach ($item->children() as $field) {
                    $key = $field->getName();

                    if ($key === 'meta') {
                        $row['meta'] = $this->xml_meta_to_array($field);
                        continue;
                    }

                    $row[$key] = (string) $field;
                }

                $rows[] = $row;
            }

            $sections[$name] = $rows;
        }

        return $sections;
    }

    /**
     * A <meta> element as an options map, decoding values that were arrays.
     *
     * @param \SimpleXMLElement $node Element whose children are option keys.
     * @return array
     */
    private function xml_meta_to_array($node): array
    {
        $meta = [];
        foreach ($node->children() as $child) {
            $key        = $child->getName();
            $meta[$key] = $this->decode_cell((string) $child, $key);
        }

        return $meta;
    }

    /**
     * Read a bundle out of CSV, or null when the file is a single-kind export.
     *
     * A bundle CSV names its section in the first column; a per-kind export has
     * no such column.
     *
     * @param string $contents Raw CSV.
     * @return array<string,mixed>|null
     */
    private function parse_bundle_csv(string $contents): ?array
    {
        $stream = self::open_php_stream('php://temp', 'r+');
        self::stream_write($stream, $contents);
        rewind($stream);

        $headers = fgetcsv($stream, 0, ',', '"', '\\');
        if (! is_array($headers)) {
            self::stream_close($stream);
            return null;
        }

        $headers = $this->normalize_csv_headers($headers);

        if (($headers[0] ?? '') !== 'section') {
            self::stream_close($stream);
            return null;
        }

        $index = array_flip($headers);
        $rows  = ['domains' => [], 'templates' => [], 'listings' => []];

        while (($row = fgetcsv($stream, 0, ',', '"', '\\')) !== false) {
            $get = static function ($key) use ($row, $index) {
                return isset($index[$key]) ? (string) ($row[$index[$key]] ?? '') : '';
            };

            $section = strtolower(trim($get('section')));
            $meta    = json_decode($get('data'), true);
            $meta    = is_array($meta) ? $meta : [];

            if ($section === 'settings') {
                $rows['settings'] = $meta;
                continue;
            }

            if ($section === 'domains') {
                $rows['domains'][] = [
                    'domain_title' => $get('title'),
                    'domain_slug'  => $get('slug'),
                    'status'       => $get('status'),
                    'meta'         => $meta,
                ];
            } elseif ($section === 'templates') {
                $rows['templates'][] = [
                    'template_title' => $get('title'),
                    'template_slug'  => $get('slug'),
                    'status'         => $get('status'),
                    'layout_preset'  => $get('layout_preset'),
                    'meta'           => $meta,
                ];
            } elseif ($section === 'listings') {
                $rows['listings'][] = [
                    'title'  => $get('title'),
                    'slug'   => $get('slug'),
                    'status' => $get('status'),
                    'layout' => $get('layout_preset'),
                    'meta'   => $meta,
                ];
            }
        }

        self::stream_close($stream);

        return array_filter($rows, static function ($value) {
            return $value !== [];
        });
    }

    /**
     * Which kind a plain (non-bundle) CSV export holds, from its headings.
     *
     * @param string[] $headers Normalized heading row.
     * @return string
     */
    private function sniff_csv_kind(array $headers): string
    {
        if (in_array('template_title', $headers, true) || in_array('template_slug', $headers, true)) {
            return 'templates';
        }

        if (in_array('domain_title', $headers, true) || in_array('domain_slug', $headers, true)) {
            return 'domains';
        }

        $keys = array_map(function ($header) {
            return $this->alias_key($header, DomainModel::POST_TYPE);
        }, $headers);

        return in_array('domain_name', $keys, true) ? 'domains' : 'listings';
    }

    /**
     * POST /tools/export/settings — streams the settings JSON and exits.
     */
    public function export_settings(WP_REST_Request $request)
    {
        $option_name = 'dfs-opt';
        $settings = get_option($option_name);

        if (empty($settings)) {
            return new WP_REST_Response(['message' => 'No settings found'], 404);
        }
        while (ob_get_level()) { ob_end_clean(); }

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename=dfs-settings.json');
        echo wp_json_encode($settings);

        exit;
    }

    /**
     * POST /tools/import/settings
     *
     * Pro-only settings are dropped before the blob is stored — the same gate
     * `SettingsRest::save_settings()` applies to the settings screen, applied
     * here because this is the second way into the very same option row. A
     * `dfs-settings.json` exported from a Pro site names `enable_escrow_payment`
     * and its Escrow credentials, and importing it verbatim switched escrow
     * "on" for a build whose escrow code has been removed.
     */
    public function import_settings(WP_REST_Request $request)
    {
        $file = $this->uploaded_file($request);
        if (! $file) {
            return new WP_REST_Response(['message' => 'No file uploaded'], 400);
        }

        $content = file_get_contents($file['tmp_name']);
        $settings = json_decode($content, true);

        if (! is_array($settings) || ! $settings) {
            return new WP_REST_Response(['message' => 'Invalid JSON'], 400);
        }

        $sections = AbstractRestController::get_registered_sections(AbstractRestController::SETTINGS_KEY);

        foreach (AbstractRestController::collect_pro_only_ids($sections) as $pro_id) {
            unset($settings[$pro_id]);
        }

        // Fields that are free to use but carry a locked choice — the
        // Verification half of `bidder_confirmations` — keep the field and lose
        // only that value, exactly as the settings screen does.
        foreach (AbstractRestController::collect_pro_only_options($sections) as $field_id => $locked) {
            if (! isset($settings[$field_id])) {
                continue;
            }
            if (is_array($settings[$field_id])) {
                $settings[$field_id] = array_values(array_diff($settings[$field_id], $locked));
            } elseif (in_array((string) $settings[$field_id], $locked, true)) {
                unset($settings[$field_id]);
            }
        }

        // Settings hold images too — the site logo, the fallback listing image,
        // anything a nested group stores — and they crossed unchanged, so a
        // freshly imported site served its own branding from the exporter's
        // uploads directory. There is no post for these to be attached to, so
        // they land in the library unattached, which is what an image belonging
        // to the site as a whole should be.
        $settings = (array) $this->media()->localize($settings, 0);

        update_option('dfs-opt', $settings);

        return rest_ensure_response($this->with_media([
            'message' => esc_html__('Settings imported', 'domain-for-sale'),
        ]));
    }

    /**
     * POST /tools/conflicts/domains
     */
    /**
     * The domain a row would collide with, or 0.
     *
     * Every import branch (JSON, XML, CSV) and the pre-import conflict check ask
     * through here, so a row cannot count as a duplicate in one format and a new
     * domain in another. Name first — that is what a duplicate actually means —
     * with the slug kept as a fallback for rows carrying no name.
     *
     * @param string $name Domain name from the row.
     * @param string $slug Post slug from the row.
     * @return int
     */
    private function existing_domain_id(string $name, string $slug): int
    {
        // The registry is an in-request index, and `remember()` writes to it
        // without the post having to survive: anything that deletes a domain
        // without telling it — another plugin, WP-CLI, an earlier row in this
        // same run — leaves a name pointing at an id that is gone. That id then
        // reached wp_update_post() as the row to replace, which errors, and the
        // row was reported as "could not be imported" instead of simply being
        // inserted as the new domain it is.
        $by_name = DomainRegistry::find($name);
        if ($by_name && get_post_type($by_name) === DomainModel::POST_TYPE) {
            return $by_name;
        }

        if ('' === $slug) {
            return 0;
        }

        $by_slug = get_posts([
            'post_type'   => DomainModel::POST_TYPE,
            'name'        => $slug,
            'post_status' => self::LOOKUP_STATUSES,
            'numberposts' => 1,
        ]);

        return $by_slug ? (int) $by_slug[0]->ID : 0;
    }

    public function check_domain_conflicts(WP_REST_Request $request)
    {
        $file = $this->uploaded_file($request);
        if (! $file) {
            return new WP_REST_Response(['message' => 'No file uploaded'], 400);
        }

        $type = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        $conflicts = [];

        $get_slug = function ($value) {
            return sanitize_title($value ?? '');
        };

        /**
         * JSON CHECK
         */
        if ($type === 'json') {

            $rows = json_decode(file_get_contents($file['tmp_name']), true);

            if (!is_array($rows)) {
                return new WP_REST_Response(['message' => 'Invalid JSON file'], 400);
            }

            foreach ($rows as $data) {

                $slug = $get_slug($data['domain_slug'] ?? null);
                $incoming_name = (string) ($data['domain_name'] ?? $data['domain_title'] ?? '');
                if (!$slug && '' === $incoming_name) continue;

                if ($this->existing_domain_id($incoming_name, $slug)) {
                    // Report the domain, not the slug — that is what the
                    // dialog asks the user to skip or replace.
                    $conflicts[] = $incoming_name !== '' ? $incoming_name : $slug;
                }
            }

            return rest_ensure_response([
                'conflicts' => array_values(array_unique($conflicts))
            ]);
        }

        /**
         * CSV CHECK
         */
        if ($type === 'csv') {

            $handle = $this->open_csv_stream($file['tmp_name']);

            if (!$handle) {
                return new WP_REST_Response(['message' => 'File error'], 400);
            }

            $header = fgetcsv($handle, null, ',', '"', '\\');

            if (empty($header)) {
                self::stream_close($handle);
                return new WP_REST_Response(['message' => 'Invalid CSV header'], 400);
            }

            // The same normalizer the importer uses — its own copy did not strip
            // the BOM a spreadsheet puts on the first cell, so "domain_title"
            // was not recognised and the first column's conflicts went unseen.
            $header = $this->normalize_csv_headers($header);

            // Same mapping the import will use, so a marketplace file's
            // duplicates are found before importing, not during.
            $column_map = ColumnMap::from_request($request->get_param('column_map'));

            while (($row = fgetcsv($handle, null, ',', '"', '\\')) !== false) {

                // Blank lines are not rows, and a column-count mismatch is
                // padded rather than skipped — otherwise this dialog reports a
                // row as new that the import then treats as a duplicate.
                if ($row === [null] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                    continue;
                }

                if (count($row) !== count($header)) {
                    $row = array_slice(array_pad($row, count($header), ''), 0, count($header));
                }

                $data = $column_map ? ColumnMap::apply($row, $column_map) : array_combine($header, $row);
                if (!$data) continue;

                $slug = $get_slug($data['domain_slug'] ?? null);
                $incoming_name = self::csv_uncell((string) ($data['domain_name'] ?? $data['domain_title'] ?? ''));
                if (!$slug && '' === $incoming_name) continue;

                if ($this->existing_domain_id($incoming_name, $slug)) {
                    // Report the domain, not the slug — that is what the
                    // dialog asks the user to skip or replace.
                    $conflicts[] = $incoming_name !== '' ? $incoming_name : $slug;
                }
            }

            self::stream_close($handle);

            return rest_ensure_response([
                'conflicts' => array_values(array_unique($conflicts))
            ]);
        }

        /**
         * XML CHECK
         */
        if ($type === 'xml') {

            libxml_use_internal_errors(true);
            $xml = simplexml_load_file($file['tmp_name']);

            if (!$xml) {
                return new WP_REST_Response(['message' => 'Invalid XML file'], 400);
            }

            foreach ($xml->domain as $item) {

                $slug = $get_slug((string) $item->slug);
                $incoming_name = (string) ($item->domain_name ?? $item->name ?? $item->title);
                if (!$slug && '' === $incoming_name) continue;

                if ($this->existing_domain_id($incoming_name, $slug)) {
                    // Report the domain, not the slug — that is what the
                    // dialog asks the user to skip or replace.
                    $conflicts[] = $incoming_name !== '' ? $incoming_name : $slug;
                }
            }

            return rest_ensure_response([
                'conflicts' => array_values(array_unique($conflicts))
            ]);
        }

        return new WP_REST_Response(['message' => 'Unsupported file type'], 400);
    }

    /**
     * POST /tools/conflicts/listings
     *
     * Reads the file through the same parser the importer uses, so the dialog
     * cannot report a row as new that the import will then treat as a duplicate
     * (it had its own stricter CSV reader, which skipped any row whose column
     * count did not match the header and every row carrying only a title).
     */
    public function check_listing_conflicts(WP_REST_Request $request)
    {
        $file = $this->uploaded_file($request);
        if (! $file) {
            return new WP_REST_Response(['message' => 'No file uploaded'], 400);
        }

        $type = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (! in_array($type, ['csv', 'xml', 'json'], true)) {
            return new WP_REST_Response(['message' => 'Unsupported file type'], 400);
        }

        $rows = $this->parse_listing_rows($file, $type);
        if ($rows instanceof WP_REST_Response) {
            return $rows;
        }

        $conflicts = [];

        foreach ($rows as $row) {
            $slug = sanitize_title($row['slug'] ?? '') ?: sanitize_title($row['title'] ?? '');
            if ('' === $slug) {
                continue;
            }

            if ($this->existing_listing_id($slug)) {
                // Report the title where there is one — that is what the dialog
                // asks the user to skip or replace.
                $conflicts[] = ($row['title'] ?? '') !== '' ? $row['title'] : $slug;
            }
        }

        return rest_ensure_response([
            'conflicts' => array_values(array_unique($conflicts)),
        ]);
    }
}
