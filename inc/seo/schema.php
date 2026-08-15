<?php
/**
 * JSON-LD graph output for Argon's native SEO module.
 */

if (!defined('ABSPATH')) {
	exit;
}

function argon_seo_schema_id($fragment) {
	return trailingslashit(home_url('/')) . '#' . ltrim($fragment, '#');
}

function argon_seo_schema_same_as() {
	$rows = preg_split('/\r\n|\r|\n/', (string) argon_seo_get_setting('social_profiles'));
	$urls = array();
	foreach ($rows as $row) {
		$url = esc_url_raw(trim($row));
		if ($url !== '' && wp_http_validate_url($url)) {
			$urls[] = $url;
		}
	}
	return array_values(array_unique($urls));
}

function argon_seo_schema_publisher() {
	$type = argon_seo_get_setting('publisher_type') === 'Organization' ? 'Organization' : 'Person';
	$name = argon_seo_get_setting('publisher_name');
	if ($name === '') {
		$name = get_bloginfo('name');
	}
	$publisher = array(
		'@type' => $type,
		'@id'   => argon_seo_schema_id('identity'),
		'name'  => argon_seo_clean_text($name),
		'url'   => home_url('/'),
	);
	$logo = esc_url_raw(argon_seo_get_setting('publisher_logo'));
	if ($logo !== '') {
		$publisher['image'] = array(
			'@type' => 'ImageObject',
			'@id'   => argon_seo_schema_id('publisher-image'),
			'url'   => $logo,
		);
		if ($type === 'Organization') {
			$publisher['logo'] = array('@id' => argon_seo_schema_id('publisher-image'));
		}
	}
	$same_as = argon_seo_schema_same_as();
	if (!empty($same_as)) {
		$publisher['sameAs'] = $same_as;
	}
	return $publisher;
}

function argon_seo_schema_breadcrumbs($canonical) {
	if ((is_home() || is_front_page()) && argon_seo_get_page_number() === 1) {
		return array();
	}
	$items = array();
	$position = 1;
	$items[] = array(
		'@type'    => 'ListItem',
		'position' => $position++,
		'name'     => get_bloginfo('name'),
		'item'     => home_url('/'),
	);

	if (is_singular()) {
		$post_id = get_queried_object_id();
		if (is_page($post_id)) {
			$ancestors = array_reverse(get_post_ancestors($post_id));
			foreach ($ancestors as $ancestor_id) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $position++,
					'name'     => get_the_title($ancestor_id),
					'item'     => get_permalink($ancestor_id),
				);
			}
		} elseif (get_post_type($post_id) === 'post') {
			$categories = get_the_category($post_id);
			if (!empty($categories)) {
				$category = $categories[0];
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $position++,
					'name'     => $category->name,
					'item'     => get_category_link($category),
				);
			}
		}
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $position,
			'name'     => get_the_title($post_id),
			'item'     => $canonical,
		);
	} elseif (is_category() || is_tag() || is_tax()) {
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $position,
			'name'     => single_term_title('', false),
			'item'     => $canonical,
		);
	} elseif (is_home() || is_archive() || is_search()) {
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $position,
			'name'     => argon_seo_get_title(),
			'item'     => $canonical,
		);
	}

	if (count($items) < 2) {
		return array();
	}
	return array(
		'@type'           => 'BreadcrumbList',
		'@id'             => $canonical . '#breadcrumb',
		'itemListElement' => $items,
	);
}

function argon_seo_schema_author($post_id) {
	$author_id = (int) get_post_field('post_author', $post_id);
	if (!$author_id) {
		return array('@id' => argon_seo_schema_id('identity'));
	}
	$author = array(
		'@type' => 'Person',
		'@id'   => get_author_posts_url($author_id) . '#author',
		'name'  => get_the_author_meta('display_name', $author_id),
		'url'   => get_author_posts_url($author_id),
	);
	$avatar = get_avatar_url($author_id, array('size' => 256));
	if ($avatar) {
		$author['image'] = array(
			'@type' => 'ImageObject',
			'url'   => $avatar,
		);
	}
	return $author;
}

