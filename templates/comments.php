<?php
/**
 * Comment section that replaces the theme's comments.php while
 * "Use the plugin's comment layout" is on. See RivianTrackr\Passkeys\Comments.
 *
 * @package RivianTrackr\Passkeys
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( post_password_required() ) {
	return;
}

\RivianTrackr\Passkeys\Plugin::instance()->comment_list()->render();
