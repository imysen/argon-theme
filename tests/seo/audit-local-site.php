<?php
/**
 * End-to-end audit for the synthetic local WordPress fixture.
 *
 * Usage: php tests/seo/audit-local-site.php [base-url]
 */

$base_url = isset($argv[1]) ? rtrim($argv[1], '/') : 'http://127.0.0.1:8765';
$failures = array();
$checks = 0;

function audit_assert($condition, $message) {
	global $failures, $checks;
	$checks++;
	if (!$condition) {
		$failures[] = $message;
		fwrite(STDERR, "FAIL: {$message}\n");
	} else {
		echo "PASS: {$message}\n";
	}
}

function audit_fetch($url, $user_agent = 'Argon-SEO-Local-Audit/1.0') {
	$handle = curl_init($url);
	curl_setopt_array($handle, array(
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_USERAGENT      => $user_agent,
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_TIMEOUT        => 20,
		CURLOPT_HEADER         => false,
	));
	$body = curl_exec($handle);
	$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
	$content_type = (string) curl_getinfo($handle, CURLINFO_CONTENT_TYPE);
	$error = curl_error($handle);
	curl_close($handle);
	if ($body === false) {
		throw new RuntimeException($error ?: 'HTTP request failed');
	}
	return array('status' => $status, 'type' => $content_type, 'body' => $body);
}

function audit_html($url, $user_agent = 'Argon-SEO-Local-Audit/1.0') {
	$response = audit_fetch($url, $user_agent);
	$document = new DOMDocument();
	$previous = libxml_use_internal_errors(true);
	$document->loadHTML($response['body']);
	libxml_clear_errors();
	libxml_use_internal_errors($previous);
	return array($response, $document, new DOMXPath($document));
}

function audit_values(DOMXPath $xpath, $expression, $attribute = null) {
	$values = array();
	foreach ($xpath->query($expression) as $node) {
		$values[] = $attribute === null ? trim($node->textContent) : $node->getAttribute($attribute);
	}
	return $values;
}

function audit_page_signature(DOMXPath $xpath) {
	$schema = audit_values($xpath, '//script[@id="argon-seo-schema"]');
	return array(
		'title'       => audit_values($xpath, '//title'),
		'description' => audit_values($xpath, '//meta[@name="description"]', 'content'),
		'canonical'   => audit_values($xpath, '//link[@rel="canonical"]', 'href'),
		'robots'      => audit_values($xpath, '//meta[@name="robots"]', 'content'),
		'og'          => audit_values($xpath, '//meta[starts-with(@property,"og:")]', 'content'),
		'twitter'     => audit_values($xpath, '//meta[starts-with(@name,"twitter:")]', 'content'),
		'schema'      => $schema,
	);
}

list($home_response, $home_dom, $home_xpath) = audit_html($base_url . '/');
audit_assert($home_response['status'] === 200, 'homepage returns 200');
audit_assert(count(audit_values($home_xpath, '//title')) === 1, 'homepage has one title element');
audit_assert(count(audit_values($home_xpath, '//meta[@name="description"]', 'content')) === 1, 'homepage has one description');
audit_assert(count(audit_values($home_xpath, '//link[@rel="canonical"]', 'href')) === 1, 'homepage has one canonical');
audit_assert(count(audit_values($home_xpath, '//meta[@property="og:title"]', 'content')) === 1, 'homepage has one Open Graph title');
audit_assert(count(audit_values($home_xpath, '//meta[@name="twitter:title"]', 'content')) === 1, 'homepage has one Twitter title');
audit_assert(count(audit_values($home_xpath, '//script[@id="argon-seo-schema"]')) === 1, 'homepage has one native JSON-LD graph');
audit_assert(count(audit_values($home_xpath, '//meta[@name="keywords"]', 'content')) === 0, 'obsolete meta keywords is absent');
audit_assert(count(audit_values($home_xpath, '//h1')) === 1, 'homepage has exactly one H1');
audit_assert(count(audit_values($home_xpath, '//main//h2')) >= 1, 'homepage card titles use H2');
audit_assert(count(audit_values($home_xpath, '//link[@rel="prev"]', 'href')) === 0, 'homepage does not emit a self-referencing prev link');

