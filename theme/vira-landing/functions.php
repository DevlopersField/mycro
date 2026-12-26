<?php
/**
 * Vira Landing: layout only. The CRM plugin makes the pages and fills in the business details.
 * Without the plugin the theme still shows the pages, with the site name and no contact details.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'after_setup_theme', static function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'custom-logo', array( 'height' => 80, 'width' => 320, 'flex-width' => true, 'flex-height' => true ) );
	add_theme_support( 'editor-styles' );
	add_editor_style( 'style.css' );
} );

add_action( 'wp_enqueue_scripts', static function () {
	wp_enqueue_style( 'vira-landing', get_stylesheet_uri(), array(), (string) filemtime( get_stylesheet_directory() . '/style.css' ) );
} );

// No outside requests: the emoji script of WordPress loads files from another server.
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );

/** Name, logo, login address and footer links. */
function vira_landing_chrome() {
	if ( function_exists( 'mycrms_public_chrome' ) ) {
		return mycrms_public_chrome();
	}
	$logo    = has_custom_logo() ? (string) wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'medium' ) : '';
	$privacy = (string) get_privacy_policy_url();
	return array(
		'name'  => (string) get_bloginfo( 'name' ),
		'logo'  => $logo,
		'home'  => home_url( '/' ),
		'login' => home_url( '/crm/login/' ),
		'login_label' => 'Login',
		'links' => $privacy ? array( array( 'Privacy Policy', $privacy ) ) : array(),
	);
}

/** Without the CRM plugin: no raw [vira_...] codes and no dead buttons. */
add_action( 'init', static function () {
	if ( function_exists( 'mycrms_public_chrome' ) ) {
		return;
	}
	add_shortcode( 'vira_name', static fn() => esc_html( get_bloginfo( 'name' ) ) );
	add_shortcode( 'vira_headline', static fn() => esc_html( get_bloginfo( 'name' ) ) );
	add_shortcode( 'vira_subheadline', static fn() => esc_html( get_bloginfo( 'description' ) ) );
	add_shortcode( 'vira_updated', static fn() => esc_html( (string) get_the_modified_date() ) );
	add_shortcode( 'vira_contact', '__return_empty_string' );
	add_shortcode( 'vira_form', '__return_empty_string' );
	add_filter( 'render_block_core/button', static fn( $html ) => preg_match( '/href="#(call|whatsapp|email|form|login)"/', $html ) ? '' : $html );
	add_filter( 'the_content', static fn( $html ) => str_replace( 'href="#login"', 'href="' . esc_url( home_url( '/crm/login/' ) ) . '"', $html ), 20 );
}, 20 );

/** After switching to this theme: tell the caches of the host to drop the old front page. */
add_action( 'after_switch_theme', static function () {
	if ( ! headers_sent() ) {
		nocache_headers();
		header( 'X-LiteSpeed-Purge: *', false );
	}
	do_action( 'litespeed_purge_all', 'new theme' );
} );
