<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Main template file for Domain For Sale plugin.
 *
 * @package DomainForSale
 */

use ThemeAtelier\DomainForSale\Frontend\Templates\DomainView;
use ThemeAtelier\DomainForSale\Includes\DomainModel;

$template_options = is_array( $template_options ) ? $template_options : array();
?>

<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>

<body>
	<?php
	// A page this domain has replaced (Replace Theme / Specific / Multiple).
	// That placement is a deliberate design choice, so it renders the Page
	// Options template rather than the global single page.
	DomainView::render( (int) $dfs_id, $template_options, DomainModel::VIEW_APPLIED );
	wp_footer();
	?>
</body>
</html>
