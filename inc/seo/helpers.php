<?php
/**
 * Shared helpers for Argon's native SEO module.
 */

if (!defined('ABSPATH')) {
	exit;
}

function argon_seo_rank_math_active() {
	return defined('RANK_MATH_VERSION') || class_exists('RankMath');
}

function argon_seo_get_settings() {
	$defaults = array(
		'homepage_title'       => '',
		'homepage_description' => '',
		'default_social_image' => '',
		'publisher_type'       => 'Person',
		'publisher_name'       => '',
		'publisher_logo'       => '',
		'social_profiles'      => '',
		'noindex_search'       => 'true',
		'noindex_author'       => 'true',
		'noindex_date'         => 'true',
		'noindex_tag'          => 'false',
	);
	$settings = get_option('argon_seo_settings', array());
	if (!is_array($settings)) {
		$settings = array();
	}
	return wp_parse_args($settings, $defaults);
}

function argon_seo_get_setting($key, $default = '') {
	$settings = argon_seo_get_settings();
	return isset($settings[$key]) ? $settings[$key] : $default;
}

function argon_seo_get_page_number() {
	return max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
}

function argon_seo_clean_text($text) {
	$text = strip_shortcodes((string) $text);
	$text = wp_strip_all_tags($text, true);
	$text = html_entity_decode($text, ENT_QUOTES, get_bloginfo('charset'));
	$text = preg_replace('/\s+/u', ' ', $text);
	return trim($text);
}

function argon_seo_trim_description($text, $limit = 160) {
	$text = argon_seo_clean_text($text);
	if ($text === '') {
		return '';
	}
	if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > $limit) {
		return rtrim(mb_substr($text, 0, $limit - 1, 'UTF-8'), " \t\n\r\0\x0B，。；、,.!！?？") . '…';
	}
	if (!function_exists('mb_strlen') && strlen($text) > $limit) {
		return rtrim(substr($text, 0, $limit - 1)) . '…';
	}
	return $text;
}

function argon_seo_get_post_value($key, $post_id = 0) {
	if (!$post_id) {
		$post_id = get_queried_object_id();
	}
	if (!$post_id) {
		return '';
	}
	return trim((string) get_post_meta($post_id, '_argon_seo_' . $key, true));
}

function argon_seo_get_term_value($key, $term_id = 0) {
	if (!$term_id) {
		$term = get_queried_object();
		$term_id = ($term instanceof WP_Term) ? $term->term_id : 0;
	}
	if (!$term_id) {
		return '';
	}
	return trim((string) get_term_meta($term_id, '_argon_seo_' . $key, true));
}

function argon_seo_append_site_name($title) {
	$title = argon_seo_clean_text($title);
	$site_name = argon_seo_clean_text(get_bloginfo('name'));
	if ($title === '') {
		return $site_name;
	}
	if ($site_name === '' || strpos($title, $site_name) !== false) {
		return $title;
	}
	return $title . '｜' . $site_name;
}

function argon_seo_append_page_number($text) {
	$page = argon_seo_get_page_number();
	if ($page < 2) {
		return $text;
	}
	return rtrim($text) . sprintf(__('（第 %d 页）', 'argon'), $page);
}

function argon_seo_get_title() {
	$custom = '';
	$title = '';

	if (is_front_page() || is_home()) {
		$title = argon_seo_get_setting('homepage_title');
		if ($title === '') {
			$site_name = get_bloginfo('name');
			$tagline = get_bloginfo('description');
			$title = $tagline ? $site_name . '｜' . $tagline : $site_name;
		}
		return argon_seo_append_page_number(argon_seo_clean_text($title));
	}

	if (is_singular()) {
		$custom = argon_seo_get_post_value('title');
		$title = $custom !== '' ? $custom : get_the_title(get_queried_object_id());
		return argon_seo_append_page_number(argon_seo_append_site_name($title));
	}

	if (is_category() || is_tag() || is_tax()) {
		$custom = argon_seo_get_term_value('title');
		$title = $custom !== '' ? $custom : single_term_title('', false);
		return argon_seo_append_page_number(argon_seo_append_site_name($title));
	}

	if (is_post_type_archive()) {
		$title = post_type_archive_title('', false);
	} elseif (is_author()) {
		$title = sprintf(__('%s 的文章', 'argon'), get_the_author_meta('display_name', get_queried_object_id()));
	} elseif (is_year()) {
		$title = sprintf(__('%d 年文章归档', 'argon'), (int) get_query_var('year'));
	} elseif (is_month()) {
		$title = sprintf(__('%1$d 年 %2$d 月文章归档', 'argon'), (int) get_query_var('year'), (int) get_query_var('monthnum'));
	} elseif (is_day()) {
		$title = sprintf(__('%1$d 年 %2$d 月 %3$d 日文章归档', 'argon'), (int) get_query_var('year'), (int) get_query_var('monthnum'), (int) get_query_var('day'));
	} elseif (is_search()) {
		$title = sprintf(__('“%s”的搜索结果', 'argon'), get_search_query(false));
	} elseif (is_404()) {
		$title = __('页面未找到', 'argon');
	} elseif (is_archive()) {
		$title = get_the_archive_title();
	}

	return argon_seo_append_page_number(argon_seo_append_site_name($title));
}

