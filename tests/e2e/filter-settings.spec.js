const { test, expect } = require( '@playwright/test' );
const { rest } = require( './helpers' );

test.describe( 'Filter settings', () => {
	let original;

	test.beforeEach( async ( { page } ) => {
		await page.goto( '/wp-admin/' );
		original = ( await rest( page, '/wp/v2/settings' ) ).body
			.feriae_settings;
	} );

	test.afterEach( async ( { page } ) => {
		await rest( page, '/wp/v2/settings', {
			method: 'POST',
			data: { feriae_settings: original },
		} );
	} );

	test( 'turn a filter off and reorder filters', async ( { page } ) => {
		const before = original.filters.items.map( ( item ) => item.key );
		const venueAt = before.indexOf( 'venue' );
		expect( venueAt ).toBeGreaterThan( 0 );

		await page.goto(
			'/wp-admin/edit.php?post_type=feriae_event&page=feriae-settings&tab=filters'
		);
		const app = page.locator( '#feriae-admin' );
		await expect(
			app.getByRole( 'tab', { name: 'Filters' } )
		).toHaveAttribute( 'aria-selected', 'true' );

		const search = app.getByLabel( 'Search events', { exact: true } );
		await expect( search ).toBeChecked();
		await search.click();
		await expect( search ).not.toBeChecked();

		const moveUp = app.getByRole( 'button', { name: 'Move Venue up' } );
		await moveUp.click();
		// Focus stays on the button, so it can be pressed again.
		await expect( moveUp ).toBeFocused();

		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

		const { items } = ( await rest( page, '/wp/v2/settings' ) ).body
			.feriae_settings.filters;
		const after = items.map( ( item ) => item.key );
		expect( after.indexOf( 'venue' ) ).toBe( venueAt - 1 );
		expect( after[ venueAt ] ).toBe( before[ venueAt - 1 ] );
		expect( items.find( ( item ) => item.key === 'search' ).show ).toBe(
			false
		);
	} );
} );
