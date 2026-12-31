import path from 'node:path';
import { test, expect, type RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { lazySwap } from './utils/debug-log';

// SPEC F5 and §15.5: the converted image is served on a block theme with core's lightbox, in a
// WooCommerce gallery with zoom and lightbox (runs only with WOOCOMMERCE=on, never skips there), and with a lazy-load script that swaps src and srcset.
const PHOTO = path.join( __dirname, '../fixtures/images/photo.jpg' );

async function convertAll( page: Page ): Promise< void > {
	await page.goto( '/wp-admin/upload.php?page=performant-webp-and-avif-converter' );
	await page.getByRole( 'button', { name: 'Convert all' } ).click();
	await expect( page.locator( '#perfconv-progress' ) ).toContainText( '0 left', { timeout: 120_000 } );
}

async function publishImagePage( requestUtils: RequestUtils, attachment: { id: number; source_url: string } ): Promise< string > {
	const content = `<!-- wp:image {"id":${ attachment.id },"sizeSlug":"large","linkDestination":"none","lightbox":{"enabled":true}} -->
<figure class="wp-block-image size-large"><img src="${ attachment.source_url }" alt="Served photo" class="wp-image-${ attachment.id }"/></figure>
<!-- /wp:image -->`;
	const created = await requestUtils.createPage( { title: `Serve ${ Date.now() }`, content, status: 'publish' } );
	return created.link;
}

/** The picture's image is shown, and the browser fetched an AVIF for it. */
async function expectAvif( page: Page, selector: string ): Promise< void > {
	const img = page.locator( `${ selector } picture img` ).first();
	await img.scrollIntoViewIfNeeded();
	await expect( img ).toBeVisible();
	await expect.poll( () => img.evaluate( ( el: HTMLImageElement ) => el.naturalWidth ) ).toBeGreaterThan( 0 );
	const current = await img.evaluate( ( el: HTMLImageElement ) => el.currentSrc );
	const response = await page.request.get( current );
	expect( response.headers()[ 'content-type' ] ).toBe( 'image/avif' );
}

test.describe( 'Served images', () => {
	let attachment: { id: number; source_url: string };

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllMedia();
		attachment = await requestUtils.uploadMedia( PHOTO );
	} );

	test.beforeEach( async ( { page } ) => {
		await convertAll( page );
	} );

	test.afterEach( () => {
		lazySwap( 'off' );
	} );

	test( 'block theme: picture, AVIF and core lightbox', async ( { page, requestUtils } ) => {
		await page.goto( await publishImagePage( requestUtils, attachment ) );
		await expectAvif( page, '.wp-block-image' );
		await page.locator( '.wp-block-image img' ).first().click();
		await expect( page.locator( '.wp-lightbox-overlay.active' ) ).toBeVisible();
		await expect( page.locator( '.wp-lightbox-overlay.active img' ).first() ).toBeVisible();
	} );

	test( 'WooCommerce gallery: zoom and lightbox', async ( { page, requestUtils } ) => {
		const active = await requestUtils.rest( { path: '/wp/v2/plugins', params: { status: 'active' } } ) as { plugin: string }[];
		test.skip( ! active.some( ( p ) => p.plugin.startsWith( 'woocommerce/' ) ), 'WooCommerce is not active (bin/dev WOOCOMMERCE=on)' );

		const gallery = await requestUtils.uploadMedia( PHOTO );
		await convertAll( page );
		const product = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: `Product ${ Date.now() }`, status: 'publish', images: [ { id: attachment.id }, { id: gallery.id } ] },
		} ) as { permalink: string };
		await page.goto( product.permalink );
		await expectAvif( page, '.woocommerce-product-gallery__image' );
		await page.locator( '.woocommerce-product-gallery__image' ).first().hover();
		await expect( page.locator( '.zoomImg' ).first() ).toBeVisible();
		await page.locator( '.woocommerce-product-gallery__trigger' ).click();
		await expect( page.locator( '.pswp--open' ) ).toBeVisible();
	} );

	test( 'lazy-swap on: the image scrolled into view is visible', async ( { page, requestUtils } ) => {
		lazySwap( 'on' );
		await page.goto( await publishImagePage( requestUtils, attachment ) );
		await expectAvif( page, '.wp-block-image' );
	} );
} );
