<?php
/**
 * Front-end metadata for Argon's native SEO module.
 */

if (!defined('ABSPATH')) {
	exit;
}

function argon_seo_filter_document_title($title) {
	$seo_title = argon_seo_get_title();
	return $seo_title !== '' ? $seo_title : $title;
}

function argon_seo_filter_robots($robots) {
	$core_noindex = !empty($robots['noindex']);
	$core_nofollow = !empty($robots['nofollow']);
	$noindex = $core_noindex;
	$nofollow = $core_nofollow;

	if (is_search() && argon_seo_get_setting('noindex_search') === 'true') {
		$noindex = true;
	}
	if (is_author() && argon_seo_get_setting('noindex_author') === 'true') {
		$noindex = true;
	}
	if ((is_date() || is_day() || is_month() || is_year()) && argon_seo_get_setting('noindex_date') === 'true') {
		$noindex = true;
	}
	if (is_tag() && argon_seo_get_setting('noindex_tag') === 'true') {
		$noindex = true;
	}
	if (is_404()) {
		$noindex = true;
	}
	if (is_singular()) {
		$policy = argon_seo_get_post_value('robots');
		if ($policy === 'noindex') {
			$noindex = true;
		} elseif ($policy === 'index' && !$core_noindex) {
			$noindex = false;
		}
		if (post_password_required(get_queried_object_id())) {
			$noindex = true;
			$nofollow = true;
		}
	} elseif (is_category() || is_tag() || is_tax()) {
		$policy = argon_seo_get_term_value('robots');
		if ($policy === 'noindex') {
			$noindex = true;
		} elseif ($policy === 'index' && !$core_noindex) {
			$noindex = false;
		}
	}

	if ($noindex) {
		$robots['noindex'] = true;
		unset($robots['index']);
	} else {
		$robots['index'] = true;
		unset($robots['noindex']);
	}
	if ($nofollow) {
		$robots['nofollow'] = true;
		unset($robots['follow']);
	} else {
		$robots['follow'] = true;
		unset($robots['nofollow']);
	}
	$robots['max-image-preview'] = 'large';
	$robots['max-snippet'] = '-1';
	$robots['max-video-preview'] = '-1';
	return $robots;
}

function argon_seo_print_meta_name($name, $content) {
	if ($content !== '') {
		printf("\t<meta name=\"%s\" content=\"%s\">\n", esc_attr($name), esc_attr($content));
	}
}

function argon_seo_print_meta_property($property, $content) {
	if ($content !== '') {
		printf("\t<meta property=\"%s\" content=\"%s\">\n", esc_attr($property), esc_attr($content));
	}
}

function argon_seo_output_frontend_meta() {
	if (is_feed() || is_robots() || is_trackback()) {
		return;
	}

	$title = argon_seo_get_social_title();
	$description = argon_seo_get_description();
	$social_description = argon_seo_get_social_description();
	$canonical = argon_seo_get_canonical_url();
	$image = argon_seo_get_social_image();
	$type = is_singular(array('post', 'shuoshuo')) ? 'article' : 'website';

	if ($description !== '') {
		argon_seo_print_meta_name('description', $description);
	}
	if ($canonical !== '') {
		printf("\t<link rel=\"canonical\" href=\"%s\">\n", esc_url($canonical));
	}

	argon_seo_print_meta_property('og:locale', get_locale());
	argon_seo_print_meta_property('og:type', $type);
	argon_seo_print_meta_property('og:site_name', get_bloginfo('name'));
	argon_seo_print_meta_property('og:title', $title);
	argon_seo_print_meta_property('og:description', $social_description);
	argon_seo_print_meta_property('og:url', $canonical);

	if ($image !== '') {
		argon_seo_print_meta_property('og:image', $image);
		if (wp_parse_url($image, PHP_URL_SCHEME) === 'https') {
			argon_seo_print_meta_property('og:image:secure_url', $image);
		}
		$attachment_id = attachment_url_to_postid($image);
		if ($attachment_id) {
			$metadata = wp_get_attachment_metadata($attachment_id);
			if (!empty($metadata['width']) && !empty($metadata['height'])) {
				argon_seo_print_meta_property('og:image:width', (string) $metadata['width']);
				argon_seo_print_meta_property('og:image:height', (string) $metadata['height']);
			}
			$alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
			argon_seo_print_meta_property('og:image:alt', $alt ? $alt : $title);
		}
	}

	if ($type === 'article') {
		$post_id = get_queried_object_id();
		argon_seo_print_meta_property('article:published_time', get_post_time('c', true, $post_id));
		argon_seo_print_meta_property('article:modified_time', get_post_modified_time('c', true, $post_id));
		$categories = get_the_category($post_id);
		if (!empty($categories)) {
			argon_seo_print_meta_property('article:section', $categories[0]->name);
		}
		$author_id = (int) get_post_field('post_author', $post_id);
		if ($author_id) {
			argon_seo_print_meta_property('article:author', get_author_posts_url($author_id));
		}
	}

	argon_seo_print_meta_name('twitter:card', $image !== '' ? 'summary_large_image' : 'summary');
	argon_seo_print_meta_name('twitter:title', $title);
	argon_seo_print_meta_name('twitter:description', $social_description);
	if ($image !== '') {
		argon_seo_print_meta_name('twitter:image', $image);
	}
}

function argon_seo_output_archive_rel_links() {
	if (!(is_home() || is_archive() || is_search())) {
		return;
	}
	$page = argon_seo_get_page_number();
	$previous = $page > 1 ? get_previous_posts_page_link() : '';
	$next = get_next_posts_page_link();
	if (!is_search()) {
		$previous = $previous ? strtok($previous, '?') : '';
		$next = $next ? strtok($next, '?') : '';
	}
	if ($previous) {
		printf("\t<link rel=\"prev\" href=\"%s\">\n", esc_url($previous));
	}
	if ($next) {
		printf("\t<link rel=\"next\" href=\"%s\">\n", esc_url($next));
	}
}

function argon_seo_register_frontend_hooks() {
	remove_action('wp_head', 'rel_canonical');
	add_filter('pre_get_document_title', 'argon_seo_filter_document_title', 20);
	add_filter('wp_robots', 'argon_seo_filter_robots', 20);
	add_action('wp_head', 'argon_seo_output_frontend_meta', 2);
	add_action('wp_head', 'argon_seo_output_archive_rel_links', 3);
	add_action('wp_head', 'argon_seo_output_schema', 20);
}
