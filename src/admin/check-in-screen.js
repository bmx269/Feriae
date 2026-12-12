/**
 * Events → Check-in, as a reservation book: pick a date, then check people
 * in from its guest list.
 *
 * - The date list shows today first, then what's coming, with how many are
 *   in. "Earlier" lists past dates.
 * - The guest list keeps parties together. Tap Check in for one person or
 *   the whole party; Undo is beside anyone checked in. It refreshes every
 *   15 seconds, so several devices at one door agree.
 * - Scanning is an extra: the guest list's search field takes a pass code
 *   (typed, or from a handheld scanner, which types it and presses Enter),
 *   and "Scan with camera" reads QR codes where the browser can. A pass for
 *   another date is refused, not checked in.
 * - A pass's QR link opens its date's list with the person highlighted;
 *   checking in is still a tap.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs, removeQueryArgs } from '@wordpress/url';
import { Page } from '@wordpress/admin-ui';
import {
	Button,
	Fieldset,
	InputControl,
	Notice,
	Stack,
	Text,
} from '@wordpress/ui';
import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';

const PATH = '/feriae/v1/check-in';
const canScan = typeof window !== 'undefined' && 'BarcodeDetector' in window;

/**
 * A pass code from what was typed or scanned: the code itself, or a
 * check-in link carrying it.
 *
 * @param {string} value Input.
 * @return {string} Upper-case code, or ''.
 */
function codeFrom( value ) {
	const text = String( value ).trim();
	const match = text.match( /[?&]code=([A-Za-z0-9]+)/ );
	const code = ( match ? match[ 1 ] : text ).toUpperCase();
	return /^[A-Z0-9]{6,32}$/.test( code ) ? code : '';
}

/**
 * Keeps the open list in the address, so a reload stays on it.
 *
 * @param {Object|null} date { event, sequence } or null for the date list.
 */
function remember( date ) {
	let url = removeQueryArgs(
		window.location.href,
		'code',
		'event',
		'sequence'
	);
	if ( date ) {
		url = addQueryArgs( url, {
			event: date.event,
			sequence: date.sequence,
		} );
	}
	window.history.replaceState( null, '', url );
}

function Progress( { done, total } ) {
	return (
		<span className="feriae-door__progress" aria-hidden="true">
			<span
				className="feriae-door__progress-bar"
				style={ {
					width: total ? `${ ( done / total ) * 100 }%` : 0,
				} }
			/>
		</span>
	);
}

/**
 * The dates that have bookings.
 *
 * @param {Object}   props
 * @param {Function} props.onOpen Receives { event, sequence } and a person to highlight.
 */
