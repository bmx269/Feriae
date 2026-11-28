/**
 * Events → Import events: for each events plugin the site has data from
 * (The Events Calendar, Event Espresso), what it has, the import itself, its
 * report, a check, and an undo. WP-CLI runs the same (wp feriae import-tec,
 * wp feriae import-ee).
 */
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Page } from '@wordpress/admin-ui';
import {
	Button,
	ButtonLink,
	Card,
	Notice,
	Spinner,
	Stack,
	SwitchControl,
	Tabs,
	Text,
} from '@wordpress/ui';
import { useEffect, useState } from '@wordpress/element';

const config = window.feriaeAdmin || {};

const LABELS = {
	tribe_events: __( 'Events', 'feriae' ),
	tribe_venue: __( 'Venues', 'feriae' ),
	tribe_organizer: __( 'Organizers', 'feriae' ),
	tribe_event_series: __( 'Series', 'feriae' ),
	categories: __( 'Categories', 'feriae' ),
	'repeating (rset)': __( 'Repeating events', 'feriae' ),
	'tickets (on existing events)': __( 'Tickets', 'feriae' ),
	'attendees (on existing events)': __( 'Attendees', 'feriae' ),
	'attendees (deleted events, left behind)': __(
		'Attendees of deleted events (left behind)',
		'feriae'
	),
	detected: __( 'Detected', 'feriae' ),
	source: __( 'Imported from', 'feriae' ),
	plugin: __( 'Plugin', 'feriae' ),
	'dates kept in': __( 'Dates kept in', 'feriae' ),
	'has data for': __( 'Has data for', 'feriae' ),
	'repeating events': __( 'Repeating events', 'feriae' ),
	espresso_events: __( 'Events', 'feriae' ),
	espresso_venues: __( 'Venues', 'feriae' ),
	'events with several dates': __( 'Events with several dates', 'feriae' ),
	tickets: __( 'Tickets', 'feriae' ),
	'transactions (orders)': __( 'Orders', 'feriae' ),
	'registrations (attendees)': __( 'Attendees', 'feriae' ),
	'wait-listed registrations': __( 'Waitlisted', 'feriae' ),
	'incomplete checkouts (skipped)': __(
		'Incomplete checkouts (left behind)',
		'feriae'
	),
	'legacy per-date posts (skipped)': __(
		'Old per-date copies of repeating events (left behind)',
		'feriae'
	),
};

function Section( { title, children } ) {
	return (
		<Card.Root>
			<Card.Header>
				<Card.Title>{ title }</Card.Title>
			</Card.Header>
			<Card.Content>{ children }</Card.Content>
		</Card.Root>
	);
}

/**
 * A report value of any depth as a nested definition list.
 *
 * @param {Object} props
 * @param {*}      props.value Report value.
 */
function Report( { value } ) {
	if ( value === null || typeof value !== 'object' ) {
		return <span>{ String( value ) }</span>;
	}
	if ( Array.isArray( value ) ) {
		return value.length ? (
			<ul className="feriae-report__list">
				{ value.map( ( item, i ) => (
					<li key={ i }>
						<Report value={ item } />
					</li>
				) ) }
			</ul>
		) : (
			<span>—</span>
		);
	}
	return (
		<dl className="feriae-report">
			{ Object.entries( value ).map( ( [ key, item ] ) => (
				<div key={ key } className="feriae-report__row">
					<dt>{ LABELS[ key ] || key }</dt>
					<dd>
						<Report value={ item } />
					</dd>
				</div>
			) ) }
		</dl>
	);
}

/**
 * The notice shown after an import finishes.
 *
 * @param {Object} done  Finished import ({ last, pluginsActive }).
 * @param {string} label Source plugin name.
 * @return {string} Message.
 */
function importMessage( done, label ) {
	if ( done.last.deactivated.length ) {
		return sprintf(
			/* translators: %s: plugin names */
			__( 'Import complete. Turned off: %s.', 'feriae' ),
			done.last.deactivated.join( ', ' )
		);
	}
	if ( done.pluginsActive ) {
		return sprintf(
			/* translators: %s: plugin name */
			__(
				'Import complete. Turn off %s and its add-ons under Plugins.',
				'feriae'
			),
			label
		);
	}
	return __( 'Import complete.', 'feriae' );
}

