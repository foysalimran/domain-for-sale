<?php

/**
 * The saved layout of each sales form.
 *
 * @package domain-for-sale
 */

namespace ThemeAtelier\DomainForSale\Includes\Forms;

if (! defined('ABSPATH')) {
	die;
} // Cannot access pages directly.

/**
 * Reads, repairs and describes the layout of the offer, payment and bid forms.
 *
 * A layout is rows of up to four fields, plus the submit button's label:
 *
 *     [
 *         'rows'            => [ [ 'id' => 'r_1', 'fields' => [ field, … ] ], … ],
 *         'submit'          => [ 'label' => 'Send proposal' ],
 *         'required_marker' => true,
 *     ]
 *
 * Stored in `dfs-opt` under `sales_forms` → `forms` → offer | fixed | bid | escrow, so
 * the settings export, import and reset carry it with everything else.
 *
 * A site that has never saved a layout gets one built from the label settings
 * it already has (see legacy()). Nothing is written to do that: the same
 * derivation runs on every read until a layout is saved, which means a 3.7
 * settings file imported later is honoured too, and downgrading loses nothing.
 */
final class FormSchema
{
	/**
	 * Key under `dfs-opt`.
	 */
	const OPTION = 'sales_forms';

	/**
	 * Whether this build offers the pro field types, forms and wider rows.
	 */
	const PRO = false;

	/**
	 * At most this many fields sit side by side.
	 */
	const MAX_PER_ROW = 4;

	/**
	 * Row width available without the pro plugin.
	 */
	const MAX_PER_ROW_FREE = 2;

	/**
	 * At most this many fields on one form.
	 */
	const MAX_FIELDS = 30;

	/**
	 * Keys a custom field may not take: the core fields' own, those the
	 * front-end script and the handlers add to every submission, and the
	 * email tags a {key} of the same name would be mistaken for.
	 */
	const RESERVED_KEYS = [
		'name', 'email', 'phone', 'offer', 'bid', 'proposal',
		'domain', 'domain_id', 'domain_content', 'price_currency', 'enable_escrow_payment',
		'nonce', 'token', 'g-recaptcha-response', 'action', 'url', 'data', 'userInfo',
		'date', 'ip', 'price', 'all_fields', 'field',
	];

	/**
	 * Per-request cache of resolved layouts, by form.
	 *
	 * @var array<string,array>
	 */
	private static $cache = [];

	/**
	 * The layout a form renders and validates against.
	 *
	 * @param string $form offer | fixed | bid | escrow.
	 * @return array
	 */
	public static function get(string $form): array
	{
		if (isset(self::$cache[$form])) {
			return self::$cache[$form];
		}

		$options = get_option('dfs-opt', []);
		$options = is_array($options) ? $options : [];

		$saved  = $options[self::OPTION]['forms'][$form] ?? null;
		$schema = self::normalize(is_array($saved) ? $saved : self::legacy($form, $options), $form);

		/**
		 * Filters a sales form's layout before it is rendered or validated.
		 *
		 * The result is normalized again afterwards, so a filter can add, move
		 * or reword fields but cannot unlock one the sale depends on.
		 *
		 * @param array  $schema The layout.
		 * @param string $form   offer | fixed | bid | escrow.
		 */
		$filtered = apply_filters('dfs_sales_form_schema', $schema, $form);

		if ($filtered !== $schema) {
			$schema = self::normalize(is_array($filtered) ? $filtered : [], $form);
		}

		self::$cache[$form] = $schema;

		return $schema;
	}

	/**
	 * Forget resolved layouts, after the option has been written.
	 *
	 * @return void
	 */
	public static function reset_cache(): void
	{
		self::$cache = [];
	}

	/**
	 * Every field on a form, in the order the buyer reads them.
	 *
	 * @param string $form         Form key.
	 * @param bool   $visible_only Leave hidden fields out.
	 * @return array[]
	 */
	public static function fields(string $form, bool $visible_only = true): array
	{
		$out = [];

		foreach (self::get($form)['rows'] as $row) {
			foreach ($row['fields'] as $field) {
				if (! $visible_only || $field['visible']) {
					$out[] = $field;
				}
			}
		}

		return $out;
	}

