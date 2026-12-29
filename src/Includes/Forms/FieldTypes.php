<?php

/**
 * The field types a sales form is built from.
 *
 * @package domain-for-sale
 */

namespace ThemeAtelier\DomainForSale\Includes\Forms;

if (! defined('ABSPATH')) {
	die;
} // Cannot access pages directly.

/**
 * Registry of field types, and what each one accepts from a buyer.
 *
 * Two families live here. The core types are the questions the sale itself
 * depends on — who is buying, where to write to them, how much — and each has
 * one fixed submission key, because the handlers, the emails and the offers
 * table all read those keys by name. The custom types are whatever else a
 * seller wants to ask, and take a key the seller chooses.
 *
 * Whether a field may be hidden or made optional is decided here, per form,
 * and never read from the saved layout. The saved layout is data an
 * administrator (or anything else that writes the option) can edit; the lock
 * on the email field is what keeps confirmation mail deliverable, so it has to
 * live somewhere an edited option cannot reach.
 */
final class FieldTypes
{
	/**
	 * The sales forms, by the key their layouts are stored under:
	 * - fixed  the proposal form on fixed-price domains, which gains its Offer
	 *          field only where the domain also accepts offers below the price;
	 * - offer  the form on "Make an offer" domains;
	 * - bid    the bid form on domains accepting bids;
	 * - escrow the Buy now form that opens Escrow.com checkout.
	 */
	const FORMS = ['fixed', 'offer', 'bid', 'escrow'];

	/**
	 * Types whose value is picked from a list the seller writes.
	 */
	const CHOICE_TYPES = ['select', 'radio', 'checkboxes'];

	/**
	 * Every registered type.
	 *
	 * Keys per type:
	 * - `core`   bool      One of the sale's own questions, with a fixed `key`.
	 * - `key`    string    Core only: the submission key it always posts as.
	 * - `forms`  string[]  The forms it may appear on.
	 * - `locked` string[]  Forms on which it is always shown and required.
	 * - `pro`    bool      Only available with the pro plugin.
	 * - `render`, `sanitize`, `validate` callable  Optional, for types added
	 *   through the `dfs_sales_form_field_types` filter.
	 *
	 * @return array<string,array>
	 */
	public static function all(): array
	{
		static $types = null;

		if (null !== $types) {
			return $types;
		}

		$types = [
			'name'         => [
				'core'   => true,
				'key'    => 'name',
				'forms'  => ['offer', 'fixed', 'bid', 'escrow'],
				// Escrow.com opens the buyer's account under this name, so the
				// payment form cannot go without it. The others can: their mail
				// falls back to the address, the activity list to "Bidder N".
				'locked' => ['escrow'],
			],
			'email'        => [
				'core'   => true,
				'key'    => 'email',
				'forms'  => ['offer', 'fixed', 'bid', 'escrow'],
				// Confirmation, verification and outbid mail, and the check that
				// spares a verified buyer a second verification, all key on it.
				'locked' => ['offer', 'fixed', 'bid', 'escrow'],
			],
			'phone'        => [
				'core'   => true,
				'key'    => 'phone',
				// Not on the Escrow.com form: that one hands its answers to
				// Escrow.com and stores nothing, so a phone number asked for
				// there would be collected and thrown away.
				'forms'  => ['offer', 'fixed', 'bid'],
				'locked' => [],
			],
			'offer_amount' => [
				'core'   => true,
				'key'    => 'offer',
				// On a fixed-price domain it is printed only where the domain
				// also accepts offers below the asking price; the form's own
				// function leaves it out everywhere else.
				'forms'  => ['offer', 'fixed'],
				'locked' => ['offer', 'fixed'],
			],
			'bid_amount'   => [
				'core'   => true,
				'key'    => 'bid',
				'forms'  => ['bid'],
				'locked' => ['bid'],
			],
			'proposal'     => [
				'core'   => true,
				'key'    => 'proposal',
				'forms'  => ['offer', 'fixed', 'bid'],
				'locked' => [],
			],
		];

		// The custom types. Not on the Escrow.com form, for the reason phone
		// is not: it stores nothing, so an extra question there has nowhere
		// for its answer to go.
		foreach (['text', 'textarea', 'number', 'url', 'select', 'radio', 'checkboxes', 'date', 'consent'] as $custom) {
			$types[$custom] = [
				'core'   => false,
				'forms'  => ['offer', 'fixed', 'bid'],
				'locked' => [],
				'pro'    => true,
			];
		}

		/**
		 * Filters the field types a sales form can be built from.
		 *
		 * A type added here needs `forms`, and a `render` callable receiving
		 * ( array $field, array $attrs ) that echoes the control. `sanitize`
		 * ( $value, array $field ) and `validate` ( $value, array $field ): bool
		 * default to a single line of text.
		 *
		 * @param array<string,array> $types Registered types, keyed by type.
		 */
		$types = apply_filters('dfs_sales_form_field_types', $types);

		return is_array($types) ? $types : [];
	}

