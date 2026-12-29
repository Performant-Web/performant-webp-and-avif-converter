<?php
/**
 * Signatures of the WP-CLI parts we call, for PHPStan only (WP-CLI is not a dependency).
 *
 * @package Performant\ImageConversion
 */

// phpcs:disable

namespace {
	class WP_CLI {
		/** @param string $name @param mixed $callable */
		public static function add_command( $name, $callable ) {}
		/** @param string $message */
		public static function log( $message ) {}
		/** @param string $message */
		public static function success( $message ) {}
		/** @param string $message @return never */
		public static function error( $message ) {}
		/** @param string $question @param array<string,mixed> $assoc_args */
		public static function confirm( $question, $assoc_args = array() ) {}
	}
}

namespace WP_CLI\Utils {
	/** @param string $format @param array<int,array<string,mixed>> $items @param string[] $fields */
	function format_items( $format, $items, $fields ) {}
}