function argon_seo_schema_image($image, $canonical) {
	if ($image === '') {
		return array();
	}
	$object = array(
		'@type' => 'ImageObject',
		'@id'   => $canonical . '#primaryimage',
		'url'   => $image,
	);
	$attachment_id = attachment_url_to_postid($image);
	if ($attachment_id) {
		$metadata = wp_get_attachment_metadata($attachment_id);
		if (!empty($metadata['width']) && !empty($metadata['height'])) {
			$object['width'] = (int) $metadata['width'];
			$object['height'] = (int) $metadata['height'];
		}
		$caption = wp_get_attachment_caption($attachment_id);
		if ($caption) {
			$object['caption'] = argon_seo_clean_text($caption);
		}
	}
	return $object;
}

function argon_seo_output_schema() {
	if (is_feed() || is_robots() || is_trackback() || is_404()) {
		return;
	}

	$canonical = argon_seo_get_canonical_url();
	if ($canonical === '') {
		return;
	}
	$title = argon_seo_get_title();
	$description = argon_seo_get_description();
	$image = argon_seo_get_social_image();
	$language = get_bloginfo('language');
	$publisher = argon_seo_schema_publisher();
	$graph = array($publisher);

	$website = array(
		'@type'       => 'WebSite',
		'@id'         => argon_seo_schema_id('website'),
		'url'         => home_url('/'),
		'name'        => get_bloginfo('name'),
		'description' => argon_seo_trim_description(get_bloginfo('description')),
		'inLanguage'  => $language,
		'publisher'   => array('@id' => argon_seo_schema_id('identity')),
	);
	$graph[] = $website;

	$is_collection_template = is_page_template(array('shuoshuo.php', 'timeline.php'));
	$page_type = (is_home() || is_archive() || $is_collection_template) ? 'CollectionPage' : 'WebPage';
	if (is_search()) {
		$page_type = 'SearchResultsPage';
	}
	$webpage = array(
		'@type'       => $page_type,
		'@id'         => $canonical . '#webpage',
		'url'         => $canonical,
		'name'        => $title,
		'isPartOf'    => array('@id' => argon_seo_schema_id('website')),
		'inLanguage'  => $language,
	);
	if ($description !== '') {
		$webpage['description'] = $description;
	}
	$breadcrumb = argon_seo_schema_breadcrumbs($canonical);
	if (!empty($breadcrumb)) {
		$graph[] = $breadcrumb;
		$webpage['breadcrumb'] = array('@id' => $canonical . '#breadcrumb');
	}

	$image_object = argon_seo_schema_image($image, $canonical);
	if (!empty($image_object)) {
		$graph[] = $image_object;
		$webpage['primaryImageOfPage'] = array('@id' => $canonical . '#primaryimage');
	}

	if (is_singular(array('post', 'shuoshuo'))) {
		$post_id = get_queried_object_id();
		$article = array(
			'@type'            => 'BlogPosting',
			'@id'              => $canonical . '#article',
			'mainEntityOfPage' => array('@id' => $canonical . '#webpage'),
			'headline'         => argon_seo_clean_text(get_the_title($post_id)),
			'datePublished'    => get_post_time('c', true, $post_id),
			'dateModified'     => get_post_modified_time('c', true, $post_id),
			'author'           => argon_seo_schema_author($post_id),
			'publisher'        => array('@id' => argon_seo_schema_id('identity')),
			'isPartOf'         => array('@id' => argon_seo_schema_id('website')),
			'inLanguage'       => $language,
		);
		if ($description !== '') {
			$article['description'] = $description;
		}
		if ($image !== '') {
			$article['image'] = array('@id' => $canonical . '#primaryimage');
		}
		if (get_post_type($post_id) === 'post') {
			$categories = wp_get_post_categories($post_id, array('fields' => 'names'));
			if (!empty($categories)) {
				$article['articleSection'] = $categories;
			}
		}
		$graph[] = $article;
		$webpage['mainEntity'] = array('@id' => $canonical . '#article');
	}

	$graph[] = $webpage;
	$data = array(
		'@context' => 'https://schema.org',
		'@graph'   => array_values($graph),
	);
	printf(
		"\t<script type=\"application/ld+json\" id=\"argon-seo-schema\">%s</script>\n",
		wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
	);
}
