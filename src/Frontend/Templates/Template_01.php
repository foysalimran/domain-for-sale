<?php

/**
 * Template_01 class file for displaying layout content in the Domain For Sale plugin.
 *
 * @package DomainForSale
 */

namespace ThemeAtelier\DomainForSale\Frontend\Templates;

if (! defined('ABSPATH')) {
    exit; // Direct access is not allowed.
}

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Includes\Analytics\OfferIndex;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\MarketplaceLinks;
use ThemeAtelier\DomainForSale\Includes\DomainLogo;
use ThemeAtelier\DomainForSale\Includes\Placeholders;

/**
 * Handles layout display for Template 01.
 */
class Template_01
{

	// -------------------------------------------------------------------------
	// Color scheme presets
	// -------------------------------------------------------------------------

	// -------------------------------------------------------------------------
	// Public entry point
	// -------------------------------------------------------------------------

	/**
	 * Outputs the content for the Template 01 layout.
	 *
	 * @param array $template_options Options for customizing the template output.
	 */
	public static function content(array $template_options): void
	{

		// --- Global plugin options -------------------------------------------
		$options = get_option('dfs-opt', []);

		$enable_escrow     = DomainModel::escrow_configured($options);
		$offer_form_title  = $options['offer_form_title']  ?? 'Make an Offer';
		$direct_sale_title = $options['direct_sale_title'] ?? 'Purchase Now';
		$divider_text      = $options['divider_text']      ?? 'Or';
		$price_currency    = $options['price_currency']    ?? 'usd';

		// Absent counts as on, matching the field's own default: a site that
		// has never opened Settings → Payments must see what the setting says
		// it would, not the opposite that only an explicit "off" asks for.
		$is_purchase_default = ! array_key_exists('purchase_form_default', $options)
			|| ! empty($options['purchase_form_default']);

		// --- Page / sale options ---------------------------------------------
		$domain_name_raw    = $template_options['domain_name']    ?? '';
		$domain_name     = Helpers::normalize_domain_name($domain_name_raw) ?: $domain_name_raw;
		$sale_title     = $template_options['sale_title']     ?? '';
		$sale_content   = $template_options['sale_content']   ?? '';
		$contact_title  = $template_options['contact_title']  ?? '';
		// The sale model lives in `sale_method` now; this adapter maps it onto the
		// form/price modes this shortcode template was built around.
		$legacy_mode    = DomainModel::legacy_form_mode($template_options);
		$starting_price = DomainModel::minimum_bid($template_options);
		$sell_price     = DomainModel::effective_price($template_options);
		$form_options   = $legacy_mode['form_options'];
		$price_options  = $legacy_mode['price_options'];
		$price_tag      = $template_options['price_tag']      ?? '';
		$offer_tag      = $template_options['offer_tag']      ?? '';

		// --- Layout / styling options ----------------------------------------
		$container_width = $template_options['container_width'] ?? '1140';
		$dfs_gap         = $template_options['dfs_gap']         ?? '';
		$dfs_overlay     = !empty($template_options['dfs-overlay']) ? $template_options['dfs-overlay'] : 'rgba(0,0,0,0.7)';

		// --- Background ------------------------------------------------------
		$bg          = $template_options['dfs-background'] ?? [];
		$bg_url      = Helpers::background_image_url(
			$bg['background-image'] ?? '',
			DOMAIN_FOR_SALE_DIR_URL . 'src/Frontend/assets/images/hero-1.webp'
		);
		$bg_repeat   = $bg['background-repeat']   ?? '';
		$bg_position = $bg['background-position'] ?? '';
		$bg_size     = $bg['background-size']     ?? '';

		// --- Color scheme ----------------------------------------------------
		['primary' => $primary, 'secondary' => $secondary] = self::resolve_colors($template_options);

		// --- Typography (body) -----------------------------------------------
		$body_typo = self::resolve_typography(
			$template_options['body_typo'] ?? [],
			[
				'font-family'        => 'Nunito',
				'font-weight'        => 'normal',
				'font-style'         => 'normal',
				'text-transform'     => 'none',
				'font-size'          => '16',
				'line-height'        => '20',
				'tablet-font-size'   => '16',
				'tablet-line-height' => '20',
				'mobile-font-size'   => '16',
				'mobile-line-height' => '20',
			]
		);

		// --- Typography (sale title) -----------------------------------------
		$sale_title_typo = self::resolve_typography(
			$template_options['sale_title_typo'] ?? [],
			[
				'font-family'        => 'Poppins',
				'font-weight'        => 'bold',
				'font-style'         => 'normal',
				'text-transform'     => 'none',
				'font-size'          => '38',
				'line-height'        => '38',
				'tablet-font-size'   => '32',
				'tablet-line-height' => '38',
				'mobile-font-size'   => '28',
				'mobile-line-height' => '38',
				'color'              => '#fff',
			]
		);

		// --- Typography (domain name) ----------------------------------------
		$domain_name_typo = self::resolve_typography(
			$template_options['domain_name_typo'] ?? [],
			[
				'font-family'        => 'Poppins',
				'font-weight'        => 'bold',
				'font-style'         => 'normal',
				'text-transform'     => 'none',
				'font-size'          => '48',
				'line-height'        => '48',
				'tablet-font-size'   => '32',
				'tablet-line-height' => '38',
				'mobile-font-size'   => '28',
				'mobile-line-height' => '38',
				'color'              => $primary,
			]
		);

		// --- Highest offer ---------------------------------------------------
		$highest_offer = self::get_highest_offer($domain_name, $sell_price, $starting_price);

		// --- Dynamic placeholders --------------------------------------------
		// Resolved here rather than at each echo: this is the first point where
		// the sale copy and the price context are both available, and one pass
		// means Sale Content, the tags and the headings all accept the same
		// tokens. Applied to the options array rather than to a list of locals:
		// the layouts do not all define the same variables, and code further
		// down that reads $template_options directly then sees resolved text.
		$template_options = Placeholders::apply(
			$template_options,
			array(
				'starting_price' => $starting_price,
				'sell_price'     => $sell_price,
				'highest_offer'  => $highest_offer,
				'currency'       => $price_currency,
			)
		);

		$sale_title    = $template_options['sale_title'] ?? '';
		$sale_content  = $template_options['sale_content'] ?? '';
		// The copy under the domain name. The domain's own Description wins
		// where it has one; Sale Content — the editable default — fills the
		// slot otherwise. See DomainModel::description(). Read after the
		// placeholder pass so {tokens} written into either field resolve.
		$body_content  = DomainModel::description($template_options);
		$contact_title = $template_options['contact_title'] ?? '';
		$price_tag     = $template_options['price_tag'] ?? '';
		$offer_tag     = $template_options['offer_tag'] ?? '';

		// --- Derived data ----------------------------------------------------
		$options_data = [
			'domain_name'    => $domain_name,
			'sel_price'      => $sell_price,
			'price_options'  => $price_options,
			'price_currency' => $price_currency,
			'domain_content' => $sale_content,
		];

		// --- CSS custom-property strings -------------------------------------
		$body_css        = self::build_typo_vars($body_typo,        'body');
		$domain_name_css = self::build_typo_vars($domain_name_typo, 'domain_name');
		$sale_title_css  = self::build_typo_vars($sale_title_typo,  'sale_title');

		$root_css = implode(' ', [
			"--primary: {$primary};",
			"--secondary: {$secondary};",
			"--dfs_container_width: {$container_width}px;",
			"--dfs_gap: {$dfs_gap}px;",
			"--background_image: url('{$bg_url}');",
			"--background_repeat: {$bg_repeat};",
			"--background_position: {$bg_position};",
			"--background_size: {$bg_size};",
			"--dfs_overlay: {$dfs_overlay};",
			$body_css,
		]);

		Helpers::ShortCodeScripts($template_options);

		// =====================================================================
		// Template HTML
		// =====================================================================
?>
		<div class="dfs bg_overlay layout_01"
			data-template="<?php echo esc_attr(wp_json_encode($options_data)); ?>"
			style="<?php echo esc_attr($root_css); ?>">


			<div class="dfs__container">

				<?php /* ---- Hero / content column -------------------------- */ ?>
				<div class="dfs__wrapper">
					<div class="dfs__content">

						<?php if ('fixed_price' === $price_options && $price_tag && $sell_price) : ?>
							<div class="dfs__price">
								<p><?php echo wp_kses_post($price_tag); ?></p>
							</div>
						<?php endif; ?>

						<?php if ('receive_offers' === $price_options && $offer_tag && $starting_price) : ?>
							<div class="dfs__price">
								<p><?php echo wp_kses_post($offer_tag); ?></p>
							</div>
						<?php endif; ?>

						<?php if ($domain_name) : ?>
							<div class="dfs__title" style="<?php echo esc_attr($domain_name_css); ?>">
								<div><?php echo esc_html($domain_name); ?></div>
							</div>
						<?php endif; ?>

						<?php if ($sale_title) : ?>
							<div class="dfs__subtitle" style="<?php echo esc_attr($sale_title_css); ?>">
								<div><?php echo esc_html($sale_title); ?></div>
							</div>
						<?php endif; ?>

						<?php if ($body_content) : ?>
							<div class="dfs__content" style="--sale_content_color: #fff;">
								<?php echo wp_kses_post($body_content); ?>
							</div>
						<?php endif; ?>

						<?php if ($contact_title) :
							include Helpers::dfs_locate_template('item/contact_info.php');
						endif; ?>

					</div>
				</div>

				<?php /* ---- Form column ------------------------------------- */ ?>
				<div class="dfs__wrapper">
					<div class="dfs__contact">
						<?php
						// Pro branches here on `?offer_id=`, pre-filling its Escrow
						// checkout form from the offers table for a buyer arriving
						// from an "Invite to Buy via Escrow" mail. Both halves of
						// that flow ship with Pro — the mail is not sent here and
						// the checkout form is not rendered here — so the lookup
						// goes with them. It read a buyer's name, email and offer
						// amount out of the database for anyone who could guess a
						// row id, which is not a reader this build should have.
						self::render_form_panel(
							$template_options,
							$form_options,
							$enable_escrow,
							$sell_price,
							$highest_offer,
							$is_purchase_default,
							$direct_sale_title,
							$offer_form_title,
							$divider_text
						);
						MarketplaceLinks::render($template_options, 'layout-01');
						?>
					</div>
				</div>

			</div><!-- .dfs__container -->

		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Private helpers — rendering
	// -------------------------------------------------------------------------

	/**
	 * Renders the form for a new offer.
	 *
	 * Pro renders three shapes here: an auction panel, an Escrow.com buy-now
	 * form, and the two of them toggled against the offer form. All three ship
	 * with Pro, so what is left is the offer form itself — which is what every
	 * `$form_options` value resolves to in this build.
	 *
	 * `$form_options`, `$enable_escrow`, `$is_purchase_default` and
	 * `$divider_text` are kept in the signature so this matches Pro's and the
	 * call site needs no separate Free branch.
	 *
	 * The "Escrow Payment Not Configured" admin warning Pro prints when a sale
	 * domain has no credentials is gone with it. `escrow_configured()` is false
	 * by definition here, so keeping it would have shown every administrator a
	 * standing error telling them to configure a settings panel that is itself
	 * an upgrade placeholder.
	 *
	 * @param array  $template_options   Template options passed through to form helpers.
	 * @param mixed  $form_options       Unused; retained to match Pro's signature.
	 * @param bool   $enable_escrow      Unused; retained to match Pro's signature.
	 * @param mixed  $sell_price         Unused; retained to match Pro's signature.
	 * @param float  $highest_offer      Highest offer amount.
	 * @param bool   $is_purchase_default Unused; retained to match Pro's signature.
	 * @param string $direct_sale_title  Heading for a fixed-price domain's purchase enquiry.
	 * @param string $offer_form_title   Label for the make-an-offer heading.
	 * @param string $divider_text       Unused; retained to match Pro's signature.
	 */
	private static function render_form_panel(
		array $template_options,
		$form_options,
		bool $enable_escrow,
		$sell_price,
		float $highest_offer,
		bool $is_purchase_default,
		string $direct_sale_title,
		string $offer_form_title,
		string $divider_text
	): void {
		// One form, and it is the plugin's own proposal form whatever the
		// domain is doing, so it is headed with the offer form's title. A
		// fixed-price domain reaches it through Purchase method → Proposal
		// Form: the buyer is sending an enquiry, not completing a payment,
		// and "Purchase Now" over a form whose button reads "Send proposal"
		// promised a checkout that is not there.
		include Helpers::dfs_locate_template('item/form_title.php');

		echo '<div class="offers_form">';
		echo wp_kses_post((string) Helpers::dfs_offers_form($template_options, $highest_offer));
		echo '</div>';
	}

	// -------------------------------------------------------------------------
	// Private helpers — data / config resolution
	// -------------------------------------------------------------------------

	/**
	 * Resolves primary/secondary colors from template options.
	 *
	 * @param array $opts Template options.
	 * @return array { primary: string, secondary: string }
	 */
	private static function resolve_colors(array $opts): array
	{
		// Scheme table and resolution both live on Helpers: the three layouts
		// held byte-identical copies, and the auction panel embedded into one
		// of them needs the same answer without knowing which layout it is in.
		return Helpers::template_scheme($opts);
	}

	/**
	 * Merges raw typography settings with defaults.
	 *
	 * @param array $raw      Raw typography values (may be empty).
	 * @param array $defaults Default values keyed by CSS property name.
	 * @return array
	 */
	private static function resolve_typography(array $raw, array $defaults): array
	{
		$merged = [];
		foreach ($defaults as $key => $default) {
			$merged[$key] = ! empty($raw[$key]) ? $raw[$key] : $default;
		}
		return $merged;
	}

	/**
	 * Builds a CSS custom-property string from a resolved typography array.
	 *
	 * Size/height keys automatically get a 'px' suffix.
	 *
	 * @param array  $typo   Resolved typography array.
	 * @param string $prefix CSS variable prefix (e.g. 'body', 'sale_title').
	 * @return string
	 */
	private static function build_typo_vars(array $typo, string $prefix): string
	{
		$size_keys = ['font-size', 'line-height', 'tablet-font-size', 'tablet-line-height', 'mobile-font-size', 'mobile-line-height'];
		$parts     = [];

		foreach ($typo as $key => $value) {
			$var_name = '--' . $prefix . '_' . str_replace('-', '_', $key);

			// The family needs a generic tail so a webfont that never loaded
			// (the Elementor editor renders this widget over AJAX, after the
			// Google Fonts sheet would have been printed) degrades to the
			// system sans rather than the browser's default serif.
			if ('font-family' === $key) {
				$parts[] = "{$var_name}: " . Helpers::font_stack((string) $value) . ';';
				continue;
			}

			$suffix   = in_array($key, $size_keys, true) ? 'px' : '';
			$parts[]  = "{$var_name}: {$value}{$suffix};";
		}

		return implode(' ', $parts);
	}

	/**
	 * Returns the highest offer amount recorded for the given domain.
	 *
	 * Falls back to $starting_price when no qualifying offer exceeds $sell_price.
	 *
	 * @param string $domain_name    Domain to match against.
	 * @param mixed  $sell_price     Listed sell price (initial floor).
	 * @param mixed  $starting_price Fallback floor when no offer beats sell price.
	 * @return float
	 */
	private static function get_highest_offer(string $domain_name, $sell_price, $starting_price): float
	{
		// One indexed lookup of the latest offer (it used to load and unserialize
		// every offer on the site on each page view). Same rule as before: the
		// most recent offer shows when it beats the listed price, the starting
		// price otherwise, and the listed price when there is no offer.
		$highest = (float) $sell_price;
		$latest  = OfferIndex::latest_amount($domain_name);

		if (null !== $latest) {
			$highest = $latest > (float) $sell_price ? $latest : (float) $starting_price;
		}

		return $highest;
	}
}
