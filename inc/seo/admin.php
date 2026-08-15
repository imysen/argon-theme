<?php
/**
 * Administration UI and per-content fields for Argon's native SEO module.
 */

if (!defined('ABSPATH')) {
	exit;
}

function argon_seo_sanitize_settings($input) {
	$input = is_array($input) ? $input : array();
	$output = argon_seo_get_settings();
	$output['homepage_title'] = isset($input['homepage_title']) ? sanitize_text_field($input['homepage_title']) : '';
	$output['homepage_description'] = isset($input['homepage_description']) ? sanitize_textarea_field($input['homepage_description']) : '';
	$output['default_social_image'] = isset($input['default_social_image']) ? esc_url_raw($input['default_social_image']) : '';
	$output['publisher_type'] = isset($input['publisher_type']) && $input['publisher_type'] === 'Organization' ? 'Organization' : 'Person';
	$output['publisher_name'] = isset($input['publisher_name']) ? sanitize_text_field($input['publisher_name']) : '';
	$output['publisher_logo'] = isset($input['publisher_logo']) ? esc_url_raw($input['publisher_logo']) : '';
	$output['social_profiles'] = isset($input['social_profiles']) ? sanitize_textarea_field($input['social_profiles']) : '';
	foreach (array('noindex_search', 'noindex_author', 'noindex_date', 'noindex_tag') as $key) {
		$output[$key] = !empty($input[$key]) ? 'true' : 'false';
	}
	return $output;
}

function argon_seo_register_settings() {
	register_setting('argon_seo', 'argon_seo_settings', array(
		'type'              => 'array',
		'sanitize_callback' => 'argon_seo_sanitize_settings',
		'default'           => array(),
	));
}

function argon_seo_add_settings_page() {
	add_theme_page(
		__('Argon 原生 SEO', 'argon'),
		__('Argon SEO', 'argon'),
		'edit_theme_options',
		'argon-seo',
		'argon_seo_render_settings_page'
	);
}

function argon_seo_rank_math_inventory() {
	global $wpdb;
	$post_keys = array(
		'rank_math_title',
		'rank_math_description',
		'rank_math_canonical_url',
		'rank_math_robots',
		'rank_math_facebook_title',
		'rank_math_facebook_description',
		'rank_math_facebook_image',
	);
	$placeholders = implode(',', array_fill(0, count($post_keys), '%s'));
	$sql = $wpdb->prepare(
		"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ($placeholders) AND meta_value <> ''",
		$post_keys
	);
	$post_count = (int) $wpdb->get_var($sql);
	$option_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'rank-math-options-%'");
	return array(
		'posts'   => $post_count,
		'options' => $option_count,
	);
}