list($page_two_response, $page_two_dom, $page_two_xpath) = audit_html($base_url . '/page/2/');
$page_two_title = audit_values($page_two_xpath, '//title');
audit_assert($page_two_response['status'] === 200, 'page 2 returns 200');
audit_assert(!empty($page_two_title) && strpos($page_two_title[0], '第 2 页') !== false, 'page 2 title contains the Chinese page number');
audit_assert(audit_values($page_two_xpath, '//link[@rel="canonical"]', 'href') === array($base_url . '/page/2/'), 'page 2 canonical is self-referencing');
audit_assert(audit_values($page_two_xpath, '//link[@rel="prev"]', 'href') === array($base_url . '/'), 'page 2 prev points to the homepage');
audit_assert(audit_values($page_two_xpath, '//link[@rel="next"]', 'href') === array($base_url . '/page/3/'), 'page 2 next points to page 3');
audit_assert(count(audit_values($page_two_xpath, '//h1')) === 1, 'page 2 has exactly one H1');

list($article_response, $article_dom, $article_xpath) = audit_html($base_url . '/local-seo-test-01/');
$article_schema = audit_values($article_xpath, '//script[@id="argon-seo-schema"]');
$article_graph = !empty($article_schema) ? json_decode($article_schema[0], true) : null;
$article_types = array();
if (is_array($article_graph) && !empty($article_graph['@graph'])) {
	foreach ($article_graph['@graph'] as $node) {
		if (isset($node['@type'])) {
			$article_types[] = $node['@type'];
		}
	}
}
audit_assert($article_response['status'] === 200, 'representative article returns 200');
audit_assert(count(audit_values($article_xpath, '//h1')) === 1, 'representative article has exactly one H1');
audit_assert(audit_values($article_xpath, '//meta[@property="og:type"]', 'content') === array('article'), 'representative article uses og:type=article');
audit_assert(in_array('BlogPosting', $article_types, true), 'representative article schema contains BlogPosting');
audit_assert(in_array('BreadcrumbList', $article_types, true), 'representative article schema contains BreadcrumbList');
audit_assert(count(audit_values($article_xpath, '//meta[@property="og:image"]', 'content')) === 1, 'representative article has one social image');

list($archive_response, $archive_dom, $archive_xpath) = audit_html($base_url . '/category/wordpress/');
audit_assert($archive_response['status'] === 200, 'category archive returns 200');
audit_assert(count(audit_values($archive_xpath, '//h1')) === 1, 'category archive has exactly one H1');
audit_assert(count(audit_values($archive_xpath, '//main//h2')) >= 1, 'category cards use H2');
audit_assert(audit_values($archive_xpath, '//meta[@property="og:type"]', 'content') === array('website'), 'category archive uses og:type=website');

list($shuoshuo_response, $shuoshuo_dom, $shuoshuo_xpath) = audit_html($base_url . '/shuoshuo-local-list/');
$shuoshuo_schema = audit_values($shuoshuo_xpath, '//script[@id="argon-seo-schema"]');
$shuoshuo_graph = !empty($shuoshuo_schema) ? json_decode($shuoshuo_schema[0], true) : array();
$shuoshuo_types = array_column(isset($shuoshuo_graph['@graph']) ? $shuoshuo_graph['@graph'] : array(), '@type');
audit_assert($shuoshuo_response['status'] === 200, 'shuoshuo collection page returns 200');
audit_assert(count(audit_values($shuoshuo_xpath, '//h1')) === 1, 'shuoshuo collection has exactly one H1');
audit_assert(count(audit_values($shuoshuo_xpath, '//main//h2')) >= 1, 'shuoshuo entries use H2');
audit_assert(in_array('CollectionPage', $shuoshuo_types, true), 'shuoshuo collection schema contains CollectionPage');

list($timeline_response, $timeline_dom, $timeline_xpath) = audit_html($base_url . '/timeline-local-list/');
$timeline_schema = audit_values($timeline_xpath, '//script[@id="argon-seo-schema"]');
$timeline_graph = !empty($timeline_schema) ? json_decode($timeline_schema[0], true) : array();
$timeline_types = array_column(isset($timeline_graph['@graph']) ? $timeline_graph['@graph'] : array(), '@type');
audit_assert($timeline_response['status'] === 200, 'timeline page returns 200');
audit_assert(count(audit_values($timeline_xpath, '//main//h1')) === 1, 'timeline has exactly one main H1');
audit_assert(count(audit_values($timeline_xpath, '//main//h2')) >= 1, 'timeline year headings use H2');
audit_assert(count(audit_values($timeline_xpath, '//main//h3')) >= 1, 'timeline entry headings use H3');
audit_assert(in_array('CollectionPage', $timeline_types, true), 'timeline schema contains CollectionPage');

list($search_response, $search_dom, $search_xpath) = audit_html($base_url . '/?s=WordPress');
$search_robots = implode(',', audit_values($search_xpath, '//meta[@name="robots"]', 'content'));
audit_assert($search_response['status'] === 200, 'search results return 200');
audit_assert(strpos($search_robots, 'noindex') !== false && strpos($search_robots, 'follow') !== false, 'search results are noindex, follow');
audit_assert(count(audit_values($search_xpath, '//h1')) === 1, 'search results have exactly one H1');

