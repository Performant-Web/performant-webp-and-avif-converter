<?php
/**
 * Rewriter: wraps images that have converted copies in <picture> (SPEC F5, §9 Serving).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Serve;

use Performant\ImageConversion\Store\Record;
use WP_HTML_Tag_Processor;

/**
 * Adds AVIF and WebP <source> elements before the original <img>, which is kept byte for byte.
 * Reads post meta only (primed by core): no query and no disk read (SPEC §10).
 */
final class Rewriter {

	/**
	 * Formats in the order the browser should try them.
	 *
	 * @var string[]
	 */
	const FORMATS = array( 'avif', 'webp' );

	/**
	 * The src of every image already inside a <picture> in this request.
	 *
	 * @var array<string, bool>
	 */
	private static array $in_picture = array();

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_filter( 'wp_content_img_tag', array( self::class, 'filter_content_img' ), 10, 3 );
		add_filter( 'wp_get_attachment_image', array( self::class, 'filter_attachment_image' ), 10, 2 );
		foreach ( array( 'the_content', 'the_excerpt', 'widget_text_content', 'widget_block_content' ) as $hook ) {
			// After do_shortcode (11, added earlier), so shortcode output is seen.
			add_filter( $hook, array( self::class, 'scan_pictures' ), 11 );
		}
	}

	/**
	 * Remembers images the owner or another plugin already put in a <picture>. Returns the content unchanged.
	 *
	 * @param mixed $content The content.
	 * @return mixed
	 */
	public static function scan_pictures( $content ) {
		if ( ! is_string( $content ) || false === stripos( $content, '<picture' ) ) {
			return $content;
		}
		if ( preg_match_all( '#<picture\b.*?</picture>#is', $content, $blocks ) ) {
			foreach ( $blocks[0] as $block ) {
				$tags = new WP_HTML_Tag_Processor( $block );
				while ( $tags->next_tag( 'img' ) ) {
					$src = $tags->get_attribute( 'src' );
					if ( is_string( $src ) && '' !== $src ) {
						self::$in_picture[ $src ] = true;
					}
				}
			}
		}
		return $content;
	}

	/**
	 * The wp_content_img_tag filter.
	 *
	 * @param mixed  $html          The <img> tag.
	 * @param string $context Core's context.
	 * @param int    $attachment_id Attachment ID, 0 when unknown.
	 * @return mixed
	 */
	public static function filter_content_img( $html, $context = '', $attachment_id = 0 ) {
		return self::rewrite( $html, (int) $attachment_id, (string) $context );
	}

	/**
	 * The wp_get_attachment_image filter.
	 *
	 * @param mixed $html          The <img> tag.
	 * @param int   $attachment_id Attachment ID.
	 * @return mixed
	 */
	public static function filter_attachment_image( $html, $attachment_id = 0 ) {
		return self::rewrite( $html, (int) $attachment_id, 'attachment_image' );
	}

	/**
	 * Wraps one <img> when it has copies. Anything doubtful comes back unchanged (SPEC §6.5).
	 *
	 * @param mixed  $html    The markup.
	 * @param int    $id      Attachment ID.
	 * @param string $context Context passed to perfconv_skip_rewrite.
	 * @return mixed
	 */
	private static function rewrite( $html, int $id, string $context ) {
		if ( ! is_string( $html ) || $id < 1 || 0 !== strpos( ltrim( $html ), '<img' ) || ! Scope::is_public_render() ) {
			return $html;
		}
		$files = self::files_with_copies( $id );
		if ( ! $files ) {
			return $html;
		}
		/**
		 * Return true to leave an image's markup unchanged.
		 *
		 * @param bool   $skip    Whether to skip.
		 * @param int    $id      Attachment ID.
		 * @param string $html    The <img> markup.
		 * @param string $context Core's context, or 'attachment_image'.
		 */
		if ( apply_filters( 'perfconv_skip_rewrite', false, $id, $html, $context ) ) {
			return $html;
		}

		$tags = new WP_HTML_Tag_Processor( $html );
		if ( ! $tags->next_tag( 'img' ) ) {
			return $html;
		}
		$src = $tags->get_attribute( 'src' );
		if ( ! is_string( $src ) || isset( self::$in_picture[ $src ] ) ) {
			return $html;
		}
		$srcset = $tags->get_attribute( 'srcset' );
		$sizes  = $tags->get_attribute( 'sizes' );

		$sources = '';
		foreach ( self::FORMATS as $format ) {
			$set = is_string( $srcset ) && '' !== $srcset
				? self::srcset_for( $srcset, $format, $files )
				: self::single_for( $src, $format, $files );
			if ( '' === $set ) {
				continue;
			}
			$sources .= '<source type="image/' . $format . '" srcset="' . esc_attr( $set ) . '"';
			if ( is_string( $sizes ) && '' !== $sizes ) {
				$sources .= ' sizes="' . esc_attr( $sizes ) . '"';
			}
			$sources .= '>';
		}
		if ( '' === $sources ) {
			return $html;
		}
		// Not recorded here: the same image may appear twice on a page and each occurrence needs its own <picture>.
		// Owner-written pictures are recorded by scan_pictures, which runs before core tags images.
		return '<picture>' . $sources . $html . '</picture>';
	}

	/**
	 * Source file basename => formats that have a copy.
	 *
	 * @param int $id Attachment ID.
	 * @return array<string, array<string, bool>>
	 */
	private static function files_with_copies( int $id ): array {
		$record = Record::get( $id );
		$out    = array();
		if ( null === $record || ! is_array( $record['sizes'] ?? null ) ) {
			return $out;
		}
		foreach ( $record['sizes'] as $data ) {
			if ( empty( $data['file'] ) || ! is_array( $data['copies'] ?? null ) ) {
				continue;
			}
			foreach ( $data['copies'] as $format => $copy ) {
				if ( ! empty( $copy['file'] ) ) {
					$out[ basename( (string) $data['file'] ) ][ (string) $format ] = true;
				}
			}
		}
		return $out;
	}

	/**
	 * Candidates of the <img>'s srcset that have a copy in this format, with their widths.
	 *
	 * @param string                             $srcset The <img>'s srcset.
	 * @param string                             $format Format.
	 * @param array<string, array<string, bool>> $files  Files with copies.
	 * @return string
	 */
	private static function srcset_for( string $srcset, string $format, array $files ): string {
		$out = array();
		foreach ( explode( ',', $srcset ) as $candidate ) {
			if ( ! preg_match( '/^\s*(\S+)\s+(\d+w)\s*$/', $candidate, $m ) ) {
				continue;
			}
			if ( self::has_copy( $m[1], $format, $files ) ) {
				$out[] = esc_url( $m[1] . '.' . $format ) . ' ' . $m[2];
			}
		}
		return implode( ', ', $out );
	}

	/**
	 * The srcset for an <img> with only a src.
	 *
	 * @param string                             $src    The src.
	 * @param string                             $format Format.
	 * @param array<string, array<string, bool>> $files  Files with copies.
	 * @return string
	 */
	private static function single_for( string $src, string $format, array $files ): string {
		return self::has_copy( $src, $format, $files ) ? esc_url( $src . '.' . $format ) : '';
	}

	/**
	 * Whether the file a URL points to has a copy in the format.
	 *
	 * @param string                             $url    URL.
	 * @param string                             $format Format.
	 * @param array<string, array<string, bool>> $files  Files with copies.
	 * @return bool
	 */
	private static function has_copy( string $url, string $format, array $files ): bool {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path || false !== strpbrk( $url, '?#' ) ) {
			return false;
		}
		return isset( $files[ basename( $path ) ][ $format ] );
	}
}
