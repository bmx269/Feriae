const { test, expect } = require( '@playwright/test' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const { rest, settled } = require( './helpers' );

test.describe( 'Calendar block', () => {
	test( 'month grid shows sample events with category colours and legend', async ( {
		page,
	} ) => {
		await page.goto( '/events/?feriae_view=month' );
		const calendar = page.locator( '.feriae-calendar' );

		await expect(
			calendar.locator( '.feriae-calendar__title' )
		).toHaveText( /\w+ \d{4}/ );
		await expect(
			calendar.locator( '.feriae-month__event-title', {
				hasText: 'Jazz Night',
			} )
		).toBeVisible();
		// The three-day festival appears on each of its days.
		await expect(
			calendar.locator( '.feriae-month__event-title', {
				hasText: 'Harvest Festival',
			} )
		).toHaveCount( 3 );
		// Each piece of a multi-day bar ends inside its last day's cell.
		const overflow = await calendar
			.locator( '.feriae-month__event.is-span' )
			.evaluateAll( ( bars ) =>
				bars.map( ( bar ) => {
					const days = Number(
						getComputedStyle( bar ).getPropertyValue(
							'--feriae-span'
						) || 1
					);
					let last = bar.closest( 'td' );
					for ( let i = 1; i < days; i++ ) {
						last = last.nextElementSibling;
					}
					return Math.round(
						bar.getBoundingClientRect().right -
							last.getBoundingClientRect().right
					);
				} )
			);
		expect( overflow.length ).toBeGreaterThan( 0 );
		for ( const px of overflow ) {
			expect( px ).toBeLessThanOrEqual( 0 );
		}
		// Hidden events never show in listings.
		await expect( calendar.getByText( 'Hidden Rehearsal' ) ).toHaveCount(
			0
		);
		// An ordinary Post that was given a date is on the calendar.
		await expect(
			calendar.getByText( 'Blog post: Book Launch' )
		).toBeVisible();
		await expect( page.locator( '.feriae-legend li' ) ).toHaveCount( 3 );

		// The 20th has four fixed sample events, and events dated relative
		// to today can land on it too, so a day shows three and counts the
		// rest. The count is checked against that day's full listing.
		const twentieth = calendar.locator(
			'td.feriae-month__day:not(.is-other-month):has(time[datetime$="-20"])'
		);
		await expect(
			twentieth.locator( '.feriae-month__events li' )
		).toHaveCount( 3 );
		const more = twentieth.locator( '.feriae-month__more' );
		await expect( more ).toHaveText( /^\+\d+ more$/ );
		const shown = await more.textContent();
		await page.goto( await more.getAttribute( 'href' ) );
		const total = await page.locator( '.feriae-day > li' ).count();
		expect( shown ).toBe( `+${ total - 3 } more` );
	} );

	test( 'navigation updates in place without a page reload and moves focus', async ( {
		page,
	} ) => {
		await page.goto( '/events/?feriae_view=month' );
		const title = page.locator( '.feriae-calendar__title' );
		const before = await title.textContent();
		await page.evaluate( () => ( window.__noReload = true ) );

		await page
			.getByRole( 'link', { name: 'Next month', exact: true } )
			.click();

		await expect( title ).not.toHaveText( before );
		await expect( page ).toHaveURL( /feriae_month=\d{4}-\d{2}/ );
		expect( await page.evaluate( () => window.__noReload ) ).toBe( true );
		await expect( title ).toBeFocused();
		await expect( page.getByText( 'Next Month Gala' ) ).toBeVisible();
	} );

	test( 'navigation works with JavaScript disabled', async ( {
		browser,
	} ) => {
		const context = await browser.newContext( {
			javaScriptEnabled: false,
			storageState: 'test-results/.auth/admin.json',
		} );
		const page = await context.newPage();
		await page.goto( '/events/?feriae_view=month' );

		await page
			.getByRole( 'link', { name: 'Next month', exact: true } )
			.click();
		await expect( page.getByText( 'Next Month Gala' ) ).toBeVisible();

		await page.getByRole( 'link', { name: 'List', exact: true } ).click();
		await expect( page.locator( '.feriae-calendar--list' ) ).toBeVisible();
		await context.close();
	} );

	test( 'navigation pages are noindexed; the base calendar is not', async ( {
		page,
	} ) => {
		await page.goto( '/events/' );
		await expect(
			page.locator( 'meta[name="robots"][content*="noindex"]' )
		).toHaveCount( 0 );

		await page.goto( '/events/?feriae_month=2030-01' );
		await expect( page.locator( 'meta[name="robots"]' ) ).toHaveAttribute(
			'content',
			/noindex/
		);
		await expect( page.locator( 'meta[name="robots"]' ) ).toHaveAttribute(
			'content',
			/follow/
		);
	} );

	test( 'list view groups by month and links to past events', async ( {
		page,
	} ) => {
		await page.goto( '/events/?feriae_view=list' );
		await expect(
			page.locator( '.feriae-list__group' ).first()
		).toBeVisible();
		await page
			.getByRole( 'link', { name: 'Previous events' } )
			.first()
			.click();
		await expect( page.locator( '.feriae-calendar__title' ) ).toHaveText(
			'Past events'
		);
		await expect(
			page.locator( '.feriae-event-card__title' ).first()
		).toBeVisible();
	} );

	test( 'filter by category and search update the calendar in place', async ( {
		page,
	} ) => {
		await page.goto( '/events/?feriae_view=month' );
		await page.evaluate( () => ( window.__noReload = true ) );
		const calendar = page.locator( '.feriae-calendar' );

		// Applies as soon as it's chosen: no button on a wide screen.
		await expect(
			calendar.getByRole( 'button', { name: 'Show events' } )
		).toBeHidden();
		await calendar
			.getByLabel( 'Category', { exact: true } )
			.selectOption( { label: 'Workshops' } );

		await expect( page ).toHaveURL( /feriae_cat=workshops/ );
		await expect(
			calendar.getByRole( 'link', { name: 'Remove filter: Workshops' } )
		).toBeVisible();
		await expect(
			calendar.locator( '.feriae-calendar__count' )
		).toContainText( /\d+ events? match/ );
		await expect( calendar.getByText( 'Jazz Night' ) ).toHaveCount( 0 );
		await expect(
			calendar.locator( '.feriae-month__event-title', {
				hasText: 'Pottery Basics',
			} )
		).toBeVisible();
		// Focus stays where the visitor was.
		await expect(
			calendar.getByLabel( 'Category', { exact: true } )
		).toBeFocused();
		expect( await page.evaluate( () => window.__noReload ) ).toBe( true );
		// The count is read out.
		await expect( page.getByRole( 'status' ).last() ).toContainText(
			/match/
		);

		// Search applies after a pause in typing.
		await calendar.getByLabel( 'Search events' ).fill( 'online' );
		await expect(
			calendar.getByRole( 'link', { name: 'Remove filter: “online”' } )
		).toBeVisible();
		await expect( calendar.getByText( 'Pottery Basics' ) ).toHaveCount( 0 );
		await expect( calendar.getByLabel( 'Search events' ) ).toBeFocused();

		await calendar.getByRole( 'link', { name: 'Clear all' } ).click();
		await expect(
			calendar.locator( '.feriae-calendar__applied' )
		).toHaveCount( 0 );
		await expect(
			calendar.locator( '.feriae-month__event-title', {
				hasText: 'Jazz Night',
			} )
		).toBeVisible();
	} );

	test( 'filters work without JavaScript', async ( { browser } ) => {
		const context = await browser.newContext( {
			javaScriptEnabled: false,
		} );
		const page = await context.newPage();
		await page.goto( '/events/?feriae_view=list&feriae_past=1' );
		await page.getByLabel( 'Search events' ).fill( 'archive' );
		await page.getByRole( 'button', { name: 'Show events' } ).click();

		await expect( page ).toHaveURL( /feriae_s=archive/ );
		await expect( page.locator( '.feriae-event-card__title' ) ).toHaveText(
			[ 'Archive Lecture' ]
		);
		await context.close();
	} );

	test( 'popup mode: an accessible summary dialog instead of navigating', async ( {
		page,
	} ) => {
		const { feriae_settings: original } = (
			await rest( page, '/wp/v2/settings' )
		).body;
		await rest( page, '/wp/v2/settings', {
			method: 'POST',
			data: {
				feriae_settings: { ...original, click_action: 'popup' },
			},
		} );

		await page.goto( '/events/?feriae_view=month' );
		const link = page.locator( '.feriae-month__event', {
			hasText: 'Jazz Night',
		} );
		await link.click();

		const dialog = page.getByRole( 'dialog', { name: 'Jazz Night' } );
		await expect( dialog ).toBeVisible();
		await expect( dialog ).toContainText( 'The Commodore Ballroom' );
		await expect(
			dialog.getByRole( 'link', { name: 'View event' } )
		).toHaveAttribute( 'href', /\/events\/jazz-night\/$/ );
		// Focus moved into the dialog.
		await expect( dialog.locator( ':focus' ) ).toHaveCount( 1 );
		await expect( page ).toHaveURL( /\/events\/\?feriae_view=month$/ );

		// No violations with the dialog open, once its fade-in has finished.
		await settled( page );
		const { violations } = await new AxeBuilder( { page } )
			.withTags( [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ] )
			.include( '.feriae-popup' )
			.analyze();
		expect( violations.map( ( v ) => v.id ) ).toEqual( [] );

		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();
		await expect( link ).toBeFocused();

		await link.click();
		await expect( dialog ).toBeVisible();
		await page.mouse.click( 5, 5 ); // Backdrop.
		await expect( dialog ).toBeHidden();

		// Modifier clicks still open the page.
		const [ popup ] = await Promise.all( [
			page.context().waitForEvent( 'page' ),
			link.click( {
				modifiers: [
					process.platform === 'darwin' ? 'Meta' : 'Control',
				],
			} ),
		] );
		await expect( popup ).toHaveURL( /jazz-night/ );
		await popup.close();

		await rest( page, '/wp/v2/settings', {
			method: 'POST',
			data: { feriae_settings: original },
		} );
	} );

	test( 'popup mode: details that failed to load are asked for again', async ( {
		page,
	} ) => {
		const { feriae_settings: original } = (
			await rest( page, '/wp/v2/settings' )
		).body;
		await rest( page, '/wp/v2/settings', {
			method: 'POST',
			data: {
				feriae_settings: { ...original, click_action: 'popup' },
			},
		} );

		let online = false;
		await page.route( /feriae(\/|%2F)v1(\/|%2F)popup/, ( route ) =>
			online ? route.continue() : route.abort()
		);
		await page.goto( '/events/?feriae_view=month' );
		const link = page.locator( '.feriae-month__event', {
			hasText: 'Jazz Night',
		} );
		const dialog = page.getByRole( 'dialog', { name: 'Jazz Night' } );

		const failed = page.waitForEvent( 'requestfailed' );
		await link.click();
		await failed;
		await expect( dialog ).toBeVisible();
		await expect( dialog ).not.toContainText( 'The Commodore Ballroom' );
		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();

		online = true;
		await link.click();
		await expect( dialog ).toContainText( 'The Commodore Ballroom' );

		await rest( page, '/wp/v2/settings', {
			method: 'POST',
			data: { feriae_settings: original },
		} );
	} );

	test.describe( 'on a phone', () => {
		test.use( { viewport: { width: 390, height: 844 } } );

		test( 'month grid becomes an agenda of days with events', async ( {
			page,
		} ) => {
			await page.goto( '/events/?feriae_view=month' );
			await expect( page.locator( '.feriae-month thead' ) ).toBeHidden();
			await expect(
				page.locator( '.feriae-month__day.is-empty' ).first()
			).toBeHidden();
			await expect(
				page.locator( '.feriae-month__day:not(.is-empty)' ).first()
			).toBeVisible();
			// Nothing overflows horizontally.
			const overflow = await page.evaluate(
				() => document.documentElement.scrollWidth - window.innerWidth
			);
			expect( overflow ).toBeLessThanOrEqual( 0 );
		} );
	} );
} );
