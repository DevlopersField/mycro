<?php
/** Built-in layout of the public pages, for a site whose theme has no page-templates/public.php. */
if (!defined('ABSPATH')) { exit; }
$mycrms_page = $GLOBALS['mycrms_public'];
$mycrms_site = mycrms_public_chrome();
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html($mycrms_page['head_title']); ?></title>
<?php mycrms_public_head_meta(); ?>
<style><?php readfile(MYCRMS_PATH . 'assets/css/public.css'); ?></style>
</head>
<body class="vira-public">
<header class="vira-top"><div class="vira-wrap">
    <a class="vira-brand" href="<?php echo esc_url($mycrms_site['home']); ?>"><?php if ($mycrms_site['logo']) : ?><img src="<?php echo esc_url($mycrms_site['logo']); ?>" alt=""><?php endif; ?><span><?php echo esc_html($mycrms_site['name']); ?></span></a>
    <?php if ($mycrms_site['contact'] !== '') : ?><a class="vira-nav" href="<?php echo esc_url($mycrms_site['contact'], ['http','https','tel','mailto']); ?>">Contact</a><?php endif; ?>
    <a class="vira-login" href="<?php echo esc_url($mycrms_site['login']); ?>"><?php echo esc_html($mycrms_site['login_label']); ?></a>
</div></header>
<main class="vira-main<?php echo $mycrms_page['front'] ? ' vira-hero' : ''; ?>">
    <?php if ($mycrms_page['title'] !== '') : ?><h1><?php echo esc_html($mycrms_page['title']); ?></h1><?php endif; ?>
    <?php echo $mycrms_page['content']; // phpcs:ignore WordPress.Security.EscapeOutput -- page content, already filtered by WordPress. ?>
</main>
<footer class="vira-foot"><div class="vira-wrap">
    <span><?php echo esc_html($mycrms_site['name']); ?></span>
    <?php foreach ($mycrms_site['links'] as [$label, $url]) : ?><a href="<?php echo esc_url($url, ['http','https','tel','mailto']); ?>"><?php echo esc_html($label); ?></a><?php endforeach; ?>
</div></footer>
</body>
</html>
