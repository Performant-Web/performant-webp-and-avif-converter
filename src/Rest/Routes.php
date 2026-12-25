<?php
/**
 * The routes the settings screen calls (SPEC §9, Hooks and REST).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Rest;

use Performant\ImageConversion\Batch\BulkRun;
use Performant\ImageConversion\Batch\SkipLog;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Core\Rest;
use Performant\ImageConversion\Files\Checker;
use Performant\ImageConversion\Files\Remover;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Store\Record;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Thin handlers: each calls one component and shapes the answer. No route accepts a file path.
 */
final class Routes {

	private const JOBS = array( 'convert', 'remove', 'check' );

	/**
	 * Hooks registration to rest_api_init.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the nine routes.
	 */
	public static function routes(): void {
		Rest::route( '/status', 'GET', array( self::class, 'status' ) );
		Rest::route( '/probe', 'POST', array( self::class, 'probe' ) );
		Rest::route( '/run', 'POST', array( self::class, 'run' ) );
		Rest::route( '/run/cancel', 'POST', array( self::class, 'cancel' ) );
		Rest::route(
			'/run',
			'GET',
			array( self::class, 'run_status' ),
			array(
				'job' => array(
					'type'    => 'string',
					'enum'    => self::JOBS,
					'default' => 'convert',
				),
			)
		);
		Rest::route(
			'/skipped',
			'GET',
			array( self::class, 'skipped' ),
			array(
				'reason'   => array(
					'type' => 'string',
					'enum' => Record::REASONS,
				),
				'page'     => array(
					'type'    => 'integer',
					'minimum' => 1,
					'default' => 1,
				),
				'per_page' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 100,
					'default' => 50,
				),
			)
		);
		Rest::route(
			'/remove',
			'POST',
			array( self::class, 'remove' ),
			array(
				'id'  => array( 'type' => 'integer' ),
				'all' => array( 'type' => 'boolean' ),
			)
		);
		Rest::route( '/check', 'POST', array( self::class, 'check' ) );
		Rest::route( '/settings', 'POST', array( self::class, 'settings' ) );
	}

	/**
	 * GET /status.
	 */
	public static function status(): WP_REST_Response {
		$probe             = Probe::result();
		$probe['sentence'] = Probe::sentence( $probe );
		return new WP_REST_Response(
			array(
				'probe'    => $probe,
				'counts'   => Record::counts(),
				'settings' => Settings::get(),
			)
		);
	}

	/**
	 * POST /probe.
	 */
	public static function probe(): WP_REST_Response {
		$probe             = Probe::result( true );
		$probe['sentence'] = Probe::sentence( $probe );
		return new WP_REST_Response( array( 'probe' => $probe ) );
	}

	/**
	 * POST /run.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function run() {
		$id = BulkRun::start();
		if ( is_wp_error( $id ) ) {
			return Rest::error( 'no_format', $id->get_error_message(), 409 );
		}
		return new WP_REST_Response( array( 'run' => Jobs::status( BulkRun::JOB ) ), 202 );
	}

	/**
	 * POST /run/cancel.
	 */
	public static function cancel(): WP_REST_Response {
		Jobs::cancel( BulkRun::JOB );
		return new WP_REST_Response( array( 'run' => Jobs::status( BulkRun::JOB ) ) );
	}

	/**
	 * GET /run.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function run_status( WP_REST_Request $request ): WP_REST_Response {
		$run     = Jobs::status( (string) $request['job'] );
		$current = null;
		if ( 'running' === $run['state'] || 'cancelling' === $run['state'] ) {
			$id = (int) $run['cursor'];
			if ( $id > 0 && 'attachment' === get_post_type( $id ) ) {
				$current = array(
					'id'    => $id,
					'title' => get_the_title( $id ),
				);
			}
		}
		return new WP_REST_Response(
			array(
				'run'     => $run,
				'current' => $current,
			)
		);
	}

	/**
	 * GET /skipped.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function skipped( WP_REST_Request $request ): WP_REST_Response {
		$list           = SkipLog::list( (string) ( $request['reason'] ?? '' ), (int) $request['page'], (int) $request['per_page'] );
		$list['counts'] = SkipLog::counts();
		return new WP_REST_Response( $list );
	}

	/**
	 * POST /remove.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function remove( WP_REST_Request $request ) {
		if ( $request->has_param( 'id' ) ) {
			$id = (int) $request['id'];
			if ( 'attachment' !== get_post_type( $id ) ) {
				return Rest::error( 'not_found', __( 'That image was not found.', 'performant-webp-and-avif-converter' ), 404 );
			}
			return new WP_REST_Response( array( 'removed' => Remover::remove( $id ) ) );
		}
		if ( true === $request['all'] ) {
			Remover::start_all();
			return new WP_REST_Response( array( 'run' => Jobs::status( Remover::JOB ) ), 202 );
		}
		return Rest::error( 'invalid', __( 'Say which image, or all of them.', 'performant-webp-and-avif-converter' ), 400 );
	}

	/**
	 * POST /check.
	 */
	public static function check(): WP_REST_Response {
		Checker::start();
		return new WP_REST_Response( array( 'run' => Jobs::status( Checker::JOB ) ), 202 );
	}

	/**
	 * POST /settings.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function settings( WP_REST_Request $request ) {
		$input  = $request->get_json_params();
		$result = Settings::update( is_array( $input ) ? $input : $request->get_params() );
		if ( is_wp_error( $result ) ) {
			return Rest::error( substr( (string) $result->get_error_code(), strlen( 'perfconv_' ) ), $result->get_error_message(), 400 );
		}
		return new WP_REST_Response( array( 'settings' => Settings::get() ) );
	}
}
