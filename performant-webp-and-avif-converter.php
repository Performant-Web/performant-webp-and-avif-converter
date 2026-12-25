<?php
/**
 * Plugin Name:       Performant WebP and AVIF Converter
 * Description:       Makes WebP and AVIF copies of your images on your own server. No account, no credits. Your originals are never changed or deleted.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-webp-and-avif-converter
 *
 * @package Performant\ImageConversion
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFCONV_VERSION', '0.1.0' );
define( 'PERFCONV_FILE', __FILE__ );
define( 'PERFCONV_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\ImageConversion\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\ImageConversion\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\ImageConversion\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( __FILE__, array( Performant\ImageConversion\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Performant\ImageConversion\Lifecycle::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Performant\ImageConversion\Plugin::class, 'boot' ) );
