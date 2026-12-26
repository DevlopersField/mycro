<?php
/**
 * Template Name: Public page
 *
 * Used by the CRM for the landing, privacy, terms and data deletion pages. You can also pick it for a page of your own.
 */
get_header();
$public = $GLOBALS['mycrms_public'] ?? null;
if ( $public ) {
	echo '<main id="main" class="vira-main' . ( $public['front'] ? ' vira-hero' : '' ) . '">';
	if ( '' !== $public['title'] ) {
		echo '<h1>' . esc_html( $public['title'] ) . '</h1>';
	}
	echo $public['content']; // phpcs:ignore WordPress.Security.EscapeOutput -- page content, already filtered by WordPress.
} else {
	echo '<main id="main" class="vira-main">';
	while ( have_posts() ) {
		the_post();
		the_title( '<h1>', '</h1>' );
		the_content();
	}
}
echo '</main>';
get_footer();
