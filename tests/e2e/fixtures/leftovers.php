<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\ImageConversion
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfconv_like  = '%' . $wpdb->esc_like( 'perfconv' ) . '%';
$perfconv_found = array();
$perfconv_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfconv_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfconv_found[] = $where . ':' . $name;
	}
};

$perfconv_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfconv_sites as $perfconv_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfconv_site );
	}
	$perfconv_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfconv_like ) );
	$perfconv_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfconv_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfconv_hooks ) {
		foreach ( array_keys( (array) $perfconv_hooks ) as $perfconv_hook ) {
			if ( false !== strpos( (string) $perfconv_hook, 'perfconv' ) ) {
				$perfconv_found[] = 'cron:' . $perfconv_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfconv_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfconv' ) . '%' ) );
	$perfconv_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfconv_groups ) ) ) ) {
		$perfconv_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfconv_groups} WHERE slug LIKE %s", $perfconv_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfconv_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfconv_like ) );
}
$perfconv_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfconv_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfconv*' ) as $perfconv_path ) {
	$perfconv_found[] = 'uploads:' . basename( (string) $perfconv_path );
}

$perfconv_found = array_values( array_unique( $perfconv_found ) );
sort( $perfconv_found );
echo wp_json_encode( $perfconv_found );