	/**
	 * One field by its submission key, visible or not.
	 *
	 * @param string $form Form key.
	 * @param string $key  Submission key.
	 * @return array|null
	 */
	public static function field(string $form, string $key): ?array
	{
		foreach (self::fields($form, false) as $field) {
			if ($field['key'] === $key) {
				return $field;
			}
		}

		return null;
	}

	/**
	 * How a field is named to the buyer and in mail: its label without the
	 * asterisk older labels carried, else its placeholder, else its key.
	 *
	 * @param array $field Normalized field.
	 * @return string
	 */
	public static function display_label(array $field): string
	{
		$label = trim((string) preg_replace('/\s*\*\s*$/', '', (string) $field['label']));

		if ('' === $label) {
			$label = trim((string) $field['placeholder']);
		}

		return '' !== $label ? $label : ucwords(str_replace('_', ' ', $field['key']));
	}

	/**
	 * Whether this build can show a given form's layout at all.
	 *
	 * @param string $form Form key.
	 * @return bool
	 */
	public static function available(string $form): bool
	{
		return in_array($form, ['offer', 'fixed'], true) || self::PRO;
	}

	// -------------------------------------------------------------------------
	// Settings screen
	// -------------------------------------------------------------------------

	/**
	 * What the builder opens with: every form's layout as it stands.
	 *
	 * A form that has never been saved from the builder is shown as its legacy
	 * layout — the site's own wording and order — cleaned up the way the
	 * builder keeps it: the trailing asterisk goes from each label and the
	 * layout's own marker is switched on, so a buyer sees the same "Name*"
	 * once it is saved. Until then the front end keeps rendering the legacy
	 * layout unchanged.
	 *
	 * Unfiltered: this is the stored layout being edited, not what a filter
	 * makes of it at render time.
	 *
	 * @return array{version:int,forms:array<string,array>}
	 */
	public static function admin_value(): array
	{
		$options = get_option('dfs-opt', []);
		$options = is_array($options) ? $options : [];
		$forms   = [];

		foreach (FieldTypes::FORMS as $form) {
			$saved = $options[self::OPTION]['forms'][$form] ?? null;

			if (is_array($saved)) {
				$forms[$form] = self::normalize($saved, $form);
				continue;
			}

			$layout = self::normalize(self::legacy($form, $options), $form);

			foreach ($layout['rows'] as &$row) {
				foreach ($row['fields'] as &$field) {
					$field['label'] = (string) preg_replace('/\s*\*\s*$/', '', $field['label']);
				}
				unset($field);
			}
			unset($row);

			$layout['required_marker'] = true;
			$forms[$form]              = $layout;
		}

		return ['version' => 1, 'forms' => $forms];
	}

	/**
	 * The layout "Reset to default" restores: the plugin's own wording, in
	 * the order the forms have always used.
	 *
	 * @param string $form Form key.
	 * @return array
	 */
	public static function factory(string $form): array
	{
		$defaults = self::core_defaults($form);
		$field    = static function (string $type) use ($defaults): array {
			return [
				'type'        => $type,
				'label'       => $defaults[$type]['label'],
				'placeholder' => $defaults[$type]['placeholder'],
				'required'    => true,
				'visible'     => true,
			];
		};

		if ('escrow' === $form) {
			$rows = [
				['id' => 'r_name', 'fields' => [$field('name')]],
				['id' => 'r_email', 'fields' => [$field('email')]],
			];
		} else {
			$rows = [
				['id' => 'r_contact', 'fields' => [$field('name'), $field('email')]],
				['id' => 'r_amount', 'fields' => [$field('phone'), $field('bid' === $form ? 'bid_amount' : 'offer_amount')]],
				['id' => 'r_message', 'fields' => [$field('proposal')]],
			];
		}

		return self::normalize(['rows' => $rows, 'required_marker' => true], $form);
	}

	/**
	 * The option as the settings screen may save it.
	 *
	 * Each form is normalized, which is what enforces the locks and the free
	 * build's limits on the way in. Without the pro plugin only the offer
	 * form is kept: the other two belong to features this build does not
	 * have, and their layouts stay derived from their settings until it does.
	 *
	 * @param mixed $raw Posted value.
	 * @return array{version:int,forms:array<string,array>}
	 */
	public static function sanitize_option($raw): array
	{
		$raw   = is_array($raw) ? $raw : [];
		$forms = isset($raw['forms']) && is_array($raw['forms']) ? $raw['forms'] : [];
		$out   = [];

		foreach (FieldTypes::FORMS as $form) {
			if (self::available($form) && isset($forms[$form]) && is_array($forms[$form])) {
				$out[$form] = self::normalize($forms[$form], $form);
			}
		}

		self::reset_cache();

		return ['version' => 1, 'forms' => $out];
	}

