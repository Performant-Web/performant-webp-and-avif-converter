<?php
/**
 * The REST base: every route of the plugin is registered here (CORE C4).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Core;

use WP_Error;

/**
 * Registers routes under performant-image-conversion/v1 with manage_options on every one. Cookie requests need the
 * wp_rest nonce (X-WP-Nonce); core treats a request without it as logged out, so the route answers 401.
 */
final class Rest {

	public const NAMESPACE = 'performant-image-conversion/v1';

	/**
	 * Registers one route. The permission callback cannot be overridden.
	 *
	 * @param string               $path     Route path, e.g. '/status'.
	 * @param string               $method   HTTP method.
	 * @param callable             $callback Receives the WP_REST_Request.
	 * @param array<string, mixed> $args     Argument schemas, validated by core.
	 */
	public static function route( string $path, string $method, callable $callback, array $args = array() ): void {
		register_rest_route(
			self::NAMESPACE,
			'/' . ltrim( $path, '/' ),
			array(
				'methods'             => $method,
				'callback'            => $callback,
				'args'                => $args,
				'permission_callback' => array( self::class, 'can' ),
			)
		);
	}

	/**
	 * Whether the current user may use the routes.
	 */
	public static function can(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * The one error shape: a perfconv_ code, a plain message and an HTTP status.
	 *
	 * @param string $code    Code without the prefix.
	 * @param string $message Plain message.
	 * @param int    $status  HTTP status.
	 */
	public static function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( 'perfconv_' . $code, $message, array( 'status' => $status ) );
	}
}
