import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useState } from '@wordpress/element';

const SETTINGS = 'feriae_settings';
const MODULES = 'feriae_modules';
const SETUP = 'feriae_setup_complete';

/**
 * Loads and saves plugin options through the core /wp/v2/settings endpoint.
 *
 * @return {Object} State and actions.
 */
export default function useSettings() {
	const [ settings, setSettings ] = useState( null );
	const [ modules, setModules ] = useState( [] );
	const [ status, setStatus ] = useState( { saving: false, error: null } );
	// What the server has, to tell when the screen differs (unsaved changes).
	const [ stored, setStored ] = useState( null );
	const snapshot = ( s, m ) => JSON.stringify( [ s, [ ...m ].sort() ] );

	useEffect( () => {
		apiFetch( { path: '/wp/v2/settings' } )
			.then( ( data ) => {
				setSettings( data[ SETTINGS ] || {} );
				setModules( data[ MODULES ] || [] );
				setStored(
					snapshot( data[ SETTINGS ] || {}, data[ MODULES ] || [] )
				);
			} )
			.catch( ( error ) => setStatus( { saving: false, error } ) );
	}, [] );

	const dirty =
		stored !== null &&
		settings !== null &&
		snapshot( settings, modules ) !== stored;

	// Leaving with unsaved changes: the browser asks first.
	useEffect( () => {
		if ( ! dirty ) {
			return;
		}
		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	const update = useCallback(
		( changes ) =>
			setSettings( ( current ) => ( { ...current, ...changes } ) ),
		[]
	);

	const save = useCallback(
		async ( extra = {} ) => {
			setStatus( { saving: true, error: null } );
			try {
				const data = await apiFetch( {
					path: '/wp/v2/settings',
					method: 'POST',
					data: {
						[ SETTINGS ]: settings,
						[ MODULES ]: [ ...new Set( modules ) ],
						...extra,
					},
				} );
				// The server sanitises (e.g. adds module dependencies); show what was stored.
				setSettings( data[ SETTINGS ] );
				setModules( data[ MODULES ] );
				setStored( snapshot( data[ SETTINGS ], data[ MODULES ] ) );
				setStatus( { saving: false, error: null } );
				return true;
			} catch ( error ) {
				setStatus( { saving: false, error } );
				return false;
			}
		},
		[ settings, modules ]
	);

	const completeSetup = useCallback(
		() => save( { [ SETUP ]: true } ),
		[ save ]
	);

	return {
		settings,
		update,
		modules,
		setModules,
		save,
		completeSetup,
		dirty,
		...status,
	};
}