function argon_seo_render_settings_page() {
	if (!current_user_can('edit_theme_options')) {
		return;
	}
	$settings = argon_seo_get_settings();
	$inventory = argon_seo_rank_math_inventory();
	$rank_math_active = argon_seo_rank_math_active();
	?>
	<div class="wrap">
		<h1><?php esc_html_e('Argon 原生 SEO', 'argon'); ?></h1>
		<?php if ($rank_math_active) { ?>
			<div class="notice notice-info inline"><p><?php esc_html_e('Rank Math 当前已启用。Argon 原生 SEO 的前台输出和 sitemap 路由处于休眠状态，设置与内容字段仍可安全编辑。', 'argon'); ?></p></div>
		<?php } else { ?>
			<div class="notice notice-success inline"><p><?php esc_html_e('Argon 原生 SEO 当前正在接管标题、元数据、结构化数据和 sitemap。', 'argon'); ?></p></div>
		<?php } ?>
		<div class="notice notice-warning inline"><p>
			<?php
			printf(
				esc_html__('检测到 %1$d 个含 Rank Math 自定义元数据的内容项和 %2$d 个全局设置项。出于入侵取证安全考虑，这些值不会被自动导入或删除；文章编辑框会显示旧值供人工核对。', 'argon'),
				$inventory['posts'],
				$inventory['options']
			);
			?>
		</p></div>
		<p>
			<a href="<?php echo esc_url(home_url('/sitemap_index.xml')); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('查看兼容 sitemap 索引', 'argon'); ?></a>
			&middot;
			<a href="<?php echo esc_url(home_url('/wp-sitemap.xml')); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('查看 WordPress Core sitemap', 'argon'); ?></a>
		</p>
		<form method="post" action="options.php">
			<?php settings_fields('argon_seo'); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="argon-seo-homepage-title"><?php esc_html_e('首页 SEO 标题', 'argon'); ?></label></th>
					<td><input class="large-text" id="argon-seo-homepage-title" name="argon_seo_settings[homepage_title]" value="<?php echo esc_attr($settings['homepage_title']); ?>"><p class="description"><?php esc_html_e('留空时使用“站点名称｜副标题”；分页页码会自动追加。', 'argon'); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="argon-seo-homepage-description"><?php esc_html_e('首页描述', 'argon'); ?></label></th>
					<td><textarea class="large-text" rows="4" id="argon-seo-homepage-description" name="argon_seo_settings[homepage_description]"><?php echo esc_textarea($settings['homepage_description']); ?></textarea><p class="description"><?php esc_html_e('留空时兼容原 Argon 网站描述设置。', 'argon'); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="argon-seo-social-image"><?php esc_html_e('默认社交分享图片 URL', 'argon'); ?></label></th>
					<td><input type="url" class="large-text" id="argon-seo-social-image" name="argon_seo_settings[default_social_image]" value="<?php echo esc_attr($settings['default_social_image']); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="argon-seo-publisher-type"><?php esc_html_e('站点主体类型', 'argon'); ?></label></th>
					<td><select id="argon-seo-publisher-type" name="argon_seo_settings[publisher_type]"><option value="Person" <?php selected($settings['publisher_type'], 'Person'); ?>>Person</option><option value="Organization" <?php selected($settings['publisher_type'], 'Organization'); ?>>Organization</option></select></td>
				</tr>
				<tr>
					<th scope="row"><label for="argon-seo-publisher-name"><?php esc_html_e('主体名称', 'argon'); ?></label></th>
					<td><input class="regular-text" id="argon-seo-publisher-name" name="argon_seo_settings[publisher_name]" value="<?php echo esc_attr($settings['publisher_name']); ?>"><p class="description"><?php esc_html_e('留空时使用站点名称。', 'argon'); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="argon-seo-publisher-logo"><?php esc_html_e('主体头像或 Logo URL', 'argon'); ?></label></th>
					<td><input type="url" class="large-text" id="argon-seo-publisher-logo" name="argon_seo_settings[publisher_logo]" value="<?php echo esc_attr($settings['publisher_logo']); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="argon-seo-social-profiles"><?php esc_html_e('主体社交主页', 'argon'); ?></label></th>
					<td><textarea class="large-text code" rows="5" id="argon-seo-social-profiles" name="argon_seo_settings[social_profiles]"><?php echo esc_textarea($settings['social_profiles']); ?></textarea><p class="description"><?php esc_html_e('每行一个完整 HTTPS URL，用于 JSON-LD sameAs。', 'argon'); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e('默认 noindex 策略', 'argon'); ?></th>
					<td>
						<label><input type="checkbox" name="argon_seo_settings[noindex_search]" value="1" <?php checked($settings['noindex_search'], 'true'); ?>> <?php esc_html_e('搜索结果', 'argon'); ?></label><br>
						<label><input type="checkbox" name="argon_seo_settings[noindex_author]" value="1" <?php checked($settings['noindex_author'], 'true'); ?>> <?php esc_html_e('作者归档', 'argon'); ?></label><br>
						<label><input type="checkbox" name="argon_seo_settings[noindex_date]" value="1" <?php checked($settings['noindex_date'], 'true'); ?>> <?php esc_html_e('日期归档', 'argon'); ?></label><br>
						<label><input type="checkbox" name="argon_seo_settings[noindex_tag]" value="1" <?php checked($settings['noindex_tag'], 'true'); ?>> <?php esc_html_e('标签归档', 'argon'); ?></label>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

function argon_seo_content_fields() {
	return array(
		'title'          => array('label' => __('SEO 标题', 'argon'), 'type' => 'text'),
		'description'    => array('label' => __('Meta Description', 'argon'), 'type' => 'textarea'),
		'canonical'      => array('label' => __('Canonical URL', 'argon'), 'type' => 'url'),
		'robots'         => array('label' => __('索引策略', 'argon'), 'type' => 'robots'),
		'og_title'       => array('label' => __('社交分享标题', 'argon'), 'type' => 'text'),
		'og_description' => array('label' => __('社交分享描述', 'argon'), 'type' => 'textarea'),
		'og_image'       => array('label' => __('社交分享图片 URL', 'argon'), 'type' => 'url'),
	);
}

function argon_seo_add_meta_boxes() {
	$post_types = array('post', 'page');
	if (post_type_exists('shuoshuo')) {
		$post_types[] = 'shuoshuo';
	}
	foreach ($post_types as $post_type) {
		add_meta_box('argon_seo_meta_box', __('Argon SEO', 'argon'), 'argon_seo_render_meta_box', $post_type, 'normal', 'default');
	}
}

function argon_seo_render_meta_box($post) {
	wp_nonce_field('argon_seo_save_meta', 'argon_seo_meta_nonce');
	foreach (argon_seo_content_fields() as $key => $field) {
		$value = argon_seo_get_post_value($key, $post->ID);
		?>
		<p><label for="argon-seo-<?php echo esc_attr($key); ?>"><strong><?php echo esc_html($field['label']); ?></strong></label></p>
		<?php if ($field['type'] === 'textarea') { ?>
			<textarea class="widefat" rows="3" id="argon-seo-<?php echo esc_attr($key); ?>" name="argon_seo_meta[<?php echo esc_attr($key); ?>]"><?php echo esc_textarea($value); ?></textarea>
		<?php } elseif ($field['type'] === 'robots') { ?>
			<select id="argon-seo-<?php echo esc_attr($key); ?>" name="argon_seo_meta[<?php echo esc_attr($key); ?>]"><option value="" <?php selected($value, ''); ?>><?php esc_html_e('跟随默认策略', 'argon'); ?></option><option value="index" <?php selected($value, 'index'); ?>>index, follow</option><option value="noindex" <?php selected($value, 'noindex'); ?>>noindex, follow</option></select>
		<?php } else { ?>
			<input class="widefat" type="<?php echo esc_attr($field['type']); ?>" id="argon-seo-<?php echo esc_attr($key); ?>" name="argon_seo_meta[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>">
		<?php }
	}
	$legacy_title = get_post_meta($post->ID, 'rank_math_title', true);
	$legacy_description = get_post_meta($post->ID, 'rank_math_description', true);
	if ($legacy_title !== '' || $legacy_description !== '') { ?>
		<hr>
		<p><strong><?php esc_html_e('Rank Math 旧值（只读，仅供人工核对）', 'argon'); ?></strong></p>
		<?php if ($legacy_title !== '') { ?><p><code><?php echo esc_html($legacy_title); ?></code></p><?php } ?>
		<?php if ($legacy_description !== '') { ?><p><code><?php echo esc_html($legacy_description); ?></code></p><?php } ?>
	<?php }
}

function argon_seo_sanitize_content_value($key, $value) {
	$value = wp_unslash($value);
	if ($key === 'canonical' || $key === 'og_image') {
		return esc_url_raw($value);
	}
	if ($key === 'description' || $key === 'og_description') {
		return sanitize_textarea_field($value);
	}
	if ($key === 'robots') {
		return in_array($value, array('index', 'noindex'), true) ? $value : '';
	}
	return sanitize_text_field($value);
}

function argon_seo_save_post_meta($post_id) {
	if (!isset($_POST['argon_seo_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['argon_seo_meta_nonce'])), 'argon_seo_save_meta')) {
		return;
	}
	if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
		return;
	}
	if (wp_is_post_revision($post_id) || !current_user_can('edit_post', $post_id)) {
		return;
	}
	$post_type = get_post_type($post_id);
	if (!in_array($post_type, array('post', 'page', 'shuoshuo'), true)) {
		return;
	}
	$values = isset($_POST['argon_seo_meta']) && is_array($_POST['argon_seo_meta']) ? $_POST['argon_seo_meta'] : array();
	foreach (argon_seo_content_fields() as $key => $field) {
		$value = isset($values[$key]) ? argon_seo_sanitize_content_value($key, $values[$key]) : '';
		if ($value === '') {
			delete_post_meta($post_id, '_argon_seo_' . $key);
		} else {
			update_post_meta($post_id, '_argon_seo_' . $key, $value);
		}
	}
}

function argon_seo_render_term_add_fields() {
	wp_nonce_field('argon_seo_save_term', 'argon_seo_term_nonce');
	foreach (argon_seo_content_fields() as $key => $field) {
		argon_seo_render_term_field($key, $field, '');
	}
}

function argon_seo_render_term_edit_fields($term) {
	wp_nonce_field('argon_seo_save_term', 'argon_seo_term_nonce');
	foreach (argon_seo_content_fields() as $key => $field) {
		argon_seo_render_term_field($key, $field, argon_seo_get_term_value($key, $term->term_id), true);
	}
}

function argon_seo_render_term_field($key, $field, $value, $editing = false) {
	$wrapper = $editing ? 'tr' : 'div';
	$class = $editing ? 'form-field' : 'form-field';
	?>
	<<?php echo $wrapper; ?> class="<?php echo esc_attr($class); ?> term-argon-seo-<?php echo esc_attr($key); ?>-wrap">
		<?php if ($editing) { ?><th scope="row"><?php } ?>
		<label for="argon-seo-term-<?php echo esc_attr($key); ?>"><?php echo esc_html($field['label']); ?></label>
		<?php if ($editing) { ?></th><td><?php } ?>
		<?php if ($field['type'] === 'textarea') { ?>
			<textarea rows="3" id="argon-seo-term-<?php echo esc_attr($key); ?>" name="argon_seo_term[<?php echo esc_attr($key); ?>]"><?php echo esc_textarea($value); ?></textarea>
		<?php } elseif ($field['type'] === 'robots') { ?>
			<select id="argon-seo-term-<?php echo esc_attr($key); ?>" name="argon_seo_term[<?php echo esc_attr($key); ?>]"><option value="" <?php selected($value, ''); ?>><?php esc_html_e('跟随默认策略', 'argon'); ?></option><option value="index" <?php selected($value, 'index'); ?>>index, follow</option><option value="noindex" <?php selected($value, 'noindex'); ?>>noindex, follow</option></select>
		<?php } else { ?>
			<input type="<?php echo esc_attr($field['type']); ?>" id="argon-seo-term-<?php echo esc_attr($key); ?>" name="argon_seo_term[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>">
		<?php } ?>
		<?php if ($editing) { ?></td><?php } ?>
	</<?php echo $wrapper; ?>>
	<?php
}

function argon_seo_save_term_meta($term_id) {
	if (!isset($_POST['argon_seo_term_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['argon_seo_term_nonce'])), 'argon_seo_save_term')) {
		return;
	}
	if (!current_user_can('manage_categories')) {
		return;
	}
	$values = isset($_POST['argon_seo_term']) && is_array($_POST['argon_seo_term']) ? $_POST['argon_seo_term'] : array();
	foreach (argon_seo_content_fields() as $key => $field) {
		$value = isset($values[$key]) ? argon_seo_sanitize_content_value($key, $values[$key]) : '';
		if ($value === '') {
			delete_term_meta($term_id, '_argon_seo_' . $key);
		} else {
			update_term_meta($term_id, '_argon_seo_' . $key, $value);
		}
	}
}

function argon_seo_register_admin_hooks() {
	add_action('admin_init', 'argon_seo_register_settings');
	add_action('admin_menu', 'argon_seo_add_settings_page');
	add_action('add_meta_boxes', 'argon_seo_add_meta_boxes');
	add_action('save_post', 'argon_seo_save_post_meta');
	foreach (array('category', 'post_tag') as $taxonomy) {
		add_action($taxonomy . '_add_form_fields', 'argon_seo_render_term_add_fields');
		add_action($taxonomy . '_edit_form_fields', 'argon_seo_render_term_edit_fields');
		add_action('created_' . $taxonomy, 'argon_seo_save_term_meta');
		add_action('edited_' . $taxonomy, 'argon_seo_save_term_meta');
	}
}
