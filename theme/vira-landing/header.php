<?php $site = vira_landing_chrome(); ?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'vira-public' ); ?>>
<?php wp_body_open(); ?>
<a class="vira-skip" href="#main">Skip to content</a>
<header class="vira-top"><div class="vira-wrap">
	<a class="vira-brand" href="<?php echo esc_url( $site['home'] ); ?>"><?php if ( $site['logo'] ) : ?><img src="<?php echo esc_url( $site['logo'] ); ?>" alt=""><?php endif; ?><span><?php echo esc_html( $site['name'] ); ?></span></a>
	<?php if ( ! empty( $site['contact'] ) ) : ?><a class="vira-nav" href="<?php echo esc_url( $site['contact'], array( 'http', 'https', 'tel', 'mailto' ) ); ?>">Contact</a><?php endif; ?>
	<a class="vira-login" href="<?php echo esc_url( $site['login'] ); ?>"><?php echo esc_html( $site['login_label'] ?? 'Login' ); ?></a>
</div></header>
