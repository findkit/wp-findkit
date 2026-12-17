<?php

/**
 * Smoke test for the plugin's WordPress Abilities.
 *
 * Run inside wp-env:
 *
 *   npm run test-abilities
 *
 * or directly:
 *
 *   npx @wordpress/env run cli wp eval-file wp-content/plugins/wp-findkit/tests/abilities-smoke.php
 *
 * Asserts only environment independent behavior: registration, input
 * validation and permission handling. Does not assert Findkit API
 * responses so this works without a configured Findkit project.
 */

if (!defined('WP_CLI') || !WP_CLI) {
	echo "This script must be run with wp eval-file\n";
	exit(1);
}

$failures = [];

$check = function (string $label, bool $ok) use (&$failures) {
	if ($ok) {
		WP_CLI::log("ok - $label");
	} else {
		WP_CLI::warning("FAIL - $label");
		$failures[] = $label;
	}
};

if (!function_exists('wp_get_ability')) {
	WP_CLI::error(
		'Abilities API not available. WordPress 6.9 or later is required, got ' .
			get_bloginfo('version')
	);
}

$expected = [
	'findkit/full-crawl',
	'findkit/partial-crawl',
	'findkit/manual-crawl',
	'findkit/delete-pages',
	'findkit/search',
	'findkit/get-page-meta',
	'findkit/link-report',
];

$registered = array_keys(wp_get_abilities());

foreach ($expected as $name) {
	$check("$name is registered", in_array($name, $registered, true));
}

$category = wp_get_ability_category('findkit');
$check('findkit category is registered', (bool) $category);

$search = wp_get_ability('findkit/search');
$page_meta = wp_get_ability('findkit/get-page-meta');
$delete = wp_get_ability('findkit/delete-pages');

if (!$search || !$page_meta || !$delete) {
	WP_CLI::error('Abilities missing, cannot continue');
}

// Input validation happens before the execute callback
wp_set_current_user(1);

$res = $search->execute(['nope' => 1]);
$check(
	'search rejects unknown input props',
	is_wp_error($res) && $res->get_error_code() === 'ability_invalid_input'
);

$res = $delete->execute(['urls' => []]);
$check(
	'delete-pages rejects empty urls',
	is_wp_error($res) && $res->get_error_code() === 'ability_invalid_input'
);

$res = $page_meta->execute(['post_id' => 999999999]);
$check(
	'get-page-meta returns not found for missing post',
	is_wp_error($res) && $res->get_error_code() === 'findkit_post_not_found'
);

// Search delegates to findkit_search(). Without a configured project it
// returns a WP_Error, with one it returns a result array. Both prove the
// wiring.
$res = $search->execute(['terms' => 'test']);
$check(
	'search executes',
	is_wp_error($res) || (is_array($res) && ($res['success'] ?? false) === true)
);

// Permissions
wp_set_current_user(0);

$check(
	'anonymous cannot use search',
	$search->check_permissions(['terms' => 'x']) === false
);

$res = $delete->execute(['urls' => ['https://example.invalid/a']]);
$check(
	'anonymous delete-pages execution is denied',
	is_wp_error($res) &&
		$res->get_error_code() === 'ability_invalid_permissions'
);

// Non-public posts must not be visible to low privilege users
$draft_id = wp_insert_post([
	'post_title' => 'Findkit abilities smoke test draft',
	'post_status' => 'draft',
	'post_content' => 'draft content',
]);

$public_id = wp_insert_post([
	'post_title' => 'Findkit abilities smoke test public',
	'post_status' => 'publish',
	'post_content' => 'public content',
]);

$subscriber_id = wp_insert_user([
	'user_login' => 'findkit_smoke_' . wp_generate_password(8, false),
	'user_pass' => wp_generate_password(),
	'role' => 'subscriber',
]);

wp_set_current_user($subscriber_id);

$res = $page_meta->execute(['post_id' => $draft_id]);
$check(
	'subscriber cannot read draft page meta',
	is_wp_error($res) && $res->get_error_code() === 'findkit_post_not_found'
);

$res = $page_meta->execute(['post_id' => $public_id]);
$check(
	'subscriber can read public page meta',
	is_array($res) &&
		($res['title'] ?? '') === 'Findkit abilities smoke test public'
);

// A password protected post is published but not public: the meta must
// hide it from search and tag it private.
$protected_id = wp_insert_post([
	'post_title' => 'Findkit abilities smoke test protected',
	'post_status' => 'publish',
	'post_password' => 'findkit-smoke',
	'post_content' => 'protected content',
	'meta_input' => [
		'_findkit_superwords' => 'protectedsuperword',
		'_findkit_content_no_highlight' => 'protected no highlight',
	],
]);

$res = $page_meta->execute(['post_id' => $protected_id]);
$check(
	'password protected post is not shown in search',
	is_array($res) &&
		($res['showInSearch'] ?? null) === false &&
		in_array('private', $res['tags'] ?? [], true) &&
		!in_array('public', $res['tags'] ?? [], true)
);

