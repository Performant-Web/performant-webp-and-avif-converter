<?php
/**
 * Activation, deactivation and uninstall (SPEC §14).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion;

use Performant\ImageConversion\Core;
use Performant\ImageConversion\Files\Remover;

/**
 * Activation writes nothing. Deactivation stops our scheduled work and keeps all data. Uninstall removes
 * our data unless the owner ticked "keep data". Originals are never touched here.
 */
final class Lifecycle {

	private const HOOK_PREFIX = 'perfconv_';

	/**
	 * Attachment IDs read per query while removing files at uninstall.
	 */
	private const PAGE = 200;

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
		self::remove_files();
		$stored = self::stored();
		foreach ( $stored['options'] as $option ) {
			delete_option( $option );
		}
		foreach ( $stored['option_prefixes'] as $prefix ) {
			foreach ( self::options_named( $prefix ) as $option ) {
				delete_option( $option );
			}
		}
		foreach ( $stored['transients'] as $transient ) {
			delete_transient( $transient );
		}
		foreach ( $stored['meta'] as $key ) {
			delete_post_meta_by_key( $key );
		}
	}

	/**
	 * Removes the converted files and our strays of every attachment with our meta, before the meta that lists
	 * them goes. Runs in the one uninstall request: the plugin's job runner and cron are going away (SPEC §14).
	 */
	private static function remove_files(): void {
		$after = 0;
		do {
			$ids  = self::ids_after( $after );
			$full = count( $ids ) === self::PAGE;
			foreach ( $ids as $id ) {
				Remover::remove_strays( $id ); // First: remove() deletes the meta that marks the attachment as ours.
				Remover::remove( $id );
				$after = $id;
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime(); // Keeps memory flat on a large library.
			}
		} while ( $full );
	}

	/**
	 * The next page of attachment IDs above $after with a record or a skip reason.
	 *
	 * @param int $after Last ID handled.
	 * @return int[]
	 */
	private static function ids_after( int $after ): array {
		global $wpdb;
		// Direct query: no API lists posts by one of two meta keys in ID pages; runs once, at uninstall.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s) AND post_id > %d ORDER BY post_id ASC LIMIT %d",
				'_perfconv_record',
				'_perfconv_skip',
				$after,
				self::PAGE
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Option names that start with a prefix of ours, such as one job lock per job name.
	 *
	 * @param string $prefix Our option prefix.
	 * @return string[]
	 */
	private static function options_named( string $prefix ): array {
		global $wpdb;
		// Direct query: no API lists options by prefix; this runs once, at uninstall, and a cache would be stale.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
	}

	/**
	 * Whether the owner ticked "keep data". Read straight from the option so uninstall has no dependencies.
	 */
	public static function keeps_data(): bool {
		$settings = get_option( 'perfconv_settings' );
		return is_array( $settings ) && ! empty( $settings['keep_data'] );
	}

	/**
	 * Every key the plugin stores (SPEC §9). A component that stores something new adds it here. Options
	 * named per item, like the job locks `perfconv_lock_<job>`, are listed by prefix.
	 *
	 * @return array{options: string[], option_prefixes: string[], transients: string[], meta: string[]}
	 */
	public static function stored(): array {
		return array(
			'options'         => array( 'perfconv_settings', 'perfconv_run', 'perfconv_log' ),
			'option_prefixes' => array( 'perfconv_lock_' ),
			'transients'      => array( 'perfconv_probe' ),
			'meta'            => array( '_perfconv_record', '_perfconv_skip' ),
		);
	}
}
