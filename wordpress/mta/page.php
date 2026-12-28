<?php
/**
 * Pages (checkout, order received, policy pages…). Same layout as index.php.
 * The home page never reaches this file: functions.php shows the opening + shop instead.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#FFFFFF">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'mta-page' ); ?>>
<?php wp_body_open(); ?>
<header class="mta-top">
	<a class="mta-back" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="Back to the shop">
		<svg width="14" height="14" viewBox="0 0 16 16" aria-hidden="true"><path d="M13 8 H3.5 M7.5 3.5 L3 8 L7.5 12.5" fill="none" stroke="#0E0E0E" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
	</a>
	<a class="mta-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>"><img src="<?php echo esc_url( get_template_directory_uri() . '/app/mta-logo.png' ); ?>" alt="META ERECTION"></a>
	<span class="mta-secure">SECURE</span>
</header>
<main class="mta-main">
<?php
while ( have_posts() ) :
	the_post();
	if ( ! ( function_exists( 'is_checkout' ) && ( is_checkout() || is_cart() ) ) ) :
		?>
		<h1 class="mta-title"><?php the_title(); ?></h1>
		<?php
	elseif ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) :
		?>
		<h1 class="mta-title">Thank you</h1>
		<?php
	elseif ( is_checkout() ) :
		?>
		<h1 class="mta-title">Checkout</h1>
		<?php
		mta_approx_line();
	endif;
	the_content();
	if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_order_received_page() ) :
		?>
		<p class="mta-note">Shipped from Tokyo by tracked express mail. Orders to the United States include prepaid import duties. In all other countries outside Japan, import duties and taxes are paid by the recipient on delivery.</p>
		<?php
	endif;
endwhile;
?>
</main>
<?php wp_footer(); ?>
</body>
</html>
