<?php
/**
 * The one screen: Media → WebP and AVIF (SPEC §9, component 14).
 *
 * @package Performant\ImageConversion
 */

namespace Performant\ImageConversion\Admin;

use Performant\ImageConversion\Batch\SkipLog;
use Performant\ImageConversion\Capability\Probe;
use Performant\ImageConversion\Core\DiagnosticFacts;
use Performant\ImageConversion\Core\Diagnostics;
use Performant\ImageConversion\Core\Rest;
use Performant\ImageConversion\Core\Status;
use Performant\ImageConversion\Settings;
use Performant\ImageConversion\Store\Record;

/**
 * Prints the sections; assets/js/screen.js fills in progress and the skipped list through the REST routes.
 */
final class Screen {

	public const SLUG = 'performant-webp-and-avif-converter';

	/**
	 * The page's hook suffix, once added.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Hooks the menu, the script and the Media Library row action.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'media_row_actions', array( self::class, 'row_actions' ), 10, 2 );
	}

	/**
	 * Adds the submenu under Media.
	 */
	public static function menu(): void {
		self::$hook = (string) add_media_page(
			__( 'WebP and AVIF', 'performant-webp-and-avif-converter' ),
			__( 'WebP and AVIF', 'performant-webp-and-avif-converter' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Loads the script on our page only.
	 *
	 * @param string $hook Current page's hook suffix.
	 */
	public static function enqueue( $hook ): void {
		if ( '' === self::$hook || self::$hook !== $hook ) {
			return;
		}
		wp_enqueue_script( 'perfconv-screen', plugins_url( 'assets/js/screen.js', PERFCONV_FILE ), array( 'wp-api-fetch', 'wp-i18n' ), PERFCONV_VERSION, true );
		wp_localize_script(
			'perfconv-screen',
			'perfconvScreen',
			array(
				'namespace' => Rest::NAMESPACE,
				'learn'     => SkipLog::LEARN_MORE,
				'removeId'  => self::remove_id(),
			)
		);
	}

	/**
	 * Adds "Remove converted files" for an attachment that has copies.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_Post              $post    The attachment.
	 * @return array<string, string>
	 */
	public static function row_actions( $actions, $post ) {
		if ( ! current_user_can( 'manage_options' ) || null === Record::get( (int) $post->ID ) ) {
			return $actions;
		}
		$url                        = add_query_arg(
			array(
				'page'   => self::SLUG,
				'remove' => (int) $post->ID,
			),
			admin_url( 'upload.php' )
		);
		$actions['perfconv_remove'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Remove converted files', 'performant-webp-and-avif-converter' ) . '</a>';
		return $actions;
	}

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to see this page.', 'performant-webp-and-avif-converter' ), '', array( 'response' => 403 ) );
		}
		$probe    = Probe::result();
		$counts   = Record::counts();
		$settings = Settings::get();
		$none     = empty( $probe['webp'] ) && empty( $probe['avif'] );

		echo '<div class="wrap" id="perfconv-screen"><h1>' . esc_html__( 'WebP and AVIF', 'performant-webp-and-avif-converter' ) . '</h1>';
		$checks = array(
			'probe' => $probe,
			'skips' => SkipLog::counts(),
		);
		echo wp_kses_post( Status::header( $checks ) );
		self::server( $probe );
		self::convert( $counts, $settings, $none );
		self::one_image();
		self::skipped();
		self::remove_all();
		self::check();
		self::settings( $settings );
		self::not_covered();
		self::diagnostics();
		echo '</div>';
	}

	/**
	 * The "This server can make…" section.
	 *
	 * @param array<string, mixed> $probe Probe result.
	 */
	private static function server( array $probe ): void {
		echo '<h2>' . esc_html__( 'This server can make…', 'performant-webp-and-avif-converter' ) . '</h2><p id="perfconv-sentence">' . esc_html( Probe::sentence( $probe ) ) . '</p>';
		foreach ( (array) ( $probe['causes'] ?? array() ) as $format => $cause ) {
			echo '<p>' . esc_html( strtoupper( (string) $format ) . ': ' . $cause ) . '</p>';
		}
		echo '<p><button type="button" class="button" id="perfconv-probe">' . esc_html__( 'Test again', 'performant-webp-and-avif-converter' ) . '</button></p>';
	}

	/**
	 * The "Convert all" section.
	 *
	 * @param array<string, int>   $counts   Record::counts().
	 * @param array<string, mixed> $settings Settings.
	 * @param bool                 $none     Whether no format is possible.
	 */
	private static function convert( array $counts, array $settings, bool $none ): void {
		echo '<h2>' . esc_html__( 'Convert all', 'performant-webp-and-avif-converter' ) . '</h2>';
		if ( 0 === $counts['converted'] && 0 === $counts['skipped'] ) {
			echo '<p>' . esc_html__( 'Nothing converted yet.', 'performant-webp-and-avif-converter' ) . '</p>';
		}
		echo '<p><button type="button" class="button button-primary" id="perfconv-run"' . ( $none ? ' disabled' : '' ) . '>' . esc_html__( 'Convert all', 'performant-webp-and-avif-converter' ) . '</button> '
			. '<button type="button" class="button" id="perfconv-cancel" hidden>' . esc_html__( 'Cancel', 'performant-webp-and-avif-converter' ) . '</button></p>';
		echo '<p id="perfconv-progress" role="status" aria-live="polite"></p><p id="perfconv-error" role="alert"></p>';
		echo '<p>' . ( ! empty( $settings['on_upload'] )
			? esc_html__( 'New uploads are converted automatically.', 'performant-webp-and-avif-converter' )
			: esc_html__( 'New uploads are not converted.', 'performant-webp-and-avif-converter' ) ) . '</p>';
	}

	/**
	 * The one-image section, for a link from the Media Library.
	 */
	private static function one_image(): void {
		$id = self::remove_id();
		if ( 0 === $id ) {
			return;
		}
		echo '<h2>' . esc_html__( 'One image', 'performant-webp-and-avif-converter' ) . '</h2><p>' . wp_get_attachment_image( $id, 'thumbnail' ) . ' ' . esc_html( get_the_title( $id ) ) . '</p>'
			. '<p><button type="button" class="button" id="perfconv-remove-one" data-id="' . (int) $id . '">' . esc_html__( 'Remove converted files', 'performant-webp-and-avif-converter' ) . '</button> <span id="perfconv-remove-one-result" role="status"></span></p>';
	}

	/**
	 * The attachment ID in ?remove=, when it has a record.
	 */
	private static function remove_id(): int {
		// Reading a link's id to show one image; nothing is changed by it.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['remove'] ) ? absint( wp_unslash( $_GET['remove'] ) ) : 0;
		return ( $id > 0 && 'attachment' === get_post_type( $id ) ) ? $id : 0;
	}

	/**
	 * The skipped list; the script fills it.
	 */
	private static function skipped(): void {
		echo '<h2>' . esc_html__( 'Skipped', 'performant-webp-and-avif-converter' ) . '</h2><div id="perfconv-skipped"><p>' . esc_html__( 'Loading…', 'performant-webp-and-avif-converter' ) . '</p></div>';
	}

	/**
	 * The "Remove converted files" section.
	 */
	private static function remove_all(): void {
		echo '<h2>' . esc_html__( 'Remove converted files', 'performant-webp-and-avif-converter' ) . '</h2><p>' . esc_html__( 'Removes every WebP and AVIF copy this plugin made. The originals are not touched.', 'performant-webp-and-avif-converter' ) . '</p>'
			. '<p><button type="button" class="button" id="perfconv-remove-all">' . esc_html__( 'Remove all', 'performant-webp-and-avif-converter' ) . '</button></p><p id="perfconv-remove-progress" role="status"></p>';
	}

	/**
	 * The "Check converted files" section.
	 */
	private static function check(): void {
		echo '<h2>' . esc_html__( 'Check converted files', 'performant-webp-and-avif-converter' ) . '</h2>'
			. '<p><button type="button" class="button" id="perfconv-check">' . esc_html__( 'Check converted files', 'performant-webp-and-avif-converter' ) . '</button></p><p id="perfconv-check-progress" role="status"></p>';
	}

	/**
	 * The settings form; the script saves it.
	 *
	 * @param array<string, mixed> $s Settings.
	 */
	private static function settings( array $s ): void {
		echo '<h2>' . esc_html__( 'Settings', 'performant-webp-and-avif-converter' ) . '</h2><form id="perfconv-settings"><table class="form-table" role="presentation">';
		self::checkbox( 'on_upload', __( 'Convert on upload', 'performant-webp-and-avif-converter' ), ! empty( $s['on_upload'] ) );
		self::checkbox( 'formats.webp', __( 'Make WebP', 'performant-webp-and-avif-converter' ), ! empty( $s['formats']['webp'] ) );
		self::number( 'webp_quality', __( 'WebP quality', 'performant-webp-and-avif-converter' ), (int) $s['webp_quality'] );
		self::checkbox( 'formats.avif', __( 'Make AVIF', 'performant-webp-and-avif-converter' ), ! empty( $s['formats']['avif'] ) );
		self::number( 'avif_quality', __( 'AVIF quality', 'performant-webp-and-avif-converter' ), (int) $s['avif_quality'] );
		self::checkbox( 'keep_data', __( 'Keep data on uninstall', 'performant-webp-and-avif-converter' ), ! empty( $s['keep_data'] ) );
		echo '</table><p><button type="submit" class="button button-primary">' . esc_html__( 'Save settings', 'performant-webp-and-avif-converter' ) . '</button> <span id="perfconv-settings-result" role="status"></span></p></form>';
	}

	/**
	 * One checkbox row.
	 *
	 * @param string $name    Field name.
	 * @param string $label   Label.
	 * @param bool   $checked Whether ticked.
	 */
	private static function checkbox( string $name, string $label, bool $checked ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><input type="checkbox" name="' . esc_attr( $name ) . '" aria-label="' . esc_attr( $label ) . '"' . checked( $checked, true, false ) . '></td></tr>';
	}

	/**
	 * One quality row, with a place for the route's refusal.
	 *
	 * @param string $name  Field name.
	 * @param string $label Label.
	 * @param int    $value Current value.
	 */
	private static function number( string $name, string $label, int $value ): void {
		echo '<tr><th scope="row"><label for="perfconv-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><input type="number" id="perfconv-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . (int) $value . '" class="small-text">'
			. ' <span class="perfconv-field-error" data-for="' . esc_attr( $name ) . '" role="alert"></span></td></tr>';
	}

	/**
	 * The "Copy diagnostics" section. The block is built only on the &diagnostics=1 view, to keep the main screen's queries down.
	 */
	private static function diagnostics(): void {
		echo '<h2>' . esc_html__( 'Copy diagnostics', 'performant-webp-and-avif-converter' ) . '</h2>';
		// Reading a flag to show text; nothing is changed by it.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['diagnostics'] ) ) {
			$url = add_query_arg(
				array(
					'page'        => self::SLUG,
					'diagnostics' => 1,
				),
				admin_url( 'upload.php' )
			);
			echo '<p>' . esc_html__( 'Facts about this site to paste when you ask for help. Nothing is sent anywhere.', 'performant-webp-and-avif-converter' )
				. ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Show diagnostics', 'performant-webp-and-avif-converter' ) . '</a></p>';
			return;
		}
		echo '<p><textarea readonly id="perfconv-diagnostics" class="large-text code" rows="20">' . esc_textarea( Diagnostics::text( DiagnosticFacts::sections() ) ) . '</textarea></p>'
			. '<p><button type="button" class="button" id="perfconv-copy">' . esc_html__( 'Copy', 'performant-webp-and-avif-converter' ) . '</button> <span id="perfconv-copied" role="status" aria-live="polite"></span></p>';
	}

	/**
	 * The "Not covered" section (SPEC F5, §7). The same text is in the readme FAQ.
	 */
	private static function not_covered(): void {
		echo '<h2>' . esc_html__( 'Not covered', 'performant-webp-and-avif-converter' ) . '</h2><p>'
			. esc_html__( "These images stay as the originals: CSS background images; <img> tags that a theme or page builder prints without WordPress's image functions, and images in a Custom HTML widget; images hotlinked from other sites; images in custom fields.", 'performant-webp-and-avif-converter' ) . '</p>';
	}
}
