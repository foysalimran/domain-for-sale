<?php

/**
 * Brings the images an export references onto the site importing it.
 *
 * An export file describes images the only way a file can: by URL. Those URLs
 * point at the site the file was written on, so importing one produced content
 * that rendered correctly and was, invisibly, still being served by somebody
 * else's server — every logo and background image a hotlink that breaks the day
 * the source site moves, goes private or is taken down.
 *
 * This walks whatever an importer is about to store — a domain's options, a
 * template's design, a listing's blob, the settings array — finds every image
 * reference at any depth, downloads each one into this site's Media Library and
 * rewrites the reference to the local attachment. What is stored afterwards
 * names this site and nothing else.
 *
 * Three properties matter more than the walk itself:
 *
 * - Nothing here can fail an import. Every download is allowed to fail; the
 *   original value is kept, the failure is recorded, and the run continues.
 *   An unreachable image is a missing picture, not a lost import.
 * - The same image is fetched once. A per-run map keyed by source URL covers a
 *   file that names one logo on forty domains, and an attachment meta key
 *   (`_dfs_source_url`) covers the next import of the same file.
 * - An id from the file is never trusted on its own. Attachment id 118 is a
 *   logo on the source site and somebody's invoice PDF here, so ids are always
 *   re-derived from the URL that accompanies them.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/src/Admin
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\ImportExport;

if (! defined('ABSPATH')) {
    die;
}

/**
 * Downloads an import's images and rewrites what it stores to point at them.
 */
class MediaImporter
{
    /**
     * Attachment meta holding the URL an import downloaded a file from.
     *
     * This is what makes re-importing the same file cheap and non-duplicating:
     * the second run finds the attachment the first run created and reuses it
     * rather than filling the Media Library with copies.
     */
    public const SOURCE_META = '_dfs_source_url';

