<?php $site = vira_landing_chrome(); ?>
<footer class="vira-foot"><div class="vira-wrap">
	<span><?php echo esc_html( $site['name'] ); ?></span>
	<?php foreach ( $site['links'] as $link ) : ?><a href="<?php echo esc_url( $link[1], array( 'http', 'https', 'tel', 'mailto' ) ); ?>"><?php echo esc_html( $link[0] ); ?></a><?php endforeach; ?>
</div></footer>
<?php wp_footer(); ?>
</body>
</html>
