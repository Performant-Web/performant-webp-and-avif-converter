import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { request as playwrightRequest, type APIRequestContext } from '@playwright/test';
import { securityProbe } from '../utils/debug-log';
import { submitLoginForm } from '../utils/login';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const NS = '/performant-image-conversion/v1';
// Our routes, with the verbs each answers (Routes::register, #53). Core also lists the namespace
// index (NS itself), which is public by design and has no callback of ours; it is not an entry point.
const REST: { path: string; method: 'GET' | 'POST'; data?: Record< string, unknown > }[] = [
	{ path: '/status', method: 'GET' },
	{ path: '/probe', method: 'POST' },
	{ path: '/run', method: 'POST' },
	{ path: '/run', method: 'GET' },
	{ path: '/run/cancel', method: 'POST' },
	{ path: '/skipped', method: 'GET' },
	{ path: '/remove', method: 'POST', data: { all: true } },
	{ path: '/check', method: 'POST' },
	{ path: '/settings', method: 'POST', data: { webp_quality: 33, avif_quality: 33 } },
];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

const probeUrl = ( nonceFor = '' ) =>
	'/wp-admin/admin-ajax.php?action=e2e_security_probe' + ( nonceFor ? `&nonce_for=${ nonceFor }` : '' );
const routeUrl = ( path: string ) => `/index.php?rest_route=${ NS }${ path }`;

/** One request to a route, as the given request context, with an optional X-WP-Nonce. Returns the status. */
async function call( ctx: APIRequestContext, route: ( typeof REST )[ number ], nonce?: string ): Promise< number > {
	const response = await ctx.fetch( routeUrl( route.path ), {
		method: route.method,
		headers: nonce === undefined ? {} : { 'X-WP-Nonce': nonce },
		data: route.data,
		failOnStatusCode: false,
	} );
	return response.status();
}

async function nonceFor( ctx: APIRequestContext, action: string ): Promise< string > {
	const response = await ctx.get( probeUrl( action ) );
	return ( ( await response.json() ) as Probe ).nonce;
}

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( probeUrl() );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		const expected = [ NS, ...REST.map( ( r ) => NS + r.path ) ];
		expect( [ ...found.rest ].sort(), 'REST routes of ours (add them to this spec)' ).toEqual( [ ...new Set( expected ) ].sort() );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'REST routes refuse anonymous users, subscribers and a missing or wrong nonce, and change nothing', async ( {
		page,
		browser,
		requestUtils,
		baseURL,
	} ) => {
		const login = 'perfconv-subscriber';
		const password = 'subscriber-password-1';
		const user = await requestUtils.createUser( { username: login, email: `${ login }@example.test`, password, roles: [ 'subscriber' ] } );
		const subscriber = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const anonymous = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		try {
			const subPage = await subscriber.newPage();
			await submitLoginForm( subPage, login, password );

			const adminNonce = await nonceFor( page.request, 'wp_rest' );
			const subscriberNonce = await nonceFor( subscriber.request, 'wp_rest' );
			const state = async () => ( await page.request.get( routeUrl( '/status' ), { headers: { 'X-WP-Nonce': adminNonce } } ) ).json();
			const before = await state();

			for ( const route of REST ) {
				const name = `${ route.method } ${ route.path }`;
				expect( await call( anonymous, route ), `${ name }: anonymous` ).toBe( 401 );
				expect( await call( subscriber.request, route, subscriberNonce ), `${ name }: a subscriber with their own nonce` ).toBe( 403 );
				expect( await call( page.request, route ), `${ name }: the administrator without a nonce` ).toBe( 401 );
				expect( await call( page.request, route, 'wrongnonce' ), `${ name }: the administrator with a wrong nonce` ).toBe( 403 );
			}
			expect( await state(), 'nothing changed' ).toEqual( before );
		} finally {
			await anonymous.dispose();
			await subscriber.close();
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ user.id }`, params: { force: true, reassign: 1 } } );
		}
	} );
} );