    /**
     * Extensions treated as images.
     *
     * The list is what decides whether a URL in the data is a picture at all,
     * so it is deliberately narrow: a `moredomains-link` pointing at
     * `https://example.com/offer` must not be mistaken for an image and
     * downloaded. SVG is included even though a default WordPress install
     * refuses to accept one — the upload simply fails and is reported, which is
     * more useful than silently ignoring a logo the site does allow.
     */
    private const IMAGE_EXTS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'ico', 'svg'];

    /**
     * How many images one import may download.
     *
     * A bundle from a large site can name hundreds, and each is an HTTP request
     * made while a REST call is held open. The cap is what keeps a big import
     * from running into the PHP time limit and dying half-written; anything
     * beyond it is left pointing at the source and reported, so the seller
     * knows to run the import again rather than being told everything is fine.
     *
     * @var int
     */
    private $limit;

    /**
     * Source URL => local attachment id, for this run.
     *
     * 0 is a real entry: it records "this URL was tried and could not be had",
     * which stops forty rows naming the same broken image from making forty
     * download attempts.
     *
     * @var array<string,int>
     */
    private $seen = [];

    /**
     * What happened, for the import notice.
     *
     * @var array<string,int>
     */
    private $stats = [
        'downloaded' => 0,
        'reused'     => 0,
        'failed'     => 0,
        'skipped'    => 0,
    ];

    /**
     * The first few failures, in the seller's words rather than WP_Error's.
     *
     * Capped because the notice is a sentence in a toast, not a log file: forty
     * failing URLs from one dead source site say nothing the first three don't.
     *
     * @var string[]
     */
    private $errors = [];

    /**
     * How many failures the notice will name before it stops collecting.
     */
    private const MAX_ERRORS = 5;

    /**
     * @param int $limit Maximum downloads for this run.
     */
    public function __construct(int $limit = 0)
    {
        /**
         * Filters how many images a single import may download.
         *
         * @param int $limit Default 300.
         */
        $this->limit = $limit > 0 ? $limit : (int) apply_filters('dfs_import_media_limit', 300);
    }

    /**
     * Walk a value and localize every image reference in it.
     *
     * The entry point every importer calls. Arrays are walked to any depth,
     * strings are examined for URLs — including the ones embedded in HTML and
     * CSS — and everything else is returned untouched.
     *
     * @param mixed $value   Whatever is about to be stored.
     * @param int   $post_id Post to attach new uploads to, 0 for none.
     * @return mixed The same structure, pointing at local media.
     */
    public function localize($value, int $post_id = 0)
    {
        if (is_array($value)) {
            // A media object is rewritten as a unit rather than key by key: its
            // `url`, `id`, `width` and `thumbnail` all have to describe the same
            // attachment afterwards, and only the object as a whole knows that.
            if ($this->is_media_object($value)) {
                return $this->localize_media_object($value, $post_id);
            }

            foreach ($value as $key => $item) {
                $value[$key] = $this->localize($item, $post_id);
            }

            return $value;
        }

        if (is_string($value)) {
            return $this->localize_string($value, $post_id);
        }

        return $value;
    }

    /**
     * What this run did, for the response body and the import notice.
     *
     * @return array{downloaded:int,reused:int,failed:int,skipped:int,errors:string[]}
     */
    public function stats(): array
    {
        return $this->stats + ['errors' => $this->errors];
    }

    /**
     * True when this run touched any image at all.
     *
     * @return bool
     */
    public function did_anything(): bool
    {
        return array_sum($this->stats) > 0;
    }

    /**
     * The import notice for what happened to the images, or '' when the file
     * held none.
     *
     * Written as a sentence the seller can act on: images that were imported,
     * images that were already here, and — the part worth saying out loud —
     * images that are still being served by the site the file came from.
     *
     * @return string
     */
    public function notice(): string
    {
        if (! $this->did_anything()) {
            return '';
        }

        $parts = [];

        if ($this->stats['downloaded'] > 0) {
            $parts[] = sprintf(
                /* translators: %d: number of images added to the Media Library. */
                _n(
                    '%d image added to the Media Library',
                    '%d images added to the Media Library',
                    $this->stats['downloaded'],
                    'domain-for-sale'
                ),
                $this->stats['downloaded']
            );
        }

        if ($this->stats['reused'] > 0) {
            $parts[] = sprintf(
                /* translators: %d: number of images that were already in the library. */
                _n(
                    '%d was already in the library',
                    '%d were already in the library',
                    $this->stats['reused'],
                    'domain-for-sale'
                ),
                $this->stats['reused']
            );
        }

        if ($this->stats['failed'] > 0) {
            $parts[] = sprintf(
                /* translators: %d: number of images that could not be downloaded. */
                _n(
                    '%d could not be downloaded and still points at the site it came from',
                    '%d could not be downloaded and still point at the site they came from',
                    $this->stats['failed'],
                    'domain-for-sale'
                ),
                $this->stats['failed']
            );
        }

        if ($this->stats['skipped'] > 0) {
            $parts[] = sprintf(
                /* translators: %d: number of images left for a later import run. */
                _n(
                    '%d was left for a later run (download limit reached)',
                    '%d were left for a later run (download limit reached)',
                    $this->stats['skipped'],
                    'domain-for-sale'
                ),
                $this->stats['skipped']
            );
        }

        return $parts ? implode(esc_html__(', ', 'domain-for-sale'), $parts) . '.' : '';
    }

    /**
     * Resolve one image reference to a local attachment id.
     *
     * Exposed for the callers that need the id itself rather than a rewritten
     * value — the domain importer sets the featured image from it.
     *
     * @param mixed $value   A media object or a URL string.
     * @param int   $post_id Post to attach a new upload to.
     * @return int Attachment id, or 0.
     */
    public function attachment_id($value, int $post_id = 0): int
    {
        $url = self::url_of($value);
        if ('' === $url) {
            return 0;
        }

        if (self::is_local_url($url)) {
            return $this->local_attachment_id($url, is_array($value) ? $value : []);
        }

        return $this->import($url, $post_id);
    }

    /**
     * The media-object array for an attachment, in the shape the plugin stores.
     *
     * @param int $attachment_id Attachment.
     * @return array
     */
    public static function media_array(int $attachment_id): array
    {
        $data = wp_get_attachment_metadata($attachment_id);

        return [
            'url'         => wp_get_attachment_url($attachment_id) ?: '',
            'id'          => $attachment_id,
            'width'       => is_array($data) ? ($data['width'] ?? '') : '',
            'height'      => is_array($data) ? ($data['height'] ?? '') : '',
            'thumbnail'   => wp_get_attachment_image_url($attachment_id, 'thumbnail') ?: '',
            'alt'         => get_post_meta($attachment_id, '_wp_attachment_image_alt', true) ?: '',
            'title'       => get_the_title($attachment_id),
            'description' => '',
        ];
    }

    /**
     * Pull the URL out of a value that may be a media object or a plain string.
     *
     * @param mixed $value Media object or URL.
     * @return string
     */
    public static function url_of($value): string
    {
        if (is_array($value)) {
            return isset($value['url']) && is_string($value['url']) ? trim($value['url']) : '';
        }

        return is_string($value) ? trim($value) : '';
    }

    /**
     * True when a URL is already served by this site.
     *
     * Both `home_url()` and `site_url()` are compared, and a leading `www.` is
     * ignored on either side: a site reached at `www.example.com` whose exports
     * name `example.com` is one site, and treating it as two would re-download
     * every image it already owns.
     *
     * @param string $url Absolute URL.
     * @return bool
     */
    public static function is_local_url(string $url): bool
    {
        $host = self::bare_host($url);
        if ('' === $host) {
            // Protocol-relative and root-relative URLs are this site's own by
            // definition — there is no other site they could belong to.
            return true;
        }

        foreach ([home_url(), site_url()] as $known) {
            if ($host === self::bare_host($known)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A URL's host, lowercased and without `www.`.
     *
     * @param string $url URL.
     * @return string
     */
    private static function bare_host(string $url): string
    {
        $host = (string) wp_parse_url($url, PHP_URL_HOST);

        return $host ? preg_replace('#^www\.#i', '', strtolower($host)) : '';
    }

    /**
     * True when an array is one of the plugin's media objects.
     *
     * The `url` key alone is not enough — a link field has one too — so the
     * value it holds has to look like an image as well. That is what keeps a
     * "More domains" link out of the Media Library.
     *
     * @param array $value Candidate.
     * @return bool
     */
    private function is_media_object(array $value): bool
    {
        if (! array_key_exists('url', $value)) {
            return false;
        }

        // A media object records the picture's dimensions or its attachment id;
        // a link field records neither. Either marks it as media even when the
        // URL is empty, which is how a cleared image field is recognised.
        $has_media_keys = array_key_exists('id', $value)
            || array_key_exists('width', $value)
            || array_key_exists('thumbnail', $value);

        if (! $has_media_keys) {
            return false;
        }

        $url = self::url_of($value);

        return '' === $url || self::looks_like_image($url);
    }

    /**
     * Rewrite a media object to the local attachment it should point at.
     *
     * Keys the plugin does not own are preserved: a field may carry its own
     * extras on the object and losing them on import would be a silent edit.
     *
     * @param array $value   The media object from the file.
     * @param int   $post_id Post to attach a new upload to.
     * @return array
     */
    private function localize_media_object(array $value, int $post_id): array
    {
        $url = self::url_of($value);

        if ('' === $url) {
            // An empty image field. The id beside it — if any — belongs to the
            // source site and means nothing here, so it goes.
            if (array_key_exists('id', $value)) {
                $value['id'] = '';
            }

            return $value;
        }

        $attachment_id = self::is_local_url($url)
            ? $this->local_attachment_id($url, $value)
            : $this->import($url, $post_id);

        if (! $attachment_id) {
            // Kept as it is, pointing at the source site. Worse than a local
            // copy, better than a broken image where a logo used to be — and
            // the notice says so, so it is not a silent outcome.
            return $value;
        }

        return array_merge($value, self::media_array($attachment_id));
    }

    /**
     * Localize the image URLs inside a string.
     *
     * Three shapes reach here: a field holding nothing but a URL, an HTML
     * fragment with `<img src>` in it, and a CSS value with `url(...)`. All
     * three are handled by rewriting every image URL the string contains, which
     * also covers `srcset` and inline styles without needing to know about
     * them.
     *
     * @param string $value   The stored string.
     * @param int    $post_id Post to attach new uploads to.
     * @return string
     */
    private function localize_string(string $value, int $post_id): string
    {
        $trimmed = trim($value);

        if ('' === $trimmed || false === stripos($trimmed, 'http')) {
            return $value;
        }

        // The whole value is one URL — by far the common case, and the only one
        // where the result should replace the string outright.
        if (self::looks_like_image($trimmed) && ! preg_match('#\s#', $trimmed)) {
            $local = $this->local_url_for($trimmed, $post_id);

            return null === $local ? $value : $local;
        }

        // Embedded: rewrite each image URL in place and leave the rest of the
        // markup exactly as it was.
        return (string) preg_replace_callback(
            '#https?://[^\s\'"<>()\\\\]+#i',
            function ($match) use ($post_id) {
                if (! self::looks_like_image($match[0])) {
                    return $match[0];
                }

                $local = $this->local_url_for($match[0], $post_id);

                return null === $local ? $match[0] : $local;
            },
            $value
        );
    }

    /**
     * The local URL a remote one should become, or null to leave it alone.
     *
     * @param string $url     Source URL.
     * @param int    $post_id Post to attach a new upload to.
     * @return string|null
     */
    private function local_url_for(string $url, int $post_id): ?string
    {
        if (self::is_local_url($url)) {
            return null;
        }

        $attachment_id = $this->import($url, $post_id);
        if (! $attachment_id) {
            return null;
        }

        return wp_get_attachment_url($attachment_id) ?: null;
    }

    /**
     * True when a URL's path ends in an image extension.
     *
     * The path is taken from the parsed URL rather than the whole string so a
     * cache-busting `?ver=2` or a tracking query does not hide the extension.
     *
     * @param string $url URL.
     * @return bool
     */
    private static function looks_like_image(string $url): bool
    {
        $url = trim($url);
        if ('' === $url) {
            return false;
        }

        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $ext  = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));

        return in_array($ext, self::IMAGE_EXTS, true);
    }

    /**
     * The attachment behind a URL this site already serves.
     *
     * The id carried in the file is used only as a fallback, and only after it
     * is confirmed to be an attachment here — on a same-site re-import that is
     * exactly what it is, and on a cross-site one the URL will have been remote
     * so this branch is never reached.
     *
     * @param string $url   A local URL.
     * @param array  $value The media object it came from, if any.
     * @return int
     */
    private function local_attachment_id(string $url, array $value): int
    {
        $id = (int) attachment_url_to_postid($url);

        // A sized URL (…-300x200.jpg) resolves to nothing; the full-size name
        // behind it is what the library holds.
        if (! $id) {
            $full = $this->full_size_url($url);
            if (null !== $full) {
                $id = (int) attachment_url_to_postid($full);
            }
        }

        if (! $id && ! empty($value['id']) && is_numeric($value['id'])) {
            $candidate = (int) $value['id'];
            if ('attachment' === get_post_type($candidate)) {
                $id = $candidate;
            }
        }

        return $id;
    }

    /**
     * Download an image into the Media Library.
     *
     * Every exit that is not a new attachment is counted, because the counts
     * are the only account the seller gets of what an import did to their
     * media.
     *
     * @param string $url     Remote image URL.
     * @param int    $post_id Post to attach the upload to.
     * @return int Attachment id, or 0 when it could not be had.
     */
    private function import(string $url, int $post_id = 0): int
    {
        $url = trim($url);

        if ('' === $url || ! preg_match('#^https?://#i', $url)) {
            return 0;
        }

        if (! self::looks_like_image($url)) {
            return 0;
        }

        // Already handled in this run — including the failures, so one dead
        // URL named by fifty rows costs one request rather than fifty.
        if (array_key_exists($url, $this->seen)) {
            $id = $this->seen[$url];
            if ($id) {
                $this->stats['reused']++;
            }

            return $id;
        }

        // Imported by an earlier run. This is what makes re-importing the same
        // file leave the Media Library the size it was.
        $existing = $this->attachment_from_source($url);
        if ($existing) {
            $this->seen[$url] = $existing;
            $this->stats['reused']++;

            return $existing;
        }

        // A `…-150x150.png` is WordPress's own crop of a picture the file very
        // likely also names at full size. Downloading it as a separate upload
        // would put the same image in the library twice, so a thumbnail folds
        // into the full-size original whenever that has already been brought
        // across. Only in that direction: a full-size reference must never be
        // answered with a crop, or a logo would quietly arrive at 150px.
        $full = $this->full_size_url($url);
        if (null !== $full) {
            $original = $this->seen[$full] ?? $this->attachment_from_source($full);
            if ($original) {
                $this->seen[$url] = $original;
                $this->stats['reused']++;

                return $original;
            }
        }

        if ($this->downloaded() >= $this->limit) {
            $this->seen[$url] = 0;
            $this->stats['skipped']++;

            return 0;
        }

        $id = $this->sideload($url, $post_id);

        $this->seen[$url] = $id;

        if ($id) {
            $this->stats['downloaded']++;
        } else {
            $this->stats['failed']++;
        }

        return $id;
    }

    /**
     * The full-size URL behind a WordPress crop, or null when the URL is not
     * one.
     *
     * @param string $url Possibly a `…-800x600.jpg` URL.
     * @return string|null
     */
    private function full_size_url(string $url): ?string
    {
        $full = preg_replace('#-\d+x\d+(\.[a-z0-9]+)$#i', '$1', $url);

        return ($full && $full !== $url) ? $full : null;
    }

    /**
     * How many images this run has actually fetched.
     *
     * @return int
     */
    private function downloaded(): int
    {
        return $this->stats['downloaded'];
    }

    /**
     * An attachment a previous import made from this URL, or 0.
     *
     * @param string $url Source URL.
     * @return int
     */
    private function attachment_from_source(string $url): int
    {
        $found = get_posts([
            'post_type'        => 'attachment',
            'post_status'      => 'inherit',
            'numberposts'      => 1,
            'fields'           => 'ids',
            'meta_key'         => self::SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            'meta_value'       => $url,              // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            'suppress_filters' => false,
        ]);

        return $found ? (int) $found[0] : 0;
    }

    /**
     * Fetch a URL and hand the bytes to WordPress as an upload.
     *
     * `download_url()` is deliberately not used, and the reason is the whole
     * point of this method. It wraps `wp_safe_remote_get()`, which refuses any
     * loopback or private address and any port outside 80/443/8080 — sensible
     * for a URL some visitor supplied, and fatal here. The sites people
     * actually migrate *from* are staging boxes on a LAN, Local installs on
     * 127.0.0.1 and dev hosts on odd ports, so every image in such an import
     * failed with "A valid URL was not provided" while the rows imported
     * perfectly: content arrived, pictures did not.
     *
     * `wp_remote_get()` with `stream` is what WordPress's own importer uses to
     * pull attachments for exactly this reason. The request is not
     * attacker-reachable: it is admin-gated, and the URLs come from a file the
     * administrator chose and uploaded.
     *
     * @param string $url     Remote image URL.
     * @param int    $post_id Post to attach it to.
     * @return int Attachment id, or 0.
     */
    private function sideload(string $url, int $post_id): int
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = $this->fetch($url);

        if (is_wp_error($tmp)) {
            $this->record_error($url, $tmp->get_error_message());

            return 0;
        }

        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $name = wp_basename($path);

        // A URL whose path is a directory, or whose name is only a query, still
        // has to arrive with a filename WordPress can type-check.
        if ('' === $name || false === strpos($name, '.')) {
            $name = 'imported-image.jpg';
        }

        $attachment_id = media_handle_sideload(
            [
                'name'     => sanitize_file_name($name),
                'tmp_name' => $tmp,
            ],
            $post_id
        );

        if (is_wp_error($attachment_id)) {
            // media_handle_sideload() unlinks the temp file on success only.
            if (file_exists($tmp)) {
                wp_delete_file($tmp);
            }
            $this->record_error($url, $attachment_id->get_error_message());

            return 0;
        }

        update_post_meta((int) $attachment_id, self::SOURCE_META, $url);

        return (int) $attachment_id;
    }

    /**
     * Download a URL to a temporary file.
     *
     * @param string $url Remote image URL.
     * @return string|\WP_Error Path to the downloaded file, or the failure.
     */
    private function fetch(string $url)
    {
        $tmp = wp_tempnam($url);

        if (! $tmp) {
            return new \WP_Error('dfs_tmp', esc_html__('Could not create a temporary file.', 'domain-for-sale'));
        }

        $args = [
            'timeout'     => 30,
            'redirection' => 5,
            'stream'      => true,
            'filename'    => $tmp,
        ];

        $response = wp_remote_get($url, $args); // phpcs:ignore WordPress.WP.AlternativeFunctions.wp_remote_get_wp_remote_get

        // A dev or staging source is very often served over HTTPS with a
        // self-signed certificate, which is a refusal to *trust* the host
        // rather than a failure to reach it. Retried once without
        // verification, and only for that error: the administrator has already
        // named this host by uploading its export, and the alternative is that
        // the entire migration silently loses its images.
        if (is_wp_error($response) && $this->is_ssl_error($response)) {
            $args['sslverify'] = false;
            $response          = wp_remote_get($url, $args); // phpcs:ignore WordPress.WP.AlternativeFunctions.wp_remote_get_wp_remote_get
        }

        if (is_wp_error($response)) {
            wp_delete_file($tmp);

            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);

        if (200 !== $code) {
            wp_delete_file($tmp);

            return new \WP_Error(
                'dfs_http',
                sprintf(
                    /* translators: 1: HTTP status code, 2: HTTP status message. */
                    esc_html__('HTTP %1$d %2$s', 'domain-for-sale'),
                    $code,
                    wp_remote_retrieve_response_message($response)
                )
            );
        }

        if (! file_exists($tmp) || ! filesize($tmp)) {
            wp_delete_file($tmp);

            return new \WP_Error('dfs_empty', esc_html__('The file was empty.', 'domain-for-sale'));
        }

        return $tmp;
    }

    /**
     * True when a transport failure is about the certificate rather than the
     * host being unreachable.
     *
     * @param \WP_Error $error The failure.
     * @return bool
     */
    private function is_ssl_error(\WP_Error $error): bool
    {
        $message = strtolower($error->get_error_message());

        foreach (['ssl', 'certificate', 'cert '] as $needle) {
            if (false !== strpos($message, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Note a failed image, up to the cap the notice can carry.
     *
     * @param string $url    The image that could not be had.
     * @param string $reason Why, from WP_Error.
     * @return void
     */
    private function record_error(string $url, string $reason): void
    {
        if (count($this->errors) >= self::MAX_ERRORS) {
            return;
        }

        $this->errors[] = sprintf(
            /* translators: 1: image URL, 2: the reason the download failed. */
            esc_html__('%1$s — %2$s', 'domain-for-sale'),
            esc_url_raw($url),
            $reason
        );
    }
}
