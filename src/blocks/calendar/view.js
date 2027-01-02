/**
 * Upgrades calendar navigation links to in-place updates. The links work
 * without this script; it only avoids full page loads.
 */
import {
	store,
	getContext,
	getElement,
	withSyncEvent,
} from '@wordpress/interactivity';

const isModifiedClick = ( event ) =>
	event.button !== 0 ||
	event.metaKey ||
	event.ctrlKey ||
	event.altKey ||
	event.shiftKey ||
	event.defaultPrevented;

const focusTitle = ( regionId ) =>
	document
		.getElementById( regionId )
		?.querySelector( '.feriae-calendar__title' )
		?.focus();

// The element that opened the popup, so focus can return to it on close.
let opener = null;

// Filters apply as they change, except on narrow screens, where they sit
// in a sheet and apply with its "Show events" button.
const SHEET = '(max-width: 600px)';
const inSheet = () => window.matchMedia( SHEET ).matches;
document.documentElement.classList.add( 'feriae-live-filters' );

/**
 * One polite status message for every calendar on the page. It exists from
 * the start and outside the parts that get replaced, so screen readers
 * hear each update.
 *
 * @param {string} text Message.
 */
let status = null;
const announce = ( text ) => {
	if ( ! status ) {
		status = document.createElement( 'div' );
		status.setAttribute( 'role', 'status' );
		status.className = 'feriae-visually-hidden';
		Object.assign( status.style, {
			position: 'absolute',
			width: '1px',
			height: '1px',
			overflow: 'hidden',
			clip: 'rect(0 0 0 0)',
			whiteSpace: 'nowrap',
		} );
		document.body.appendChild( status );
	}
	status.textContent = '';
	// A beat later, so the same text twice is still read.
	window.setTimeout( () => ( status.textContent = text ), 50 );
};

/**
 * Reads out how many events match after an update.
 *
 * @param {string} regionId Calendar region id.
 */
const announceResults = ( regionId ) => {
	const region = document.getElementById( regionId );
	const text =
		region?.querySelector( '[data-feriae-status]' )?.textContent ||
		region?.querySelector( '.feriae-calendar__empty' )?.textContent ||
		region?.querySelector( '.feriae-calendar__title' )?.textContent ||
		'';
	announce( text.trim() );
};

/**
 * The URL a filter form asks for, keeping only filled fields.
 *
 * @param {HTMLFormElement} form Filter form.
 * @return {string} URL.
 */
const formUrl = ( form ) => {
	const url = new URL( form.action, window.location.href );
	for ( const [ key, value ] of new window.FormData( form ) ) {
		if ( value ) {
			// Append: checkbox filters send several values for one name.
			url.searchParams.append( key, value );
		}
	}
	return url.toString();
};

/**
 * Finds the control a visitor was using, in the updated calendar.
 *
 * @param {string}             formId Form id.
 * @param {HTMLInputElement|*} field  The control before the update.
 * @return {HTMLElement|null} The same control after it.
 */
const sameControl = ( formId, field ) => {
	const form = document.getElementById( formId );
	if ( ! form || ! field?.name ) {
		return null;
	}
	const named = [ ...form.elements ].filter(
		( el ) => el.name === field.name
	);
	return (
		( field.type === 'checkbox' || field.type === 'radio'
			? named.find( ( el ) => el.value === field.value )
			: named[ 0 ] ) || null
	);
};

let searchTimer = null;

/**
 * Applies a filter form in place, keeping focus on the control in use.
 *
 * @param {HTMLFormElement} form  Filter form.
 * @param {HTMLElement}     field Control that changed.
 */
function* applyFilters( form, field ) {
	const regionId = form.closest( '[data-wp-router-region]' )?.id;
	const formId = form.id;
	const caret = field?.type === 'search' ? field.selectionStart : null;
	const { actions } = yield import( '@wordpress/interactivity-router' );
	yield actions.navigate( formUrl( form ) );
	const again = sameControl( formId, field );
	if ( again && again.ownerDocument.activeElement !== again ) {
		again.focus( { preventScroll: true } );
		if ( null !== caret && again.setSelectionRange ) {
			again.setSelectionRange( caret, caret );
		}
	}
	announceResults( regionId );
}

