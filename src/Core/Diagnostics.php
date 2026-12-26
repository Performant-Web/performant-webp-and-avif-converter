<?php
/**
 * Copy diagnostics: sections in, plain text out (CORE C8).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Core;

/**
 * Turns sections of label/value facts into one plain-text block, or into Site Health → Info fields.
 * Nothing is sent anywhere; the owner copies the text.
 */
final class Diagnostics {

	/**
	 * The block as plain text.
	 *
	 * @param array<string, array<string, string>> $sections Section title => label => value.
	 */
	public static function text( array $sections ): string {
		$out = array();
		foreach ( $sections as $title => $facts ) {
			$out[] = '== ' . $title . ' ==';
			foreach ( $facts as $label => $value ) {
				$out[] = $label . ': ' . $value;
			}
			$out[] = '';
		}
		return rtrim( implode( "\n", $out ) ) . "\n";
	}

	/**
	 * Adds one section to Site Health → Info, with the sections' facts as fields.
	 *
	 * @param array<string, mixed>                 $info     The debug_information array.
	 * @param string                               $slug     Section key.
	 * @param string                               $label    Section label.
	 * @param array<string, array<string, string>> $sections Same input as text().
	 * @return array<string, mixed>
	 */
	public static function debug_information( array $info, string $slug, string $label, array $sections ): array {
		$fields = array();
		foreach ( $sections as $title => $facts ) {
			foreach ( $facts as $name => $value ) {
				$key            = sanitize_key( $title . '_' . $name );
				$fields[ $key ] = array(
					'label' => $title . ': ' . $name,
					'value' => $value,
				);
			}
		}
		$info[ $slug ] = array(
			'label'  => $label,
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * Shortens absolute paths: the uploads folder and the WordPress folder become relative.
	 *
	 * @param string $text Any text.
	 */
	public static function shorten_paths( string $text ): string {
		$uploads = wp_get_upload_dir();
		$bases   = array_filter( array( $uploads['basedir'], untrailingslashit( ABSPATH ) ) );
		foreach ( $bases as $base ) {
			$text = str_replace( trailingslashit( $base ), '', $text );
			$text = str_replace( $base, '.', $text );
		}
		return $text;
	}
}
