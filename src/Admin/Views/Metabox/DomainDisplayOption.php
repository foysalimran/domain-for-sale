<?php

/**
 * The listing editor's "Layout & style" tab — how each card looks.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Views/DomainForSaleMetaboxMainOptions
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\Views\Metabox;

if (! defined('ABSPATH')) {
    exit; // Direct access is not allowed.
}

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;
use ThemeAtelier\DomainForSale\Includes\ListingModel;

class DomainDisplayOption
{
    /**
     * Build a title_help tooltip body with a description + "Open Docs" link.
     *
     * @param string $desc   Plain-text help description.
     * @param string $anchor Docs anchor for the field.
     * @return string
     */
    private static function help($desc, $anchor = '')
    {
        $url = DOMAIN_FOR_SALE_DEMO_URL . 'docs/domain-listing/' . $anchor . '?ref=1';
        return '<div class="domain-for-sale-info-desc">' . esc_html($desc) . '</div> '
            . '<a class="tooltip_btn_primary" target="_blank" href="' . esc_url($url) . '">'
            . esc_html__('Open Docs', 'domain-for-sale') . '</a>';
    }

    /**
     * The card style presets, each with its preview thumbnail.
     *
     * @return array
     */
    private static function preset_options()
    {
        $base    = DOMAIN_FOR_SALE_DIR_URL . 'src/Admin/assets/images/preset-';
        $options = array();

        foreach (ListingModel::style_presets() as $key => $label) {
            $options[$key] = array(
                'image' => $base . $key . '.svg',
                'text'  => $label,
            );
        }

        return $options;
    }

    /**
     * The border / shadow / padding / background controls, tucked behind
     * "Advanced styling" so a preset covers the common case on its own.
     *
     * @return array
     */
    private static function advanced_style_fields()
    {
        // Every default here is deliberately empty. An unset advanced control
        // must mean "leave the preset alone" — give one a real default and it
        // would silently overwrite whichever preset the seller picked.
        return array(
            array(
                'id'       => 'domain_border',
                'type'     => 'border',
                'title'    => esc_html__('Border', 'domain-for-sale'),
                'subtitle' => esc_html__('Set border for the item.', 'domain-for-sale'),
                'title_help' => self::help(__('Set the width, style and color of the border around each domain item.', 'domain-for-sale'), '#border'),
                'all'      => true,
                'default'  => array(
                    'all'   => '0',
                    'style' => 'solid',
                ),
            ),
            array(
                'id'       => 'domain_border_radius',
                'type'     => 'spacing',
                'title'    => esc_html__('Border radius', 'domain-for-sale'),
                'subtitle' => esc_html__('Set border radius for item.', 'domain-for-sale'),
                'title_help' => self::help(__('Rounds the corners of each domain item. Use px or % units.', 'domain-for-sale'), '#border-radius'),
                'all'      => true,
                'units'    => array('px', '%'),
                'default'  => array(
                    'all' => '',
                ),
            ),
            array(
                'id'       => 'show_domain_box_shadow',
                'type'     => 'checkbox',
                'title'    => esc_html__('Box-shadow', 'domain-for-sale'),
                'subtitle' => esc_html__('Show box-shadow for the item.', 'domain-for-sale'),
                'title_help' => self::help(__('Toggle a drop shadow on each domain item.', 'domain-for-sale'), '#box-shadow'),
                'default'  => false,
            ),
            array(
                'id'         => 'domain_box_shadow',
                'type'       => 'box_shadow',
                'title'      => esc_html__('Box-shadow values', 'domain-for-sale'),
                'subtitle'   => esc_html__('Set box-shadow property values for the item.', 'domain-for-sale'),
                'title_help' => self::help(__('Fine-tune the shadow: horizontal/vertical offset, blur, spread and color.', 'domain-for-sale'), '#box-shadow-values'),
                'default'    => array(
                    'horizontal' => '0',
                    'vertical'   => '0',
                    'blur'       => '6',
                    'spread'     => '-2',
                    'color'      => 'rgb(187, 187, 187)',
                ),
                'dependency' => array('show_domain_box_shadow', '==', 'true'),
            ),
            array(
                'id'       => 'domain_inner_padding',
                'type'     => 'spacing',
                'units'    => array('px'),
                'title'    => esc_html__('Inner padding', 'domain-for-sale'),
                'subtitle' => esc_html__('Set inner padding for item.', 'domain-for-sale'),
                'title_help' => self::help(__('Inner spacing between each item\'s border and its content.', 'domain-for-sale'), '#inner-padding'),
                'default'  => array(
                    'top'    => '',
                    'right'  => '',
                    'bottom' => '',
                    'left'   => '',
                    'unit'   => 'px',
                ),
            ),
            array(
                'id'       => 'domain_background',
                'type'     => 'color_group',
                'title'    => esc_html__('Background', 'domain-for-sale'),
                'subtitle' => esc_html__('Set background color for the item.', 'domain-for-sale'),
                'title_help' => self::help(__('Background color of each domain item card.', 'domain-for-sale'), '#background'),
                'options'  => array(
                    'color'       => esc_html__('Color', 'domain-for-sale'),
                    'hover_color' => esc_html__('Hover color', 'domain-for-sale'),
                ),
                'default'  => array(
                    'color'       => '',
                    'hover_color' => '',
                ),
            ),
        );
    }

    /**
     * Create Option fields for the setting options.
     *
     * @param string $prefix Option setting key prefix.
     * @return void
     */
    public static function options($prefix)
    {
        $defaults = ListingModel::defaults();

        SchemaRegistry::createSection(
            $prefix,
            array(
                'title'  => esc_html__('Layout & style', 'domain-for-sale'),
                'fields' => array(
                    array(
                        'id'         => 'domain_number_of_columns',
                        'type'       => 'column',
                        'title'      => esc_html__('Columns per device', 'domain-for-sale'),
                        'subtitle'   => esc_html__('Grid layout only.', 'domain-for-sale'),
                        'title_help' => '<b>' . esc_html__('Large Desktop', 'domain-for-sale') . '</b> - ' . esc_html__('width', 'domain-for-sale') . ' &gt; 1200px<br>' . '<b>' . esc_html__('Desktop', 'domain-for-sale') . '</b> - ' . esc_html__('width', 'domain-for-sale') . ' &gt; 992px<br>' . '<b>' . esc_html__('Tablet', 'domain-for-sale') . '</b> - ' . esc_html__('width', 'domain-for-sale') . ' &gt; 768px<br>' .
                            '<b>' . esc_html__('Mobile Landscape', 'domain-for-sale') . '</b> - ' . esc_html__('width', 'domain-for-sale') . ' &gt; 576px<br>' . '<b>' . esc_html__('Mobile', 'domain-for-sale') . '</b> - ' . esc_html__('width', 'domain-for-sale') . ' &lt;= 576px',
                        'default'    => array(
                            'lg_desktop'       => '3',
                            'desktop'          => '3',
                            'tablet'           => '2',
                            'mobile_landscape' => '2',
                            'mobile'           => '1',
                        ),
                        'min'        => '1',
                        // No longer gated on the layout preset — that option is
                        // gone and every listing renders as a grid, so the
                        // column counts always apply.
                    ),
                    array(
                        'id'         => 'margin_between_domain',
                        'type'       => 'spacing',
                        'title'      => esc_html__('Gap between cards', 'domain-for-sale'),
                        'title_help' => self::help(__('Adds spacing (gap) between each domain card in the grid or list.', 'domain-for-sale'), '#margin-between-columns'),
                        'all'        => true,
                        'units'      => array('px'),
                        'all_placeholder' => 'margin',
                        'default'    => array('all' => '16'),
                    ),
                    array(
                        'id'      => 'card_style_preset',
                        'type'    => 'layout_preset',
                        'title'   => esc_html__('Style preset', 'domain-for-sale'),
                        'subtitle' => esc_html__('Presets cover border, shadow, padding and background.', 'domain-for-sale'),
                        'class'   => 'domain-for-sale-layout-preset',
                        'title_help' => self::help(__('Pick a look for every card. Override any part of it under Advanced styling.', 'domain-for-sale'), '#style-preset'),
                        'options' => self::preset_options(),
                        'default' => $defaults['card_style_preset'],
                    ),
                    array(
                        'id'     => 'advanced_card_styling',
                        'type'   => 'accordion',
                        'title'  => esc_html__('Advanced styling', 'domain-for-sale'),
                        'button' => esc_html__('Show advanced styling', 'domain-for-sale'),
                        'desc'   => esc_html__('Anything set here overrides the preset above.', 'domain-for-sale'),
                        'fields' => self::advanced_style_fields(),
                    ),
                    array(
                        'id'      => 'card_description',
                        'type'    => 'select',
                        'title'   => esc_html__('Card description', 'domain-for-sale'),
                        'desc'    => esc_html__('Cards use each domain\'s short Listing tagline, so repeated landing-page copy never fills the grid.', 'domain-for-sale'),
                        'title_help' => self::help(__('Choose whether cards show the short listing tagline, the full landing page copy, or nothing at all.', 'domain-for-sale'), '#card-description'),
                        'options' => ListingModel::description_sources(),
                        'default' => $defaults['card_description'],
                    ),
                    array(
                        'id'       => 'card_chips',
                        'type'     => 'button_set',
                        'multiple' => true,
                        'title'    => esc_html__('Attribute chips', 'domain-for-sale'),
                        'desc'     => esc_html__('Chips only render for notable values — non-.com extensions and short names.', 'domain-for-sale'),
                        'title_help' => self::help(__('Small pills under the domain name calling out its extension and length.', 'domain-for-sale'), '#attribute-chips'),
                        'options'  => ListingModel::chip_options(),
                        'default'  => $defaults['card_chips'],
                    ),
                    array(
                        'id'       => 'card_badges',
                        'type'     => 'button_set',
                        'multiple' => true,
                        'title'    => esc_html__('Badges', 'domain-for-sale'),
                        'title_help' => self::help(__('Status pills shown above the domain name on each card.', 'domain-for-sale'), '#badges'),
                        'options'  => ListingModel::badge_options(),
                        'default'  => $defaults['card_badges'],
                    ),
                    array(
                        'id'      => 'new_badge_days',
                        'type'    => 'spinner',
                        'title'   => esc_html__('"New" badge threshold', 'domain-for-sale'),
                        'subtitle' => esc_html__('Days after publishing.', 'domain-for-sale'),
                        'title_help' => self::help(__('How long a freshly published domain keeps its New badge.', 'domain-for-sale'), '#new-badge-threshold'),
                        'default' => $defaults['new_badge_days'],
                        'min'     => 1,
                        'dependency' => array('card_badges', 'any', 'new', true),
                    ),
                    array(
                        'id'         => 'show_domain_pagination',
                        'type'       => 'switcher',
                        'title'      => esc_html__('Pagination', 'domain-for-sale'),
                        'desc'       => esc_html__('Paginate beyond the per-page count.', 'domain-for-sale'),
                        'title_help' => self::help(__('Show pager controls when there are more domains than fit on one page.', 'domain-for-sale'), '#pagination'),
                        'text_on'    => esc_html__('Enabled', 'domain-for-sale'),
                        'text_off'   => esc_html__('Disabled', 'domain-for-sale'),
                        'text_width' => 100,
                        'default'    => $defaults['show_domain_pagination'],
                    ),
                    array(
                        'id'         => 'domain_per_page',
                        'type'       => 'spinner',
                        'title'      => esc_html__('Domains per page', 'domain-for-sale'),
                        'subtitle'   => esc_html__('Should be lower than the Limit set on the Domains tab.', 'domain-for-sale'),
                        'title_help' => self::help(__('Number of domains shown per page. Should be less than the overall Limit set on the Domains tab.', 'domain-for-sale'), '#domain-per-page'),
                        'default'    => $defaults['domain_per_page'],
                        'min'        => 1,
                        'dependency' => array('show_domain_pagination', '==', 'true'),
                    ),
                )
            )
        );
    }
}
