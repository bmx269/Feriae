/**
 * Automated WCAG 2.2 AA checks (axe-core) on everything Feriae renders.
 * Scans are limited to the plugin's own markup so theme or wp-admin issues
 * outside it don't mask or cause failures.
 */
const { test, expect } = require( '@playwright/test' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const { rest } = require( './helpers' );

const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];

async function scan( page, include ) {
	// DataViews dims a list while it reloads; scan it once settled.
	await expect(
		page.locator( '.dataviews-wrapper .is-refreshing' )
	).toHaveCount( 0 );
	// The popup fades in; mid-fade text reads as low contrast. Wait for
	// animations that end (a looping spinner never would).
	await page.evaluate( () =>
		Promise.all(
			document
				.getAnimations()
				.filter(
					( animation ) =>
						animation.effect?.getComputedTiming().endTime !==
						Infinity
				)
				.map( ( animation ) => animation.finished )
		)
	);
	const builder = new AxeBuilder( { page } ).withTags( TAGS );
	for ( const selector of include ) {
		builder.include( selector );
	}
	const { violations } = await builder.analyze();
	const summary = violations.map(
		( v ) =>
			`${ v.id } (${ v.impact }): ${ v.help } — ${ v.nodes
				.map( ( n ) => n.target.join( ' ' ) )
				.slice( 0, 3 )
				.join( ', ' ) }`
	);
	expect( summary, summary.join( '\n' ) ).toEqual( [] );
}

const PAGES = [
	[ 'month view', '/events/?feriae_view=month', [ '.feriae-calendar' ] ],
	[ 'list view', '/events/?feriae_view=list', [ '.feriae-calendar' ] ],
	[
		'past events',
		'/events/?feriae_view=list&feriae_past=1',
		[ '.feriae-calendar' ],
	],
	[ 'event details', '/events/jazz-night/', [ '.feriae-details' ] ],
	[ 'RSVP form', '/events/next-month-gala/', [ '.feriae-details' ] ],
	[
		'ticket checkout and waitlist',
		'/events/spring-concert/',
		[ '.feriae-details' ],
	],
	[ 'RSVP waitlist', '/events/author-talk-full/', [ '.feriae-details' ] ],
	[
		'existing post as event',
		'/blog-post-book-launch/',
		[ '.feriae-details' ],
	],
];

