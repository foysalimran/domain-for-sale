<?php

/**
 * The tags an email setting accepts, listed for the settings screen.
 *
 * @package domain-for-sale
 */

namespace ThemeAtelier\DomainForSale\Includes\Forms;

if (! defined('ABSPATH')) {
	die;
} // Cannot access pages directly.

/**
 * Which {tags} an email field can use, grouped and named for the seller.
 *
 * The settings screen shows these as chips under the field, and a click puts
 * the tag at the cursor. The buyer's answers are read from the form layouts,
 * so a question the seller added in the builder is offered here by its label
 * ({field:company}) the moment the layout is saved — no list to keep in step.
 */
final class MailTags
{
	/**
	 * Tag groups for one email field.
	 *
	 * @param string[] $groups Any of: answers, domain, site, admin, naming,
	 *                         field, purchase, verify.
	 *                         `answers` is the buyer's answers plus
	 *                         {all_fields}; the others are fixed sets.
	 * @param string[] $forms  Forms whose answers reach this email.
	 * @return array<int,array{label:string,items:array<int,array{tag:string,label:string}>}>
	 */
	public static function groups(array $groups, array $forms = ['fixed', 'offer', 'bid']): array
	{
		$out = [];

		foreach ($groups as $group) {
			switch ($group) {
				case 'answers':
					$out[] = [
						'label' => __("Buyer's answers", 'domain-for-sale'),
						'items' => self::answers($forms),
					];
					break;

				case 'domain':
					$out[] = [
						'label' => __('Domain & page', 'domain-for-sale'),
						'items' => [
							['tag' => '{domain}', 'label' => __('Domain name', 'domain-for-sale')],
							['tag' => '{currentTitle}', 'label' => __('Page title', 'domain-for-sale')],
							['tag' => '{currentURL}', 'label' => __('Page URL', 'domain-for-sale')],
							['tag' => '{date}', 'label' => __('Date and time', 'domain-for-sale')],
							['tag' => '{ip}', 'label' => __('IP address', 'domain-for-sale')],
						],
					];
					break;

				case 'site':
					$out[] = [
						'label' => __('Site', 'domain-for-sale'),
						'items' => [
							['tag' => '{siteTitle}', 'label' => __('Site title', 'domain-for-sale')],
							['tag' => '{adminEmail}', 'label' => __('Admin email', 'domain-for-sale')],
						],
					];
					break;

				case 'admin':
					$out[] = [
						'label' => __('Site', 'domain-for-sale'),
						'items' => [
							['tag' => '{adminEmail}', 'label' => __('Admin email', 'domain-for-sale')],
						],
					];
					break;

				case 'naming':
					$out[] = [
						'label' => __('Domain & site', 'domain-for-sale'),
						'items' => [
							['tag' => '{domain}', 'label' => __('Domain name', 'domain-for-sale')],
							['tag' => '{siteTitle}', 'label' => __('Site title', 'domain-for-sale')],
							['tag' => '{currentTitle}', 'label' => __('Page title', 'domain-for-sale')],
						],
					];
					break;

				case 'field':
					$out[] = [
						'label' => __('Field', 'domain-for-sale'),
						'items' => [
							['tag' => '{field}', 'label' => __("The field's name", 'domain-for-sale')],
						],
					];
					break;

				case 'purchase':
					// The invitation to pay. It is built from the stored offer
					// rather than the page it came from, so the page tags are not
					// on offer here.
					$out[] = [
						'label' => __('Checkout & site', 'domain-for-sale'),
						'items' => [
							['tag' => '{purchaseLink}', 'label' => __('Checkout link', 'domain-for-sale')],
							['tag' => '{domain}', 'label' => __('Domain name', 'domain-for-sale')],
							['tag' => '{date}', 'label' => __('Date and time', 'domain-for-sale')],
							['tag' => '{siteTitle}', 'label' => __('Site title', 'domain-for-sale')],
							['tag' => '{adminEmail}', 'label' => __('Admin email', 'domain-for-sale')],
						],
					];
					break;

				case 'verify':
					$out[] = [
						'label' => __('Verification', 'domain-for-sale'),
						'items' => [
							['tag' => '{verifyLink}', 'label' => __('Verification link', 'domain-for-sale')],
						],
					];
					break;
			}
		}

		return $out;
	}

	/**
	 * The buyer's answers: the built-in fields, every question the seller
	 * added on the given forms, and {all_fields}.
	 *
	 * @param string[] $forms Forms to read.
	 * @return array<int,array{tag:string,label:string}>
	 */
	private static function answers(array $forms): array
	{
		$items = [
			['tag' => '{name}', 'label' => __('Name', 'domain-for-sale')],
			['tag' => '{email}', 'label' => __('Email', 'domain-for-sale')],
			['tag' => '{phone}', 'label' => __('Phone', 'domain-for-sale')],
			['tag' => '{{offer}}', 'label' => __('Amount, with currency', 'domain-for-sale')],
			['tag' => '{offer}', 'label' => __('Amount', 'domain-for-sale')],
			['tag' => '{proposal}', 'label' => __('Proposal', 'domain-for-sale')],
		];

		$seen = [];

		foreach ($forms as $form) {
			if (! FormSchema::available($form)) {
				continue;
			}

			foreach (FormSchema::fields($form, false) as $field) {
				$def = FieldTypes::get($field['type']);

				if (! $def || ! empty($def['core']) || isset($seen[$field['key']])) {
					continue;
				}

				$seen[$field['key']] = true;
				$items[]             = [
					'tag'   => '{field:' . $field['key'] . '}',
					'label' => FormSchema::display_label($field),
				];
			}
		}

		$items[] = ['tag' => '{all_fields}', 'label' => __('Every answer, one per line', 'domain-for-sale')];

		return $items;
	}
}
