<?php
/**
 * Activation, deactivation and uninstall (SPEC §14).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion;

use Performant\ImageConversion\Core;

/**
 * Activation writes nothing. Deactivation stops our scheduled work and keeps all data. Uninstall removes
 * our data unless the owner ticked "keep data". Originals are never touched here.
 */
final class Lifecycle {

	private const HOOK_PREFIX = 'perfconv_';

	/**
	 * Activation leaves no trace on a fresh install: no option, no meta, no schedule (SPEC §14).
	 */
	public static function activate(): void {
		// Nothing is written. A run left in progress is scheduled again; on a fresh site there is none.
		Core\Jobs::resume();
	}

	/**
	 * Unschedules our events and keeps everything else. A run in progress stays in its option, so it is paused
	 * until the plugin is active again.
	 */
	public static function deactivate(): void {
		// Core's list of scheduled events; no public API lists them by hook. It is false when there are none.
		foreach ( (array) _get_cron_array() as $timestamp => $hooks ) {
			foreach ( $hooks as $hook => $events ) {
				if ( ! str_starts_with( (string) $hook, self::HOOK_PREFIX ) ) {
					continue;
				}
				foreach ( $events as $event ) {
					wp_unschedule_event( $timestamp, $hook, array_values( (array) $event['args'] ) );
				}
			}
		}
	}

	/**
	 * Removes everything in stored() unless the owner asked to keep data. Runs once per site on multisite.
	 */
	public static function uninstall(): void {
		if ( self::keeps_data() ) {
			return;
		}
		$stored = self::stored();
		foreach ( $stored['options'] as $option ) {
			delete_option( $option );
		}
		// One lock option per job name, so they are found by prefix.
		global $wpdb;
		// Direct query: no API lists options by prefix; this runs once, at uninstall, and a cache would be stale.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'perfconv_lock_' ) . '%' ) ) as $lock ) {
			delete_option( $lock );
		}
		foreach ( $stored['transients'] as $transient ) {
			delete_transient( $transient );
		}
		foreach ( $stored['meta'] as $key ) {
			delete_post_meta_by_key( $key );
		}
	}

	/**
	 * Whether the owner ticked "keep data". Read straight from the option so uninstall has no dependencies.
	 */
	public static function keeps_data(): bool {
		$settings = get_option( 'perfconv_settings' );
		return is_array( $settings ) && ! empty( $settings['keep_data'] );
	}

	/**
	 * Every key the plugin stores (SPEC §9). A component that stores something new adds it here.
	 *
	 * @return array{options: string[], transients: string[], meta: string[]}
	 */
	public static function stored(): array {
		return array(
			'options'    => array( 'perfconv_settings', 'perfconv_run', 'perfconv_log' ),
			'transients' => array( 'perfconv_probe' ),
			'meta'       => array( '_perfconv_record', '_perfconv_skip' ),
		);
	}
}