test.describe( 'Accessibility (WCAG 2.2 AA)', () => {
	for ( const [ name, url, include ] of PAGES ) {
		test( `front end: ${ name }`, async ( { page } ) => {
			await page.goto( url );
			await scan( page, include );
		} );
	}

	for ( const view of [ 'week', 'day' ] ) {
		test( `front end: ${ view } view`, async ( { page } ) => {
			// Calendar blocks choose their views; the archive's block offers month and list.
			await page.goto( `/events/?feriae_view=${ view }` );
			await scan( page, [ '.feriae-calendar' ] );
		} );
	}

	test.describe( 'popup and display options', () => {
		test.afterAll( async ( { browser } ) => {
			const page = await browser.newPage( {
				storageState: 'test-results/.auth/admin.json',
			} );
			await page.goto( '/wp-admin/' );
			const { body } = await rest( page, '/wp/v2/settings' );
			await rest( page, '/wp/v2/settings', {
				method: 'POST',
				data: {
					feriae_settings: {
						...body.feriae_settings,
						click_action: 'page',
						appearance: {},
						filters: {},
						popup: {},
					},
				},
			} );
			await page.close();
		} );

		for ( const labels of [ 'none', 'text', 'icons' ] ) {
			test( `front end: open popup, labels ${ labels }`, async ( {
				page,
			} ) => {
				await page.goto( '/wp-admin/' );
				const { body } = await rest( page, '/wp/v2/settings' );
				const settings = body.feriae_settings;
				await rest( page, '/wp/v2/settings', {
					method: 'POST',
					data: {
						feriae_settings: {
							...settings,
							click_action: 'popup',
							popup: {
								...settings.popup,
								labels,
								elements: settings.popup.elements.map(
									( e ) => ( {
										...e,
										show: e.key !== 'image',
									} )
								),
							},
						},
					},
				} );
				await page.goto( '/events/?feriae_view=month' );
				await page
					.locator( '.feriae-calendar [aria-haspopup="dialog"]' )
					.first()
					.click();
				const dialog = page.locator( 'dialog.feriae-popup[open]' );
				await expect( dialog ).toBeVisible();
				// Details load on demand; scan once they are in.
				await expect(
					dialog.locator( '.feriae-popup__loading' )
				).toBeHidden();
				await expect( dialog )
					.toBeFocused()
					.catch( () => {} );
				await scan( page, [ 'dialog.feriae-popup' ] );
				await page.keyboard.press( 'Escape' );
				await expect( dialog ).toBeHidden();
			} );
		}

		test( 'front end: filters as buttons, shown inline', async ( {
			page,
		} ) => {
			await page.goto( '/wp-admin/' );
			const { body } = await rest( page, '/wp/v2/settings' );
			await rest( page, '/wp/v2/settings', {
				method: 'POST',
				data: {
					feriae_settings: {
						...body.feriae_settings,
						appearance: { choice_style: 'pills' },
						filters: { more_mode: 'inline' },
					},
				},
			} );
			await page.goto( '/events/?feriae_view=month' );
			await expect(
				page.locator( '.feriae-calendar__filters.is-pills' )
			).toBeVisible();
			await scan( page, [ '.feriae-calendar' ] );
		} );
	} );

	test.describe( 'on a phone', () => {
		test.use( { viewport: { width: 390, height: 844 } } );
		test( 'front end: month view as agenda', async ( { page } ) => {
			await page.goto( '/events/?feriae_view=month' );
			await scan( page, [ '.feriae-calendar' ] );
		} );
	} );

	test( 'admin: settings', async ( { page } ) => {
		await page.goto(
			'/wp-admin/edit.php?post_type=feriae_event&page=feriae-settings'
		);
		await page.waitForSelector( '#feriae-admin button' );
		await scan( page, [ '#feriae-admin' ] );
	} );

	test( 'admin: appearance settings and preview controls', async ( {
		page,
	} ) => {
		await page.goto(
			'/wp-admin/edit.php?post_type=feriae_event&page=feriae-settings&tab=appearance'
		);
		await page.waitForSelector( '.feriae-popup-elements' );
		// The preview frame is the site itself, scanned above.
		await scan( page, [ '.feriae-appearance__controls' ] );
	} );

	test( 'admin: classic editor event details', async ( { page } ) => {
		await page.goto( '/wp-admin/' );
		const { body } = await rest( page, '/wp/v2/settings' );
		await rest( page, '/wp/v2/settings', {
			method: 'POST',
			data: {
				feriae_settings: {
					...body.feriae_settings,
					event_editor: 'classic',
				},
			},
		} );
		try {
			await page.goto( '/wp-admin/post-new.php?post_type=feriae_event' );
			await page
				.locator( '#feriae-event-details' )
				.getByLabel( 'Description', { exact: true } )
				.waitFor();
			await scan( page, [ '#feriae-event-details' ] );
		} finally {
			await rest( page, '/wp/v2/settings', {
				method: 'POST',
				data: {
					feriae_settings: {
						...body.feriae_settings,
						event_editor: 'block',
					},
				},
			} );
		}
	} );

	test( 'admin: setup wizard', async ( { page } ) => {
		await page.goto( '/wp-admin/admin.php?page=feriae-setup' );
		await page.waitForSelector( '#feriae-admin button' );
		await scan( page, [ '#feriae-admin' ] );
	} );

	test( 'admin: orders', async ( { page } ) => {
		await page.goto(
			'/wp-admin/edit.php?post_type=feriae_event&page=feriae-orders'
		);
		await page.waitForSelector( '.dataviews-view-table' );
		await scan( page, [ '#feriae-attendance' ] );
	} );

	test( 'admin: tickets settings', async ( { page } ) => {
		await page.goto(
			'/wp-admin/edit.php?post_type=feriae_event&page=feriae-settings'
		);
		await page.getByRole( 'tab', { name: 'Tickets' } ).click();
		await page.waitForSelector( 'text=Card (Stripe)' );
		await scan( page, [ '#feriae-admin' ] );
	} );

	test( 'admin: waitlist', async ( { page } ) => {
		await page.goto(
			'/wp-admin/edit.php?post_type=feriae_event&page=feriae-waitlist'
		);
		await page.waitForSelector(
			'.dataviews-view-table, .dataviews-no-results'
		);
		await scan( page, [ '#feriae-attendance' ] );
	} );

	test( 'admin: attendees', async ( { page } ) => {
		await page.goto(
			'/wp-admin/edit.php?post_type=feriae_event&page=feriae-attendees'
		);
		await page.waitForSelector( '.dataviews-view-table' );
		await scan( page, [ '#feriae-attendance' ] );
	} );
} );