	/**
	 * Everything the builder needs besides the value: which forms it edits,
	 * what each may hold, and how each starts over.
	 *
	 * One builder edits the three sale methods' forms under Form Builder; a
	 * second edits the Escrow.com form under Escrow Settings. Both write the
	 * same option — each only the forms it was given.
	 *
	 * @param string[] $only Forms this builder edits.
	 * @return array
	 */
	public static function admin_config(array $only = ['fixed', 'offer', 'bid']): array
	{
		// In the order the domain editor offers the sale methods.
		$all = [
			'fixed'  => [
				'label'       => __('Fixed price', 'domain-for-sale'),
				'description' => __('The proposal form on fixed-price domains. Its Offer field appears only on domains that also accept offers below the asking price.', 'domain-for-sale'),
			],
			'offer'  => [
				'label'       => __('Make an offer', 'domain-for-sale'),
				'description' => __('The form on domains sold by offer, where buyers name their price.', 'domain-for-sale'),
			],
			'bid'    => [
				'label'       => __('Accepting bids', 'domain-for-sale'),
				'description' => __('The bid form on domains accepting bids.', 'domain-for-sale'),
			],
			'escrow' => [
				'label'       => __('Escrow.com payment form', 'domain-for-sale'),
				'description' => __('The Buy now form that opens Escrow.com checkout. Name and email are always asked for: Escrow.com opens the buyer\'s account with them.', 'domain-for-sale'),
			],
		];

		$forms = array_intersect_key($all, array_flip($only));

		foreach ($forms as $form => &$meta) {
			$meta['available'] = self::available($form);
			$meta['factory']   = self::factory($form);
		}
		unset($meta);

		return [
			'pro'          => self::PRO,
			'max_per_row'  => self::PRO ? self::MAX_PER_ROW : self::MAX_PER_ROW_FREE,
			'max_row_pro'  => self::MAX_PER_ROW,
			'max_fields'   => self::MAX_FIELDS,
			'reserved'     => self::RESERVED_KEYS,
			'types'        => FieldTypes::catalog(),
			'forms'        => $forms,
		];
	}

	// -------------------------------------------------------------------------
	// Normalizing
	// -------------------------------------------------------------------------

	/**
	 * Turn anything shaped roughly like a layout into a valid one.
	 *
	 * Never fails: whatever it is given, the result has every field the sale
	 * needs, exactly once, locked where it must be. It runs on every read, so
	 * a hand-edited option or an old import is repaired rather than trusted.
	 *
	 * - A core field missing from the input is appended in a row of its own —
	 *   shown if it is locked on this form, hidden otherwise.
	 * - Locked fields are always shown and required.
	 * - Types this form or this build does not offer are dropped.
	 * - Custom keys are slugged, kept off the reserved list and made unique.
	 * - Rows wider than the build allows are split; empty rows are dropped.
	 *
	 * @param array  $raw  Layout as saved, imported or filtered.
	 * @param string $form Form key.
	 * @return array
	 */
	public static function normalize(array $raw, string $form): array
	{
		$types     = FieldTypes::all();
		$max_cols  = self::PRO ? self::MAX_PER_ROW : self::MAX_PER_ROW_FREE;
		$seen_keys = [];
		$seen_core = [];
		$count     = 0;
		$rows      = [];

		$raw_rows = isset($raw['rows']) && is_array($raw['rows']) ? $raw['rows'] : [];

		foreach (array_values($raw_rows) as $index => $raw_row) {
			if (! is_array($raw_row) || empty($raw_row['fields']) || ! is_array($raw_row['fields'])) {
				continue;
			}

			$fields = [];

			foreach ($raw_row['fields'] as $raw_field) {
				if ($count >= self::MAX_FIELDS || ! is_array($raw_field)) {
					continue;
				}

				$field = self::normalize_field($raw_field, $form, $types, $seen_keys, $seen_core);

				if (null !== $field) {
					$fields[] = $field;
					$count++;
				}
			}

			$row_id = self::clean_id($raw_row['id'] ?? '');

			foreach (array_chunk($fields, $max_cols) as $part => $chunk) {
				$rows[] = [
					'id'     => ('' !== $row_id ? $row_id : 'r_' . $index) . ($part ? '_' . $part : ''),
					'fields' => $chunk,
				];
			}
		}

		// Anything the sale depends on that the input left out.
		foreach ($types as $type => $def) {
			if (empty($def['core']) || isset($seen_core[$type]) || ! in_array($form, (array) ($def['forms'] ?? []), true)) {
				continue;
			}

			$field = self::normalize_field(
				[
					'type'    => $type,
					'visible' => FieldTypes::is_locked($type, $form),
				],
				$form,
				$types,
				$seen_keys,
				$seen_core
			);

			if (null !== $field) {
				$rows[] = ['id' => 'r_' . $field['key'], 'fields' => [$field]];
			}
		}

		$submit = isset($raw['submit']['label']) && is_scalar($raw['submit']['label'])
			? sanitize_text_field((string) $raw['submit']['label'])
			: '';

		return [
			'rows'            => $rows,
			'submit'          => ['label' => '' !== $submit ? $submit : self::default_submit_label($form)],
			'required_marker' => array_key_exists('required_marker', $raw) ? self::to_bool($raw['required_marker']) : true,
		];
	}

