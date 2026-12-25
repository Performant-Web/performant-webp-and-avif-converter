<?php
/**
 * Uninstall: removes what the plugin stored, unless the owner chose to keep data (SPEC §14).
 *
 * @package Performant\ImageConversion
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\ImageConversion\Autoloader::register( __DIR__ . '/src' );

// WordPress runs this file once. On multisite our data lives in each site's own tables, so clear every site.
if ( is_multisite() ) {
	$perfconv_blog_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $perfconv_blog_ids as $perfconv_blog_id ) {
		switch_to_blog( (int) $perfconv_blog_id );
		Performant\ImageConversion\Lifecycle::uninstall();
		restore_current_blog();
	}
} else {
	Performant\ImageConversion\Lifecycle::uninstall();
}