$check(
	'password protected post meta has no superwords or no highlight content',
	is_array($res) &&
		!array_key_exists('superwords', $res) &&
		!array_key_exists('contentNoHighlight', $res)
);

$res = $page_meta->execute(['post_id' => $public_id]);
$check(
	'public post is shown in search',
	is_array($res) &&
		($res['showInSearch'] ?? null) === true &&
		in_array('public', $res['tags'] ?? [], true)
);

// Revisions of a published post. read_post on a revision checks the
// published parent and needs only `read`, so these must be refused
// explicitly.
$autosave_id = _wp_put_post_revision(
	[
		'ID' => $public_id,
		'post_title' => 'Findkit smoke unpublished autosave title',
		'post_content' => 'unpublished autosave content',
	],
	true
);

$revision_id = _wp_put_post_revision([
	'ID' => $public_id,
	'post_title' => 'Findkit smoke old revision title',
	'post_content' => 'old revision content',
]);

wp_set_current_user($subscriber_id);

$res = $page_meta->execute(['post_id' => $autosave_id]);
$check(
	'subscriber cannot read autosave page meta of a published post',
	is_wp_error($res) && $res->get_error_code() === 'findkit_post_not_found'
);

$res = $page_meta->execute(['post_id' => $revision_id]);
$check(
	'subscriber cannot read revision page meta of a published post',
	is_wp_error($res) && $res->get_error_code() === 'findkit_post_not_found'
);

// Published post of a non-public post type with the default
// capability_type=post. Its read_post needs only `read` too.
register_post_type('findkit_smoke_int', ['public' => false]);

$internal_id = wp_insert_post([
	'post_type' => 'findkit_smoke_int',
	'post_title' => 'Findkit smoke internal post',
	'post_status' => 'publish',
	'post_content' => 'internal content',
]);

$res = $page_meta->execute(['post_id' => $internal_id]);
$check(
	'subscriber cannot read page meta of a non-public post type',
	is_wp_error($res) && $res->get_error_code() === 'findkit_post_not_found'
);

$check(
	'subscriber cannot use delete-pages',
	$delete->check_permissions(['urls' => ['https://example.invalid/a']]) ===
		false
);

wp_set_current_user(1);

$res = $page_meta->execute(['post_id' => $draft_id]);
$check(
	'admin can read draft page meta',
	is_array($res) &&
		($res['title'] ?? '') === 'Findkit abilities smoke test draft'
);

$res = $page_meta->execute(['post_id' => $autosave_id]);
$check(
	'admin can read autosave page meta',
	is_array($res) &&
		($res['title'] ?? '') === 'Findkit smoke unpublished autosave title'
);

$res = $page_meta->execute(['post_id' => $internal_id]);
$check(
	'admin can read page meta of a non-public post type',
	is_array($res) && ($res['title'] ?? '') === 'Findkit smoke internal post'
);

$check(
	'admin can use delete-pages',
	$delete->check_permissions(['urls' => ['https://example.invalid/a']]) ===
		true
);

// Link report. Delegates to findkit_get_link_report(). Without a configured
// project it returns a WP_Error, with one it returns the report array. Both
// prove the wiring.
$link_report = wp_get_ability('findkit/link-report');

$check(
	'admin can use link-report',
	$link_report->check_permissions([]) === true
);

$res = $link_report->execute([]);
$check(
	'link-report executes',
	is_wp_error($res) || (is_array($res) && isset($res['links']))
);

// format() must tolerate a Findkit deployment that does not send the crawl
// timestamp yet, and must pass it through when it does.
$formatted = \Findkit\LinkReport::format([]);
$check(
	'link-report format has last_full_crawl key when the api omits it',
	array_key_exists('last_full_crawl', $formatted) &&
		$formatted['last_full_crawl'] === null
);

$formatted = \Findkit\LinkReport::format([
	'lastFullCrawl' => '2026-09-01T10:00:00.000Z',
]);
$check(
	'link-report format passes the crawl timestamp through',
	($formatted['last_full_crawl'] ?? null) === '2026-09-01T10:00:00.000Z'
);

$res = $link_report->execute(['limit' => 99999]);
$check(
	'link-report rejects an out of range limit',
	is_wp_error($res) && $res->get_error_code() === 'ability_invalid_input'
);

$res = $link_report->execute(['bogus' => true]);
$check(
	'link-report rejects unknown properties',
	is_wp_error($res) && $res->get_error_code() === 'ability_invalid_input'
);

wp_set_current_user($subscriber_id);

$check(
	'subscriber cannot use link-report',
	$link_report->check_permissions([]) === false
);

wp_set_current_user(1);

// Cleanup
wp_delete_post($draft_id, true);
wp_delete_post($public_id, true);
wp_delete_post($internal_id, true);
wp_delete_post($protected_id, true);
wp_delete_user($subscriber_id);

if ($failures) {
	WP_CLI::error(count($failures) . ' assertion(s) failed');
}

WP_CLI::success('All abilities smoke tests passed');
