<?php
/**
 * Covers Serve\Rewriter on a whole page: query budget, no disk reads, classic content, widgets and galleries (SPEC F5, §10, §12, §15.6).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Tests;

use Performant\ImageConversion\Convert\AttachmentConverter;
use Performant\ImageConversion\Serve\Rewriter;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Tests\Lab\Attachments;
use WP_UnitTestCase;

/**
 * A page with twenty converted images, rendered the way a visitor gets it.
 */
class RewriterPageTest extends WP_UnitTestCase {

	/**
	 * Attachment IDs, twenty of them, each converted.
	 *
	 * @var int[]
	 */
	private array $ids = array();

	/**
	 * The converted attachments, made once for the whole class: converting twenty images is the slow part, so it must not repeat per test.
	 *
	 * @var int[]
	 */
	private static array $shared_ids = array();

	/**
	 * The post whose content holds the images.
	 *
	 * @var int
	 */
	private int $post_id;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		update_option( Settings::OPTION, array( 'on_upload' => false ) );
		for ( $i = 0; $i < 20; $i++ ) {
			$id = Attachments::create( 'photo.jpg' );
			AttachmentConverter::convert( $id );
			self::$shared_ids[] = $id;
		}
	}

	public static function tear_down_after_class(): void {
		foreach ( self::$shared_ids as $id ) {
			wp_delete_attachment( $id, true );
		}
		self::$shared_ids = array();
		delete_option( Settings::OPTION );
		parent::tear_down_after_class();
	}

	protected function setUp(): void {
		parent::setUp();
		// A hang fails this test after a minute instead of running out the whole job.
		set_time_limit( 60 );
		update_option( Settings::OPTION, array( 'on_upload' => false ) );
		$this->ids     = self::$shared_ids;
		$this->post_id = self::factory()->post->create( array( 'post_content' => $this->page_content() ) );
		// The featured image is also an image in the content: each occurrence must be wrapped.
		set_post_thumbnail( $this->post_id, $this->ids[19] );
		$this->go_to( get_permalink( $this->post_id ) );
	}

	/**
	 * Ten classic <img> tags and ten Image blocks, one image each, all with core's wp-image-<id> class.
	 */
	private function page_content(): string {
		$out = '';
		for ( $i = 0; $i < 10; $i++ ) {
			$id = $this->ids[ $i ];

			$url = wp_get_attachment_image_url( $id, 'large' );

			$out .= '<p><img class="wp-image-' . $id . '" src="' . $url . '" alt="" /></p>';

			$block = $this->ids[ 10 + $i ];
			$url   = wp_get_attachment_image_url( $block, 'large' );
			$out  .= '<!-- wp:image {"id":' . $block . '} --><figure class="wp-block-image"><img src="' . $url . '" alt="" class="wp-image-' . $block . '"/></figure><!-- /wp:image -->';
		}
		return $out;
	}

	/**
	 * The rendered page: the content, then the featured image.
	 */
	private function render(): string {
		$content = apply_filters( 'the_content', get_post( $this->post_id )->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		return $content . get_the_post_thumbnail( $this->post_id, 'large' );
	}

	/**
	 * Adds or removes the plugin's rewrite filters, the way the plugin registers them.
	 *
	 * @param bool $on True to add them back, false to remove them.
	 */
	private function set_rewriter( bool $on ): void {
		if ( $on ) {
			Rewriter::register();
			return;
		}
		remove_filter( 'wp_content_img_tag', array( Rewriter::class, 'filter_content_img' ), 10 );
		remove_filter( 'wp_get_attachment_image', array( Rewriter::class, 'filter_attachment_image' ), 10 );
		foreach ( array( 'the_content', 'the_excerpt', 'widget_text_content', 'widget_block_content' ) as $hook ) {
			remove_filter( $hook, array( Rewriter::class, 'scan_pictures' ), 11 );
		}
	}

	/**
	 * Count of <img> tags, and of those that sit directly inside a <picture>.
	 *
	 * @param string $html The markup.
	 * @return int[] Total images, images inside a picture.
	 */
	private function picture_counts( string $html ): array {
		preg_match_all( '#<img\b[^>]*>#i', $html, $imgs );
		preg_match_all( '#<picture>(?:(?!</picture>).)*?<img\b#is', $html, $wrapped );
		return array( count( $imgs[0] ), count( $wrapped[0] ) );
	}

	public function test_every_image_on_the_page_is_inside_exactly_one_picture() {
		$html                    = $this->render();
		list( $total, $wrapped ) = $this->picture_counts( $html );
		$this->assertSame( 21, $total );
		$this->assertSame( 21, $wrapped );
		$this->assertSame( 21, substr_count( $html, '<picture>' ) );
	}

	public function test_query_count_is_equal_with_and_without_the_rewriter() {
		global $wpdb;
		$this->render(); // Warm the meta cache once, as the first visitor's request would.

		$before = $wpdb->num_queries;
		$this->render();
		$with = $wpdb->num_queries - $before;

		$this->set_rewriter( false );

		$before = $wpdb->num_queries;
		$this->render();
		$without = $wpdb->num_queries - $before;
		$this->set_rewriter( true );

		$this->assertSame( $without, $with );
	}

	public function test_render_does_not_touch_disk_and_is_identical_without_copies() {
		$html   = $this->render();
		$moved  = array();
		$folder = sys_get_temp_dir() . '/perfconv-copies-' . uniqid();
		wp_mkdir_p( $folder );
		foreach ( $this->ids as $id ) {
			$dir = dirname( (string) get_attached_file( $id ) );
			foreach ( array( 'webp', 'avif' ) as $ext ) {
				$copies = glob( $dir . '/*.' . $ext );
				foreach ( false === $copies ? array() : $copies as $copy ) {
					$target = $folder . '/' . basename( $copy );
					// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Moves a test's copy files out of the way and back.
					rename( $copy, $target );
					$moved[ $copy ] = $target;
				}
			}
		}
		try {
			$this->assertNotEmpty( $moved, 'The copy files were not found, so the test proves nothing.' );
			$without_files = $this->render();
		} finally {
			foreach ( $moved as $original => $target ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Moves the copy files back.
				rename( $target, $original );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Our own temporary folder.
			rmdir( $folder );
		}
		$this->assertSame( $html, $without_files );
	}

	public function test_classic_content_text_widget_custom_html_and_gallery() {
		$img = '<img class="wp-image-' . $this->ids[0] . '" src="' . wp_get_attachment_image_url( $this->ids[0], 'large' ) . '" alt="" />';

		$content = apply_filters( 'the_content', $img ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		$this->assertSame( 1, substr_count( $content, '<picture>' ), 'Classic content image' );

		// Core runs the img tag filter on these widget filters, so the image is wrapped (SPEC §15.6).
		$text = apply_filters( 'widget_text_content', $img ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		$this->assertSame( 1, substr_count( $text, '<picture>' ), 'Text widget image' );

		// The Custom HTML widget's filter does not run the img tag filter, so its image stays as written (SPEC §15.6).
		$custom = apply_filters( 'widget_custom_html_content', $img ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		$this->assertSame( 0, substr_count( $custom, '<picture' ), 'Custom HTML widget image is unchanged' );

		$gallery = do_shortcode( '[gallery ids="' . $this->ids[1] . ',' . $this->ids[2] . '"]' );

		list( $total, $wrapped ) = $this->picture_counts( $gallery );
		$this->assertGreaterThan( 0, $total, 'Gallery renders images' );
		$this->assertSame( $total, $wrapped, 'Gallery images are all wrapped' );
	}
}