function argon_seo_get_description() {
	$description = '';

	if (is_front_page() || is_home()) {
		$description = argon_seo_get_setting('homepage_description');
		if ($description === '') {
			$description = get_option('argon_seo_description', get_bloginfo('description'));
		}
	} elseif (is_singular()) {
		$post_id = get_queried_object_id();
		if (post_password_required($post_id)) {
			$description = __('这是一个受密码保护的页面。', 'argon');
		} else {
			$description = argon_seo_get_post_value('description', $post_id);
			if ($description === '') {
				$excerpt = get_post_field('post_excerpt', $post_id);
				$description = $excerpt !== '' ? $excerpt : get_post_field('post_content', $post_id);
			}
		}
	} elseif (is_category() || is_tag() || is_tax()) {
		$description = argon_seo_get_term_value('description');
		if ($description === '') {
			$term = get_queried_object();
			$description = ($term instanceof WP_Term) ? $term->description : '';
		}
		if ($description === '') {
			$description = sprintf(__('%1$s中与“%2$s”相关的文章。', 'argon'), get_bloginfo('name'), single_term_title('', false));
		}
	} elseif (is_post_type_archive()) {
		$post_type = get_query_var('post_type');
		if (is_array($post_type)) {
			$post_type = reset($post_type);
		}
		$object = get_post_type_object($post_type);
		$description = $object && !empty($object->description) ? $object->description : post_type_archive_title('', false);
	} elseif (is_author()) {
		$description = get_the_author_meta('description', get_queried_object_id());
	} elseif (is_search()) {
		$description = sprintf(__('“%s”的站内搜索结果。', 'argon'), get_search_query(false));
	} elseif (is_archive()) {
		$description = get_the_archive_description();
	}

	$description = argon_seo_trim_description($description);
	$page = argon_seo_get_page_number();
	if ($page > 1 && $description !== '') {
		$description = argon_seo_trim_description($description . sprintf(__(' 当前为第 %d 页。', 'argon'), $page));
	}
	return apply_filters('argon_seo_description', $description);
}

function argon_seo_get_canonical_url() {
	if (is_404() || is_feed() || is_preview()) {
		return '';
	}

	if (is_singular()) {
		$custom = argon_seo_get_post_value('canonical');
		if ($custom !== '') {
			return esc_url_raw($custom);
		}
		if (function_exists('wp_get_canonical_url')) {
			return (string) wp_get_canonical_url(get_queried_object_id());
		}
		return (string) get_permalink(get_queried_object_id());
	}

	if ((is_category() || is_tag() || is_tax())) {
		$custom = argon_seo_get_term_value('canonical');
		if ($custom !== '') {
			return esc_url_raw($custom);
		}
	}

	$page = argon_seo_get_page_number();
	if (is_front_page() && $page === 1) {
		return home_url('/');
	}
	if (is_home() && $page === 1) {
		$posts_page = (int) get_option('page_for_posts');
		return $posts_page ? get_permalink($posts_page) : home_url('/');
	}
	if (is_search()) {
		$url = get_search_link(get_search_query(false));
		return $page > 1 ? get_pagenum_link($page) : $url;
	}
	if (is_archive() || is_home() || is_front_page()) {
		return get_pagenum_link($page);
	}
	return '';
}

function argon_seo_get_social_image() {
	$image = '';
	if (is_singular()) {
		$post_id = get_queried_object_id();
		$image = argon_seo_get_post_value('og_image', $post_id);
		if ($image === '' && has_post_thumbnail($post_id)) {
			$image = wp_get_attachment_image_url(get_post_thumbnail_id($post_id), 'full');
		}
		if ($image === '' && function_exists('argon_get_post_thumbnail')) {
			$image = argon_get_post_thumbnail($post_id);
		}
	} elseif (is_category() || is_tag() || is_tax()) {
		$image = argon_seo_get_term_value('og_image');
	}
	if ($image === '') {
		$image = argon_seo_get_setting('default_social_image');
	}
	if ($image === '' && function_exists('get_site_icon_url')) {
		$image = get_site_icon_url(512);
	}
	return esc_url_raw($image);
}

function argon_seo_get_social_title() {
	if (is_singular()) {
		$title = argon_seo_get_post_value('og_title');
		if ($title !== '') {
			return argon_seo_clean_text($title);
		}
	} elseif (is_category() || is_tag() || is_tax()) {
		$title = argon_seo_get_term_value('og_title');
		if ($title !== '') {
			return argon_seo_clean_text($title);
		}
	}
	return argon_seo_get_title();
}

function argon_seo_get_social_description() {
	if (is_singular() && post_password_required(get_queried_object_id())) {
		return argon_seo_get_description();
	}
	if (is_singular()) {
		$description = argon_seo_get_post_value('og_description');
		if ($description !== '') {
			return argon_seo_trim_description($description);
		}
	} elseif (is_category() || is_tag() || is_tax()) {
		$description = argon_seo_get_term_value('og_description');
		if ($description !== '') {
			return argon_seo_trim_description($description);
		}
	}
	return argon_seo_get_description();
}