function DateList( { onOpen } ) {
	const [ when, setWhen ] = useState( 'upcoming' );
	const [ dates, setDates ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ code, setCode ] = useState( '' );

	useEffect( () => {
		setDates( null );
		apiFetch( { path: addQueryArgs( `${ PATH }/dates`, { when } ) } )
			.then( setDates )
			.catch( ( e ) => setError( e.message ) );
	}, [ when ] );

	const groups = useMemo( () => {
		const out = [];
		( dates || [] ).forEach( ( date ) => {
			const last = out[ out.length - 1 ];
			if ( last && last.day === date.day ) {
				last.dates.push( date );
			} else {
				out.push( {
					day: date.day,
					label: date.day_label,
					dates: [ date ],
				} );
			}
		} );
		return out;
	}, [ dates ] );

	const find = async ( event ) => {
		event.preventDefault();
		const value = codeFrom( code );
		if ( ! value ) {
			return;
		}
		try {
			const data = await apiFetch( {
				path: addQueryArgs( PATH, { code: value } ),
			} );
			onOpen(
				{
					event: data.attendee.event_id,
					sequence: data.attendee.sequence,
				},
				data.attendee.id
			);
		} catch ( e ) {
			setError( e.message );
		}
	};

	return (
		<Stack direction="column" gap="lg" className="feriae-door">
			<Stack direction="row" gap="lg" wrap="wrap" align="start">
				<Fieldset.Root>
					<Fieldset.Legend>
						{ __( 'Dates', 'feriae' ) }
					</Fieldset.Legend>
					<div className="feriae-door__tabs">
						<Button
							variant={
								when === 'upcoming' ? 'solid' : 'outline'
							}
							aria-pressed={ when === 'upcoming' }
							onClick={ () => setWhen( 'upcoming' ) }
						>
							{ __( 'Today and upcoming', 'feriae' ) }
						</Button>
						<Button
							variant={ when === 'past' ? 'solid' : 'outline' }
							aria-pressed={ when === 'past' }
							onClick={ () => setWhen( 'past' ) }
						>
							{ __( 'Earlier', 'feriae' ) }
						</Button>
					</div>
				</Fieldset.Root>
				<form onSubmit={ find } className="feriae-door__find">
					<InputControl
						label={ __( 'Find a pass', 'feriae' ) }
						description={ __(
							'Type or scan a pass code to open its list.',
							'feriae'
						) }
						value={ code }
						onValueChange={ setCode }
						autoComplete="off"
						autoCapitalize="characters"
						spellCheck={ false }
					/>
				</form>
			</Stack>

			{ error && (
				<Notice.Root intent="error">
					<Notice.Description>{ error }</Notice.Description>
				</Notice.Root>
			) }

			{ dates === null && ! error && (
				<Text>{ __( 'Loading…', 'feriae' ) }</Text>
			) }
			{ dates?.length === 0 && (
				<Text>
					{ when === 'upcoming'
						? __(
								'No bookings today or coming up. Dates appear here once someone RSVPs or buys a ticket.',
								'feriae'
						  )
						: __( 'No earlier dates with bookings.', 'feriae' ) }
				</Text>
			) }

			{ groups.map( ( group ) => (
				<section
					key={ group.day }
					aria-labelledby={ `feriae-door-day-${ group.day }` }
				>
					<h2
						id={ `feriae-door-day-${ group.day }` }
						className="feriae-door__day"
					>
						{ group.label }
					</h2>
					<ul className="feriae-door__dates">
						{ group.dates.map( ( date ) => (
							<li key={ `${ date.event }-${ date.sequence }` }>
								<button
									type="button"
									className="feriae-door__date"
									onClick={ () => onOpen( date ) }
								>
									<span className="feriae-door__date-title">
										{ date.title }
									</span>
									<span className="feriae-door__meta">
										{ [ date.when, date.venue ]
											.filter( Boolean )
											.join( ' · ' ) }
									</span>
									{ date.called_off && (
										<span className="feriae-door__flag">
											{ date.called_off }
										</span>
									) }
									<span className="feriae-door__count">
										{ sprintf(
											/* translators: 1: people checked in, 2: people booked */
											__(
												'%1$d of %2$d checked in',
												'feriae'
											),
											date.checked_in,
											date.going
										) }
									</span>
									<Progress
										done={ date.checked_in }
										total={ date.going }
									/>
								</button>
							</li>
						) ) }
					</ul>
				</section>
			) ) }
		</Stack>
	);
}

/**
 * One person on the list.
 *
 * @param {Object}   props
 * @param {Object}   props.person      Person.
 * @param {boolean}  props.busy        A request is running.
 * @param {boolean}  props.highlighted Opened from their pass.
 * @param {Function} props.onCheck     Receives ids and whether to undo.
 */
