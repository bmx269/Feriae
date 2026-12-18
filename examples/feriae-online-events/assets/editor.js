/**
 * The "Online meeting link" field in Feriae's Event panel.
 *
 * Feriae's panels contain SlotFill slots: FeriaeEventPanel, FeriaeVenuePanel,
 * and FeriaeOrganizerPanel. A Fill receives the post's meta and a setMeta
 * function; whatever setMeta changes is saved with the post, in the block
 * editor and in the classic editor's Event details box alike.
 *
 * scope: 'feriae' is what makes the field show in both editors.
 *
 * Plain JavaScript with the wp.* globals, so there's nothing to build. With the
 * wp-scripts build tool you could write the same thing in JSX and imports.
 */
/**
 * @param {Object} wp WordPress script globals.
 */
( function ( wp ) {
	const { registerPlugin } = wp.plugins;
	const { Fill, TextControl, ToggleControl } = wp.components;
	const { createElement: el, Fragment } = wp.element;
	const { __ } = wp.i18n;

	// Registered in PHP with feriae/meta_fields.
	const META_KEY = '_feriae_online_events_url';
	const PRIVATE_KEY = '_feriae_online_events_private';

	/**
	 * Whether the text is a full web address. The server keeps only these
	 * (Module::sanitize_url), so this is the same test, run as you type.
	 *
	 * @param {string} value Field text.
	 * @return {boolean} True for http(s) links with a real host name.
	 */
	function isFullUrl( value ) {
		try {
			const url = new URL( value.trim() );
			return (
				/^https?:\/\//i.test( value.trim() ) &&
				url.hostname.includes( '.' )
			);
		} catch ( e ) {
			return false;
		}
	}

	// Set in PHP: whether the RSVP module is on.
	const RSVP = !! window.feriaeOnlineEvents?.rsvp;

	function OnlineLinkFields( { meta, setMeta } ) {
		const value = meta[ META_KEY ] || '';
		const isPrivate = !! meta[ PRIVATE_KEY ];
		const invalid = '' !== value.trim() && ! isFullUrl( value );

		let help;
		if ( invalid ) {
			// Shown in the editor's error red, so it reads as a problem.
			help = el(
				'span',
				{ style: { color: '#cc1818' } },
				__(
					'This isn’t a full link, so it won’t be saved. Paste the whole address, starting with https://.',
					'feriae-online-events'
				)
			);
		} else if ( isPrivate && ! RSVP ) {
			help = __(
				'Not shown anywhere: this link is only for people who RSVP, and RSVP is switched off.',
				'feriae-online-events'
			);
		} else if ( isPrivate ) {
			help = __(
				'Private: sent only to people who RSVP “going”, in their confirmation email. Anyone who RSVP’d before you added it gets it the next time they change their RSVP. Not sent once the date ends or is cancelled or postponed.',
				'feriae-online-events'
			);
		} else {
			help = __(
				'Public: anyone who can see the event sees this link, on the event page, in the popup, and in calendar feeds. Hidden once the date ends or is cancelled or postponed.',
				'feriae-online-events'
			);
		}

		return el(
			Fragment,
			null,
			el( TextControl, {
				__next40pxDefaultSize: true,
				__nextHasNoMarginBottom: true,
				type: 'url',
				label: __( 'Online meeting link', 'feriae-online-events' ),
				placeholder: 'https://',
				help,
				'aria-invalid': invalid,
				value,
				onChange: ( next ) => setMeta( { [ META_KEY ]: next } ),
			} ),
			// Offered when RSVP is on, and kept while set so it can be undone.
			( RSVP || isPrivate ) &&
				el( ToggleControl, {
					__nextHasNoMarginBottom: true,
					label: __(
						'Only for people who RSVP',
						'feriae-online-events'
					),
					checked: isPrivate,
					onChange: ( next ) => setMeta( { [ PRIVATE_KEY ]: next } ),
				} )
		);
	}

	registerPlugin( 'feriae-online-events', {
		scope: 'feriae',
		render: () =>
			el( Fill, { name: 'FeriaeEventPanel' }, ( fillProps ) =>
				el( OnlineLinkFields, fillProps )
			),
	} );
} )( window.wp );
