<?php
/**
 * The front of the site. With the CRM plugin, the landing page is shown by the plugin before this file.
 * A home page of your own (a static page, or your posts) is shown as it is.
 */
$pages   = (array) get_option( 'mycrms_public_pages', array() );
$landing = ! function_exists( 'mycrms_public_chrome' ) && 'page' !== get_option( 'show_on_front' ) ? get_post( (int) ( $pages['landing'] ?? 0 ) ) : null;
if ( ! $landing || 'publish' !== $landing->post_status ) {
	require __DIR__ . '/index.php';
	return;
}
get_header();
echo '<main id="main" class="vira-main vira-hero">' . apply_filters( 'the_content', $landing->post_content ) . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput
get_footer();
