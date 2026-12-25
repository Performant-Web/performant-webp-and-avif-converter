<?php
/**
 * The REST routes, as an administrator (SPEC §9).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Core\Jobs;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Rest\Routes.
 */
class RestRoutesTest extends WP_UnitTestCase {

	/**
	 * Admin user, upload hook off, both formats available.
	 */
	protected function setUp(): void {
		parent::setUp();
		update_option( Settings::OPTION, array( 'on_upload' => false ) );
		set_transient(
			Probe::TRANSIENT,
			array(
				'webp' => true,
				'avif' => false,
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		rest_get_server();
	}

	/**
	 * Sends a request through the REST server.
	 *
	 * @param string               $method Method.
	 * @param string               $path   Path after the namespace.
	 * @param array<string, mixed> $params Params.
	 */
	private function call( string $method, string $path, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/performant-image-conversion/v1' . $path );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $params ) );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	public function test_status_has_the_sentence_and_the_counts() {
		$id = Attachments::create( 'photo.jpg' );
		\Performant\ImageConversion\Store\Record::skip( $id, 'not_smaller' );

		$data = $this->call( 'GET', '/status' )->get_data();

		$this->assertNotSame( '', $data['probe']['sentence'] );
		$this->assertSame( 1, $data['counts']['total'] );
		$this->assertSame( 1, $data['counts']['skipped'] );
		$this->assertArrayHasKey( 'settings', $data );
	}

	public function test_run_returns_202_and_the_job_is_running() {
		$response = $this->call( 'POST', '/run' );

		$this->assertSame( 202, $response->get_status() );
		$this->assertSame( 'running', Jobs::status( 'convert' )['state'] );
	}

	public function test_run_with_no_format_is_409() {
		set_transient(
			Probe::TRANSIENT,
			array(
				'webp' => false,
				'avif' => false,
			)
		);

		$response = $this->call( 'POST', '/run' );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfconv_no_format', $response->get_data()['code'] );
	}

	public function test_remove_needs_an_id_or_all() {
		$this->assertSame( 400, $this->call( 'POST', '/remove' )->get_status() );
	}

	public function test_remove_of_a_post_that_is_not_an_attachment_is_404() {
		$post     = self::factory()->post->create();
		$response = $this->call( 'POST', '/remove', array( 'id' => $post ) );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'perfconv_not_found', $response->get_data()['code'] );
	}

	public function test_settings_with_quality_zero_is_refused_and_nothing_stored() {
		$before   = get_option( Settings::OPTION );
		$response = $this->call( 'POST', '/settings', array( 'webp_quality' => 0 ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfconv_bad_quality', $response->get_data()['code'] );
		$this->assertSame( $before, get_option( Settings::OPTION ) );
	}

	public function test_run_with_an_unknown_job_is_400() {
		$this->assertSame( 400, $this->call( 'GET', '/run', array( 'job' => 'nope' ) )->get_status() );
	}

	public function test_skipped_with_an_unknown_reason_is_400() {
		$this->assertSame( 400, $this->call( 'GET', '/skipped', array( 'reason' => 'nope' ) )->get_status() );
	}
}