	/**
	 * One field, cleaned, or null when it cannot appear on this form.
	 *
	 * @param array $raw       Field as given.
	 * @param string $form     Form key.
	 * @param array $types     FieldTypes::all().
	 * @param array $seen_keys Keys already taken, by reference.
	 * @param array $seen_core Core types already placed, by reference.
	 * @return array|null
	 */
	private static function normalize_field(array $raw, string $form, array $types, array &$seen_keys, array &$seen_core): ?array
	{
		$type = is_scalar($raw['type'] ?? null) ? sanitize_key((string) $raw['type']) : '';
		$def  = $types[$type] ?? null;

		if (! is_array($def) || ! in_array($form, (array) ($def['forms'] ?? []), true)) {
			return null;
		}

		if (! self::PRO && ! empty($def['pro'])) {
			return null;
		}

		$core = ! empty($def['core']);

		if ($core && isset($seen_core[$type])) {
			return null;
		}

		$options = [];
		if (in_array($type, FieldTypes::CHOICE_TYPES, true)) {
			$options = self::clean_options($raw['options'] ?? []);

			// A list to choose from with nothing on it cannot be answered.
			if (! $options) {
				return null;
			}
		}

		if ($core) {
			$key = (string) $def['key'];
		} else {
			$key = self::unique_key(
				self::slug(is_scalar($raw['key'] ?? null) && '' !== (string) $raw['key'] ? (string) $raw['key'] : (string) ($raw['label'] ?? '')),
				$seen_keys
			);
		}

		if ($core) {
			$seen_core[$type] = true;
		}
		$seen_keys[$key] = true;

		$locked = FieldTypes::is_locked($type, $form);
		$text   = static function ($value): string {
			return is_scalar($value) ? sanitize_text_field((string) $value) : '';
		};

		$defaults = self::core_defaults($form);
		$fallback = $core ? ($defaults[$type] ?? ['label' => '', 'placeholder' => '']) : ['label' => '', 'placeholder' => ''];

		$field = [
			'id'          => '' !== self::clean_id($raw['id'] ?? '') ? self::clean_id($raw['id']) : 'f_' . $key,
			'type'        => $type,
			'key'         => $key,
			'label'       => array_key_exists('label', $raw) ? $text($raw['label']) : $fallback['label'],
			'placeholder' => array_key_exists('placeholder', $raw) ? $text($raw['placeholder']) : $fallback['placeholder'],
			'help'        => $text($raw['help'] ?? ''),
			// Replaces the site-wide required / invalid messages for this one
			// field, in the browser and on the server alike.
			'error'       => $text($raw['error'] ?? ''),
			'required'    => $locked || (array_key_exists('required', $raw) ? self::to_bool($raw['required']) : $core),
			'visible'     => $locked || (array_key_exists('visible', $raw) ? self::to_bool($raw['visible']) : true),
			'locked'      => $locked,
		];

		if ($options) {
			$field['options'] = $options;
		}

		if ('number' === $type) {
			$field['min'] = isset($raw['min']) && is_numeric($raw['min']) ? (float) $raw['min'] : '';
			$field['max'] = isset($raw['max']) && is_numeric($raw['max']) ? (float) $raw['max'] : '';
		}

		if (in_array($type, ['text', 'textarea'], true) && isset($raw['maxlength']) && is_numeric($raw['maxlength'])) {
			$field['maxlength'] = max(1, min(5000, (int) $raw['maxlength']));
		}

		if ('consent' === $type) {
			$field['link'] = [
				'label' => $text($raw['link']['label'] ?? ''),
				'url'   => is_scalar($raw['link']['url'] ?? null) ? esc_url_raw((string) $raw['link']['url'], ['http', 'https']) : '',
			];
		}

		return $field;
	}

