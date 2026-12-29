<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Abuse protection for the offer and bid forms. No CAPTCHA and no external
 * service.
 *
 * - Honeypot: the form script adds a hidden `dfs_hp` field that people never
 *   see. Anything that fills it in is a bot.
 * - Minimum fill time: the script reports how long the page was open
 *   (`dfs_elapsed`, ms). Under 1.5 s is not a person typing.
 * - Automated user agents are refused.
 * - Rate limit: 5 accepted submissions per hashed client per 10 minutes
 *   (`dfs_offer_rate_limit`).
 * - Duplicates: the same buyer, domain and amount within 10 minutes is
 *   answered as a success but not stored or emailed again.
 *
 * A submission without the two script fields (an older cached copy of the
 * script) is still accepted; the rate limit covers direct posting.
 */
class OfferGuard
{
    /**
     * Checks that need nothing but the raw post: honeypot, fill time, agent.
     *
     * @param array $posted Parsed form data.
     * @return string|null Rejection reason, null when it passes.
     */
    public static function spam_reason(array $posted): ?string
    {
        if (isset($posted['dfs_hp']) && '' !== trim((string) (is_scalar($posted['dfs_hp']) ? $posted['dfs_hp'] : 'x'))) {
            return 'honeypot';
        }

        if (isset($posted['dfs_elapsed']) && is_numeric($posted['dfs_elapsed']) && (int) $posted['dfs_elapsed'] < 1500) {
            return 'too_fast';
        }

        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        if (BotDetector::is_bot($ua)) {
            return 'bot';
        }

        return null;
    }

    /**
     * Count an accepted submission against the client's limit.
     *
     * @param string $scope offer | bid.
     * @return bool True when allowed.
     */
    public static function within_rate_limit(string $scope = 'offer'): bool
    {
        list($limit, $window) = Settings::offer_limit();
        return RateLimiter::hit($scope, Privacy::hash(Privacy::client_ip(), 'form'), (int) $limit, (int) $window);
    }

    /**
     * The client-supplied browser details kept with an offer, cleaned up.
     *
     * Only known keys are kept, each capped at 500 characters. The IP is
     * always the server's own view of the connection, shortened, never what
     * the browser sent. Old cached pages used to embed one visitor's IP for
     * everyone.
     *
     * @param array $user_info Posted userInfo.
     * @return array
     */
    public static function clean_user_info(array $user_info): array
    {
        $keep = array('device', 'browser', 'platform', 'screen', 'language', 'vendor', 'url', 'referrer');
        $out  = array();

        foreach ($keep as $key) {
            if (isset($user_info[$key]) && is_scalar($user_info[$key])) {
                $out[$key] = substr(sanitize_text_field((string) $user_info[$key]), 0, 500);
            }
        }
        if (isset($out['url'])) {
            $out['url'] = esc_url_raw($out['url']);
        }

        $out['ip'] = Privacy::short_ip(Privacy::client_ip());

        return $out;
    }

    /**
     * The JSON error payload the form script shows.
     *
     * @param string $reason Reason code.
     * @param string $okay   Button label.
     * @return array
     */
    public static function error_response(string $reason, string $okay = ''): array
    {
        $messages = array(
            'rate_limited' => array(
                __('Too many submissions', 'domain-for-sale'),
                __('You have sent several offers in a short time. Please wait a few minutes and try again.', 'domain-for-sale'),
            ),
            'unknown_domain' => array(
                __('Domain not found', 'domain-for-sale'),
                __('This domain is not available for offers.', 'domain-for-sale'),
            ),
        );

        list($title, $text) = $messages[$reason] ?? array(
            __('Submission not accepted', 'domain-for-sale'),
            __('Your submission could not be accepted. Please reload the page and try again.', 'domain-for-sale'),
        );

        return array(
            'type'        => 'error',
            'title'       => $title,
            'description' => $text,
            'okay'        => '' !== $okay ? $okay : __('OK', 'domain-for-sale'),
            'code'        => $reason,
        );
    }
}
