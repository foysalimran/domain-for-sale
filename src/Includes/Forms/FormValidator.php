<?php

/**
 * Checks a sales form submission against the form's layout.
 *
 * @package domain-for-sale
 */

namespace ThemeAtelier\DomainForSale\Includes\Forms;

use WP_Error;

if (! defined('ABSPATH')) {
	die;
} // Cannot access pages directly.

/**
 * What the server accepts from the offer, payment and bid forms.
 *
 * The browser enforces `required` as a courtesy; this is the control. The
 * endpoints are public, and until this existed they stored and mailed every
 * key a visitor posted, required or not, named in the form or not.
 *
 * Only fields the layout shows are read. A hidden field's value is dropped even
 * if one is posted, a key the layout does not know is dropped, and the handful
 * of keys the front-end script adds to every submission pass through cleaned.
 */
final class FormValidator
{
	/**
	 * Keys the front-end script and the form's hidden inputs add to every
	 * submission, whatever the layout, that the handlers read. Kept, as single
	 * lines of text.
	 *
	 * The script also posts `domain_content` and `enable_escrow_payment`. Only
	 * the Escrow.com checkout uses the first (it names the transaction) and
	 * nothing reads the second, so they are not kept by default — they were
	 * being stored on every offer and printed in its details. The payment
	 * form's handler asks for `domain_content` by name.
	 */
	const SYSTEM_KEYS = [
		'domain',
		'domain_id',
		'price_currency',
		'token',
		'g-recaptcha-response',
	];

	/**
	 * Validate and clean a submission.
	 *
	 * Returns the cleaned submission — layout fields in form order, then the
	 * system keys — or a WP_Error naming the first field that failed, with the
	 * message already worded for the buyer and `field` (its key) as error data.
	 *
	 * @param string $form    offer | fixed | bid | escrow.
	 * @param array  $posted  The parsed submission, as posted.
	 * @param array  $context {
	 *     @type string[] $optional Keys to accept but not require on this
	 *                              submission — an amount field the domain
	 *                              does not print, say.
	 *     @type string[] $passthrough Keys outside the layout to keep, as single
	 *                              lines of text — the asking price the script
	 *                              adds to the payment form, for one.
	 * }
	 * @return array|WP_Error
	 */
	public static function validate(string $form, array $posted, array $context = [])
	{
		$optional = (array) ($context['optional'] ?? []);
		$clean    = [];

		foreach (FormSchema::fields($form) as $field) {
			$key      = $field['key'];
			$is_given = array_key_exists($key, $posted);
			$value    = FieldTypes::sanitize($field, $is_given ? $posted[$key] : '');
			$is_empty = is_array($value) ? ! $value : '' === trim((string) $value);

			if ($is_empty) {
				if ($field['required'] && ! in_array($key, $optional, true)) {
					return self::error('required', $field);
				}

				// Posted but blank is recorded as blank, as it always was, so a
				// row still shows the buyer chose not to answer.
				if ($is_given) {
					$clean[$key] = $value;
				}
				continue;
			}

			if (! FieldTypes::validate($field, $value)) {
				return self::error('invalid', $field);
			}

			$clean[$key] = $value;
		}

		$system = array_merge(self::SYSTEM_KEYS, (array) ($context['passthrough'] ?? []));

		foreach ($system as $key) {
			if (! array_key_exists($key, $clean) && isset($posted[$key]) && is_scalar($posted[$key])) {
				$clean[$key] = sanitize_text_field((string) $posted[$key]);
			}
		}

		/**
		 * Filters a validated sales form submission.
		 *
		 * Return a WP_Error to reject it; its message is shown to the buyer.
		 *
		 * @param array  $clean   The cleaned submission.
		 * @param string $form    offer | fixed | bid | escrow.
		 * @param array  $posted  The submission as posted.
		 * @param array  $context The context passed to validate().
		 */
		return apply_filters('dfs_sales_form_validate', $clean, $form, $posted, $context);
	}

	/**
	 * The answers to the seller's own questions in a cleaned submission —
	 * everything that is not a built-in field or a system key — keyed as the
	 * layout keys them.
	 *
	 * @param string $form  Form key.
	 * @param array  $clean From validate().
	 * @return array
	 */
	public static function custom_answers(string $form, array $clean): array
	{
		$out = [];

		foreach (FormSchema::fields($form) as $field) {
			$def = FieldTypes::get($field['type']);

			if ($def && empty($def['core']) && array_key_exists($field['key'], $clean)) {
				$out[$field['key']] = $clean[$field['key']];
			}
		}

		return $out;
	}

	/**
	 * The buyer-facing error for one field.
	 *
	 * @param string $reason required | invalid.
	 * @param array  $field  The field.
	 * @return WP_Error
	 */
	private static function error(string $reason, array $field): WP_Error
	{
		return new WP_Error('dfs_form_' . $reason, self::message($reason, $field), ['field' => $field['key']]);
	}

	/**
	 * What a buyer is told about a field they left out or got wrong.
	 *
	 * The field's own error message when the seller wrote one in the builder,
	 * otherwise the site-wide wording under Settings → Sales Forms → Messages
	 * & Errors. {field} is the field as the buyer knows it. The same text is
	 * given to the browser's own check (see FormRenderer), so a buyer reads
	 * one message whichever side catches the mistake.
	 *
	 * @param string $reason required | invalid.
	 * @param array  $field  The field.
	 * @param string $label  The label as printed, when the form reworded it
	 *                       (the amount fields fill in {{minimum}}).
	 * @return string
	 */
	public static function message(string $reason, array $field, string $label = ''): string
	{
		$template = trim((string) ($field['error'] ?? ''));

		if ('' === $template) {
			$options = get_option('dfs-opt', []);
			$options = is_array($options) ? $options : [];

			$template = 'required' === $reason
				? (string) ($options['form_required_error'] ?? __('Please fill in {field}.', 'domain-for-sale'))
				: (string) ($options['form_invalid_error'] ?? __('{field} doesn\'t look right. Please check it and try again.', 'domain-for-sale'));
		}

		$name = FormSchema::display_label('' !== $label ? array_merge($field, ['label' => $label]) : $field);
		// "Your bid — minimum {{minimum}}" names the field as "Your bid".
		$name = (string) preg_replace('/\s*[—–-][^—–-]*\{\{[^}]*\}\}.*$/u', '', $name);
		$name = trim((string) preg_replace('/\s*\{\{[^}]*\}\}/u', '', $name));

		return str_replace('{field}', $name, $template);
	}

	/**
	 * The error as the front-end script's alert expects it.
	 *
	 * @param WP_Error $error From validate().
	 * @return array{type:string,title:string,description:string,okay:string}
	 */
	public static function response(WP_Error $error): array
	{
		$options = get_option('dfs-opt', []);
		$options = is_array($options) ? $options : [];

		// The alert prints `title` as HTML and `description` as text, so the
		// title is escaped and the description only stripped — escaping it
		// would show a buyer "doesn&#039;t".
		return [
			'type'        => 'error',
			'title'       => esc_html__('Please check your details', 'domain-for-sale'),
			'description' => wp_strip_all_tags($error->get_error_message()),
			'okay'        => esc_html($options['dfs-error-okay'] ?? __('Okay', 'domain-for-sale')),
		];
	}
}
