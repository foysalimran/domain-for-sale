<?php

/**
 * Prints a sales form's fields from its layout.
 *
 * @package domain-for-sale
 */

namespace ThemeAtelier\DomainForSale\Includes\Forms;

if (! defined('ABSPATH')) {
	die;
} // Cannot access pages directly.

/**
 * The fields of the offer, payment and bid forms, printed from their layouts.
 *
 * Only the fields. The <form> itself, its hidden inputs, the submit
 * button and the footnote stay with each form's own function, which knows the
 * domain being sold and passes in what the layout cannot know — the minimum
 * an amount field enforces, a value to prefill, a field to leave out.
 *
 * Each row is a grid of as many columns as it has fields *printed*, so a field
 * the seller hid, or an amount field a domain does not ask for, leaves no hole.
 */
final class FormRenderer
{
	/**
	 * Echo every visible field of a form, row by row.
	 *
	 * @param string $form    offer | fixed | bid | escrow.
	 * @param array  $context {
	 *     @type string $uid    Suffix that keeps ids unique when a page carries
	 *                          more than one copy of the form.
	 *     @type array  $values Prefill, by submission key.
	 *     @type array  $omit   Submission keys not to print on this domain.
	 *     @type array  $fields Per-key overrides: `label`, `placeholder`, and
	 *                          `attrs` (extra input attributes, e.g. min, step).
	 * }
	 * @return void
	 */
	public static function render(string $form, array $context = []): void
	{
		$schema = FormSchema::get($form);
		$omit   = (array) ($context['omit'] ?? []);

		foreach ($schema['rows'] as $row) {
			$fields = array_values(array_filter(
				$row['fields'],
				static function (array $field) use ($omit): bool {
					return $field['visible'] && ! in_array($field['key'], $omit, true);
				}
			));

			if (! $fields) {
				continue;
			}

			echo '<div class="dfs_form_row dfs_form_row--cols-' . esc_attr((string) count($fields)) . '">';

			foreach ($fields as $field) {
				ob_start();
				self::field($field, $form, $schema, $context);
				$html = (string) ob_get_clean();

				/**
				 * Filters one field's markup on a sales form.
				 *
				 * @param string $html  The field's wrapper, label and control.
				 * @param array  $field The normalized field.
				 * @param string $form  offer | fixed | bid | escrow.
				 */
				echo apply_filters('dfs_sales_form_field_html', $html, $field, $form); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in field(); a filter replacing it is responsible for its own.
			}

			echo '</div>';
		}
	}

	/**
	 * One field: its wrapper, label, control and help text.
	 *
	 * @param array  $field   Normalized field.
	 * @param string $form    Form key.
	 * @param array  $schema  The form's layout.
	 * @param array  $context See render().
	 * @return void
	 */
	private static function field(array $field, string $form, array $schema, array $context): void
	{
		$key      = $field['key'];
		$override = (array) ($context['fields'][$key] ?? []);
		$id       = self::field_id($key, (string) ($context['uid'] ?? ''));

		$label       = (string) ($override['label'] ?? $field['label']);
		$placeholder = (string) ($override['placeholder'] ?? $field['placeholder']);
		// A label that already ends in an asterisk — the way labels were
		// written before the layout had a marker of its own — keeps just the
		// one, rather than showing "Name**".
		$marker      = $field['required'] && ! empty($schema['required_marker']) && ! preg_match('/\*\s*$/', $label)
			? '<span class="dfs-required" aria-hidden="true">*</span>'
			: '';

		$attrs = [
			'id'   => $id,
			'name' => $key,
		];

		if ('' !== $placeholder) {
			$attrs['placeholder'] = $placeholder;
		}

		// A label a seller cleared to tidy the form still has to name the
		// control for anyone not seeing the placeholder.
		if ('' === $label && '' !== $placeholder) {
			$attrs['aria-label'] = $placeholder;
		}

		if ('' !== $field['help']) {
			$attrs['aria-describedby'] = $id . '-help';
		}

		if ($field['required']) {
			$attrs['required']      = true;
			$attrs['aria-required'] = 'true';
			// jQuery Validate reads data-msg-{rule} as the message for that
			// rule, so the browser says what the server would.
			$attrs['data-msg-required'] = FormValidator::message('required', $field);
		}

		// The browser's format checks, worded the same way. Only the rules
		// each input type triggers; the amount fields' `min` keeps its own
		// title, which names the domain's minimum.
		$rules = [
			'email'        => ['email'],
			'url'          => ['url'],
			'number'       => ['number', 'min', 'max'],
			'offer_amount' => ['number'],
			'bid_amount'   => ['number'],
			'date'         => ['dateiso'],
		];
		foreach ($rules[$field['type']] ?? [] as $rule) {
			$attrs['data-msg-' . $rule] = FormValidator::message('invalid', $field);
		}

		$value = $context['values'][$key] ?? '';

		$attrs = array_merge($attrs, (array) ($override['attrs'] ?? []));

		$def = FieldTypes::get($field['type']);

		echo '<div class="form_field form_field--' . esc_attr($key) . '">';

		if ($def && isset($def['render']) && is_callable($def['render'])) {
			self::label($label, $id, $marker);
			call_user_func($def['render'], $field, $attrs);
		} elseif (in_array($field['type'], ['radio', 'checkboxes'], true)) {
			self::choices($field, $label, $marker, $attrs, $value);
		} elseif ('consent' === $field['type']) {
			self::consent($field, $label, $marker, $attrs);
		} else {
			self::label($label, $id, $marker);
			self::control($field, $attrs, $value);
		}

		if ('' !== $field['help']) {
			echo '<small id="' . esc_attr($id . '-help') . '" class="form-help">' . esc_html($field['help']) . '</small>';
		}

		echo '</div>';
	}

