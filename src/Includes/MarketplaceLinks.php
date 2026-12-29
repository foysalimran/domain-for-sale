<?php

namespace ThemeAtelier\DomainForSale\Includes;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * "Also available on" links: where else a domain is listed for sale.
 *
 * Most sellers list the same name on several marketplaces at once. A domain
 * can carry a list of those listings (marketplace + URL); the sale page shows
 * them as buttons under its own buy / offer actions, and the analytics count
 * the clicks as `marketplace_click` events.
 *
 * Stored on the domain as `marketplace_links`: a list of
 * array('marketplace' => key, 'url' => https URL). Everything that reads the
 * value goes through links(), so a hand-edited import, an old row or a value
 * saved by the generic sanitizer can never put anything but a well-formed web
 * link on the page.
 *
 * Shared by Domain For Sale and Domain For Sale Pro (namespace aside).
 */
class MarketplaceLinks
{
    /** Option key on the domain. */
    const KEY = 'marketplace_links';

    /** Links shown per domain, at most. */
    const MAX = 8;

    /**
     * Known marketplaces: key => array(label, hosts). Hosts are matched on the
     * registrable part, so "www.", "uk." and the like all count.
     *
     * @return array<string,array{label:string,hosts:string[]}>
     */
    public static function marketplaces(): array
    {
        $list = array(
            'afternic'  => array('label' => 'Afternic', 'hosts' => array('afternic.com')),
            'sedo'      => array('label' => 'Sedo', 'hosts' => array('sedo.com')),
            'atom'      => array('label' => 'Atom', 'hosts' => array('atom.com')),
            'fruits'    => array('label' => 'Fruits.co', 'hosts' => array('fruits.co')),
            'dan'       => array('label' => 'Dan.com', 'hosts' => array('dan.com')),
            'godaddy'   => array('label' => 'GoDaddy', 'hosts' => array('godaddy.com')),
            'spaceship' => array('label' => 'Spaceship', 'hosts' => array('spaceship.com')),
            'other'     => array('label' => __('Other', 'domain-for-sale'), 'hosts' => array()),
        );

        /**
         * Filters the marketplaces offered for "Also available on" links.
         *
         * @param array $list key => array('label' => string, 'hosts' => string[]).
         */
        return (array) apply_filters('dfs_marketplaces', $list);
    }

    /**
     * Options for the editor's marketplace select.
     *
     * @return array<string,string>
     */
    public static function select_options(): array
    {
        return array_map(static function ($m) {
            return (string) ($m['label'] ?? '');
        }, self::marketplaces());
    }

    /**
     * Which marketplace a URL belongs to, by its host. "other" when unknown.
     *
     * @param string $url URL.
     * @return string
     */
    public static function detect(string $url): string
    {
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        if ('' === $host) {
            return 'other';
        }
        foreach (self::marketplaces() as $key => $m) {
            foreach ((array) ($m['hosts'] ?? array()) as $h) {
                if ($host === $h || substr($host, -strlen('.' . $h)) === '.' . $h) {
                    return (string) $key;
                }
            }
        }
        return 'other';
    }

    /**
     * A URL as a safe web link, or "" when it is not one.
     *
     * Only http(s), with a host that has a dot: a listing URL, never a
     * javascript:, data: or relative link.
     *
     * @param string $url Raw value.
     * @return string
     */
    public static function clean_url(string $url): string
    {
        $url = trim($url);
        if ('' === $url) {
            return '';
        }
        if (! preg_match('~^https?://~i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }
        $url  = esc_url_raw($url, array('http', 'https'));
        $host = (string) wp_parse_url($url, PHP_URL_HOST);

        return ('' !== $url && false !== strpos($host, '.')) ? $url : '';
    }

    /**
     * Normalise a stored or submitted value into a list of valid links.
     *
     * Accepts the editor's repeater rows, a JSON string (CSV cells), or a
     * plain URL / list of URLs separated by spaces, commas, "|" or new lines
     * (a hand-made sheet). Rows without a valid URL are dropped; a marketplace
     * that is not in the list is worked out from the URL instead.
     *
     * @param mixed $value Raw value.
     * @return array<int,array{marketplace:string,url:string}>
     */
    public static function sanitize($value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $value = $decoded;
            } else {
                $value = array_map(static function ($u) {
                    return array('url' => $u);
                }, preg_split('~[\s,|]+~', $value, -1, PREG_SPLIT_NO_EMPTY) ?: array());
            }
        }
        if (! is_array($value)) {
            return array();
        }

        $known = self::marketplaces();
        $out   = array();
        $seen  = array();

        foreach ($value as $row) {
            if (is_string($row)) {
                $row = array('url' => $row);
            }
            if (! is_array($row)) {
                continue;
            }
            $url = self::clean_url((string) ($row['url'] ?? ''));
            if ('' === $url || isset($seen[$url])) {
                continue;
            }
            $key = sanitize_key((string) ($row['marketplace'] ?? ''));
            if ('' === $key || ! isset($known[$key]) || 'other' === $key) {
                $key = self::detect($url);
            }
            $out[]       = array('marketplace' => $key, 'url' => $url);
            $seen[$url]  = true;
            if (count($out) >= self::MAX) {
                break;
            }
        }

        return $out;
    }

