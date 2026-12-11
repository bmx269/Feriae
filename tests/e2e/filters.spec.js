const { test, expect } = require( '@playwright/test' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

test.describe( 'More filters', () => {
	test( 'filter the list by an event attribute, in place', async ( {
		page,
	} ) => {
		await page.goto( '/events/?feriae_view=list' );
		const calendar = page.locator( '.feriae-calendar' );
		await calendar.getByText( 'More filters' ).click();
		await expect(
			calendar.getByRole( 'group', { name: 'Day of the week' } )
		).toBeVisible();

		const { violations } = await new AxeBuilder( { page } )
			.withTags( [
				'wcag2a',
				'wcag2aa',
				'wcag21a',
				'wcag21aa',
				'wcag22aa',
			] )
			.include( '.feriae-calendar__filters' )
			.analyze();
		expect( violations.map( ( v ) => v.id ) ).toEqual( [] );

		await calendar
			.getByRole( 'group', { name: 'Audiences' } )
			.getByRole( 'checkbox', { name: 'Kids' } )
			.check();

		await expect( page ).toHaveURL( /feriae_audiences/ );
		await expect(
			calendar.getByRole( 'link', { name: 'Remove filter: Kids' } )
		).toBeVisible();
		await expect(
			calendar.getByRole( 'checkbox', { name: 'Kids' } )
		).toBeFocused();
		await expect(
			calendar.getByText( /More filters \(1\)/ )
		).toBeVisible();
		await expect(
			calendar.getByText( 'Weekly Storytime' ).first()
		).toBeVisible();
		await expect( calendar.getByText( 'Spring Concert' ) ).toHaveCount( 0 );
	} );

	test( 'filters work without JavaScript', async ( { browser } ) => {
		const context = await browser.newContext( {
			javaScriptEnabled: false,
		} );
		const page = await context.newPage();
		await page.goto( '/events/?feriae_view=list' );
		const calendar = page.locator( '.feriae-calendar' );
		await calendar.getByText( 'More filters' ).click();
		await calendar
			.getByRole( 'group', { name: 'Audiences' } )
			.getByRole( 'checkbox', { name: 'Adults' } )
			.check();
		await calendar.getByRole( 'button', { name: 'Show events' } ).click();
		await expect( page ).toHaveURL( /feriae_audiences%5B%5D=adults/ );
		await expect(
			calendar.getByText( 'Spring Concert' ).first()
		).toBeVisible();
		await expect( calendar.getByText( 'Weekly Storytime' ) ).toHaveCount(
			0
		);
		await context.close();
	} );
} );
