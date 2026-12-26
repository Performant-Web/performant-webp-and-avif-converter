import path from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// The main flow of the screen (SPEC §9): convert all, see the skipped list, a refused setting.
const IMAGES = path.join( __dirname, '../fixtures/images' );

test.describe( 'WebP and AVIF screen', () => {
	test( 'converts the library and lists the animated image as skipped', async ( { admin, page, requestUtils } ) => {
		await requestUtils.deleteAllMedia();
		await requestUtils.uploadMedia( path.join( IMAGES, 'photo.jpg' ) );
		await requestUtils.uploadMedia( path.join( IMAGES, 'animated.gif' ) );

		await admin.visitAdminPage( 'upload.php', 'page=performant-webp-and-avif-converter' );
		await page.getByRole( 'button', { name: 'Convert all' } ).click();
		await expect( page.locator( '#perfconv-progress' ) ).toContainText( '0 left', { timeout: 120_000 } );

		const skipped = page.locator( '#perfconv-skipped' );
		await expect( skipped.getByRole( 'heading', { name: /Animated image/ } ) ).toBeVisible();
		await expect( skipped.getByRole( 'link', { name: 'animated' } ) ).toBeVisible();
	} );

	test( 'a quality of 0 is refused with the route\'s message', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'upload.php', 'page=performant-webp-and-avif-converter' );
		await page.getByLabel( 'WebP quality' ).fill( '0' );
		await page.getByRole( 'button', { name: 'Save settings' } ).click();
		await expect( page.getByText( 'Quality must be a whole number from 1 to 100.' ) ).toBeVisible();
	} );
} );