    /**
     * The links to show for a domain: valid ones, and only while it is for sale.
     *
     * @param array $options Domain (or merged template) options.
     * @return array<int,array{marketplace:string,url:string,label:string}>
     */
    public static function links(array $options): array
    {
        if (DomainModel::sale_status($options['sale_status'] ?? '') !== DomainModel::STATUS_AVAILABLE) {
            return array();
        }

        $known = self::marketplaces();
        $links = array();
        foreach (self::sanitize($options[self::KEY] ?? array()) as $link) {
            $label = (string) ($known[$link['marketplace']]['label'] ?? '');
            if ('other' === $link['marketplace'] || '' === $label) {
                // An unlisted marketplace is named by its own host.
                $label = preg_replace('~^www\.~', '', (string) wp_parse_url($link['url'], PHP_URL_HOST));
            }
            $links[] = $link + array('label' => $label);
        }

        return $links;
    }

    /**
     * Print the "Also available on" buttons. Prints nothing when there are none.
     *
     * The buttons open in a new tab, marked nofollow: a seller links to their
     * own listing elsewhere, which is not an endorsement worth passing ranking
     * to. `data-dfs-marketplace` is what the analytics script counts.
     *
     * @param array  $options Domain (or merged template) options.
     * @param string $context Layout name, added as a modifier class.
     * @return void
     */
    public static function render(array $options, string $context = ''): void
    {
        $links = self::links($options);
        if (! $links) {
            return;
        }

        self::print_styles();

        $title = (string) apply_filters('dfs_marketplace_links_title', __('Also available on', 'domain-for-sale'), $options);
        $class = 'dfs-marketplaces' . ('' !== $context ? ' dfs-marketplaces--' . sanitize_html_class($context) : '');
        ?>
        <div class="<?php echo esc_attr($class); ?>">
            <?php if ('' !== trim($title)) : ?>
                <p class="dfs-marketplaces__title"><?php echo esc_html($title); ?></p>
            <?php endif; ?>
            <ul class="dfs-marketplaces__list">
                <?php foreach ($links as $link) : ?>
                    <li>
                        <a class="dfs-marketplaces__link" href="<?php echo esc_url($link['url']); ?>" target="_blank" rel="nofollow noopener" data-dfs-marketplace="<?php echo esc_attr($link['marketplace']); ?>">
                            <span><?php echo esc_html($link['label']); ?></span>
                            <svg aria-hidden="true" focusable="false" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg>
                            <span class="screen-reader-text"><?php esc_html_e('(opens in a new tab)', 'domain-for-sale'); ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php
    }

    /**
     * The component's CSS, printed once per page with the first instance.
     *
     * Kept with the component rather than in the layout stylesheets: it shows
     * on four different page types, each with its own stylesheet, and in page
     * builders that load none of them. Logical properties keep it right in RTL.
     *
     * Colours are set, not inherited: every place the buttons appear is a light
     * card, but some layouts set white text on the column around it (Layout 01
     * does), which made inherited text invisible. Themes can restyle them with
     * the --dfs-mkt-* variables.
     *
     * @return void
     */
    private static function print_styles(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        ?>
        <style id="dfs-marketplaces-css">
            .dfs-marketplaces{--dfs-mkt-text:#1e293b;--dfs-mkt-muted:#64748b;--dfs-mkt-border:rgba(15,23,42,.18);--dfs-mkt-bg:#fff;margin-block-start:20px;padding-block-start:16px;border-block-start:1px solid var(--dfs-mkt-border)}
            .dfs-marketplaces--single{margin:0;padding:16px 24px 24px}
            .dfs-marketplaces__title{margin:0 0 10px;color:var(--dfs-mkt-muted);font-size:13px;font-weight:600;letter-spacing:.02em}
            .dfs-marketplaces__list{display:flex;flex-wrap:wrap;gap:8px;margin:0;padding:0;list-style:none}
            .dfs-marketplaces__list li{margin:0;padding:0}
            .dfs-marketplaces__link{display:inline-flex;align-items:center;gap:6px;min-height:36px;padding:6px 14px;border:1px solid var(--dfs-mkt-border);border-radius:999px;background:var(--dfs-mkt-bg);color:var(--dfs-mkt-text);font-size:14px;font-weight:500;line-height:1.2;text-decoration:none;transition:border-color .15s,color .15s}
            .dfs-marketplaces__link:hover,.dfs-marketplaces__link:focus-visible{border-color:var(--dfs-accent,var(--primary,currentColor));color:var(--dfs-accent,var(--primary,var(--dfs-mkt-text)));text-decoration:none}
            .dfs-marketplaces__link:focus-visible{outline:2px solid var(--dfs-accent,var(--primary,currentColor));outline-offset:2px}
            .dfs-marketplaces__link svg{flex:none;opacity:.7}
            .dfs-marketplaces .screen-reader-text{position:absolute!important;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
        </style>
        <?php
    }
}
