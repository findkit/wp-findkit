<?php
if (!defined('ABSPATH')) {
	exit();
}

$attributes = \Findkit\Utils::sanitize_block_attributes($attributes);
$json = wp_json_encode($attributes);
$placehoder =
	empty($attributes['inputPlaceholder']) ||
	!is_string($attributes['inputPlaceholder'])
		? 'Search...'
		: $attributes['inputPlaceholder'];

// prettier...
?>

<div class="wp-block-findkit-search-embed" data-attributes="<?php echo esc_attr(
	$json
); ?>">
    <div class="wp-findkit-input-wrap">
        <input
            class="wp-findkit-search-input"
            type="search"
            placeholder="<?php echo esc_attr($placehoder); ?>"
        />
    </div>

    <div class="wp-findkit-container" ></div>

    <?php \Findkit\Utils::echo_inner_blocks($content); ?>
</div>