	// -------------------------------------------------------------------------
	// Defaults
	// -------------------------------------------------------------------------

	/**
	 * The layout a site that has never saved one is shown.
	 *
	 * Built from the label settings the site already has, so upgrading changes
	 * nothing a buyer can see: same wording, same order, same pairing — the
	 * rows reproduce the grid the single page laid these fields out on before.
	 *
	 * The labels are taken as written, asterisk and all ("Name*"), and the
	 * layout asks for no marker of its own, so a required field does not
	 * suddenly show two. The builder strips the old asterisks and turns the
	 * marker on the first time the layout is saved from it.
	 *
	 * @param string $form    Form key.
	 * @param array  $options The `dfs-opt` blob.
	 * @return array
	 */
	public static function legacy(string $form, array $options): array
	{
		// array_key_exists, not ??: a label cleared to hide it is an empty
		// string, and coalescing would put the default back.
		$read = static function (string $key, string $fallback) use ($options): string {
			return array_key_exists($key, $options) && is_scalar($options[$key]) ? (string) $options[$key] : $fallback;
		};

		$field = static function (string $type, string $label, string $placeholder): array {
			return [
				'type'        => $type,
				'label'       => $label,
				'placeholder' => $placeholder,
				'required'    => true,
				'visible'     => true,
			];
		};

		if ('escrow' === $form) {
			return [
				'required_marker' => false,
				'submit'          => ['label' => $read('direct_sale_button_label', self::default_submit_label('escrow'))],
				// Stacked, as the payment form always has been.
				'rows'            => [
					['id' => 'r_name', 'fields' => [$field('name', $read('purchase_name_label', 'Name*'), $read('purchase_name_placeholder', 'Your name'))]],
					['id' => 'r_email', 'fields' => [$field('email', $read('purchase_email_label', 'Email*'), $read('purchase_email_placeholder', 'Your email address'))]],
				],
			];
		}

		// The offer form, the fixed-price proposal form and the bid form have
		// shared these labels since the bid form stopped hard-coding its own.
		// Until 3.8 the first two were one form, told apart only by the
		// button, so they start from the same wording.
		$name     = $field('name', $read('dfs-namelabel', __('Name*', 'domain-for-sale')), $read('dfs-nameplaceholder', __('Your name', 'domain-for-sale')));
		$email    = $field('email', $read('dfs-emaillabel', __('Email*', 'domain-for-sale')), $read('dfs-emailplaceholder', __('Your email address', 'domain-for-sale')));
		$phone    = $field('phone', $read('dfs-phone_label', __('Phone Number*', 'domain-for-sale')), $read('dfs-phone_placeholder', __('Write your phone number', 'domain-for-sale')));
		$proposal = $field('proposal', $read('dfs-proposallabel', __('Proposal*', 'domain-for-sale')), $read('dfs-proposalplaceholder', __('Write your proposal', 'domain-for-sale')));

		if ('bid' === $form) {
			$amount = $field('bid_amount', $read('bid_amount_label', __('Your bid — minimum {{minimum}}', 'domain-for-sale')), $read('bid_amount_placeholder', ''));
			$submit = $read('bid_button_label', self::default_submit_label('bid'));
		} else {
			$amount = $field('offer_amount', $read('dfs-offerlabel', __('Offer*', 'domain-for-sale')), $read('dfs-offerplaceholder', __('Your offer', 'domain-for-sale')));
			// The fixed-price form kept a button label of its own, "Send
			// proposal button label" under Fixed price.
			$submit = 'fixed' === $form
				? $read('fixed_price_button_label', self::default_submit_label('fixed'))
				: $read('dfs-buttonlabel', self::default_submit_label('offer'));
		}

		return [
			'required_marker' => false,
			'submit'          => ['label' => $submit],
			'rows'            => [
				['id' => 'r_contact', 'fields' => [$name, $email]],
				['id' => 'r_amount', 'fields' => [$phone, $amount]],
				['id' => 'r_message', 'fields' => [$proposal]],
			],
		];
	}

