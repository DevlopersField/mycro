<?php
/** Every other page: title and text. */
get_header();
echo '<main id="main" class="vira-main">';
if ( have_posts() ) {
	while ( have_posts() ) {
		the_post();
		if ( is_singular() ) {
			the_title( '<h1>', '</h1>' );
			the_content();
			wp_link_pages();
		} else {
			the_title( '<h2><a href="' . esc_url( get_permalink() ) . '">', '</a></h2>' );
			the_excerpt();
		}
	}
	the_posts_pagination();
} else {
	echo '<h1>Page not found</h1><p>Go to the <a href="' . esc_url( home_url( '/' ) ) . '">front page</a>.</p>';
}
echo '</main>';
get_footer();