/**
 * One source's import.
 *
 * @param {Object} props
 * @param {Object} props.source { id, label }.
 */
function SourceImport( { source } ) {
	const PATH = `/feriae/v1/import/${ source.id }`;
	const label = source.label;
	const [ state, setState ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	const [ deactivate, setDeactivate ] = useState( true );
	const [ confirmRollback, setConfirmRollback ] = useState( false );
	const [ done, setDone ] = useState( null );

	const load = () =>
		apiFetch( { path: PATH } ).then( setState ).catch( setError );

	useEffect( () => {
		load();
	}, [] );

	const run = async () => {
		setBusy( 'import' );
		setError( null );
		setDone( null );
		try {
			const last = await apiFetch( {
				path: PATH,
				method: 'POST',
				data: { deactivate },
			} );
			setDone( {
				kind: 'import',
				last,
				pluginsActive: state.plugins.length > 0,
			} );
			await load();
		} catch ( e ) {
			setError( e );
		}
		setBusy( '' );
	};

	const [ check, setCheck ] = useState( null );
	const verify = async () => {
		setBusy( 'verify' );
		setError( null );
		try {
			setCheck( await apiFetch( { path: `${ PATH }/verify` } ) );
		} catch ( e ) {
			setError( e );
		}
		setBusy( '' );
	};

	const rollback = async () => {
		setBusy( 'rollback' );
		setError( null );
		setDone( null );
		try {
			const result = await apiFetch( {
				path: `${ PATH }/rollback`,
				method: 'POST',
			} );
			setDone( { kind: 'rollback', result } );
			setConfirmRollback( false );
			await load();
		} catch ( e ) {
			setError( e );
		}
		setBusy( '' );
	};

	if ( ! state ) {
		return error ? (
			<Notice.Root intent="error">
				<Notice.Description>{ error.message }</Notice.Description>
			</Notice.Root>
		) : (
			<Spinner />
		);
	}

	const { preview, last } = state;
	const remaining = state.remaining > 0;

	return (
		<Stack direction="column" gap="lg">
			<div role="status" aria-live="polite">
				{ error && (
					<Notice.Root intent="error">
						<Notice.Description>
							{ error.message }
						</Notice.Description>
					</Notice.Root>
				) }
				{ done?.kind === 'import' && (
					<Notice.Root intent="success">
						<Notice.Description>
							{ importMessage( done, label ) }
						</Notice.Description>
					</Notice.Root>
				) }
				{ done?.kind === 'rollback' && (
					<Notice.Root
						intent={
							done.result.failed.length ? 'warning' : 'success'
						}
					>
						<Notice.Description>
							{ done.result.reactivated.length
								? sprintf(
										/* translators: %s: plugin names */
										__(
											'Import undone. Turned back on: %s.',
											'feriae'
										),
										done.result.reactivated.join( ', ' )
								  )
								: __( 'Import undone.', 'feriae' ) }{ ' ' }
							{ done.result.failed.length > 0 &&
								sprintf(
									/* translators: %s: plugin names */
									__(
										'Turn these back on under Plugins: %s.',
										'feriae'
									),
									done.result.failed.join( ', ' )
								) }
						</Notice.Description>
					</Notice.Root>
				) }
			</div>

			{ preview.error ? (
				<Notice.Root intent="warning">
					<Notice.Description>{ preview.error }</Notice.Description>
				</Notice.Root>
			) : (
				( remaining || last ) && (
					<Section
						title={
							remaining
								? sprintf(
										/* translators: %s: plugin name */
										__( 'Found in %s', 'feriae' ),
										label
								  )
								: __( 'Run the import again', 'feriae' )
						}
					>
						<Stack direction="column" gap="lg">
							{ remaining ? (
								<Report value={ preview } />
							) : (
								<Text>
									{ sprintf(
										/* translators: %s: plugin name */
										__(
											'Brings over anything added or fixed since the last run: events still in %s, category colors, and theme templates. Nothing is copied twice, and templates edited since are left as they are.',
											'feriae'
										),
										label
									) }
								</Text>
							) }
							<Notice.Root intent="warning">
								<Notice.Description>
									{ __(
										'Back up the database before importing.',
										'feriae'
									) }
								</Notice.Description>
							</Notice.Root>
							{ state.plugins.length > 0 && (
								<SwitchControl
									label={ sprintf(
										/* translators: %s: plugin name */
										__(
											'Turn off %s afterwards',
											'feriae'
										),
										label
									) }
									description={ sprintf(
										/* translators: %s: plugin names */
										__(
											'Once its events are converted, these would show empty pages: %s.',
											'feriae'
										),
										state.plugins.join( ', ' )
									) }
									checked={ deactivate }
									onCheckedChange={ setDeactivate }
								/>
							) }
							<div>
								<Button
									onClick={ run }
									loading={ busy === 'import' }
									disabled={ !! busy }
									loadingAnnouncement={ __(
										'Importing',
										'feriae'
									) }
								>
									{ last
										? __( 'Run again', 'feriae' )
										: __( 'Import', 'feriae' ) }
								</Button>
							</div>
						</Stack>
					</Section>
				)
			) }

			{ check && (
				<Section
					title={ sprintf(
						/* translators: %s: plugin name */
						__( 'Check: %s compared with Feriae', 'feriae' ),
						label
					) }
				>
					<Report value={ check } />
				</Section>
			) }

			{ last && (
				<Section
					title={ sprintf(
						/* translators: %s: date and time */
						__( 'Last import: %s', 'feriae' ),
						new Date(
							`${ last.time.replace( ' ', 'T' ) }Z`
						).toLocaleString()
					) }
				>
					<Stack direction="column" gap="lg">
						<Report value={ last.report } />
						<Stack direction="row" gap="sm" wrap="wrap">
							<ButtonLink
								variant="outline"
								href={ config.calendarUrl }
							>
								{ __( 'View calendar', 'feriae' ) }
							</ButtonLink>
							<Button
								variant="outline"
								onClick={ verify }
								loading={ busy === 'verify' }
								disabled={ !! busy }
							>
								{ __( 'Check the import', 'feriae' ) }
							</Button>
							{ ! confirmRollback ? (
								<Button
									variant="outline"
									tone="neutral"
									onClick={ () => setConfirmRollback( true ) }
								>
									{ __( 'Undo import…', 'feriae' ) }
								</Button>
							) : (
								<>
									<Text>
										{ sprintf(
											/* translators: %s: plugin name */
											__(
												'Switch the posts back to %s and delete imported tickets and attendees?',
												'feriae'
											),
											label
										) }
									</Text>
									<Button
										tone="neutral"
										onClick={ rollback }
										loading={ busy === 'rollback' }
										disabled={ !! busy }
									>
										{ __( 'Undo import', 'feriae' ) }
									</Button>
									<Button
										variant="outline"
										onClick={ () =>
											setConfirmRollback( false )
										}
									>
										{ __( 'Cancel', 'feriae' ) }
									</Button>
								</>
							) }
						</Stack>
					</Stack>
				</Section>
			) }
		</Stack>
	);
}

/**
 * Every source the site has data from, as tabs (the one in ?source= open).
 */
export default function ImportScreen() {
	const sources = config.importSources || [];
	const wanted = new URLSearchParams( window.location.search ).get(
		'source'
	);
	const first = sources.find( ( s ) => s.id === wanted ) || sources[ 0 ];
	return (
		<Page
			title={ __( 'Import events', 'feriae' ) }
			subTitle={ __(
				'Converts another plugin’s events, venues, and categories in place, so their links stay the same. Tickets, orders, and attendees are copied. The other plugin’s data is left in the database, so an import can be undone.',
				'feriae'
			) }
			hasPadding
		>
			<div className="feriae-admin__body">
				{ ! first && (
					<Text>
						{ __(
							'No other events plugin’s data was found on this site.',
							'feriae'
						) }
					</Text>
				) }
				{ sources.length === 1 && <SourceImport source={ first } /> }
				{ sources.length > 1 && (
					<Tabs.Root defaultValue={ first.id }>
						<Tabs.List>
							{ sources.map( ( source ) => (
								<Tabs.Tab key={ source.id } value={ source.id }>
									{ source.label }
								</Tabs.Tab>
							) ) }
						</Tabs.List>
						{ sources.map( ( source ) => (
							<Tabs.Panel key={ source.id } value={ source.id }>
								<SourceImport source={ source } />
							</Tabs.Panel>
						) ) }
					</Tabs.Root>
				) }
			</div>
		</Page>
	);
}