function Person( { person, busy, highlighted, onCheck } ) {
	const ref = useRef();
	useEffect( () => {
		if ( highlighted ) {
			ref.current?.scrollIntoView( { block: 'center' } );
		}
	}, [ highlighted ] );
	return (
		<li
			ref={ ref }
			className={ `feriae-door__person${
				person.checked_in ? ' is-in' : ''
			}${ highlighted ? ' is-highlighted' : '' }` }
		>
			<span className="feriae-door__who">
				<span className="feriae-door__name">{ person.name }</span>
				<span className="feriae-door__meta">
					{ [ person.ticket, person.code ]
						.filter( Boolean )
						.join( ' · ' ) }
				</span>
			</span>
			{ person.checked_in ? (
				<span className="feriae-door__done">
					<span className="feriae-door__time">
						{ sprintf(
							/* translators: %s: time */
							__( 'In at %s', 'feriae' ),
							person.checked_in_at
						) }
					</span>
					<Button
						variant="minimal"
						size="small"
						disabled={ busy }
						onClick={ () => onCheck( [ person.id ], true ) }
					>
						{ __( 'Undo', 'feriae' ) }
						<span className="screen-reader-text">
							{ ` ${ person.name }` }
						</span>
					</Button>
				</span>
			) : (
				<Button
					disabled={ busy }
					onClick={ () => onCheck( [ person.id ] ) }
				>
					{ __( 'Check in', 'feriae' ) }
					<span className="screen-reader-text">
						{ ` ${ person.name }` }
					</span>
				</Button>
			) }
		</li>
	);
}

/**
 * One date's guest list.
 *
 * @param {Object}   props
 * @param {Object}   props.date      { event, sequence }.
 * @param {number}   props.highlight Attendee to point out.
 * @param {Function} props.onBack    Back to the dates.
 */
