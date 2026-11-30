<?php

declare(strict_types=1);

namespace Findkit;

if (!defined('ABSPATH')) {
	exit();
}

class GutenbergSidebar
{
	private $post_types;

	function bind()
	{
		\add_action('init', [$this, '__action_init']);

		\add_action('enqueue_block_editor_assets', [
			$this,
			'__action_enqueue_block_editor_assets',
		]);
	}
	function __action_enqueue_block_editor_assets()
	{
		Utils::register_asset_script('findkit-sidebar', 'sidebar.tsx', [
			'globals' => [
				'FINDKIT_GUTENBERG_SIDEBAR' => [
					'postTypes' => $this->post_types,
					'showSuperwordsEditor' => get_option(
						'findkit_show_superwords_editor',
						true
					),
					'showContentNoHighlightEditor' => get_option(
						'findkit_show_content_no_highlight_editor',
						true
					),
					'sidebarPanelTitle' => _x(
						'Findkit',
						'Sidebar options label',
						'findkit'
					),
				],
			],
		]);

		\wp_enqueue_script('findkit-sidebar');
	}

	/**
	 * Auth callback for the Findkit post meta. Only users who can edit the
	 * post itself can edit its Findkit meta.
	 *
	 * @param mixed $allowed
	 * @param mixed $meta_key
	 * @param mixed $post_id
	 * @param mixed $user_id
	 */
	function can_edit_post_meta($allowed, $meta_key, $post_id, $user_id): bool
	{
		return \user_can((int) $user_id, 'edit_post', (int) $post_id);
	}

	function __action_init()
	{
		$this->post_types = \apply_filters('findkit_sidebar_post_types', [
			'post',
			'page',
		]);

		foreach ($this->post_types as $type) {
			\register_post_meta($type, '_findkit_superwords', [
				'show_in_rest' => true,
				'single' => true,
				'type' => 'string',
				'auth_callback' => [$this, 'can_edit_post_meta'],
			]);

			\register_post_meta($type, '_findkit_content_no_highlight', [
				'show_in_rest' => true,
				'single' => true,
				'type' => 'string',
				'auth_callback' => [$this, 'can_edit_post_meta'],
			]);

			\register_post_meta($type, '_findkit_show_in_search', [
				'show_in_rest' => true,
				'single' => true,
				'type' => 'string',
				'auth_callback' => [$this, 'can_edit_post_meta'],
			]);
		}
	}
}
