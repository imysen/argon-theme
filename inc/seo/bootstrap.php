<?php
/**
 * Argon native SEO bootstrap.
 */

if (!defined('ABSPATH')) {
	exit;
}

if (!defined('ARGON_SEO_VERSION')) {
	define('ARGON_SEO_VERSION', '1.0.0');
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/frontend.php';
require_once __DIR__ . '/sitemaps.php';
require_once __DIR__ . '/admin.php';

function argon_seo_native_active() {
	return (bool) apply_filters('argon_seo_native_active', !argon_seo_rank_math_active());
}

function argon_seo_boot() {
	argon_seo_register_admin_hooks();
	if (!argon_seo_native_active()) {
		return;
	}
	argon_seo_register_frontend_hooks();
	argon_seo_register_sitemap_hooks();
}
add_action('after_setup_theme', 'argon_seo_boot', 20);
