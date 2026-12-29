<?php
defined('ABSPATH') || exit;

// 旧站在录入正式密钥之前保留原有保护。开启 Turnstile 后不接受算术答案。
function argon_verification_mode() {
	$legacy = get_option('argon_comment_need_captcha', 'true') === 'false' ? 'off' : 'math';
	return get_option('argon_verification_mode', $legacy);
}

function argon_verification_for_user() {
	return current_user_can('moderate_comments') ? 'off' : argon_verification_mode();
}

function argon_turnstile_can_test() {
	return function_exists('wp_get_environment_type')
		&& in_array(wp_get_environment_type(), array('local', 'development'), true);
}

function argon_turnstile_testing() {
	return argon_turnstile_can_test() && argon_verification_mode() === 'test';
}

function argon_turnstile_site_key() {
	if (argon_turnstile_testing()) {
		return '1x00000000000000000000AA';
	}
	if (argon_verification_mode() !== 'live' || !get_option('argon_turnstile_secret')) {
		return '';
	}
	return get_option('argon_turnstile_site_key', '');
}

// 由经过权限与 nonce 校验的主题设置页调用。留空不覆盖已保存的密钥。
function argon_save_verification_settings() {
	if (!isset($_POST['argon_verification_mode'])) {
		return true;
	}
	$mode = $_POST['argon_verification_mode'];
	if (!in_array($mode, array('off', 'math', 'live'), true) && !($mode === 'test' && argon_turnstile_can_test())) {
		return new WP_Error('mode', __('请选择有效的验证方式。', 'argon'));
	}
	$old_site = get_option('argon_turnstile_site_key', '');
	$site = $_POST['argon_turnstile_site_key'] ?? $old_site;
	$secret = $_POST['argon_turnstile_secret'] ?? '';
	if (!is_string($site) || !is_string($secret)) {
		return new WP_Error('invalid_key', __('请检查 Turnstile 密钥格式。', 'argon'));
	}
	$site = trim(wp_unslash($site));
	$secret = trim(wp_unslash($secret));
	foreach (array($site, $secret) as $value) {
		if ($value !== '' && (!preg_match('/^[a-zA-Z0-9_-]{10,256}$/D', $value) || preg_match('/^[1-3]x0{10}/', $value))) {
			return new WP_Error('invalid_key', __('请粘贴完整的正式密钥，移除多余字符或测试密钥。', 'argon'));
		}
	}
	$clear = !empty($_POST['argon_turnstile_clear']);
	$stored = get_option('argon_turnstile_secret', '');
	if ($site !== $old_site && $stored && !$secret && !$clear) {
		return new WP_Error('changed_site', __('更换 Site Key 时也要填写对应的 Secret Key。', 'argon'));
	}
	if ($mode === 'live' && ($clear || !$site || (!$stored && !$secret))) {
		return new WP_Error('missing_key', __('启用 Turnstile 需要填写 Site Key 和 Secret Key。', 'argon'));
	}
	if ($clear) {
		delete_option('argon_turnstile_secret');
	} elseif ($secret !== '') {
		update_option('argon_turnstile_secret', $secret, false);
	}
	update_option('argon_turnstile_site_key', $site);
	update_option('argon_verification_mode', $mode);
	return true;
}

// 算术题只在评论者聚焦输入框时申请，不把题目或用户身份放进可缓存的 HTML。
function argon_issue_math_challenge() {
	if (argon_verification_for_user() !== 'math' || !isset($_POST['challenge'])) {
		wp_send_json(array('captcha' => __('请刷新页面以使用新版验证', 'argon')));
	}
	$a = wp_rand(1, 10);
	$b = wp_rand(1, 10);
	$id = get_random_token();
	set_transient('argon_math_' . $id, (string) ($a + $b), 10 * MINUTE_IN_SECONDS);
	wp_send_json(array('id' => $id, 'captcha' => "$a + $b = "));
}
add_action('wp_ajax_get_captcha', 'argon_issue_math_challenge');
add_action('wp_ajax_nopriv_get_captcha', 'argon_issue_math_challenge');

function argon_validate_comment_verification($token, $id, $answer) {
	$mode = argon_verification_for_user();
	if ($mode === 'off') {
		return true;
	}
	if ($mode === 'math') {
		if (is_string($id) && preg_match('/^[0-9a-f]{32}$/D', $id)) {
			$key = 'argon_math_' . $id;
			$expected = get_transient($key);
			if ($expected !== false && delete_transient($key) && is_string($answer) && $answer === $expected) {
				return true;
			}
		}
		return new WP_Error('captcha_invalid', __('验证码错误或已过期，请重试。', 'argon'), array('status' => 403));
	}

	$unavailable = new WP_Error('turnstile_unavailable', __('暂时无法完成人机验证，请稍后重试。', 'argon'), array('status' => 503));
	if (!argon_turnstile_site_key()) {
		return $unavailable;
	}
	if (!is_string($token) || trim($token) === '' || strlen($token) > 2048) {
		return new WP_Error('turnstile_missing', __('请先完成人机验证，若仍显示算术题请刷新页面。', 'argon'), array('status' => 403));
	}
	$test = argon_turnstile_testing();
	$response = wp_remote_post('https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
		'timeout' => 8,
		'redirection' => 0,
		'body' => array(
			'secret' => $test ? '1x0000000000000000000000000000000AA' : get_option('argon_turnstile_secret'),
			'response' => $token,
		),
	));
	if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
		return $unavailable;
	}
	$result = json_decode(wp_remote_retrieve_body($response), true);
	if (!is_array($result) || !isset($result['success'])) {
		return $unavailable;
	}
	// Cloudflare 的测试组件返回 example.com，且不返回 action。
	$host = wp_parse_url(home_url('/'), PHP_URL_HOST);
	if ($result['success'] !== true || (!$test && (
		!empty($result['metadata']['result_with_testing_key'])
		|| ($result['action'] ?? '') !== 'comment'
		|| !$host || ($result['hostname'] ?? '') !== $host
	))) {
		return new WP_Error('turnstile_invalid', __('验证未通过或已过期，请重新验证。', 'argon'), array('status' => 403));
	}
	return true;
}

// WordPress 原生表单与主题 AJAX 共用 wp_new_comment，每个令牌只校验一次。
add_filter('preprocess_comment', function ($comment) {
	if (in_array($comment['comment_type'] ?? '', array('pingback', 'trackback', 'note'), true)) {
		return $comment;
	}
	$check = argon_validate_comment_verification(
		wp_unslash($_POST['cf-turnstile-response'] ?? ''),
		$_POST['comment_captcha_id'] ?? '',
		$_POST['comment_captcha'] ?? ''
	);
	if (is_wp_error($check)) {
		if (wp_doing_ajax() && ($_POST['action'] ?? '') === 'ajax_post_comment') {
			wp_send_json(array('status' => 'failed', 'msg' => $check->get_error_message()));
		}
		wp_die(esc_html($check->get_error_message()), '', array('response' => $check->get_error_data()['status']));
	}
	return $comment;
}, 5);

// REST 创建评论使用 wp_insert_comment，不经过 preprocess_comment。
add_filter('rest_pre_insert_comment', function ($comment, $request) {
	if (is_wp_error($comment) || ($comment['comment_type'] ?? '') === 'note') {
		return $comment;
	}
	$check = argon_validate_comment_verification(
		$request->get_param('cf-turnstile-response'),
		$request->get_param('comment_captcha_id'),
		$request->get_param('comment_captcha')
	);
	return is_wp_error($check) ? $check : $comment;
}, 10, 2);