function GuestList( { date, highlight, onBack } ) {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ query, setQuery ] = useState( '' );
	const [ show, setShow ] = useState( 'all' );
	const [ status, setStatus ] = useState( null );
	const [ scanning, setScanning ] = useState( false );
	const input = useRef();
	const video = useRef();
	const path = `${ PATH }/dates/${ date.event }/${ date.sequence }`;

	const load = useCallback(
		() =>
			apiFetch( { path } )
				.then( ( next ) => {
					setData( next );
					setError( '' );
				} )
				.catch( ( e ) => setError( e.message ) ),
		[ path ]
	);

	useEffect( () => {
		load();
		// Other devices at the door check people in too.
		const timer = window.setInterval( () => {
			if ( ! document.hidden ) {
				load();
			}
		}, 15000 );
		return () => window.clearInterval( timer );
	}, [ load ] );

	const check = useCallback(
		async ( ids, undo = false ) => {
			setBusy( true );
			try {
				const next = await apiFetch( {
					path,
					method: 'POST',
					data: { ids, undo },
				} );
				setData( next );
				const named = ( result ) =>
					next.people.find( ( p ) => p.id === result.id )?.name ||
					__( 'Someone', 'feriae' );
				const by = ( kind ) =>
					next.results
						.filter( ( r ) => r.result === kind )
						.map( named )
						.join( ', ' );
				const parts = [];
				const say = ( template, names ) =>
					names && parts.push( sprintf( template, names ) );
				say(
					/* translators: %s: names */
					__( 'Checked in: %s.', 'feriae' ),
					by( 'checked_in' )
				);
				say(
					/* translators: %s: names */
					__( 'Check-in undone: %s.', 'feriae' ),
					by( 'undone' )
				);
				say(
					/* translators: %s: names */
					__( 'Already checked in: %s.', 'feriae' ),
					by( 'already' )
				);
				const refused = next.results.filter( ( r ) => r.message );
				refused.forEach( ( r ) =>
					parts.push( `${ named( r ) }: ${ r.message }` )
				);
				setStatus( {
					intent: refused.length ? 'warning' : 'success',
					message: parts.join( ' ' ),
				} );
			} catch ( e ) {
				setStatus( { intent: 'error', message: e.message } );
			}
			setBusy( false );
		},
		[ path ]
	);

	// A code, typed or scanned: someone on this list, or why not.
	const scanned = useCallback(
		async ( value ) => {
			const code = codeFrom( value );
			if ( ! code || ! data ) {
				return false;
			}
			const person = data.people.find( ( p ) => p.code === code );
			if ( person && person.status === 'going' ) {
				if ( person.checked_in ) {
					setStatus( {
						intent: 'warning',
						message: sprintf(
							/* translators: 1: name, 2: time */
							__(
								'%1$s was already checked in at %2$s.',
								'feriae'
							),
							person.name,
							person.checked_in_at
						),
					} );
				} else {
					await check( [ person.id ] );
				}
				return true;
			}
			if ( person ) {
				setStatus( {
					intent: 'error',
					message: `${ person.name }: ${ person.reason }`,
				} );
				return true;
			}
			// Not on this list: the server says whose it is, without checking in.
			try {
				await apiFetch( {
					path: PATH,
					method: 'POST',
					data: {
						code,
						event: date.event,
						sequence: date.sequence,
					},
				} );
				load();
			} catch ( e ) {
				setStatus( { intent: 'error', message: e.message } );
			}
			return true;
		},
		[ data, check, date, load ]
	);

	// Camera scanning, where the browser can read QR codes itself.
	useEffect( () => {
		if ( ! scanning ) {
			return undefined;
		}
		let stream;
		let timer;
		let last = '';
		let cancelled = false;
		const detector = new window.BarcodeDetector( {
			formats: [ 'qr_code' ],
		} );
		window.navigator.mediaDevices
			.getUserMedia( { video: { facingMode: 'environment' } } )
			.then( ( media ) => {
				if ( cancelled ) {
					media.getTracks().forEach( ( track ) => track.stop() );
					return;
				}
				stream = media;
				video.current.srcObject = media;
				video.current.play();
				timer = window.setInterval( async () => {
					const found = await detector
						.detect( video.current )
						.catch( () => [] );
					const value = found[ 0 ]?.rawValue || '';
					// The same pass stays in view for a while: read it once.
					if ( value !== last ) {
						last = value;
						if ( value ) {
							scanned( value );
						}
					}
				}, 400 );
			} )
			.catch( () => {
				setScanning( false );
				setStatus( {
					intent: 'error',
					message: __(
						'The camera isn’t available. Allow camera access (the site must use HTTPS), or type the code.',
						'feriae'
					),
				} );
			} );
		return () => {
			cancelled = true;
			window.clearInterval( timer );
			stream?.getTracks().forEach( ( track ) => track.stop() );
		};
	}, [ scanning, scanned ] );

	const people = useMemo( () => data?.people || [], [ data ] );
	const going = useMemo(
		() => people.filter( ( p ) => p.status === 'going' ),
		[ people ]
	);
	const away = people.filter( ( p ) => p.status !== 'going' );
	const arrived = going.filter( ( p ) => p.checked_in ).length;

	// Parties together, in name order; filtered by the search and the tabs.
	const parties = useMemo( () => {
		const needle = query.trim().toLowerCase();
		const match = ( p ) =>
			! needle ||
			p.name.toLowerCase().includes( needle ) ||
			p.email.toLowerCase().includes( needle ) ||
			p.code.toLowerCase() === needle;
		const keep = ( p ) =>
			( show === 'all' ||
				( show === 'waiting' && ! p.checked_in ) ||
				( show === 'in' && p.checked_in ) ) &&
			match( p );
		const byParty = new Map();
		going.forEach( ( p ) => {
			byParty.set( p.party, [ ...( byParty.get( p.party ) || [] ), p ] );
		} );
		return [ ...byParty.values() ]
			.filter( ( members ) => members.some( keep ) )
			.sort( ( a, b ) => a[ 0 ].name.localeCompare( b[ 0 ].name ) );
	}, [ going, query, show ] );

	if ( ! data ) {
		return (
			<Stack direction="column" gap="lg" className="feriae-door">
				<div>
					<Button variant="minimal" onClick={ onBack }>
						{ __( '← All dates', 'feriae' ) }
					</Button>
				</div>
				{ error ? (
					<Notice.Root intent="error">
						<Notice.Description>{ error }</Notice.Description>
					</Notice.Root>
				) : (
					<Text>{ __( 'Loading…', 'feriae' ) }</Text>
				) }
			</Stack>
		);
	}

	const tabs = [
		[ 'all', __( 'Everyone', 'feriae' ), going.length ],
		[ 'waiting', __( 'Not checked in', 'feriae' ), going.length - arrived ],
		[ 'in', __( 'Checked in', 'feriae' ), arrived ],
	];

	return (
		<Stack direction="column" gap="lg" className="feriae-door">
			<div>
				<Button variant="minimal" onClick={ onBack }>
					{ __( '← All dates', 'feriae' ) }
				</Button>
			</div>
			<header className="feriae-door__header">
				<h2 className="feriae-door__title">{ data.date.title }</h2>
				<p className="feriae-door__meta">
					{ [ data.date.when, data.date.venue ]
						.filter( Boolean )
						.join( ' · ' ) }
				</p>
				<p className="feriae-door__tally">
					<strong>
						{ sprintf(
							/* translators: 1: people checked in, 2: people booked */
							__( '%1$d of %2$d checked in', 'feriae' ),
							arrived,
							going.length
						) }
					</strong>
					{ data.counts.tickets.length > 1 &&
						data.counts.tickets.map( ( t ) => (
							<span key={ t.name }>
								{ sprintf(
									/* translators: 1: ticket type, 2: checked in, 3: booked */
									__( '%1$s: %2$d of %3$d', 'feriae' ),
									t.name,
									t.checked_in,
									t.going
								) }
							</span>
						) ) }
				</p>
				<Progress done={ arrived } total={ going.length } />
			</header>

			{ data.date.called_off && (
				<Notice.Root intent="error">
					<Notice.Description>
						{ data.date.called_off }
					</Notice.Description>
				</Notice.Root>
			) }
			{ ! data.date.is_today && ! data.date.called_off && (
				<Notice.Root intent="warning">
					<Notice.Description>
						{ sprintf(
							/* translators: %s: date and time */
							__( 'This list is for %s, not today.', 'feriae' ),
							data.date.when
						) }
					</Notice.Description>
				</Notice.Root>
			) }

			<Stack direction="row" gap="sm" align="end" wrap="wrap">
				<form
					className="feriae-door__find"
					onSubmit={ async ( event ) => {
						event.preventDefault();
						if ( await scanned( query ) ) {
							setQuery( '' );
						}
						input.current?.focus();
					} }
				>
					<InputControl
						ref={ input }
						label={ __( 'Find a guest', 'feriae' ) }
						description={ __(
							'Name, email, or pass code. A handheld scanner can type here too.',
							'feriae'
						) }
						value={ query }
						onValueChange={ setQuery }
						autoComplete="off"
						spellCheck={ false }
						type="search"
					/>
				</form>
				{ canScan && (
					<Button
						variant="outline"
						onClick={ () => setScanning( ! scanning ) }
					>
						{ scanning
							? __( 'Stop camera', 'feriae' )
							: __( 'Scan with camera', 'feriae' ) }
					</Button>
				) }
			</Stack>

			{ scanning && (
				<video
					ref={ video }
					className="feriae-door__video"
					muted
					playsInline
					aria-label={ __( 'Camera', 'feriae' ) }
				/>
			) }

			<div
				role="status"
				aria-live="polite"
				className="feriae-door__status"
			>
				{ status && (
					<Notice.Root intent={ status.intent }>
						<Notice.Description>
							{ status.message }
						</Notice.Description>
					</Notice.Root>
				) }
			</div>

			<div
				className="feriae-door__tabs"
				role="group"
				aria-label={ __( 'Show', 'feriae' ) }
			>
				{ tabs.map( ( [ key, label, count ] ) => (
					<Button
						key={ key }
						variant={ show === key ? 'solid' : 'outline' }
						aria-pressed={ show === key }
						onClick={ () => setShow( key ) }
					>
						{ `${ label } (${ count })` }
					</Button>
				) ) }
			</div>

			{ parties.length === 0 && (
				<Text>
					{ going.length
						? __( 'No one matches.', 'feriae' )
						: __(
								'No one is booked for this date yet.',
								'feriae'
						  ) }
				</Text>
			) }

			<ul className="feriae-door__parties">
				{ parties.map( ( members ) => {
					const waiting = members.filter( ( p ) => ! p.checked_in );
					const due = members.find( ( p ) => p.due )?.due;
					return (
						<li
							key={ members[ 0 ].party }
							className="feriae-door__party"
						>
							{ ( members.length > 1 || due ) && (
								<div className="feriae-door__party-head">
									<span>
										{ members.length > 1 &&
											sprintf(
												/* translators: 1: name, 2: number of people */
												_n(
													'%1$s’s party · %2$d person',
													'%1$s’s party · %2$d people',
													members.length,
													'feriae'
												),
												members[ 0 ].name,
												members.length
											) }
										{ due && (
											<span className="feriae-door__flag">
												{ sprintf(
													/* translators: %s: amount */
													__(
														'Pay at the door: %s',
														'feriae'
													),
													due
												) }
											</span>
										) }
									</span>
									{ members.length > 1 &&
										waiting.length > 0 && (
											<Button
												variant="outline"
												disabled={ busy }
												onClick={ () =>
													check(
														waiting.map(
															( p ) => p.id
														)
													)
												}
											>
												{ sprintf(
													/* translators: %d: number of people */
													__(
														'Check in all %d',
														'feriae'
													),
													waiting.length
												) }
												<span className="screen-reader-text">
													{ ` ${ sprintf(
														/* translators: %s: name */
														__(
															'in %s’s party',
															'feriae'
														),
														members[ 0 ].name
													) }` }
												</span>
											</Button>
										) }
								</div>
							) }
							<ul>
								{ members.map( ( person ) => (
									<Person
										key={ person.id }
										person={ person }
										busy={ busy }
										highlighted={ person.id === highlight }
										onCheck={ check }
									/>
								) ) }
							</ul>
						</li>
					);
				} ) }
			</ul>

			{ away.length > 0 && (
				<details className="feriae-door__away">
					<summary>
						{ sprintf(
							/* translators: %d: number of people */
							__( 'Not attending (%d)', 'feriae' ),
							away.length
						) }
					</summary>
					<ul>
						{ away.map( ( person ) => (
							<li key={ person.id }>
								<span className="feriae-door__name">
									{ person.name }
								</span>{ ' ' }
								<span className="feriae-door__meta">
									{ [ person.ticket, person.reason ]
										.filter( Boolean )
										.join( ' · ' ) }
								</span>
							</li>
						) ) }
					</ul>
				</details>
			) }
		</Stack>
	);
}