	/**
	 * The <label>, when the field has one.
	 *
	 * @param string $label  Label text.
	 * @param string $id     Control id.
	 * @param string $marker Required marker markup, or ''.
	 * @return void
	 */
	private static function label(string $label, string $id, string $marker): void
	{
		if ('' === $label) {
			return;
		}

		echo '<label class="form-label" for="' . esc_attr($id) . '"><span>' . esc_html($label) . $marker . '</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $marker is a fixed string from field().
	}

	/**
	 * A single input, textarea or select.
	 *
	 * @param array  $field Normalized field.
	 * @param array  $attrs Attributes.
	 * @param mixed  $value Prefill.
	 * @return void
	 */
	private static function control(array $field, array $attrs, $value): void
	{
		$attrs['class'] = 'form-control';

		switch ($field['type']) {
			case 'proposal':
			case 'textarea':
				$attrs['class'] .= ' field-message';
				$attrs['rows']   = $attrs['rows'] ?? 4;
				if (isset($field['maxlength'])) {
					$attrs['maxlength'] = $field['maxlength'];
				}
				echo '<textarea' . self::attrs($attrs) . '>' . esc_textarea(is_scalar($value) ? (string) $value : '') . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs() escapes.
				return;

			case 'select':
				$placeholder = $attrs['placeholder'] ?? '';
				unset($attrs['placeholder']);
				echo '<select' . self::attrs($attrs) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs() escapes.
				// An empty first choice, so "required" means a choice was made.
				echo '<option value="">' . esc_html($placeholder) . '</option>';
				foreach ((array) ($field['options'] ?? []) as $option) {
					echo '<option value="' . esc_attr($option) . '"' . selected($value, $option, false) . '>' . esc_html($option) . '</option>';
				}
				echo '</select>';
				return;
		}

		$types = [
			'name'         => 'text',
			'email'        => 'email',
			'phone'        => 'tel',
			'offer_amount' => 'number',
			'bid_amount'   => 'number',
			'number'       => 'number',
			'url'          => 'url',
			'date'         => 'date',
		];

		$attrs['type'] = $types[$field['type']] ?? 'text';

		$autocomplete = ['name' => 'name', 'email' => 'email', 'phone' => 'tel', 'url' => 'url'];
		if (isset($autocomplete[$field['type']])) {
			$attrs['autocomplete'] = $autocomplete[$field['type']];
		}

		if ('phone' === $field['type']) {
			$attrs['inputmode'] = 'tel';
		}

		if ('number' === $field['type']) {
			$attrs['step'] = 'any';
			if ('' !== ($field['min'] ?? '')) {
				$attrs['min'] = $field['min'];
			}
			if ('' !== ($field['max'] ?? '')) {
				$attrs['max'] = $field['max'];
			}
		}

		if ('text' === $field['type'] && isset($field['maxlength'])) {
			$attrs['maxlength'] = $field['maxlength'];
		}

		if (is_scalar($value) && '' !== (string) $value) {
			$attrs['value'] = (string) $value;
		}

		echo '<input' . self::attrs($attrs) . '/>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs() escapes.
	}

