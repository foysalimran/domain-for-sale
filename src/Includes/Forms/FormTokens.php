<?php

/**
 * Email template tokens that depend on a sales form's layout.
 *
 * @package domain-for-sale
 */

namespace ThemeAtelier\DomainForSale\Includes\Forms;

if (! defined('ABSPATH')) {
	die;
} // Cannot access pages directly.

/**
 * The part of an email template that has to know which form the mail is about.
 *
 * Runs before Helpers::dfs_dynamic_variables(), which knows the submission but
 * not the form it came from, and so cannot tell a phone number nobody was asked
 * for from one somebody declined to give.
 *
 * - A line that is only a caption and a hidden field's token ("Phone: {phone}")
 *   is removed, so hiding a field does not leave a dangling "Phone:" in every
 *   mail. A visible field left blank keeps its line: that tells the seller the
 *   buyer chose not to answer.
 * - {all_fields} becomes one "Label: value" line per answered field.
 * - {field:key} is one field's answer, lists joined and consent as Yes / No.
 * - {name}, when the form does not ask for one, becomes the part of the
 *   address before the @, so "Hello {name}," still greets someone.
 */
final class FormTokens
{
	/**
	 * Resolve the form-aware tokens in a template.
	 *
	 * @param string $template Template text.
	 * @param string $form     offer | fixed | bid | escrow.
	 * @param array  $data     The submission, by key.
	 * @return string
	 */
	public static function apply(string $template, string $form, array $data): string
	{
		if ('' === $template || ! FormSchema::available($form)) {
			return $template;
		}

		$fields = FormSchema::fields($form, false);

		foreach ($fields as $field) {
			if ($field['visible']) {
				continue;
			}

			$template = (string) preg_replace(
				'/^[ \t]*[^{}\r\n]*:[ \t]*\{\{?' . preg_quote($field['key'], '/') . '\}\}?[ \t]*(?:\r?\n|$)/m',
				'',
				$template
			);
		}

		if (false !== strpos($template, '{all_fields}')) {
			$lines = [];

			foreach ($fields as $field) {
				$value = $field['visible'] ? self::value($field, $data) : '';

				if ('' !== $value) {
					$lines[] = FormSchema::display_label($field) . ': ' . $value;
				}
			}

			$template = str_replace('{all_fields}', implode("\n", $lines), $template);
		}

		$template = (string) preg_replace_callback(
			'/\{field:([a-z0-9_]+)\}/',
			static function (array $match) use ($form, $data): string {
				$field = FormSchema::field($form, $match[1]);

				return $field ? self::value($field, $data) : '';
			},
			$template
		);

		$name = FormSchema::field($form, 'name');

		if ($name && ! $name['visible'] && '' === trim((string) ($data['name'] ?? ''))) {
			$email    = (string) ($data['email'] ?? '');
			$template = str_replace('{name}', false !== strpos($email, '@') ? strstr($email, '@', true) : $email, $template);
		}

		return $template;
	}

	/**
	 * A field's answer as a line of mail.
	 *
	 * @param array $field Normalized field.
	 * @param array $data  The submission.
	 * @return string
	 */
	private static function value(array $field, array $data): string
	{
		$value = $data[$field['key']] ?? '';

		if ('consent' === $field['type']) {
			return '1' === $value ? __('Yes', 'domain-for-sale') : __('No', 'domain-for-sale');
		}

		if (is_array($value)) {
			return implode(', ', array_map('strval', array_filter($value, 'is_scalar')));
		}

		return is_scalar($value) ? trim((string) $value) : '';
	}
}
