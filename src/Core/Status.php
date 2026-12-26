<?php
/**
 * The status header: green, amber or red, with cause and fix (CORE C3).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Core;

use Performant\ImageConversion\Batch\SkipLog;

/**
 * Decides the state from the checks and prints it as text plus a colour, never colour alone.
 */
final class Status {

	private const PROBLEM_REASONS = array( 'error', 'write_failed', 'missing_file' );

	/**
	 * The state, cause and fix for the given checks.
	 *
	 * @param array<string, mixed> $checks 'probe' (a Probe::result()) and 'skips' (SkipLog::counts()).
	 * @return array{state: string, label: string, cause: string, fix: string}
	 */
	public static function state( array $checks ): array {
		$probe = (array) ( $checks['probe'] ?? array() );
		$skips = (array) ( $checks['skips'] ?? array() );

		if ( empty( $probe['webp'] ) && empty( $probe['avif'] ) ) {
			return array(
				'state' => 'red',
				'label' => __( 'Not working', 'performant-webp-and-avif-converter' ),
				'cause' => self::first_cause( $probe ),
				'fix'   => __( 'Ask your host to enable Imagick or GD with WebP support.', 'performant-webp-and-avif-converter' ),
			);
		}

		$problems = 0;
		foreach ( self::PROBLEM_REASONS as $reason ) {
			$problems += (int) ( $skips[ $reason ] ?? 0 );
		}
		if ( $problems > 0 ) {
			return array(
				'state' => 'amber',
				'label' => __( 'Needs a look', 'performant-webp-and-avif-converter' ),
				/* translators: %d: number of images */
				'cause' => sprintf( _n( '%d image could not be converted.', '%d images could not be converted.', $problems, 'performant-webp-and-avif-converter' ), $problems ),
				'fix'   => __( 'See Skipped below.', 'performant-webp-and-avif-converter' ),
			);
		}

		return array(
			'state' => 'green',
			'label' => __( 'Working', 'performant-webp-and-avif-converter' ),
			'cause' => '',
			'fix'   => '',
		);
	}

	/**
	 * The probe's cause for the first format that failed.
	 *
	 * @param array<string, mixed> $probe A Probe::result().
	 */
	private static function first_cause( array $probe ): string {
		$causes = array_values( array_filter( (array) ( $probe['causes'] ?? array() ) ) );
		return isset( $causes[0] ) ? (string) $causes[0] : __( 'This server cannot make WebP or AVIF.', 'performant-webp-and-avif-converter' );
	}

	/**
	 * The header as HTML.
	 *
	 * @param array<string, mixed> $checks See state().
	 */
	public static function header( array $checks ): string {
		$s     = self::state( $checks );
		$class = array(
			'green' => 'notice-success',
			'amber' => 'notice-warning',
			'red'   => 'notice-error',
		)[ $s['state'] ];
		$icon  = array(
			'green' => '✔',
			'amber' => '⚠',
			'red'   => '✖',
		)[ $s['state'] ];

		$html = '<div class="notice inline ' . esc_attr( $class ) . '" id="perfconv-status" data-state="' . esc_attr( $s['state'] ) . '"><p><strong>'
			. esc_html( $icon . ' ' . $s['label'] ) . '</strong>';
		if ( '' !== $s['cause'] ) {
			$html .= ' ' . esc_html( $s['cause'] ) . ' ' . esc_html( $s['fix'] )
				. ' <a href="' . esc_url( SkipLog::LEARN_MORE ) . '" target="_blank" rel="noopener">' . esc_html__( 'Learn more', 'performant-webp-and-avif-converter' ) . '</a>';
		}
		return $html . '</p></div>';
	}
}
