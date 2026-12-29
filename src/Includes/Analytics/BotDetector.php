<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * User-agent based crawler detection.
 *
 * One compiled regular expression, built once per request, with no DNS or
 * remote lookups. The tracking script runs the same idea in the browser
 * (plus `navigator.webdriver`), but this server-side check is the one that
 * counts, because a bot can skip the script entirely.
 *
 * Extend it with the `dfs_bot_user_agent_patterns` filter (add fragments) or
 * override the result with `dfs_is_bot`.
 */
class BotDetector
{
    /**
     * Case-insensitive fragments, grouped by kind. Order does not matter.
     */
    const PATTERNS = array(
        // Generic markers used by most well-behaved crawlers.
        'bot', 'crawl', 'spider', 'slurp', 'scrape', 'fetcher',
        // Search engines and AI crawlers.
        'mediapartners-google', 'adsbot', 'applebot', 'bingpreview', 'yandex', 'baidu', 'duckduck',
        'sogou', 'exabot', 'petalbot', 'bytespider', 'gptbot', 'chatgpt-user', 'claudebot', 'anthropic-ai',
        'ccbot', 'amazonbot', 'perplexity', 'cohere-ai',
        // SEO tools.
        'semrush', 'ahrefs', 'mj12', 'dotbot', 'rogerbot', 'serpstat', 'seokicks', 'blexbot',
        'screaming frog', 'sitebulb', 'dataforseo', 'linkdex', 'megaindex', 'seznam',
        // Domain research and appraisal.
        'domainstats', 'domaintools', 'domaincrawler', 'whois', 'dnsresearch', 'netcraft',
        'estibot', 'godaddy appraisal', 'expireddomains',
        // Link previews. Crawler names only: the LinkedIn, Pinterest and
        // Snapchat apps' in-app browsers are people and must still count.
        'facebookexternalhit', 'facebot', 'embedly', 'quora link preview', 'pinterestbot', 'slackbot',
        'slack-imgproxy', 'vkshare', 'whatsapp/', 'telegrambot', 'discordbot', 'skypeuripreview',
        'redditbot', 'linkedinbot', 'iframely', 'nuzzel', 'bitlybot', 'mastodon/',
        // Scanners.
        'zgrab', 'masscan', 'nmap', 'nikto', 'sqlmap', 'wpscan', 'nuclei', 'censys', 'shodan',
        'acunetix', 'nessus', 'openvas', 'burp', 'httrack',
        // Uptime and performance monitors.
        'uptimerobot', 'pingdom', 'statuscake', 'site24x7', 'newrelic', 'datadog', 'freshping',
        'uptime', 'monitoring', 'lighthouse', 'pagespeed', 'gtmetrix', 'webpagetest', 'chrome-lighthouse',
        // Headless browsers and automation.
        'headless', 'phantomjs', 'puppeteer', 'playwright', 'selenium', 'webdriver',
        // HTTP libraries and command-line clients.
        'python-requests', 'python-urllib', 'aiohttp', 'httpx', 'go-http-client', 'curl/', 'wget',
        'libwww', 'okhttp', 'java/', 'apache-httpclient', 'node-fetch', 'axios', 'guzzle', 'scrapy',
        'httpclient', 'ruby', 'perl', 'php/', 'postman', 'insomnia',
    );

    /**
     * @param string $user_agent Raw user agent.
     * @return bool
     */
    public static function is_bot(string $user_agent): bool
    {
        $ua = trim($user_agent);

        // A browser always sends one. Very long agents are not browsers either.
        $is_bot = '' === $ua || strlen($ua) > 512 || (bool) preg_match(self::regex(), $ua);

        /**
         * Filters whether a request is treated as automated.
         *
         * @param bool   $is_bot     Detection result.
         * @param string $user_agent The user agent checked.
         */
        return (bool) apply_filters('dfs_is_bot', $is_bot, $ua);
    }

    /**
     * The compiled pattern, built once per request.
     *
     * @return string
     */
    private static function regex(): string
    {
        static $regex = null;

        if (null === $regex) {
            /**
             * Filters the user-agent fragments treated as automated traffic.
             *
             * @param string[] $patterns Case-insensitive plain-text fragments.
             */
            $patterns = (array) apply_filters('dfs_bot_user_agent_patterns', self::PATTERNS);
            $quoted   = array_map(static function ($p) {
                return preg_quote((string) $p, '~');
            }, array_filter($patterns, 'strlen'));
            $regex = '~' . implode('|', $quoted) . '~i';
        }

        return $regex;
    }
}