export default function CheckInScreen( { root } ) {
	const [ date, setDate ] = useState( () =>
		root.dataset.event
			? {
					event: Number( root.dataset.event ),
					sequence: Number( root.dataset.sequence || 0 ),
			  }
			: null
	);
	const [ highlight, setHighlight ] = useState( 0 );
	const [ error, setError ] = useState( '' );

	const open = useCallback( ( next, person = 0 ) => {
		setDate( next ? { event: next.event, sequence: next.sequence } : null );
		setHighlight( person );
		remember( next );
		window.scrollTo( 0, 0 );
	}, [] );

	// A scanned pass opens this page with its code: open its list.
	useEffect( () => {
		const code = root.dataset.code;
		if ( ! code ) {
			return;
		}
		apiFetch( { path: addQueryArgs( PATH, { code } ) } )
			.then( ( data ) =>
				open(
					{
						event: data.attendee.event_id,
						sequence: data.attendee.sequence,
					},
					data.attendee.id
				)
			)
			.catch( ( e ) => setError( e.message ) );
	}, [ root, open ] );

	return (
		<Page
			hasPadding
			title={ __( 'Check-in', 'feriae' ) }
			subTitle={
				date
					? __(
							'Tap Check in as people arrive, or scan their pass.',
							'feriae'
					  )
					: __( 'Choose a date to open its guest list.', 'feriae' )
			}
		>
			{ error && (
				<Notice.Root intent="error">
					<Notice.Description>{ error }</Notice.Description>
				</Notice.Root>
			) }
			{ date ? (
				<GuestList
					key={ `${ date.event }-${ date.sequence }` }
					date={ date }
					highlight={ highlight }
					onBack={ () => open( null ) }
				/>
			) : (
				<DateList onOpen={ open } />
			) }
		</Page>
	);
}
