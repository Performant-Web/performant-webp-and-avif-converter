<?php
/**
 * "Remove converted files" for one attachment: the Media Library row and the attachment's own screen (SPEC F6, §9 component 19).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Admin;

use Performant\ImageConversion\Store\Record;

/**
 * Both links build their URL here, so they always go to the same removal on the main screen.
 */
final class AttachmentLinks {

	/**
	 * How each format is written on screen.
	 */
	private const LABELS = array(
		'webp' => 'WebP',
		'avif' => 'AVIF',
	);

	/**
	 * Hooks the Media Library row action and the attachment's own field.
	 */
	public static function register(): void {
		add_filter( 'media_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( self::class, 'fields' ), 10, 2 );
	}

	/**
	 * Adds "Remove converted files" for an attachment that has copies.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_Post              $post    The attachment.
	 * @return array<string, string>
	 */
	public static function row_actions( $actions, $post ) {
		$url = self::remove_url( $post );
		if ( null === $url ) {
			return $actions;
		}
		$actions['perfconv_remove'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Remove converted files', 'performant-webp-and-avif-converter' ) . '</a>';
		return $actions;
	}

	/**
	 * Adds a read-only "WebP and AVIF" field to the attachment's edit screen and the grid's details modal.
	 *
	 * @param array<string, array<string, mixed>> $fields Fields to edit.
	 * @param \WP_Post                            $post   The attachment.
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields( $fields, $post ) {
		$url = self::remove_url( $post );
		if ( null === $url ) {
			return $fields;
		}
		$fields['perfconv_webp_avif'] = array(
			'label' => __( 'WebP and AVIF', 'performant-webp-and-avif-converter' ),
			'input' => 'html',
			'html'  => '<p>' . esc_html( self::summary( (int) $post->ID ) ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Remove converted files', 'performant-webp-and-avif-converter' ) . '</a></p>',
		);
		return $fields;
	}

	/**
	 * The URL of the removal on the main screen, or null when this user may not remove, or nothing was converted.
	 *
	 * @param \WP_Post $post The attachment.
	 */
	private static function remove_url( $post ): ?string {
		if ( ! current_user_can( 'manage_options' ) || null === Record::get( (int) $post->ID ) ) {
			return null;
		}
		return add_query_arg(
			array(
				'page'   => Screen::SLUG,
				'remove' => (int) $post->ID,
			),
			admin_url( 'upload.php' )
		);
	}

	/**
	 * For example "WebP, AVIF: 7 files", from the record.
	 *
	 * @param int $id Attachment ID.
	 */
	private static function summary( int $id ): string {
		$formats = array();
		$files   = 0;
		foreach ( Record::copies( $id ) as $copies ) {
			foreach ( array_keys( $copies ) as $format ) {
				$formats[ $format ] = self::LABELS[ $format ] ?? strtoupper( (string) $format );
			}
			$files += count( $copies );
		}
		if ( 0 === $files ) {
			return '';
		}
		return sprintf(
			/* translators: 1: formats, such as "WebP, AVIF"; 2: number of files. */
			__( '%1$s: %2$s', 'performant-webp-and-avif-converter' ),
			implode( ', ', $formats ),
			sprintf(
				/* translators: %d: number of converted files. */
				_n( '%d file', '%d files', $files, 'performant-webp-and-avif-converter' ),
				$files
			)
		);
	}
}
