/**
 * The helper the RSVP and ticket forms use to send their fields as JSON.
 */
const { test, expect } = require( '@playwright/test' );
const {
	default: formObject,
} = require( '../../src/modules/shared/form-object' );

test.describe( 'Form fields as JSON', () => {
	const read = ( fields ) => {
		global.window = {
			// Stands in for the browser's: a form is a list of [ name, value ].
			FormData: class {
				constructor( form ) {
					return form;
				}
			},
		};
		try {
			return JSON.parse( JSON.stringify( formObject( fields ) ) );
		} finally {
			delete global.window;
		}
	};

	test( 'nests fields and lists as PHP does', () => {
		expect(
			read( [
				[ 'name', 'Ada' ],
				[ 'attendees[0][fields][diet][]', 'vegan' ],
				[ 'attendees[0][fields][diet][]', 'nuts' ],
				[ 'tickets[7]', '2' ],
			] )
		).toEqual( {
			name: 'Ada',
			attendees: { 0: { fields: { diet: [ 'vegan', 'nuts' ] } } },
			tickets: { 7: '2' },
		} );
	} );

	test( 'a field named __proto__ is only a key', () => {
		read( [ [ 'a[__proto__][polluted]', 'yes' ] ] );
		const reached = {}.polluted;
		delete Object.prototype.polluted;
		expect( reached ).toBeUndefined();

		const { fields } = read( [ [ 'fields[__proto__]', 'answer' ] ] );
		expect( Object.keys( fields ) ).toEqual( [ '__proto__' ] );
	} );
} );
