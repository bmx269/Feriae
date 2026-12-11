const { test, expect } = require( '@playwright/test' );
const { rest, newPost } = require( './helpers' );

test.describe( 'Block design controls', () => {
	test( 'the Styles tab sets options on the block itself', async ( {
		page,
	} ) => {
		await newPost( page, 'post' );
		await page.evaluate( () => {
			const block = window.wp.blocks.createBlock( 'feriae/calendar' );
			window.wp.data.dispatch( 'core/block-editor' ).insertBlock( block );
			window.wp.data
				.dispatch( 'core/block-editor' )
				.selectBlock( block.clientId );
		} );

		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		if ( ! ( await sidebar.isVisible() ) ) {
			await page
				.getByRole( 'button', { name: 'Settings', exact: true } )
				.click();
		}
		await sidebar.getByRole( 'tab', { name: 'Styles' } ).click();

		// The colours sit in the block's Color panel, beside its own.
		await sidebar.getByRole( 'button', { name: 'Color options' } ).click();
		await expect(
			page.getByRole( 'menuitemcheckbox', { name: 'Popup background' } )
		).toBeVisible();
		await page.keyboard.press( 'Escape' );

		// Shapes and sizes in their own panels, added from the panel menu.
		await sidebar
			.getByRole( 'button', { name: 'Calendar options' } )
			.click();
		await page
			.getByRole( 'menuitemcheckbox', { name: 'Today marker' } )
			.click();
		await page.keyboard.press( 'Escape' );
		await sidebar
			.getByRole( 'combobox', { name: 'Today marker' } )
			.selectOption( 'square' );

		const design = await page.evaluate(
			() =>
				window.wp.data.select( 'core/block-editor' ).getSelectedBlock()
					.attributes.design
		);
		expect( design ).toEqual( { today_shape: 'square' } );

		// The preview renders with it, on this calendar only.
		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		await expect( canvas.locator( '.feriae-calendar' ) ).toHaveAttribute(
			'style',
			/--feriae-today-radius:0/
		);
	} );

	test( 'a calendar takes its own colours and options on the site', async ( {
		page,
	} ) => {
		const content = [
			'<!-- wp:feriae/calendar {"views":["month"],"clickAction":"popup","design":{"accent":"#8a1c1c","today_shape":"square"},"style":{"color":{"background":"#102030","text":"#f0f0f0"}}} /-->',
			'<!-- wp:feriae/calendar {"views":["month"],"clickAction":"popup"} /-->',
		].join( '\n' );
		const { body } = await rest( page, '/wp/v2/pages', {
			method: 'POST',
			data: {
				title: 'Two calendars',
				status: 'publish',
				content,
			},
		} );
		await page.goto( body.link );

		const [ styled, plain ] = [
			page.locator( '.feriae-calendar' ).nth( 0 ),
			page.locator( '.feriae-calendar' ).nth( 1 ),
		];
		const accent = ( calendar ) =>
			calendar.evaluate( ( el ) =>
				getComputedStyle( el )
					.getPropertyValue( '--feriae-accent' )
					.trim()
			);
		expect( await accent( styled ) ).toBe( '#8a1c1c' );
		expect( await accent( plain ) ).not.toBe( '#8a1c1c' );

		// The block's own colours aren't painted over by the site's.
		await expect( styled ).toHaveCSS( 'color', 'rgb(240, 240, 240)' );

		// And they reach the popup, which is its own layer.
		await styled.locator( '[aria-haspopup="dialog"]' ).first().click();
		const popup = styled.locator( 'dialog.feriae-popup' );
		await expect( popup ).toBeVisible();
		await expect( popup ).toHaveCSS(
			'background-color',
			'rgb(16, 32, 48)'
		);
		await expect( popup ).toHaveCSS( 'color', 'rgb(240, 240, 240)' );
	} );
} );
