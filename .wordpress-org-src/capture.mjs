// Captures real screenshots from a running demo site.
//   node .wordpress-org-src/capture.mjs [baseURL] [outDir]
// Start the demo first (same blueprint as the README's Playground link):
//   ./node_modules/.bin/wp-playground-cli server --blueprint=.wordpress-org/blueprints/blueprint.json --port=9402
// Set PLAYWRIGHT_CHROMIUM_PATH to reuse an installed browser, and ONLY=name,name
// to take just those shots.
import { chromium } from 'playwright';

const base = process.argv[ 2 ] || 'http://127.0.0.1:9402';
const out = process.argv[ 3 ] || '.wordpress-org-src/captures';
const browser = await chromium.launch( { executablePath: process.env.PLAYWRIGHT_CHROMIUM_PATH || undefined } );

async function context( viewport, scale = 2 ) {
	const ctx = await browser.newContext( { viewport, deviceScaleFactor: scale } );
	const page = await ctx.newPage();
	await page.goto( base + '/wp-login.php' );
	if ( await page.locator( '#user_login' ).isVisible() ) {
		await page.fill( '#user_login', 'admin' );
		await page.fill( '#user_pass', 'password' );
		await page.click( '#wp-submit' );
		await page.waitForLoadState( 'networkidle' );
	}
	return { ctx, page };
}

async function shot( name, path, { viewport = { width: 1280, height: 800 }, prepare, hideAdminBar = false, scale } = {} ) {
	if ( ONLY && ! ONLY.includes( name ) ) {
		return;
	}
	const { ctx, page } = await context( viewport, scale );
	await page.goto( base + path, { waitUntil: 'networkidle' } );
	if ( hideAdminBar ) {
		await page.addStyleTag( { content: '#wpadminbar{display:none!important} html{margin-top:0!important}' } );
	}
	if ( prepare ) {
		await prepare( page );
	}
	await page.screenshot( { path: `${ out }/${ name }.png` } );
	await ctx.close();
	console.log( name );
}

/**
 * Runs shots with some Feriae settings changed, then puts the settings back.
 * $changes merge into feriae_settings (one level deep for appearance, popup,
 * and filters).
 */
