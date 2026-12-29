<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Privacy helpers: shortened IPs for offer records, one-way hashes for
 * analytics and rate limiting.
 *
 * Full IP addresses are never written anywhere. Offers keep a shortened
 * address (IPv4 /24, IPv6 /48) so a seller still sees roughly where a buyer
 * is. Analytics and rate limiting use a keyed hash whose key changes every
 * day, so an identifier cannot be linked to the same visitor across days or
 * turned back into an address.
 */
class Privacy
{
    /**
     * The connecting client's IP, as the web server reports it.
     *
     * Forwarding headers are not trusted by default because any client can
     * send them. A site behind a proxy it controls can supply the real address
     * with the `dfs_client_ip` filter.
     *
     * @return string
     */
    public static function client_ip(): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

        /**
         * Filters the client IP used for rate limiting and offer records.
         *
         * @param string $ip REMOTE_ADDR.
         */
        $ip = (string) apply_filters('dfs_client_ip', $ip);

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
    }

    /**
     * An IP with its host part removed: IPv4 to /24, IPv6 to /48.
     *
     * Running it on an already shortened address returns that address, so it
     * is safe to apply to old records more than once.
     *
     * @param string $ip Address.
     * @return string Shortened address, or '' when the input is not an IP.
     */
    public static function short_ip(string $ip): string
    {
        $ip = trim($ip);

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts    = explode('.', $ip);
            $parts[3] = '0';
            return implode('.', $parts);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($ip);
            if (false === $packed) {
                return '';
            }
            $packed = substr($packed, 0, 6) . str_repeat("\0", 10);
            return (string) inet_ntop($packed);
        }

        return '';
    }

    /**
     * Keyed one-way hash of a value, rotated daily.
     *
     * @param string $value Value to hash (an IP, a session id).
     * @param string $scope Purpose, so the same value hashes differently per use.
     * @param int    $len   Hex characters to keep.
     * @return string
     */
    public static function hash(string $value, string $scope, int $len = 32): string
    {
        $key = hash_hmac('sha256', gmdate('Y-m-d'), wp_salt('auth'));
        return substr(hash_hmac('sha256', $scope . '|' . $value, $key), 0, $len);
    }
}