// Popup details by URL: one request per event date, shared by prefetch and open.
// A failed request is forgotten, so the next open tries again.
const details = new Map();
const loadDetails = ( src ) => {
	if ( ! details.has( src ) ) {
		details.set(
			src,
			window
				.fetch( src, { credentials: 'same-origin' } )
				.then( ( response ) =>
					response.ok ? response.json() : null
				)
				.catch( () => null )
				.then( ( data ) => {
					if ( ! data ) {
						details.delete( src );
					}
					return data;
				} )
		);
	}
	return details.get( src );
};

/**
 * Closes a filter sheet and returns focus to its button.
 *
 * @param {HTMLFormElement} form Filter form.
 */
const closeSheet = ( form ) => {
	if ( ! form ) {
		return;
	}
	form.classList.remove( 'is-open' );
	document.documentElement.classList.remove( 'feriae-sheet-open' );
	const toggle = form.querySelector( '.feriae-calendar__filters-toggle' );
	toggle?.setAttribute( 'aria-expanded', 'false' );
	toggle?.focus();
};

store( 'feriae/calendar', {
	callbacks: {
		/** Opens or closes the native modal dialog to match context. */
		syncDialog() {
			const { ref } = getElement();
			const context = getContext();
			if ( context.popupOpen && ! ref.open ) {
				ref.showModal();
			} else if ( ! context.popupOpen && ref.open ) {
				ref.close();
			}
		},
	},
	actions: {
		/** Shows an event's summary popup instead of following the link. */
		openEvent: withSyncEvent( function* ( event ) {
			if ( isModifiedClick( event ) ) {
				return;
			}
			event.preventDefault();
			const context = getContext();
			opener = getElement().ref;
			// Open at once with what the link carries; the details follow.
			context.popup = context.event;
			context.popupOpen = true;
			const { src } = context.event;
			if ( ! src ) {
				return; // Everything inline (the settings preview).
			}
			const data = yield loadDetails( src );
			// Still the same event (another may have been opened meanwhile).
			if ( context.popup.src === src ) {
				context.popup = {
					...context.popup,
					...( data || {} ),
					loading: false,
				};
			}
		} ),
		/** Fetches an event's details ahead of a click (hover, keyboard focus). */
		prefetchEvent() {
			const { src } = getContext().event || {};
			if ( src ) {
				loadDetails( src );
			}
		},
		closePopup() {
			getContext().popupOpen = false;
		},
		/** Escape (or close()) fired the dialog's close event. */
		dialogClosed() {
			getContext().popupOpen = false;
			opener?.focus();
			opener = null;
		},
		/**
		 * A click on the backdrop (outside the inner box) closes the popup.
		 *
		 * @param {MouseEvent} event Click event.
		 */
		dialogBackdrop( event ) {
			const { ref } = getElement();
			if ( event.target === ref ) {
				getContext().popupOpen = false;
			}
		},
		/**
		 * The form's button ("Show events"): applies everything at once. On a
		 * phone it also closes the sheet and returns to its button.
		 */
		filter: withSyncEvent( function* ( event ) {
			event.preventDefault();
			window.clearTimeout( searchTimer );
			const { ref } = getElement();
			const form = ref.closest( 'form' ) || ref;
			const regionId = form.closest( '[data-wp-router-region]' )?.id;
			const formId = form.id;
			const wasOpen = form.classList.contains( 'is-open' );
			const { actions } = yield import(
				'@wordpress/interactivity-router'
			);
			yield actions.navigate( formUrl( form ) );
			if ( wasOpen ) {
				document
					.getElementById( formId )
					?.querySelector( '.feriae-calendar__filters-toggle' )
					?.focus();
			}
			announceResults( regionId );
		} ),
		/** A choice changed: apply it now, unless it's in the phone sheet. */
		filterChange: withSyncEvent( function* ( event ) {
			if ( inSheet() ) {
				return;
			}
			const field = event.target;
			const form = field.form;
			if ( form ) {
				yield* applyFilters( form, field );
			}
		} ),
		/**
		 * Typing in search: apply after a pause, unless in the phone sheet.
		 *
		 * @param {InputEvent} event Input event from the search box.
		 */
		searchInput( event ) {
			if ( inSheet() ) {
				return;
			}
			const field = event.target;
			window.clearTimeout( searchTimer );
			searchTimer = window.setTimeout( () => {
				const form = field.form;
				if ( ! form || ! document.contains( field ) ) {
					return;
				}
				// Outside an action now: drive the generator by hand.
				const run = applyFilters( form, field );
				const step = ( value ) => {
					const next = run.next( value );
					if ( ! next.done ) {
						Promise.resolve( next.value ).then( step );
					}
				};
				step();
			}, 500 );
		},
		/** A chip or "Clear all": update in place, then keep focus nearby. */
		removeFilter: withSyncEvent( function* ( event ) {
			if ( isModifiedClick( event ) ) {
				return;
			}
			event.preventDefault();
			const { ref } = getElement();
			const regionId = ref.closest( '[data-wp-router-region]' )?.id;
			const { actions } = yield import(
				'@wordpress/interactivity-router'
			);
			yield actions.navigate( ref.href );
			// The chip is gone: the next one, else the filter form.
			const region = document.getElementById( regionId );
			(
				region?.querySelector( '.feriae-calendar__chip' ) ||
				region?.querySelector(
					'.feriae-calendar__filters-toggle:not([hidden])'
				) ||
				region?.querySelector(
					'.feriae-calendar__filters :is(select, input:not([type=hidden]))'
				) ||
				region?.querySelector( '.feriae-calendar__title' )
			)?.focus( { preventScroll: true } );
			announceResults( regionId );
		} ),
		/** Phone: open the filters as a sheet. */
		openSheet() {
			const { ref } = getElement();
			const form = ref.closest( 'form' );
			form.classList.add( 'is-open' );
			ref.setAttribute( 'aria-expanded', 'true' );
			document.documentElement.classList.add( 'feriae-sheet-open' );
			form.querySelector(
				'.feriae-calendar__filters-body :is(select, input:not([type=hidden]), summary)'
			)?.focus();
		},
		closeSheet() {
			const { ref } = getElement();
			closeSheet( ref.closest( 'form' ) );
		},
		/**
		 * In the open sheet: Escape closes it, and Tab stays inside it.
		 *
		 * @param {KeyboardEvent} event Key event.
		 */
		sheetKeys: withSyncEvent( ( event ) => {
			const form = event.currentTarget;
			if ( ! form.classList.contains( 'is-open' ) ) {
				return;
			}
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				closeSheet( form );
				return;
			}
			if ( event.key !== 'Tab' ) {
				return;
			}
			const body = form.querySelector( '.feriae-calendar__filters-body' );
			const focusable = [
				...body.querySelectorAll(
					'button, select, input:not([type=hidden]), summary, a[href]'
				),
			].filter( ( el ) => el.offsetParent !== null );
			const first = focusable[ 0 ];
			const last = focusable[ focusable.length - 1 ];
			const active = form.ownerDocument.activeElement;
			if ( event.shiftKey && active === first ) {
				event.preventDefault();
				last.focus();
			} else if ( ! event.shiftKey && active === last ) {
				event.preventDefault();
				first.focus();
			}
		} ),
		navigate: withSyncEvent( function* ( event ) {
			if ( isModifiedClick( event ) ) {
				return;
			}
			event.preventDefault();

			const { ref } = getElement();
			const regionId = ref.closest( '[data-wp-router-region]' )?.id;
			const { actions } = yield import(
				'@wordpress/interactivity-router'
			);
			yield actions.navigate( ref.href );

			// Move focus to the new heading so screen reader users hear the change.
			focusTitle( regionId );
		} ),
	},
} );
