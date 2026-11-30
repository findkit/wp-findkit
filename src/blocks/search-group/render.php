<?php
if (!defined('ABSPATH')) {
	exit();
}

$attributes = \Findkit\Utils::sanitize_block_attributes($attributes);
?>
<div class="wp-block-findkit-search-group" data-attributes="<?php echo esc_attr(
	wp_json_encode($attributes)
); ?>"></div>