async function withSettings( changes, run ) {
	const { ctx, page } = await context( { width: 1280, height: 800 } );
	const nonce = await ( await page.request.get( base + '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
	const api = ( method, data ) =>
		page.request.fetch( base + '/wp-json/wp/v2/settings', { method, headers: { 'X-WP-Nonce': nonce }, data } );
	const before = ( await ( await api( 'GET' ) ).json() ).feriae_settings;
	const next = { ...before };
	for ( const [ key, value ] of Object.entries( changes ) ) {
		next[ key ] = value && typeof value === 'object' && ! Array.isArray( value ) ? { ...( before[ key ] || {} ), ...value } : value;
	}
	await api( 'POST', { feriae_settings: next } );
	try {
		await run();
	} finally {
		await api( 'POST', { feriae_settings: before } );
		await ctx.close();
	}
}

/** Every popup element on, in a calendar-app order. */
const ALL_POPUP = [ 'categories', 'status', 'date', 'venue', 'address', 'organizers', 'cost', 'excerpt', 'links', 'ics', 'google', 'link' ].map( ( key ) => ( { key, show: true } ) );

const openPopup = ( title ) => async ( page ) => {
	await page.locator( '.feriae-calendar [aria-haspopup="dialog"]', { hasText: title } ).first().click();
	await page.locator( 'dialog.feriae-popup[open]' ).waitFor();
	await page.locator( '.feriae-popup__loading' ).waitFor( { state: 'hidden' } );
	await page.waitForTimeout( 400 );
};

const scrollTo = ( selector ) => async ( page ) => {
	await page.locator( selector ).first().evaluate( ( el ) => window.scrollTo( 0, el.getBoundingClientRect().top + window.scrollY - 24 ) );
};

const ONLY = process.env.ONLY ? process.env.ONLY.split( ',' ) : null;
await shot( 'month', '/events/', { hideAdminBar: true, prepare: scrollTo( '.feriae-calendar' ) } );
await shot( 'list', '/events/?feriae_view=list&feriae_past=1', { hideAdminBar: true, prepare: scrollTo( '.feriae-calendar' ) } );
await shot( 'phone', '/events/', { viewport: { width: 390, height: 844 }, scale: 3, hideAdminBar: true, prepare: scrollTo( '.feriae-calendar' ) } );
await shot( 'single', '/events/jazz-night/', { hideAdminBar: true, prepare: scrollTo( 'h1' ) } );
await shot( 'editor', '/wp-admin/edit.php?post_type=feriae_event', {
	prepare: async ( page ) => {
		await page.locator( 'a.row-title', { hasText: 'Jazz Night' } ).click();
		const guide = page.locator( '.components-guide' );
		await guide.waitFor( { timeout: 8000 } ).catch( () => {} );
		if ( await guide.isVisible() ) {
			await guide.getByRole( 'button', { name: 'Close' } ).click();
			await guide.waitFor( { state: 'hidden' } );
		}
		const toggle = page.getByRole( 'button', { name: 'Event', exact: true } ).last();
		if ( ( await toggle.getAttribute( 'aria-expanded' ) ) === 'false' ) {
			await toggle.click();
		}
		await page.locator( '.feriae-editor-panel' ).first().scrollIntoViewIfNeeded();
		await page.locator( '.interface-complementary-area' ).evaluate( ( el ) => el.scrollTo( 0, 430 ) );
		await page.waitForTimeout( 500 );
	},
} );
await shot( 'setup', '/wp-admin/admin.php?page=feriae-setup', {
	prepare: ( page ) => page.waitForSelector( '#feriae-admin button' ),
} );
await shot( 'settings', '/wp-admin/edit.php?post_type=feriae_event&page=feriae-settings', {
	prepare: async ( page ) => {
		await page.waitForSelector( '#feriae-admin button' );
		await page.getByRole( 'tab', { name: 'Modules' } ).click();
	},
} );
await shot( 'rsvp', '/events/intro-to-bookbinding-3-places/', { hideAdminBar: true, prepare: scrollTo( '.feriae-rsvp' ) } );
await shot( 'tickets', '/events/spring-concert/', { hideAdminBar: true, prepare: scrollTo( '.feriae-tickets' ) } );
await shot( 'waitlist', '/events/author-talk-full/', { hideAdminBar: true, prepare: scrollTo( '.feriae-rsvp' ) } );

// The popup, as calendar apps show an event: text labels, then icons.
await withSettings( { click_action: 'popup', popup: { labels: 'text', elements: ALL_POPUP, button_label: 'Event details' } }, async () => {
	await shot( 'popup-labels', '/events/?feriae_view=month', { hideAdminBar: true, prepare: async ( page ) => {
		await scrollTo( '.feriae-calendar' )( page );
		await openPopup( 'Jazz Night' )( page );
	} } );
} );
await withSettings( { click_action: 'popup', popup: { labels: 'icons', elements: ALL_POPUP } }, async () => {
	// The concert's date moves with the sample data: this month or the next.
	await shot( 'popup-icons', '/events/?feriae_view=month', { hideAdminBar: true, prepare: async ( page ) => {
		const concert = page.locator( '.feriae-calendar [aria-haspopup="dialog"]', { hasText: 'Spring Concert' } );
		if ( ! ( await concert.count() ) ) {
			const next = new Date();
			next.setMonth( next.getMonth() + 1, 1 );
			await page.goto( `${ base }/events/?feriae_view=month&feriae_month=${ next.toISOString().slice( 0, 7 ) }`, { waitUntil: 'networkidle' } );
			await page.addStyleTag( { content: '#wpadminbar{display:none!important} html{margin-top:0!important}' } );
		}
		await scrollTo( '.feriae-calendar' )( page );
		await openPopup( 'Spring Concert' )( page );
	} } );
} );

// The same calendar themed under Settings → Appearance (the default is the month shot).
await withSettings(
	{
		appearance: { accent: '#2f6b4f', today: '#a63a2b', grid: '#e4dccd', border: '#d6cbb6', surface: '#f7f1e6', filters_background: '#f7f1e6', radius: 10, event_shape: 'square', timed_style: 'filled', choice_style: 'pills', title_size: 34 },
		filters: { more_mode: 'inline' },
	},
	async () => {
		await shot( 'themed', '/events/?feriae_view=month', { hideAdminBar: true, prepare: scrollTo( '.feriae-calendar' ) } );
	}
);
await withSettings( { appearance: { list_style: 'card' } }, async () => {
	await shot( 'list-cards', '/events/?feriae_view=list', { hideAdminBar: true, prepare: scrollTo( '.feriae-list' ) } );
} );

// Settings → Appearance: options beside a live preview of the calendar.
await withSettings( { click_action: 'popup' }, async () => {
	await shot( 'appearance', '/wp-admin/edit.php?post_type=feriae_event&page=feriae-settings&tab=appearance', {
		viewport: { width: 1600, height: 1000 },
		prepare: async ( page ) => {
			const frame = page.frameLocator( 'iframe[title="Calendar preview"]' );
			await frame.locator( '.feriae-calendar' ).waitFor();
			await page.getByRole( 'button', { name: 'Show a popup' } ).click();
			await frame.locator( 'dialog.feriae-popup[open]' ).waitFor();
			await page.waitForTimeout( 800 );
		},
	} );
	await shot( 'popup-settings', '/wp-admin/edit.php?post_type=feriae_event&page=feriae-settings&tab=appearance', {
		viewport: { width: 1600, height: 1000 },
		prepare: async ( page ) => {
			await page.locator( '.feriae-popup-elements' ).waitFor();
			await page.locator( '.feriae-appearance__controls' ).getByText( 'Popup contents', { exact: true } ).evaluate( ( title ) => {
				const column = title.closest( '.feriae-appearance__controls' );
				column.scrollTo( 0, title.getBoundingClientRect().top - column.getBoundingClientRect().top + column.scrollTop - 24 );
			} );
			await page.waitForTimeout( 600 );
		},
	} );
} );

// Block editor off: events in the classic editor, with the same panels in a box.
await withSettings( { event_editor: 'classic' }, async () => {
	await shot( 'classic-editor', '/wp-admin/edit.php?post_type=feriae_event', {
		prepare: async ( page ) => {
			await page.locator( 'a.row-title', { hasText: 'Jazz Night' } ).click();
			await page.locator( '#feriae-event-details' ).getByLabel( 'Description', { exact: true } ).waitFor();
			// Venue and organizer names arrive from the REST API after the box renders.
			const venue = page.locator( '#feriae-event-details' ).getByRole( 'combobox', { name: 'Venue' } );
			await page.waitForFunction( ( el ) => el.value, await venue.elementHandle() );
			await page.locator( '#feriae-event-details .components-form-token-field__token' ).first().waitFor();
			await page.locator( '#feriae-event-details' ).evaluate( ( el ) => window.scrollTo( 0, el.getBoundingClientRect().top + window.scrollY - 60 ) );
			await page.waitForTimeout( 500 );
		},
	} );
} );

// One calendar block styled on its own, from the block's Styles tab.
await shot( 'block-styles', '/wp-admin/post-new.php', {
	viewport: { width: 1600, height: 1000 },
	prepare: async ( page ) => {
		await page.waitForFunction( () => window.wp?.blocks?.getBlockType( 'feriae/calendar' ) );
		const guide = page.locator( '.components-guide' );
		await guide.waitFor( { timeout: 8000 } ).catch( () => {} );
		if ( await guide.isVisible() ) {
			await guide.getByRole( 'button', { name: 'Close' } ).click();
			await guide.waitFor( { state: 'hidden' } );
		}
		await page.evaluate( () => {
			const { blocks, data } = window.wp;
			data.dispatch( 'core/editor' ).editPost( { title: 'Family programs' } );
			const block = blocks.createBlock( 'feriae/calendar', {
				views: [ 'month' ],
				design: { accent: '#2f6b4f', today: '#a63a2b', today_shape: 'square', week_height: 7, radius: 10 },
			} );
			data.dispatch( 'core/block-editor' ).insertBlock( block );
			data.dispatch( 'core/block-editor' ).selectBlock( block.clientId );
		} );
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		if ( ! ( await sidebar.isVisible() ) ) {
			await page.getByRole( 'button', { name: 'Settings', exact: true } ).click();
		}
		await sidebar.getByRole( 'tab', { name: 'Styles' } ).click();
		await page.frameLocator( 'iframe[name="editor-canvas"]' ).locator( '.feriae-calendar__grid, .feriae-calendar table' ).first().waitFor();
		await sidebar.getByText( 'Calendar', { exact: true } ).first().scrollIntoViewIfNeeded();
		// The block toolbar would sit over the post title.
		await page.addStyleTag( { content: '.block-editor-block-contextual-toolbar,.block-editor-block-popover{display:none!important}' } );
		await page.waitForTimeout( 800 );
	},
} );

// Filters: a bar with date shortcuts and a free toggle, two filters in use,
// the same bar as a sheet on a phone, and the Filters settings tab.
const FILTER_ITEMS = [
	{ key: 'search', show: true, label: '', display: 'search', place: 'bar' },
	{ key: 'category', show: true, label: '', display: 'dropdown', place: 'bar' },
	{ key: 'date', show: true, label: '', display: 'buttons', place: 'bar' },
	{ key: 'free', show: true, label: '', display: 'toggle', place: 'bar' },
	{ key: 'venue', show: true, label: '', display: 'dropdown', place: 'more' },
	{ key: 'weekday', show: true, label: '', display: 'checkbox', place: 'more' },
];
await withSettings( { filters: { items: FILTER_ITEMS } }, async () => {
	await shot( 'filters', '/events/?feriae_view=month&feriae_cat=community&feriae_free=1', { hideAdminBar: true, prepare: scrollTo( '.feriae-calendar' ) } );
	await shot( 'filters-phone', '/events/?feriae_view=month', {
		viewport: { width: 390, height: 844 },
		scale: 3,
		hideAdminBar: true,
		prepare: async ( page ) => {
			await scrollTo( '.feriae-calendar' )( page );
			await page.locator( '.feriae-calendar__filters-toggle' ).first().click();
			await page.locator( '.feriae-calendar__filters-body' ).first().waitFor();
			await page.waitForTimeout( 500 );
		},
	} );
	await shot( 'filter-settings', '/wp-admin/edit.php?post_type=feriae_event&page=feriae-settings&tab=filters', {
		prepare: async ( page ) => {
			await page.waitForSelector( '#feriae-admin button' );
			await page.getByRole( 'tab', { name: 'Filters' } ).click();
			await page.waitForTimeout( 600 );
		},
	} );
} );

// Check-in: one date's guest list, with a few people already in.
await shot( 'check-in', '/wp-admin/edit.php?post_type=feriae_event&page=feriae-check-in', {
	prepare: async ( page ) => {
		await page.locator( '.feriae-door__date', { hasText: 'Next Month Gala' } ).first().click();
		const buttons = page.getByRole( 'button', { name: /^Check in/ } );
		await buttons.first().waitFor();
		for ( let i = 0; i < 2; i++ ) {
			await buttons.first().click();
			await page.waitForTimeout( 400 );
		}
		await page.waitForTimeout( 600 );
	},
} );

await browser.close();