list($protected_response, $protected_dom, $protected_xpath) = audit_html($base_url . '/protected-local-test/');
$protected_robots = implode(',', audit_values($protected_xpath, '//meta[@name="robots"]', 'content'));
$protected_description = implode(',', audit_values($protected_xpath, '//meta[@name="description"]', 'content'));
audit_assert($protected_response['status'] === 200, 'password-protected article returns 200');
audit_assert(strpos($protected_robots, 'noindex') !== false && strpos($protected_robots, 'nofollow') !== false, 'password-protected article is noindex, nofollow');
audit_assert(strpos($protected_description, '受密码保护') !== false, 'password-protected description is generic');
audit_assert(strpos($protected_response['body'], '这段内容不应出现在公开 SEO 描述') === false, 'password-protected content does not leak into HTML metadata');

list($not_found_response, $not_found_dom, $not_found_xpath) = audit_html($base_url . '/not-a-real-page/');
$not_found_robots = implode(',', audit_values($not_found_xpath, '//meta[@name="robots"]', 'content'));
audit_assert($not_found_response['status'] === 404, 'missing URL returns a real 404 status');
audit_assert(strpos($not_found_robots, 'noindex') !== false && strpos($not_found_robots, 'follow') !== false, '404 page is noindex, follow');
audit_assert(count(audit_values($not_found_xpath, '//link[@rel="canonical"]', 'href')) === 0, '404 page has no canonical');
audit_assert(count(audit_values($not_found_xpath, '//script[@id="argon-seo-schema"]')) === 0, '404 page has no JSON-LD graph');
audit_assert(count(audit_values($not_found_xpath, '//h1')) === 1, '404 page has exactly one H1');

$index_response = audit_fetch($base_url . '/sitemap_index.xml');
$core_index_response = audit_fetch($base_url . '/wp-sitemap.xml');
$post_sitemap_response = audit_fetch($base_url . '/post-sitemap.xml');
$page_sitemap_response = audit_fetch($base_url . '/page-sitemap.xml');
$shuoshuo_sitemap_response = audit_fetch($base_url . '/shuoshuo-sitemap.xml');
foreach (array(
	'sitemap index' => $index_response,
	'core sitemap index' => $core_index_response,
	'post sitemap' => $post_sitemap_response,
	'page sitemap' => $page_sitemap_response,
	'shuoshuo sitemap' => $shuoshuo_sitemap_response,
) as $label => $response) {
	$xml = simplexml_load_string($response['body']);
	audit_assert($response['status'] === 200 && $xml !== false, $label . ' is a well-formed 200 XML response');
}
audit_assert(substr_count($index_response['body'], '<loc>') === 3, 'sitemap index contains exactly post, page and shuoshuo providers');
audit_assert(strpos($index_response['body'], '/post-sitemap.xml') !== false, 'sitemap index preserves the post-sitemap.xml URL');
audit_assert(strpos($index_response['body'], '/page-sitemap.xml') !== false, 'sitemap index preserves the page-sitemap.xml URL');
audit_assert(strpos($index_response['body'], '/shuoshuo-sitemap.xml') !== false, 'sitemap index preserves the shuoshuo-sitemap.xml URL');
audit_assert(strpos($post_sitemap_response['body'], '/protected-local-test/') === false, 'password-protected article is excluded from sitemap');
audit_assert(strpos($index_response['body'] . $post_sitemap_response['body'], '/b/') === false, 'sitemaps contain no /b/ spam paths');

$robots_response = audit_fetch($base_url . '/robots.txt');
audit_assert($robots_response['status'] === 200, 'robots.txt returns 200');
audit_assert(strpos($robots_response['body'], 'Sitemap: ' . $base_url . '/sitemap_index.xml') !== false, 'robots.txt advertises the compatibility sitemap index');

$normal_signature = audit_page_signature($home_xpath);
list($google_response, $google_dom, $google_xpath) = audit_html($base_url . '/', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
list($bing_response, $bing_dom, $bing_xpath) = audit_html($base_url . '/', 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)');
audit_assert($normal_signature === audit_page_signature($google_xpath), 'Googlebot receives the same SEO output as a normal user agent');
audit_assert($normal_signature === audit_page_signature($bing_xpath), 'Bingbot receives the same SEO output as a normal user agent');

if (!empty($failures)) {
	fwrite(STDERR, sprintf("\n%d of %d checks failed.\n", count($failures), $checks));
	exit(1);
}

echo sprintf("\nAll %d checks passed.\n", $checks);
