<?php
/**
 * Covers Serve\Rewriter: <picture> wrapping on public renders (SPEC F5).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Serve\Rewriter;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Store\Record;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * Rewriter tests.
 */
class RewriterTest extends WP_UnitTestCase {

	/**
	 * Attachment ID.
	 *
	 * @var int
	 */
	private int $id;

	protected function setUp(): void {
		parent::setUp();
		update_option( Settings::OPTION, array( 'on_upload' => false ) );
		$this->id = Attachments::create( 'photo.jpg' );
		AttachmentConverter::convert( $this->id );
		$this->go_to( home_url() );
	}

	private function plain( int $id, string $size = 'large' ): string {
		remove_filter( 'wp_get_attachment_image', array( Rewriter::class, 'filter_attachment_image' ), 10 );
		$html = wp_get_attachment_image( $id, $size );
		add_filter( 'wp_get_attachment_image', array( Rewriter::class, 'filter_attachment_image' ), 10, 2 );
		return $html;
	}

	private function widths( string $srcset ): array {
		preg_match_all( '/\s(\d+)w/', $srcset, $m );
		return $m[1];
	}

	public function test_attachment_image_is_wrapped() {
		$html = wp_get_attachment_image( $this->id, 'large' );
		$this->assertSame( 1, substr_count( $html, '<picture>' ) );
		$this->assertTrue( strpos( $html, 'image/avif' ) < strpos( $html, 'image/webp' ) );
		$plain = $this->plain( $this->id );
		$this->assertStringContainsString( $plain, $html );
		preg_match( '/srcset="([^"]+)"/', $plain, $img );
		preg_match_all( '/<source type="image\/(\w+)" srcset="([^"]+)" sizes="([^"]+)"/', $html, $m, PREG_SET_ORDER );
		$this->assertCount( 2, $m );
		foreach ( $m as $source ) {
			$this->assertSame( $this->widths( $img[1] ), $this->widths( $source[2] ) );
			$this->assertMatchesRegularExpression( '/\.' . $source[1] . ' \d+w/', $source[2] );
		}
	}

	public function test_content_image_is_wrapped() {
		$img  = str_replace( '<img ', '<img class="wp-image-' . $this->id . '" ', $this->plain( $this->id ) );
		$html = apply_filters( 'the_content', '<figure class="wp-block-image">' . $img . '</figure>' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		$this->assertSame( 1, substr_count( $html, '<picture>' ) );
		$this->assertStringContainsString( 'image/webp', $html );
	}

	public function test_attributes_are_kept() {
		$html = wp_get_attachment_image(
			$this->id,
			'large',
			false,
			array(
				'class'     => 'a b',
				'data-zoom' => '1',
			)
		);
		$this->assertStringContainsString( 'class="a b"', $html );
		$this->assertStringContainsString( 'data-zoom="1"', $html );
		$this->assertStringContainsString( 'width=', $html );
		$this->assertStringContainsString( 'loading=', $html );
	}

	public function test_no_record_is_unchanged() {
		$other = Attachments::create( 'photo.jpg' );
		$this->assertSame( $this->plain( $other ), wp_get_attachment_image( $other, 'large' ) );
	}

	public function test_webp_only_sizes() {
		$record = Record::get( $this->id );
		foreach ( $record['sizes'] as $key => $data ) {
			unset( $record['sizes'][ $key ]['copies']['avif'] );
		}
		Record::save( $this->id, $record );
		$html = wp_get_attachment_image( $this->id, 'large' );
		$this->assertStringNotContainsString( 'image/avif', $html );
		$this->assertStringContainsString( 'image/webp', $html );
	}

	public function test_existing_picture_is_not_wrapped_again() {
		$img     = str_replace( '<img ', '<img class="wp-image-' . $this->id . '" ', $this->plain( $this->id ) );
		$content = '<picture><source srcset="x.webp" type="image/webp">' . $img . '</picture>';
		$html    = apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		$this->assertSame( 1, substr_count( $html, '<picture' ) );
	}

	public function test_skip_filter() {
		add_filter( 'perfconv_skip_rewrite', '__return_true' );
		$this->assertSame( $this->plain( $this->id ), wp_get_attachment_image( $this->id, 'large' ) );
	}

	public function test_admin_is_unchanged() {
		set_current_screen( 'edit-post' );
		$this->assertSame( $this->plain( $this->id ), wp_get_attachment_image( $this->id, 'large' ) );
	}

	public function test_no_extra_queries() {
		global $wpdb;
		wp_get_attachment_image( $this->id, 'large' );
		$with = $wpdb->num_queries;
		wp_get_attachment_image( $this->id, 'large' );
		$with = $wpdb->num_queries - $with;
		remove_filter( 'wp_get_attachment_image', array( Rewriter::class, 'filter_attachment_image' ), 10 );
		$before = $wpdb->num_queries;
		wp_get_attachment_image( $this->id, 'large' );
		$without = $wpdb->num_queries - $before;
		$this->assertSame( $without, $with );
	}
}