	/**
	 * The types as the builder lists them: name, family, where each may go.
	 *
	 * @return array<string,array{label:string,core:bool,pro:bool,forms:string[],locked:string[]}>
	 */
	public static function catalog(): array
	{
		$labels = [
			'name'         => __('Name', 'domain-for-sale'),
			'email'        => __('Email', 'domain-for-sale'),
			'phone'        => __('Phone', 'domain-for-sale'),
			'offer_amount' => __('Offer amount', 'domain-for-sale'),
			'bid_amount'   => __('Bid amount', 'domain-for-sale'),
			'proposal'     => __('Proposal', 'domain-for-sale'),
			'text'         => __('Text', 'domain-for-sale'),
			'textarea'     => __('Paragraph', 'domain-for-sale'),
			'number'       => __('Number', 'domain-for-sale'),
			'url'          => __('Website', 'domain-for-sale'),
			'select'       => __('Dropdown', 'domain-for-sale'),
			'radio'        => __('Single choice', 'domain-for-sale'),
			'checkboxes'   => __('Multiple choice', 'domain-for-sale'),
			'date'         => __('Date', 'domain-for-sale'),
			'consent'      => __('Consent checkbox', 'domain-for-sale'),
		];

		$out = [];

		foreach (self::all() as $type => $def) {
			$out[$type] = [
				'label'  => $labels[$type] ?? (string) ($def['label'] ?? ucfirst($type)),
				'core'   => ! empty($def['core']),
				'pro'    => ! empty($def['pro']),
				'forms'  => array_values((array) ($def['forms'] ?? [])),
				'locked' => array_values((array) ($def['locked'] ?? [])),
			];
		}

		return $out;
	}

	/**
	 * One type's definition, or null for a type nothing registered.
	 *
	 * @param string $type Field type.
	 * @return array|null
	 */
	public static function get(string $type): ?array
	{
		$types = self::all();

		return isset($types[$type]) && is_array($types[$type]) ? $types[$type] : null;
	}

	/**
	 * Whether a field of this type is always shown and required on this form.
	 *
	 * @param string $type Field type.
	 * @param string $form Form key.
	 * @return bool
	 */
	public static function is_locked(string $type, string $form): bool
	{
		$def = self::get($type);

		return $def && in_array($form, (array) ($def['locked'] ?? []), true);
	}

	/**
	 * Clean one submitted value for storage, mail and export.
	 *
	 * @param array $field Normalized field.
	 * @param mixed $value Raw posted value.
	 * @return string|string[]
	 */
	public static function sanitize(array $field, $value)
	{
		$def = self::get($field['type']);

		if ($def && isset($def['sanitize']) && is_callable($def['sanitize'])) {
			return call_user_func($def['sanitize'], $value, $field);
		}

		if ('checkboxes' === $field['type']) {
			$values = is_array($value) ? $value : ('' === (string) $value ? [] : [$value]);
			$values = array_map(
				static function ($item) {
					return is_scalar($item) ? sanitize_text_field((string) $item) : '';
				},
				$values
			);

			return array_values(array_filter($values, 'strlen'));
		}

		// Everything else is one value. A crafted `name[]=` arrives as an
		// array; it is treated as nothing rather than stringified to "Array".
		if (! is_scalar($value)) {
			return '';
		}

		$value = (string) $value;

		switch ($field['type']) {
			case 'email':
				return sanitize_email($value);

			case 'proposal':
			case 'textarea':
				// Keeps the line breaks a message is written with; still strips
				// tags and invalid UTF-8.
				return sanitize_textarea_field($value);

			case 'url':
				return esc_url_raw(trim($value), ['http', 'https']);

			case 'consent':
				return '' === trim($value) ? '' : '1';

			default:
				return sanitize_text_field($value);
		}
	}

	/**
	 * Whether a non-empty, sanitized value is acceptable.
	 *
	 * Emptiness is the caller's concern: this only judges a value that is
	 * there, so an optional field left blank is never "invalid".
	 *
	 * @param array           $field Normalized field.
	 * @param string|string[] $value Sanitized value.
	 * @return bool
	 */
	public static function validate(array $field, $value): bool
	{
		$def = self::get($field['type']);

		if ($def && isset($def['validate']) && is_callable($def['validate'])) {
			return (bool) call_user_func($def['validate'], $value, $field);
		}

		if (is_array($value)) {
			if ('checkboxes' !== $field['type']) {
				return false;
			}

			foreach ($value as $item) {
				if (! in_array($item, (array) ($field['options'] ?? []), true)) {
					return false;
				}
			}

			return true;
		}

		$value = (string) $value;

		switch ($field['type']) {
			case 'name':
				// No character pattern: the one this replaced, [a-zA-Z0-9 ]+,
				// turned away José, O'Neil and every name not written in ASCII.
				return self::length($value) <= 120;

			case 'email':
				return (bool) is_email($value);

			case 'phone':
				// Digits and the punctuation people write numbers with. The
				// digit count is what separates a number from a stray word.
				$digits = preg_replace('/\D/', '', $value);

				return (bool) preg_match('/^[0-9+()\-.\s\/]+$/', $value)
					&& strlen($digits) >= 5
					&& strlen($digits) <= 20;

			case 'offer_amount':
			case 'bid_amount':
				return is_numeric($value) && (float) $value >= 0;

			case 'number':
				if (! is_numeric($value)) {
					return false;
				}
				if (isset($field['min']) && '' !== $field['min'] && (float) $value < (float) $field['min']) {
					return false;
				}
				if (isset($field['max']) && '' !== $field['max'] && (float) $value > (float) $field['max']) {
					return false;
				}

				return true;

			case 'proposal':
			case 'textarea':
				return self::length($value) <= (int) ($field['maxlength'] ?? 5000);

			case 'url':
				return (bool) filter_var($value, FILTER_VALIDATE_URL);

			case 'select':
			case 'radio':
				return in_array($value, (array) ($field['options'] ?? []), true);

			case 'date':
				$date = \DateTime::createFromFormat('Y-m-d', $value);

				return $date && $date->format('Y-m-d') === $value;

			case 'consent':
				return '1' === $value;

			default:
				return self::length($value) <= (int) ($field['maxlength'] ?? 250);
		}
	}

	/**
	 * Character length, multibyte-aware where the extension is present.
	 *
	 * @param string $value Text.
	 * @return int
	 */
	private static function length(string $value): int
	{
		return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
	}
}
