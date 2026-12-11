const { test, expect } = require( '@playwright/test' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const jsQR = require( 'jsqr' );
const { PNG } = require( 'pngjs' );
const { rest } = require( './helpers' );

const scan = ( page, selector ) =>
	new AxeBuilder( { page } )
		.withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ] )
		.include( selector )
		.analyze();

test.describe( 'Passes and check-in', () => {
	test( 'a pass’s QR code opens its guest list, and the door works from the list', async ( {
		page,
	} ) => {
		// Organisers can open anyone's pass from the attendee list.
		const { body } = await rest(
			page,
			'/feriae/v1/attendees?search=mae@example.com'
		);
		const attendee = body[ 0 ];
		expect( attendee.pass_url ).toContain( 'feriae_pass=' );

		await page.goto( attendee.pass_url );
		await expect( page.getByRole( 'heading', { level: 1 } ) ).toHaveText(
			'Weekly Storytime'
		);
		await expect( page.locator( '.feriae-pass__code' ) ).toHaveText(
			attendee.code
		);
		const { violations } = await scan( page, '.feriae-pass' );
		expect( violations.map( ( v ) => v.id ) ).toEqual( [] );

		// Read the QR code as a phone would.
		const image = PNG.sync.read(
			await page
				.getByRole( 'img', {
					name: `QR code for check-in code ${ attendee.code }`,
				} )
				.screenshot()
		);
		const decoded = jsQR(
			new Uint8ClampedArray( image.data ),
			image.width,
			image.height
		);
		expect( decoded?.data ).toContain(
			`page=feriae-check-in&code=${ attendee.code }`
		);

		// The link opens their date's guest list with them pointed out; it
		// doesn't check them in.
		await page.goto( decoded.data );
		const row = page.locator( '.feriae-door__person.is-highlighted' );
		await expect( row ).toContainText( attendee.name );
		await expect( row ).not.toContainText( 'In at' );
		await expect( page.locator( '.feriae-door__title' ) ).toHaveText(
			'Weekly Storytime'
		);
		await expect(
			page.getByText( /This list is for .*, not today\./ )
		).toBeVisible();
		expect( page.url() ).toMatch( /event=\d+&sequence=\d+/ );

		const before = await page
			.locator( '.feriae-door__tally strong' )
			.textContent();
		const [ , inBefore, total ] = before
			.match( /(\d+) of (\d+)/ )
			.map( Number );
		await row
			.getByRole( 'button', { name: `Check in ${ attendee.name }` } )
			.click();
		const status = page.getByRole( 'status' );
		await expect( status ).toContainText(
			`Checked in: ${ attendee.name }.`
		);
		await expect( row ).toContainText( 'In at' );
		await expect( page.locator( '.feriae-door__tally strong' ) ).toHaveText(
			`${ inBefore + 1 } of ${ total } checked in`
		);

		// A scan on the list (a handheld scanner types, then presses Enter).
		const field = page.getByLabel( 'Find a guest' );
		await field.fill( attendee.code.toLowerCase() );
		await field.press( 'Enter' );
		await expect( status ).toContainText( 'was already checked in at' );
		await expect( field ).toBeFocused();

		await field.fill( 'NOTACODE' );
		await field.press( 'Enter' );
		await expect( status ).toContainText( 'No booking with that code' );

		// Searching by name narrows the list.
		await field.fill( attendee.name.split( ' ' )[ 0 ] );
		await expect(
			page.locator( '.feriae-door__person' ).first()
		).toContainText( attendee.name.split( ' ' )[ 0 ] );
		const result = await scan( page, '.feriae-door' );
		expect( result.violations.map( ( v ) => v.id ) ).toEqual( [] );

		// Undo, beside the time.
		await field.fill( '' );
		await row
			.getByRole( 'button', { name: `Undo ${ attendee.name }` } )
			.click();
		await expect( status ).toContainText(
			`Check-in undone: ${ attendee.name }.`
		);
		await expect( row ).not.toContainText( 'In at' );

		// Back to the dates: the event is listed with its count.
		await page.getByRole( 'button', { name: '← All dates' } ).click();
		const date = page
			.locator( '.feriae-door__date' )
			.filter( { hasText: 'Weekly Storytime' } )
			.first();
		await expect( date ).toContainText( /\d+ of \d+ checked in/ );
		const dates = await scan( page, '.feriae-door' );
		expect( dates.violations.map( ( v ) => v.id ) ).toEqual( [] );
		await date.click();
		await expect( page.locator( '.feriae-door__title' ) ).toHaveText(
			'Weekly Storytime'
		);
	} );
} );
