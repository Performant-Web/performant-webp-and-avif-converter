<?php
/**
 * The WP_CLI\Utils\format_items double.
 *
 * @package Performant\ImageConversion
 */

namespace WP_CLI\Utils; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Must match the real function.

use Performant\ImageConversion\Tests\Lab\WpCli;

/**
 * Records the rows a command would print.
 *
 * @param string                           $format Format.
 * @param array<int, array<string, mixed>> $items  Items.
 * @param string[]                         $fields Fields.
 */
function format_items( $format, $items, $fields ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
	WpCli::format_items( $items );
}