	/**
	 * A radio group or a checkbox list, as a fieldset.
	 *
	 * @param array  $field  Normalized field.
	 * @param string $label  Legend text.
	 * @param string $marker Required marker markup, or ''.
	 * @param array  $attrs  Attributes of the group's first control.
	 * @param mixed  $value  Prefill.
	 * @return void
	 */
	private static function choices(array $field, string $label, string $marker, array $attrs, $value): void
	{
		$multiple = 'checkboxes' === $field['type'];
		$chosen   = (array) $value;

		echo '<fieldset class="form-choices"' . (isset($attrs['aria-describedby']) ? ' aria-describedby="' . esc_attr($attrs['aria-describedby']) . '"' : '') . '>';

		if ('' !== $label) {
			echo '<legend class="form-label"><span>' . esc_html($label) . $marker . '</span></legend>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $marker is a fixed string from field().
		}

		foreach (array_values((array) ($field['options'] ?? [])) as $i => $option) {
			$input = [
				'type'  => $multiple ? 'checkbox' : 'radio',
				'id'    => $attrs['id'] . '-' . $i,
				'name'  => $attrs['name'] . ($multiple ? '[]' : ''),
				'value' => $option,
			];

			// jQuery Validate reads the rule off the group's first control and
			// applies it to every control sharing the name.
			if (0 === $i && ! empty($attrs['required'])) {
				$input['required']          = true;
				$input['data-msg-required'] = $attrs['data-msg-required'] ?? '';
			}

			if (in_array($option, $chosen, true)) {
				$input['checked'] = true;
			}

			echo '<label class="form-choice"><input' . self::attrs($input) . '/> <span>' . esc_html($option) . '</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs() escapes.
		}

		echo '</fieldset>';
	}

	/**
	 * One checkbox whose label is the statement agreed to, with its link.
	 *
	 * @param array  $field  Normalized field.
	 * @param string $label  Statement text.
	 * @param string $marker Required marker markup, or ''.
	 * @param array  $attrs  Attributes.
	 * @return void
	 */
	private static function consent(array $field, string $label, string $marker, array $attrs): void
	{
		unset($attrs['placeholder'], $attrs['aria-label']);

		$attrs['type']  = 'checkbox';
		$attrs['value'] = '1';

		$link = '';
		if (! empty($field['link']['url'])) {
			$link = ' <a href="' . esc_url($field['link']['url']) . '" target="_blank" rel="noopener noreferrer">'
				. esc_html('' !== $field['link']['label'] ? $field['link']['label'] : $field['link']['url'])
				. '</a>';
		}

		echo '<label class="form-consent" for="' . esc_attr($attrs['id']) . '"><input' . self::attrs($attrs) . '/> <span>' . esc_html($label) . $link . $marker . '</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs() escapes; $link built with esc_url/esc_html; $marker is fixed.
	}

	/**
	 * Attributes as an escaped string with a leading space. `true` prints a
	 * bare boolean attribute; `false` and null print nothing.
	 *
	 * @param array $attrs Name => value.
	 * @return string
	 */
	private static function attrs(array $attrs): string
	{
		$out = '';

		foreach ($attrs as $name => $value) {
			if (null === $value || false === $value) {
				continue;
			}

			$out .= true === $value
				? ' ' . esc_attr($name)
				: ' ' . esc_attr($name) . '="' . esc_attr((string) $value) . '"';
		}

		return $out;
	}

	/**
	 * A control's id: its key, suffixed when the page has several copies.
	 *
	 * @param string $key Submission key.
	 * @param string $uid Instance suffix, or ''.
	 * @return string
	 */
	private static function field_id(string $key, string $uid): string
	{
		$uid = sanitize_html_class($uid);

		return '' === $uid ? $key : $key . '-' . $uid;
	}
}
