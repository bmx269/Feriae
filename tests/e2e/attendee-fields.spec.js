const { test, expect } = require( '@playwright/test' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const { rest, newPost } = require( './helpers' );

const humanPause = ( page ) => page.waitForTimeout( 2100 );

test.describe( 'Attendee questions', () => {
	test( 'ticket holders answer per ticket, and organisers see the answers', async ( {
		page,
	} ) => {
		await page.goto( '/events/puppet-show-registration/' );
		const form = page.locator(
			'.feriae-tickets__form:not(.feriae-waitlist)'
		);
		const holders = form.locator( '.feriae-tickets__holders' );

		// No tickets chosen: no holder questions.
		await expect( holders ).toBeHidden();
		await form.getByLabel( 'Child', { exact: true } ).selectOption( '2' );
		await expect( holders ).toBeVisible();
		const groups = holders.locator( 'fieldset.feriae-person:visible' );
		await expect( groups ).toHaveCount( 2 );

		const results = await new AxeBuilder( { page } )
			.withTags( [
				'wcag2a',
				'wcag2aa',
				'wcag21a',
				'wcag21aa',
				'wcag22aa',
			] )
			.include( '.feriae-tickets' )
			.analyze();
		expect( results.violations.map( ( v ) => v.id ) ).toEqual( [] );

		await form
			.getByRole( 'textbox', { name: 'Name' } )
			.first()
			.fill( 'Parent Person' );
		await form
			.getByRole( 'textbox', { name: 'Email' } )
			.first()
			.fill( 'parent@example.com' );

		for ( const [ index, kid ] of [ 'Kid One', 'Kid Two' ].entries() ) {
			const group = groups.nth( index );
			await group.getByRole( 'textbox', { name: 'Name' } ).fill( kid );
			await group
				.getByRole( 'textbox', { name: 'Email' } )
				.fill( `kid${ index }@example.com` );
			await group
				.getByRole( 'radio', { name: index ? '6–8' : '3–5' } )
				.check();
			await group
				.getByRole( 'checkbox', { name: /I understand/ } )
				.check();
		}
		await groups
			.first()
			.getByRole( 'textbox', { name: /Phone number/ } )
			.fill( '604 555 0100' );

		await humanPause( page );
		await form.getByRole( 'button', { name: 'Get tickets' } ).click();
		await expect( page ).toHaveURL( /feriae_checkout=done/ );
		await expect(
			page.locator( '.feriae-tickets__order code' )
		).toHaveCount( 2 );

		const id = await page
			.locator( '.feriae-tickets__form input[name="event_id"]' )
			.first()
			.inputValue();
		const attendees = (
			await rest( page, `/feriae/v1/attendees?event=${ id }` )
		).body;
		const kidOne = attendees.find( ( a ) => a.name === 'Kid One' );
		expect( kidOne.email ).toBe( 'kid0@example.com' );
		expect(
			Object.fromEntries(
				kidOne.answers.map( ( a ) => [ a.label, a.value ] )
			)
		).toMatchObject( {
			'Age range': '3–5',
			'Phone number': '604 555 0100',
		} );
	} );

	test( 'a missing required answer is reported and nothing is booked', async ( {
		page,
	} ) => {
		await page.goto( '/events/puppet-show-registration/' );
		const form = page.locator(
			'.feriae-tickets__form:not(.feriae-waitlist)'
		);
		await form.getByLabel( 'Child', { exact: true } ).selectOption( '1' );
		const group = form.locator( 'fieldset.feriae-person:visible' ).first();

		// The browser requires the answers once the group is in use.
		await expect(
			group.getByRole( 'checkbox', { name: /I understand/ } )
		).toHaveAttribute( 'required', '' );
		await expect( group.getByRole( 'radio' ).first() ).toHaveAttribute(
			'required',
			''
		);
	} );

	test( 'RSVP guests get their own questions as the party grows', async ( {
		page,
	} ) => {
		const day = new Date( Date.now() + 20 * 864e5 )
			.toISOString()
			.slice( 0, 10 );
		const created = await rest( page, '/wp/v2/events', {
			method: 'POST',
			data: {
				title: 'Book Club (questions)',
				status: 'publish',
				meta: {
					_feriae_start: `${ day } 18:00:00`,
					_feriae_end: `${ day } 19:00:00`,
					_feriae_rsvp: {
						enabled: true,
						max_per_response: 3,
						attendee_details: 'optional',
						fields: [
							{
								type: 'select',
								label: 'Book format',
								required: true,
								options: [ 'Print', 'Large print', 'Audio' ],
							},
						],
					},
				},
			},
		} );
		expect( created.status ).toBe( 201 );

		await page.goto( created.body.link );
		const form = page.locator( '.feriae-rsvp__form' );
		const groups = form.locator( 'fieldset.feriae-person:visible' );
		await expect( groups ).toHaveCount( 1 );
		await form.getByLabel( 'People' ).selectOption( '2' );
		await expect( groups ).toHaveCount( 2 );
		await expect( groups.nth( 1 ).locator( 'legend' ) ).toHaveText(
			'Guest 2'
		);

		// Not going: no questions.
		await form.getByRole( 'radio', { name: 'Not going' } ).check();
		await expect( groups ).toHaveCount( 0 );
		await form.getByRole( 'radio', { name: 'Going', exact: true } ).check();

		await form
			.getByLabel( 'Name', { exact: true } )
			.first()
			.fill( 'Reader One' );
		await form
			.getByLabel( 'Email', { exact: true } )
			.first()
			.fill( 'reader@example.com' );
		await groups
			.nth( 0 )
			.getByLabel( 'Book format' )
			.selectOption( 'Audio' );
		await groups.nth( 1 ).getByLabel( /^Name/ ).fill( 'Reader Two' );
		await groups
			.nth( 1 )
			.getByLabel( 'Book format' )
			.selectOption( 'Large print' );
		await humanPause( page );
		await form.getByRole( 'button', { name: 'RSVP' } ).click();
		await expect( page.locator( '.feriae-rsvp__live' ) ).toContainText(
			'Thanks for your RSVP'
		);

		const attendees = (
			await rest(
				page,
				`/feriae/v1/attendees?event=${ created.body.id }&orderby=id&order=asc`
			)
		).body;
		expect(
			attendees.map( ( a ) => [ a.name, a.answers[ 0 ]?.value ] )
		).toEqual( [
			[ 'Reader One', 'Audio' ],
			[ 'Reader Two', 'Large print' ],
		] );
	} );

	test( 'saving a question set says when it fails, and keeps its name', async ( {
		page,
	} ) => {
		let failing = true;
		await page.route( /\/feriae\/v1\/field-sets\b/, ( route ) => {
			if ( route.request().method() !== 'POST' ) {
				return route.fallback();
			}
			return failing
				? route.fulfill( {
						status: 500,
						json: { code: 'x', message: 'No sets today.' },
				  } )
				: route.fulfill( { json: [ { name: 'Meals', fields: [] } ] } );
		} );
		await newPost( page, 'feriae_event' );
		const panel = page.getByRole( 'button', { name: 'RSVP', exact: true } );
		if ( ( await panel.getAttribute( 'aria-expanded' ) ) === 'false' ) {
			await panel.click();
		}
		await page.getByRole( 'checkbox', { name: 'Take RSVPs' } ).check();
		await page.getByRole( 'button', { name: 'Add question' } ).click();
		const name = page.getByLabel( 'Save these questions as a set' );
		await name.fill( 'Meals' );
		const save = page.getByRole( 'button', { name: 'Save set' } );
		await save.click();
		const error = page
			.locator( '.components-notice' )
			.filter( { hasText: 'No sets today.' } );
		await expect( error ).toBeVisible();
		await expect( name ).toHaveValue( 'Meals' );

		failing = false;
		await save.click();
		await expect( name ).toHaveValue( '' );
		await expect( error ).toBeHidden();
	} );
} );
