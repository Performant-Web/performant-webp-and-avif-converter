<?php
/**
 * The admin screen (SPEC §9).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Admin\AttachmentLinks;
use Performant\ImageConversion\Admin\Screen;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Covers Admin\Screen and Core\Status.
 */
class ScreenTest extends WP_UnitTestCase {

	/**
	 * An administrator; WebP only.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->probe( true, false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Sets the probe transient.
	 *
	 * @param bool $webp WebP possible.
	 * @param bool $avif AVIF possible.
	 */
	private function probe( bool $webp, bool $avif ): void {
		set_transient(
			Probe::TRANSIENT,
			array(
				'webp'   => $webp,
				'avif'   => $avif,
				'causes' => $webp || $avif ? array() : array( 'webp' => 'No image library on this server can encode this format.' ),
			)
		);
	}

	/**
	 * The page's HTML.
	 */
	private function page(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	/**
	 * The "Not covered" sentence, as the screen and the readme FAQ both say it (SPEC §15.6, F11).
	 */
	private const NOT_COVERED = "These images stay as the originals: CSS background images; <img> tags that a theme or page builder prints without WordPress's image functions, and images in a Custom HTML widget; images hotlinked from other sites; images in custom fields.";

	public function test_the_not_covered_list_names_the_custom_html_widget() {
		$this->assertStringContainsString( esc_html( self::NOT_COVERED ), $this->page() );
	}

	public function test_the_readme_faq_repeats_the_not_covered_sentence_word_for_word() {
		$readme = (string) file_get_contents( PERFCONV_DIR . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$this->assertStringContainsString( str_replace( '<img>', '`<img>`', self::NOT_COVERED ), $readme );
	}

	public function test_an_editor_is_refused() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->expectException( 'WPDieException' );
		$this->page();
	}

	public function test_fifty_converted_attachments_run_at_most_fifteen_queries() {
		for ( $i = 0; $i < 50; $i++ ) {
			$id = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
			Record::save( $id, array( 'sizes' => array() ) );
		}
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->page();
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
	}

	public function test_it_says_what_the_server_can_make() {
		$this->assertStringContainsString( 'This server can make WebP. It cannot make AVIF.', $this->page() );
	}

	public function test_with_no_format_the_header_is_red_and_convert_all_is_disabled() {
		$this->probe( false, false );
		$html = $this->page();
		$this->assertStringContainsString( 'data-state="red"', $html );
		$this->assertMatchesRegularExpression( '/id="perfconv-run" disabled/', $html );
		$this->assertStringContainsString( 'Ask your host to enable Imagick or GD with WebP support', $html );
	}

	public function test_a_skip_that_needs_a_look_makes_the_header_amber() {
		$id = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
		Record::skip( $id, 'write_failed' );
		$this->assertStringContainsString( 'data-state="amber"', $this->page() );
	}

	public function test_it_is_green_with_nothing_wrong() {
		$this->assertStringContainsString( 'data-state="green"', $this->page() );
	}

	public function test_with_no_attachments_it_says_nothing_converted_yet() {
		$this->assertStringContainsString( 'Nothing converted yet.', $this->page() );
	}

	public function test_it_says_whether_uploads_are_converted() {
		$this->assertStringContainsString( 'New uploads are converted automatically.', $this->page() );
		update_option( 'perfconv_settings', array( 'on_upload' => false ) );
		$this->assertStringContainsString( 'New uploads are not converted.', $this->page() );
	}

	public function test_the_row_action_is_only_for_a_converted_attachment() {
		$converted   = get_post( self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) ) );
		$unconverted = get_post( self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) ) );
		Record::save( $converted->ID, array( 'sizes' => array() ) );

		$with = AttachmentLinks::row_actions( array(), $converted );
		$this->assertArrayHasKey( 'perfconv_remove', $with );
		$this->assertStringContainsString( 'remove=' . $converted->ID, $with['perfconv_remove'] );
		$this->assertSame( array(), AttachmentLinks::row_actions( array(), $unconverted ) );
	}

	/**
	 * A converted attachment with one WebP and one AVIF copy.
	 */
	private function converted_attachment(): \WP_Post {
		$id = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
		Record::save(
			$id,
			array(
				'sizes' => array(
					'full' => array(
						'copies' => array(
							'webp' => array( 'file' => 'photo.webp' ),
							'avif' => array( 'file' => 'photo.avif' ),
						),
					),
				),
			)
		);
		return get_post( $id );
	}

	public function test_the_attachment_screen_links_to_the_removal_for_an_administrator() {
		$post   = $this->converted_attachment();
		$fields = apply_filters( 'attachment_fields_to_edit', array(), $post );
		$this->assertArrayHasKey( 'perfconv_webp_avif', $fields );
		$this->assertStringContainsString( 'WebP, AVIF: 2 files', $fields['perfconv_webp_avif']['html'] );
		$this->assertStringContainsString( 'page=' . Screen::SLUG, $fields['perfconv_webp_avif']['html'] );
		$this->assertStringContainsString( 'remove=' . $post->ID, $fields['perfconv_webp_avif']['html'] );
	}

	public function test_the_attachment_screen_link_has_the_same_url_as_the_row_action() {
		$post     = $this->converted_attachment();
		$fields   = apply_filters( 'attachment_fields_to_edit', array(), $post );
		$row_html = AttachmentLinks::row_actions( array(), $post )['perfconv_remove'];
		preg_match( '/href="([^"]+)"/', $row_html, $row );
		$this->assertStringContainsString( 'href="' . $row[1] . '"', $fields['perfconv_webp_avif']['html'] );
	}

	public function test_the_attachment_screen_has_no_field_for_an_editor() {
		$post = $this->converted_attachment();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertArrayNotHasKey( 'perfconv_webp_avif', apply_filters( 'attachment_fields_to_edit', array(), $post ) );
	}

	public function test_the_attachment_screen_has_no_field_without_a_record() {
		$post = get_post( self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) ) );
		$this->assertArrayNotHasKey( 'perfconv_webp_avif', apply_filters( 'attachment_fields_to_edit', array(), $post ) );
	}
}
