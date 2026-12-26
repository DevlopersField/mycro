<?php
/**
 * The public landing page and the caches in front of it.
 *
 * A host cache (LiteSpeed, Hostinger CDN) can keep the old home page for 7 days after the landing
 * page was switched on. So after an update, or after a change of the landing settings, the next
 * page a team member opens tells those caches to drop their copies.
 */
if (!defined('ABSPATH')) { exit; }

/** Is the WordPress home page still empty? True for a new site without a front page and without own posts. */
function mycrms_home_is_empty(): bool {
    if (get_option('show_on_front') !== 'posts') { return false; }
    $posts = get_posts(['post_type'=>'post', 'post_status'=>'publish', 'numberposts'=>2, 'suppress_filters'=>true]);
    return !$posts || (count($posts) === 1 && (int) $posts[0]->ID === 1); // 1 = the "Hello world!" of WordPress
}
/** Once per site: an empty home page gets the landing page. A real home page is never replaced. */
function mycrms_landing_first_run(array $settings): array {
    if (get_option('mycrms_landing_checked')) { return $settings; }
    update_option('mycrms_landing_checked', 1, false);
    if (($settings['landing_enabled'] ?? '0') !== '1' && mycrms_home_is_empty()) { $settings['landing_enabled'] = '1'; }
    return $settings;
}
/** Ask for a purge. Autoloaded, so waiting for it costs no query. */
function mycrms_home_purge_soon(): void { update_option('mycrms_home_purge', '1', true); }

/** The signal must travel on an answer that is not cached itself: a page of a signed-in person. */
function mycrms_home_purge_send(): void {
    if (get_option('mycrms_home_purge', '') !== '1' || headers_sent() || wp_doing_ajax() || !is_user_logged_in() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { return; }
    update_option('mycrms_home_purge', '0', true);
    nocache_headers();
    header('X-LiteSpeed-Purge: *', false);
    do_action('litespeed_purge_all', 'CRM landing page');
}
add_action('admin_init', 'mycrms_home_purge_send', 20);
add_action('template_redirect', 'mycrms_home_purge_send', 0);
