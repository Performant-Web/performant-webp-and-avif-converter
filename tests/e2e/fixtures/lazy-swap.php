<?php
/**
 * Test-only: does what common lazy-load plugins do, for tests/e2e/serve.spec.ts. It moves the inner
 * <img>'s src and srcset to data-src and data-srcset, and a small inline script puts them back when the
 * image enters the viewport. Copied into the tests site's mu-plugins by the spec, removed after it.
 *
 * @package Performant\ImageConversion
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.EnqueueResourceParameters -- a test-only fixture.

add_filter(
	'the_content',
	static function ( string $html ): string {
		return (string) preg_replace_callback(
			'/<img\b[^>]*>/i',
			static function ( array $match ): string {
				return (string) preg_replace( '/\s(src|srcset)=/i', ' data-$1=', $match[0] );
			},
			$html
		);
	},
	9999
);

add_action(
	'wp_footer',
	static function (): void {
		echo '<script>(function(){var o=new IntersectionObserver(function(e){e.forEach(function(x){if(!x.isIntersecting){return;}var i=x.target;'
			. 'if(i.dataset.srcset){i.srcset=i.dataset.srcset;}if(i.dataset.src){i.src=i.dataset.src;}o.unobserve(i);});});'
			. 'document.querySelectorAll("img[data-src]").forEach(function(i){o.observe(i);});})();</script>';
	},
	100
);
