<?php
/**
 * php tests/verify-comments.php <path to an isolated local WordPress installation>
 * Uses request-local filters. No posts, comments, credentials or settings are saved.
 */
if (PHP_SAPI !== 'cli' || empty($argv[1])) {
	exit(1);
}
$_SERVER['HTTP_HOST'] = getenv('ARGON_TEST_HOST') ?: '127.0.0.1:8765';
$_SERVER['REQUEST_URI'] = '/';
require rtrim($argv[1], '/\\') . '/wp-load.php';
if (!argon_turnstile_can_test() || realpath(get_template_directory()) !== realpath(dirname(__DIR__))) {
	exit("Use a local or development WordPress site with this theme active.\n");
}

function argon_test_assert($value, $message) {
	if (!$value) {
		fwrite(STDERR, "FAIL: $message\n");
		exit(1);
	}
	echo "PASS: $message\n";
}

argon_test_assert(session_status() !== PHP_SESSION_ACTIVE && !isset($_COOKIE['argon_user_token']), 'no session or identity on load');
wp_set_current_user(0);
$legacy = str_repeat('a', 32);
add_filter('get_comment_metadata', function ($value, $id, $key) use ($legacy) {
	if ($id === 987654 && in_array($key, array('private_mode', 'user_token'), true)) {
		return $legacy;
	}
	return $value;
}, 10, 3);
foreach (array('', array(), 'short', str_repeat('b', 32), $legacy) as $token) {
	$_COOKIE['argon_user_token'] = $token;
	$owned = $token === $legacy;
	argon_test_assert(check_comment_token(987654) === $owned && user_can_view_comment(987654) === $owned, 'edit and private access require the matching token');
}
unset($_COOKIE['argon_user_token']);

$mode = 'live';
add_filter('pre_option_argon_verification_mode', function () use (&$mode) { return $mode; });
add_filter('pre_option_argon_turnstile_site_key', function () { return 'fixture-site'; });
add_filter('pre_option_argon_turnstile_secret', function () { return 'fixture-secret'; });
$host = wp_parse_url(home_url('/'), PHP_URL_HOST);
$valid = array('success' => true, 'action' => 'comment', 'hostname' => $host);
$reply = $valid;
$calls = 0;
add_filter('pre_http_request', function ($pre, $args, $url) use (&$reply, &$calls) {
	if ($url !== 'https://challenges.cloudflare.com/turnstile/v0/siteverify') {
		return $pre;
	}
	$calls++;
	return is_wp_error($reply) ? $reply : array('response' => array('code' => 200), 'body' => wp_json_encode($reply));
}, 10, 3);
foreach (array('', array(), str_repeat('x', 2049)) as $bad) {
	argon_test_assert(is_wp_error(argon_validate_comment_verification($bad, '', '')) && $calls === 0, 'malformed token rejected locally');
}
foreach (array(array('success' => false), array('action' => 'login'), array('hostname' => 'other.invalid'), array('metadata' => array('result_with_testing_key' => true))) as $change) {
	$reply = array_merge($valid, $change);
	argon_test_assert(is_wp_error(argon_validate_comment_verification('token', '', '')), 'untrusted Siteverify result rejected');
}
$reply = new WP_Error('unavailable');
argon_test_assert(is_wp_error(argon_validate_comment_verification('token', '', '')), 'verification outage fails closed');
$reply = $valid;
argon_test_assert(argon_validate_comment_verification('token', '', '') === true, 'matching host and comment action accepted');
$request = new WP_REST_Request('POST', '/wp/v2/comments');
argon_test_assert(is_wp_error(apply_filters('rest_pre_insert_comment', array(), $request)), 'REST creation requires verification');
$request->set_param('cf-turnstile-response', 'token');
argon_test_assert(!is_wp_error(apply_filters('rest_pre_insert_comment', array(), $request)), 'verified REST creation accepted');
$_POST = array('argon_verification_mode' => 'live', 'argon_turnstile_site_key' => '1x00000000000000000000AA');
argon_test_assert(is_wp_error(argon_save_verification_settings()), 'test key rejected for production');
$_POST = array('argon_verification_mode' => 'live', 'argon_turnstile_clear' => '1');
argon_test_assert(is_wp_error(argon_save_verification_settings()), 'live secret cannot be cleared');
$mode = 'math';
argon_test_assert(is_wp_error(argon_validate_comment_verification('token', '', '')), 'math requires a separate challenge');
$mode = 'live';
add_filter('user_has_cap', function ($caps) { $caps['moderate_comments'] = true; return $caps; });
argon_test_assert(argon_verification_for_user() === 'off', 'moderators are exempt');
