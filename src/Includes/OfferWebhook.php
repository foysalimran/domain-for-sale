<?php

/**
 * Offer webhook: posts each new offer to a URL the seller chose.
 *
 * Email is the only alert a seller gets today, and email from a WordPress
 * server is often late, filtered or lost. A webhook puts the offer in Slack,
 * Discord or Google Chat on the seller's phone within seconds, or hands it to
 * Zapier, Make or n8n for anything else (a CRM row, an SMS, a spreadsheet).
 *
 * The URL decides the format: Slack, Discord and Google Chat incoming-webhook
 * URLs get a short readable message, anything else gets the full offer as
 * JSON. Nothing is sent until the seller enters a URL, and nothing is sent
 * anywhere but that URL.
 *
 * Developers also get `domain_for_sale_offer_received`, fired for every
 * stored offer whether or not a webhook URL is set.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Includes
 * @since 3.11.0
 */

namespace ThemeAtelier\DomainForSale\Includes;

use ThemeAtelier\DomainForSale\Includes\Forms\FormSchema;

if (! defined('ABSPATH')) {
    exit;
}

class OfferWebhook
{
    /** Settings key (in `dfs-opt`) holding the webhook URL. */
    const OPTION = 'offer_webhook_url';

    /** Option holding the result of the last delivery, shown under the field. */
    const LAST_RESULT = 'dfs_offer_webhook_last';

    /** Seconds to wait for the receiving service. Slack and Discord answer in well under one. */
    const TIMEOUT = 4;

    /**
     * Announce a stored offer: the developer action, then the webhook.
     *
     * Called after the offer is in the database, so a slow or failing webhook
     * can never cost the seller the offer itself.
     *
     * @param int    $offer_id  Row id, 0 when unknown.
     * @param array  $form_data The cleaned submission, as stored.
     * @param array  $meta      Submission context (page, device, short IP…), as stored.
     * @param string $form      Form layout key: 'offer' or 'fixed'.
     * @param bool   $verified  Whether the buyer's email is verified (Pro's email verification).
     */
    public static function offer_received(int $offer_id, array $form_data, array $meta, string $form, bool $verified = true): void
    {
        /**
         * Fires after a buyer's offer or inquiry is stored.
         *
         * @since 3.11.0
         *
         * @param array  $form_data The submitted answers, keyed by field (domain, name, email, offer, …).
         * @param array  $meta      Submission context: page, referrer, device, shortened IP.
         * @param string $form      'offer' (Make an offer) or 'fixed' (Fixed price).
         * @param int    $offer_id  The stored offer's id.
         * @param bool   $verified  Whether the buyer's email address is verified.
         */
        do_action('domain_for_sale_offer_received', $form_data, $meta, $form, $offer_id, $verified);

        $url = self::url();
        if ('' === $url) {
            return;
        }

        self::deliver($url, self::payload($url, self::offer_data($offer_id, $form_data, $meta, $form, $verified)));
    }

    /**
     * Send a sample offer to a URL, for the settings screen's Send test button.
     *
     * @param string $url The URL as typed (it may not be saved yet).
     * @return array{ok:bool,message:string}
     */
    public static function test(string $url): array
    {
        $url = self::clean_url($url);
        if ('' === $url) {
            return [
                'ok'      => false,
                'message' => __('Enter a full https:// webhook URL first.', 'domain-for-sale'),
            ];
        }

        $sample = [
            'id'           => 0,
            'test'         => true,
            'form'         => 'offer',
            'domain'       => 'example.com',
            'name'         => __('Test buyer', 'domain-for-sale'),
            'email'        => 'buyer@example.com',
            'email_verified' => true,
            'phone'        => '',
            'offer'        => 2500,
            'currency'     => self::currency_code(),
            'offer_text'   => self::money(2500),
            'message'      => __('This is a test from Domain For Sale. Real offers arrive in this format.', 'domain-for-sale'),
            'fields'       => [],
            'page_url'     => home_url('/'),
            'referrer'     => '',
            'submitted_at' => gmdate('c'),
            'offers_url'   => self::offers_url(),
            'site'         => self::site(),
        ];

        return self::deliver($url, self::payload($url, $sample));
    }

    /**
     * The saved webhook URL, or '' when none (or an unusable one) is saved.
     *
     * @return string
     */
    public static function url(): string
    {
        $options = get_option('dfs-opt');

        return self::clean_url(is_array($options) ? (string) ($options[self::OPTION] ?? '') : '');
    }

    /**
     * A URL fit to post offers to: http(s) only, and only to a public host.
     *
     * wp_http_validate_url() refuses localhost and private network addresses,
     * so the field cannot be used to make the server call its own network.
     *
     * @param string $url Raw value.
     * @return string The URL, or ''.
     */
    public static function clean_url(string $url): string
    {
        $url = trim($url);
        if ('' === $url || ! preg_match('#^https?://#i', $url)) {
            return '';
        }

        $valid = wp_http_validate_url($url);

        return is_string($valid) ? esc_url_raw($valid, ['http', 'https']) : '';
    }