	/**
	 * Wording a core field starts with when the builder places it afresh.
	 *
	 * @param string $form Form key.
	 * @return array<string,array{label:string,placeholder:string}>
	 */
	private static function core_defaults(string $form): array
	{
		return [
			'name'         => ['label' => __('Name', 'domain-for-sale'), 'placeholder' => __('Your name', 'domain-for-sale')],
			'email'        => ['label' => __('Email', 'domain-for-sale'), 'placeholder' => __('Your email address', 'domain-for-sale')],
			'phone'        => ['label' => __('Phone number', 'domain-for-sale'), 'placeholder' => __('Write your phone number', 'domain-for-sale')],
			'offer_amount' => ['label' => __('Offer', 'domain-for-sale'), 'placeholder' => __('Your offer', 'domain-for-sale')],
			'bid_amount'   => ['label' => __('Your bid — minimum {{minimum}}', 'domain-for-sale'), 'placeholder' => ''],
			'proposal'     => ['label' => __('Proposal', 'domain-for-sale'), 'placeholder' => __('Write your proposal', 'domain-for-sale')],
		];
	}

	/**
	 * The submit button's wording before a seller changes it.
	 *
	 * @param string $form Form key.
	 * @return string
	 */
	private static function default_submit_label(string $form): string
	{
		switch ($form) {
			case 'escrow':
				return __('Buy Now ({{price}})', 'domain-for-sale');
			case 'bid':
				return __('Place bid', 'domain-for-sale');
			case 'fixed':
				// Beside a price the buyer has already been shown, they are
				// proposing something — a question, or a lower figure.
				return __('Send proposal', 'domain-for-sale');
			default:
				// No price shown: the buyer is naming one, and a form with its
				// Proposal field hidden has no proposal to send.
				return __('Send offer', 'domain-for-sale');
		}
	}

	// -------------------------------------------------------------------------
	// Small cleaners
	// -------------------------------------------------------------------------

	/**
	 * A submission key from whatever the seller typed: "Company size" →
	 * company_size. Letters, digits and underscores, starting with a letter.
	 *
	 * @param string $text Label or key.
	 * @return string
	 */
	private static function slug(string $text): string
	{
		$slug = strtolower(remove_accents($text));
		$slug = (string) preg_replace('/[^a-z0-9]+/', '_', $slug);
		$slug = trim($slug, '_');
		$slug = (string) preg_replace('/^[^a-z]+/', '', $slug);

		return substr('' !== $slug ? $slug : 'field', 0, 40);
	}

	/**
	 * The slug itself, or the slug with the first free numeric suffix.
	 *
	 * @param string $slug      Candidate key.
	 * @param array  $seen_keys Keys already taken.
	 * @return string
	 */
	private static function unique_key(string $slug, array $seen_keys): string
	{
		$key = $slug;
		$n   = 2;

		while (isset($seen_keys[$key]) || in_array($key, self::RESERVED_KEYS, true)) {
			$key = substr($slug, 0, 36) . '_' . $n++;
		}

		return $key;
	}

	/**
	 * Choices for a select, radio or checkbox list: unique, non-empty, at most 50.
	 *
	 * @param mixed $raw List of strings.
	 * @return string[]
	 */
	private static function clean_options($raw): array
	{
		if (! is_array($raw)) {
			return [];
		}

		$out = [];
		foreach ($raw as $option) {
			$option = is_scalar($option) ? sanitize_text_field((string) $option) : '';
			if ('' !== $option && ! in_array($option, $out, true)) {
				$out[] = $option;
			}
		}

		return array_slice($out, 0, 50);
	}

	/**
	 * A row or field id as the builder generates them.
	 *
	 * @param mixed $id Raw id.
	 * @return string
	 */
	private static function clean_id($id): string
	{
		return is_scalar($id) ? substr((string) preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $id), 0, 40) : '';
	}

	/**
	 * A boolean from JSON, a form post or a checkbox: "false" and "0" are false.
	 *
	 * @param mixed $value Raw flag.
	 * @return bool
	 */
	private static function to_bool($value): bool
	{
		return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN);
	}
}
