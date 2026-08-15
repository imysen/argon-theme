<?php
/**
 * WordPress-core sitemap configuration and Rank Math URL compatibility.
 */

if (!defined('ABSPATH')) {
	exit;
}

function argon_seo_allowed_sitemap_post_types() {
	$post_types = array('post', 'page');
	if (post_type_exists('shuoshuo')) {
		$post_types[] = 'shuoshuo';
	}
	return apply_filters('argon_seo_sitemap_post_types', $post_types);
}

function argon_seo_register_sitemap_rewrites() {
	add_rewrite_rule('^sitemap_index\.xml$', 'index.php?sitemap=index', 'top');
	add_rewrite_rule('^(post|page|shuoshuo)-sitemap\.xml$', 'index.php?sitemap=posts&sitemap-subtype=$matches[1]&paged=1', 'top');
	add_rewrite_rule('^(post|page|shuoshuo)-sitemap([0-9]+)\.xml$', 'index.php?sitemap=posts&sitemap-subtype=$matches[1]&paged=$matches[2]', 'top');
}

function argon_seo_disable_alias_canonical_redirect($redirect_url, $requested_url) {
	$path = (string) wp_parse_url($requested_url, PHP_URL_PATH);
	if (preg_match('#/(?:sitemap_index|(?:post|page|shuoshuo)-sitemap[0-9]*)\.xml$#', $path)) {
		return false;
	}
	return $redirect_url;
}

function argon_seo_filter_sitemap_provider($provider, $name) {
	if ($name === 'users' || $name === 'taxonomies') {
		return false;
	}
	return $provider;
}

function argon_seo_filter_sitemap_post_types($post_types) {
	$allowed = array_flip(argon_seo_allowed_sitemap_post_types());
	return array_intersect_key($post_types, $allowed);
}

function argon_seo_filter_sitemap_query_args($args, $post_type) {
	if (!in_array($post_type, argon_seo_allowed_sitemap_post_types(), true)) {
		return $args;
	}
	$args['has_password'] = false;
	$native_policy_query = array(
		'relation' => 'OR',
		array(
			'key'     => '_argon_seo_robots',
			'compare' => 'NOT EXISTS',
		),
		array(
			'key'     => '_argon_seo_robots',
			'value'   => 'noindex',
			'compare' => '!=',
		),
	);
	if (empty($args['meta_query'])) {
		$args['meta_query'] = $native_policy_query;
	} else {
		$args['meta_query'] = array(
			'relation' => 'AND',
			$args['meta_query'],
			$native_policy_query,
		);
	}
	return $args;
}

function argon_seo_filter_sitemap_index_entry($entry, $object_type, $object_subtype, $page) {
	if ($object_type !== 'post' || !in_array($object_subtype, argon_seo_allowed_sitemap_post_types(), true)) {
		return $entry;
	}
	$suffix = ((int) $page > 1) ? (string) (int) $page : '';
	$entry['loc'] = home_url('/' . $object_subtype . '-sitemap' . $suffix . '.xml');
	return $entry;
}

function argon_seo_filter_robots_sitemap($output, $public) {
	if (!$public) {
		return $output;
	}
	$output = preg_replace('/^Sitemap:\s+.*\/wp-sitemap\.xml\s*$/mi', '', $output);
	$output = rtrim($output) . "\n\nSitemap: " . home_url('/sitemap_index.xml') . "\n";
	return $output;
}

function argon_seo_maybe_flush_sitemap_rewrites() {
	if (!current_user_can('manage_options')) {
		return;
	}
	$version = get_option('argon_seo_rewrite_version');
	if ($version === ARGON_SEO_VERSION) {
		return;
	}
	flush_rewrite_rules(false);
	update_option('argon_seo_rewrite_version', ARGON_SEO_VERSION, false);
}

function argon_seo_register_sitemap_hooks() {
	if (!function_exists('wp_sitemaps_get_server')) {
		return;
	}
	add_action('init', 'argon_seo_register_sitemap_rewrites', 5);
	add_filter('redirect_canonical', 'argon_seo_disable_alias_canonical_redirect', 10, 2);
	add_filter('wp_sitemaps_add_provider', 'argon_seo_filter_sitemap_provider', 10, 2);
	add_filter('wp_sitemaps_post_types', 'argon_seo_filter_sitemap_post_types');
	add_filter('wp_sitemaps_posts_query_args', 'argon_seo_filter_sitemap_query_args', 10, 2);
	add_filter('wp_sitemaps_index_entry', 'argon_seo_filter_sitemap_index_entry', 10, 4);
	add_filter('robots_txt', 'argon_seo_filter_robots_sitemap', 100, 2);
	add_action('admin_init', 'argon_seo_maybe_flush_sitemap_rewrites');
}
