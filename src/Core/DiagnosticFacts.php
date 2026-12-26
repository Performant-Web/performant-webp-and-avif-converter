<?php
/**
 * The facts this plugin puts in its diagnostics block (CORE C8).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Core;

use Performant\ImageConversion\Batch\SkipLog;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Store\Record;

/**
 * Gathers the nine groups in CORE C8's order. Names and versions only; nothing personal.
 */
final class DiagnosticFacts {

	/**
	 * All sections, ready for Diagnostics::text().
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function sections(): array {
		$probe  = Probe::result();
		$status = Status::state(
			array(
				'probe' => $probe,
				'skips' => SkipLog::counts(),
			)
		);
		return array(
			'Environment'       => self::environment(),
			'Settings'          => self::settings(),
			'Image editor'      => self::editor( $probe ),
			'Images'            => self::images(),
			'Jobs'              => self::jobs(),
			'Plugins and theme' => self::plugins(),
			'Recent events'     => self::events(),
			'Detected problems' => array(
				'State' => $status['state'] . ' (' . $status['label'] . ')',
				'Cause' => '' === $status['cause'] ? 'none' : $status['cause'],
				'Fix'   => '' === $status['fix'] ? 'none' : $status['fix'],
			),
		);
	}

	/**
	 * Versions, home scheme and host, memory.
	 *
	 * @return array<string, string>
	 */
	private static function environment(): array {
		global $wpdb;
		$home   = wp_parse_url( home_url() );
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown';
		return array(
			'WordPress'    => get_bloginfo( 'version' ),
			'PHP'          => PHP_VERSION,
			'Database'     => (string) $wpdb->db_server_info(),
			'Web server'   => $server,
			'Multisite'    => is_multisite() ? 'yes' : 'no',
			'memory_limit' => (string) ini_get( 'memory_limit' ),
			'Home'         => ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' ),
		);
	}

	/**
	 * Plugin version and every setting.
	 *
	 * @return array<string, string>
	 */
	private static function settings(): array {
		$out = array( 'Plugin version' => PERFCONV_VERSION );
		foreach ( Settings::get() as $key => $value ) {
			$out[ $key ] = is_array( $value ) ? (string) wp_json_encode( $value ) : ( is_bool( $value ) ? ( $value ? 'yes' : 'no' ) : (string) $value );
		}
		return $out;
	}

	/**
	 * The editor core picks, library versions, the probe sentence and causes.
	 *
	 * @param array<string, mixed> $probe Probe::result().
	 * @return array<string, string>
	 */
	private static function editor( array $probe ): array {
		$out = array(
			'Editor class' => '' !== (string) ( $probe['editor'] ?? '' ) ? (string) $probe['editor'] : 'none',
			'Imagick'      => class_exists( '\Imagick' ) ? \Imagick::getVersion()['versionString'] : 'not loaded',
			'GD'           => function_exists( 'gd_info' ) ? (string) ( gd_info()['GD Version'] ?? 'loaded' ) : 'not loaded',
			'Probe'        => Probe::sentence( $probe ),
		);
		foreach ( (array) ( $probe['causes'] ?? array() ) as $format => $cause ) {
			$out[ 'Cause ' . strtoupper( (string) $format ) ] = (string) $cause;
		}
		return $out;
	}

	/**
	 * Record and skip counts.
	 *
	 * @return array<string, string>
	 */
	private static function images(): array {
		$out = array();
		foreach ( Record::counts() as $name => $count ) {
			$out[ ucfirst( $name ) ] = (string) $count;
		}
		$skips = SkipLog::counts();
		foreach ( $skips as $reason => $count ) {
			$out[ 'Skipped: ' . $reason ] = (string) $count;
		}
		return $out;
	}

	/**
	 * The three jobs, cron and Action Scheduler.
	 *
	 * @return array<string, string>
	 */
	private static function jobs(): array {
		$out = array();
		foreach ( array( 'convert', 'remove', 'check' ) as $name ) {
			$s            = Jobs::status( $name );
			$out[ $name ] = sprintf( '%s (done %d, skipped %d, total %d)', $s['state'], $s['done'], $s['skipped'], $s['total'] );
		}
		$out['DISABLE_WP_CRON']  = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'set' : 'not set';
		$out['Action Scheduler'] = function_exists( 'as_enqueue_async_action' ) ? 'present' : 'absent';
		return $out;
	}

	/**
	 * Active plugins and theme, names and versions only.
	 *
	 * @return array<string, string>
	 */
	private static function plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$all = get_plugins();
		$out = array();
		foreach ( $active as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$out[ $all[ $file ]['Name'] ] = (string) $all[ $file ]['Version'];
			}
		}
		$out['Theme'] = wp_get_theme()->get( 'Name' ) . ' ' . wp_get_theme()->get( 'Version' );
		return $out;
	}

	/**
	 * The 20 newest events, paths shortened.
	 *
	 * @return array<string, string>
	 */
	private static function events(): array {
		$out = array();
		foreach ( Events::recent( 20 ) as $i => $e ) {
			$out[ 'Event ' . ( $i + 1 ) ] = sprintf(
				'%s %s %s #%d %s',
				gmdate( 'Y-m-d H:i:s', (int) ( $e['time'] ?? 0 ) ),
				(string) ( $e['type'] ?? '' ),
				(string) ( $e['code'] ?? '' ),
				(int) ( $e['object_id'] ?? 0 ),
				Diagnostics::shorten_paths( (string) ( $e['message'] ?? '' ) )
			);
		}
		return $out ? $out : array( 'Events' => 'none' );
	}
}