    /**
     * Which chat service a URL belongs to, by its host and path.
     *
     * @param string $url Webhook URL.
     * @return string 'slack', 'discord', 'google_chat' or 'json'.
     */
    public static function service(string $url): string
    {
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $path = (string) wp_parse_url($url, PHP_URL_PATH);

        if ('hooks.slack.com' === $host) {
            return 'slack';
        }
        if (in_array($host, ['discord.com', 'discordapp.com', 'ptb.discord.com', 'canary.discord.com'], true) && 0 === strpos($path, '/api/webhooks/')) {
            return 'discord';
        }
        if ('chat.googleapis.com' === $host) {
            return 'google_chat';
        }

        return 'json';
    }

    /**
     * The result of the last delivery, for the line under the settings field.
     *
     * @return string '' when nothing has been sent yet.
     */
    public static function last_result_text(): string
    {
        $last = get_option(self::LAST_RESULT);
        if (! is_array($last) || empty($last['time'])) {
            return '';
        }

        $when = wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $last['time']);

        if (! empty($last['ok'])) {
            /* translators: 1: date and time, 2: HTTP status code. */
            return sprintf(__('Last delivery: %1$s, accepted (HTTP %2$s).', 'domain-for-sale'), $when, (string) $last['code']);
        }

        /* translators: 1: date and time, 2: the error. */
        return sprintf(__('Last delivery: %1$s, failed: %2$s', 'domain-for-sale'), $when, (string) $last['error']);
    }

    // -------------------------------------------------------------------------

    /**
     * The offer as one flat, predictable record: the JSON body for Zapier,
     * Make and n8n, and the source of the chat messages.
     *
     * @return array
     */
    private static function offer_data(int $offer_id, array $form_data, array $meta, string $form, bool $verified): array
    {
        $amount = isset($form_data['offer']) && is_numeric($form_data['offer']) ? (float) $form_data['offer'] : null;
        $known  = ['domain', 'name', 'email', 'phone', 'offer', 'proposal'];

        // Every other answer (custom questions), under its label.
        $fields = [];
        foreach ($form_data as $key => $value) {
            if (in_array($key, $known, true) || ! is_scalar($value) || '' === (string) $value) {
                continue;
            }
            $field          = FormSchema::field($form, (string) $key);
            $label          = $field ? FormSchema::display_label($field) : ucwords(str_replace('_', ' ', (string) $key));
            $fields[$label] = (string) $value;
        }

        return [
            'id'           => $offer_id,
            'test'         => false,
            'form'         => $form,
            'domain'       => (string) ($form_data['domain'] ?? ''),
            'name'         => (string) ($form_data['name'] ?? ''),
            'email'        => (string) ($form_data['email'] ?? ''),
            'email_verified' => $verified,
            'phone'        => (string) ($form_data['phone'] ?? ''),
            'offer'        => $amount,
            'currency'     => self::currency_code(),
            'offer_text'   => null !== $amount ? self::money($amount) : '',
            'message'      => (string) ($form_data['proposal'] ?? ''),
            'fields'       => $fields,
            'page_url'     => (string) ($meta['url'] ?? ''),
            'referrer'     => (string) ($meta['referrer'] ?? ''),
            'submitted_at' => gmdate('c'),
            'offers_url'   => self::offers_url(),
            'site'         => self::site(),
        ];
    }

    /**
     * The request body for the service the URL belongs to.
     *
     * @param string $url  Webhook URL.
     * @param array  $data offer_data() record.
     * @return array
     */
    private static function payload(string $url, array $data): array
    {
        $service = self::service($url);

        if ('json' === $service) {
            $body = ['event' => $data['test'] ? 'offer.test' : 'offer.received'] + $data;
        } else {
            $text = self::chat_text($data, $service);
            $body = 'discord' === $service
                ? ['content' => $text, 'allowed_mentions' => ['parse' => []]]
                : ['text' => $text];
        }

        /**
         * Filters the body posted to the offer webhook.
         *
         * @since 3.11.0
         *
         * @param array  $body    The JSON body.
         * @param array  $data    The offer record.
         * @param string $service 'slack', 'discord', 'google_chat' or 'json'.
         */
        return (array) apply_filters('domain_for_sale_offer_webhook_body', $body, $data, $service);
    }

    /**
     * A short message for a chat channel. Buyer text is neutralized so it
     * cannot pass itself off as a link: Slack and Google Chat read <url|text>
     * and Discord reads [text](url) as one. None of the three pings anyone
     * from a plain "@everyone" (Discord's allowed_mentions is also empty).
     *
     * @param array  $data    offer_data() record.
     * @param string $service 'slack', 'discord' or 'google_chat'.
     * @return string
     */
    private static function chat_text(array $data, string $service): string
    {
        $clean = static function ($text, int $max = 600) use ($service): string {
            $text = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $text)));
            if (function_exists('mb_substr') && mb_strlen($text) > $max) {
                $text = mb_substr($text, 0, $max - 1) . '…';
            }
            // Slack and Google Chat read <…> as links and mentions.
            $text = str_replace(['<', '>'], ['‹', '›'], $text);
            // Discord markdown: masked links, formatting, spoilers.
            if ('discord' === $service) {
                $text = preg_replace('/([\\\\*_~`|\[\]()])/', '\\\\$1', $text);
            }
            return $text;
        };
        $bold = 'discord' === $service ? '**' : '*';

        $headline = '' !== $data['offer_text']
            /* translators: 1: offer amount with currency, 2: domain name. */
            ? sprintf(__('New offer: %1$s for %2$s', 'domain-for-sale'), $data['offer_text'], $data['domain'])
            /* translators: %s: domain name. */
            : sprintf(__('New inquiry for %s', 'domain-for-sale'), $data['domain']);
        if ($data['test']) {
            $headline = '[' . __('Test', 'domain-for-sale') . '] ' . $headline;
        }

        $lines = [$bold . $clean($headline, 200) . $bold];

        $who = $clean($data['name'], 120);
        if ('' !== $data['email']) {
            $who .= ('' !== $who ? ' · ' : '') . $clean($data['email'], 200);
            if (! $data['email_verified']) {
                $who .= ' (' . __('email not yet verified', 'domain-for-sale') . ')';
            }
        }
        if ('' !== $data['phone']) {
            $who .= ' · ' . $clean($data['phone'], 60);
        }
        if ('' !== $who) {
            $lines[] = $who;
        }
        if ('' !== $data['message']) {
            $lines[] = '> ' . $clean($data['message']);
        }
        foreach ($data['fields'] as $label => $value) {
            $lines[] = $clean($label, 80) . ': ' . $clean($value, 200);
        }
        /* translators: %s: link to the Offers screen. */
        $lines[] = sprintf(__('Review it: %s', 'domain-for-sale'), $data['offers_url']);

        return implode("\n", $lines);
    }

    /**
     * Post the body and remember how it went.
     *
     * @param string $url  Webhook URL.
     * @param array  $body JSON body.
     * @return array{ok:bool,message:string}
     */
    private static function deliver(string $url, array $body): array
    {
        $response = wp_safe_remote_post($url, [
            'timeout'     => self::TIMEOUT,
            'redirection' => 0,
            'headers'     => ['Content-Type' => 'application/json; charset=utf-8'],
            'body'        => wp_json_encode($body),
            'user-agent'  => 'DomainForSale/' . (defined('DOMAIN_FOR_SALE_VERSION') ? DOMAIN_FOR_SALE_VERSION : '') . '; ' . home_url('/'),
        ]);

        if (is_wp_error($response)) {
            $ok    = false;
            $code  = 0;
            $error = $response->get_error_message();
        } else {
            $code  = (int) wp_remote_retrieve_response_code($response);
            $ok    = $code >= 200 && $code < 300;
            $error = $ok ? '' : sprintf('HTTP %d %s', $code, wp_remote_retrieve_response_message($response));
        }

        update_option(self::LAST_RESULT, [
            'time'  => time(),
            'ok'    => $ok,
            'code'  => $code,
            'error' => function_exists('mb_substr') ? mb_substr($error, 0, 200) : substr($error, 0, 200),
        ], false);

        return [
            'ok'      => $ok,
            'message' => $ok
                /* translators: %d: HTTP status code. */
                ? sprintf(__('Sent. The service answered HTTP %d.', 'domain-for-sale'), $code)
                /* translators: %s: the error. */
                : sprintf(__('Not delivered: %s', 'domain-for-sale'), $error),
        ];
    }

    private static function currency_code(): string
    {
        $options = get_option('dfs-opt');

        return strtoupper((string) (is_array($options) ? ($options['price_currency'] ?? 'usd') : 'usd'));
    }

    private static function money(float $amount): string
    {
        $options = get_option('dfs-opt');
        $code    = is_array($options) ? (string) ($options['price_currency'] ?? 'usd') : 'usd';
        $decimals = floor($amount) == $amount ? 0 : 2; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual

        return html_entity_decode(Currency::symbol($code), ENT_QUOTES, 'UTF-8') . number_format_i18n($amount, $decimals);
    }

    private static function offers_url(): string
    {
        return admin_url('admin.php?page=domain-for-sale#/offers');
    }

    private static function site(): array
    {
        return [
            'name' => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            'url'  => home_url('/'),
        ];
    }
}
