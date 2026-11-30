import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Page } from '@wordpress/admin-ui';
import {
	Button,
	ButtonLink,
	Card,
	Link,
	Notice,
	RadioGroupControl,
	Spinner,
	Stack,
	Text,
} from '@wordpress/ui';
import { useState } from '@wordpress/element';
import useSettings from './use-settings';
import { DisplayFields, EventContentFields, ModuleFields } from './fields';

const config = window.feriaeAdmin || {};

const STEPS = [
	{ id: 'content', label: __( 'Event content', 'feriae' ) },
	{ id: 'calendar', label: __( 'Calendar', 'feriae' ) },
	{ id: 'modules', label: __( 'Features', 'feriae' ) },
	{ id: 'done', label: __( 'Done', 'feriae' ) },
];

function Steps( { current } ) {
	return (
		<ol className="feriae-setup__steps">
			{ STEPS.map( ( step, index ) => (
				<li
					key={ step.id }
					aria-current={ index === current ? 'step' : undefined }
					className={ index < current ? 'is-complete' : undefined }
				>
					<Text variant="body-sm">
						{ index + 1 }. { step.label }
					</Text>
				</li>
			) ) }
		</ol>
	);
}

/**
 * Another events plugin's data on this site. With Feriae Migrate active the
 * link opens its import screen; without it, the page about the add-on.
 *
 * @param {Object} props
 * @param {Object} props.source     Detected plugin: id, label, remaining.
 * @param {string} props.url        Import screen, or '' without Feriae Migrate.
 * @param {string} props.migrateUrl About Feriae Migrate.
 */
function ImportOffer( { source, url, migrateUrl } ) {
	const href = url
		? `${ url }${ url.includes( '?' ) ? '&' : '?' }source=${ source.id }`
		: migrateUrl;
	return (
		<Notice.Root intent="info">
			<Notice.Title>
				{ sprintf(
					/* translators: %s: plugin name, e.g. "Event Espresso" */
					__( 'Moving from %s?', 'feriae' ),
					source.label
				) }
			</Notice.Title>
			<Notice.Description>
				{ url
					? sprintf(
							/* translators: 1: number of events, 2: plugin name */
							_n(
								'This site has %1$d event from %2$s. The importer converts it, with its venue, tickets, and registrations, keeping its link.',
								'This site has %1$d events from %2$s. The importer converts them, with their venues, tickets, and registrations, keeping their links.',
								source.remaining,
								'feriae'
							),
							source.remaining,
							source.label
					  )
					: sprintf(
							/* translators: 1: number of events, 2: plugin name */
							_n(
								'This site has %1$d event from %2$s. Feriae Migrate, a paid add-on, converts it with its venue, tickets, and registrations, keeping its link. You can also set Feriae up now and move it later.',
								'This site has %1$d events from %2$s. Feriae Migrate, a paid add-on, converts them with their venues, tickets, and registrations, keeping their links. You can also set Feriae up now and move them later.',
								source.remaining,
								'feriae'
							),
							source.remaining,
							source.label
					  ) }
			</Notice.Description>
			<Notice.Actions>
				<Notice.ActionLink href={ href }>
					{ url
						? sprintf(
								/* translators: %s: plugin name */
								__( 'Import from %s', 'feriae' ),
								source.label
						  )
						: __( 'About Feriae Migrate', 'feriae' ) }
				</Notice.ActionLink>
			</Notice.Actions>
		</Notice.Root>
	);
}

export default function SetupScreen() {
	const {
		settings,
		update,
		modules,
		setModules,
		save,
		completeSetup,
		saving,
		error,
	} = useSettings();
	const [ step, setStep ] = useState( 0 );
	const [ pageMode, setPageMode ] = useState( null );
	const [ calendarUrl, setCalendarUrl ] = useState( config.calendarUrl );

	if ( ! settings ) {
		return error ? (
			<Notice.Root intent="error">
				<Notice.Description>{ error.message }</Notice.Description>
			</Notice.Root>
		) : (
			<Spinner />
		);
	}

	let mode = pageMode;
	if ( ! mode ) {
		if ( settings.calendar_page ) {
			mode = 'existing';
		} else {
			mode = settings.register_event_type ? 'archive' : 'create';
		}
	}

	const next = async () => {
		const id = STEPS[ step ].id;
		if ( id === 'calendar' && mode === 'create' ) {
			const page = await apiFetch( {
				path: '/wp/v2/pages',
				method: 'POST',
				data: {
					title: __( 'Calendar', 'feriae' ),
					status: 'publish',
					content: '<!-- wp:feriae/calendar {"showLegend":true} /-->',
				},
			} );
			update( { calendar_page: page.id } );
			setCalendarUrl( page.link );
			setPageMode( 'existing' );
			// Settings state updates asynchronously; save with the new id explicitly.
			await save( {
				feriae_settings: {
					...settings,
					calendar_page: page.id,
				},
			} );
		} else if ( id === 'modules' ) {
			await completeSetup();
		} else {
			await save();
		}
		setStep( step + 1 );
	};

	const skip = async () => {
		await completeSetup();
		window.location.href = config.settingsUrl;
	};

	const current = STEPS[ step ].id;

	return (
		<Page title={ __( 'Set up Feriae', 'feriae' ) } hasPadding>
			<Stack
				direction="column"
				gap="lg"
				className="feriae-admin__body feriae-setup"
			>
				<Steps current={ step } />
				{ error && (
					<Notice.Root intent="error">
						<Notice.Description>
							{ error.message }
						</Notice.Description>
					</Notice.Root>
				) }
				<Card.Root>
					<Card.Header>
						<Card.Title>
							{ current === 'content' &&
								__( 'Where should events live?', 'feriae' ) }
							{ current === 'calendar' &&
								__(
									'Where should the calendar appear?',
									'feriae'
								) }
							{ current === 'modules' &&
								__( 'Which features do you want?', 'feriae' ) }
							{ current === 'done' &&
								__( 'You’re all set', 'feriae' ) }
						</Card.Title>
					</Card.Header>
					<Card.Content>
						{ current === 'content' && (
							<Stack direction="column" gap="lg">
								{ /* Another events plugin's data: offer the import first. */ }
								{ ( config.import?.sources || [] )
									.filter( ( source ) => source.detected )
									.map( ( source ) => (
										<ImportOffer
											key={ source.id }
											source={ source }
											url={ config.import.url }
											migrateUrl={ config.migrateUrl }
										/>
									) ) }
								<Text>
									{ __(
										'Create a dedicated Events post type, add event dates to post types you already use, or both.',
										'feriae'
									) }
								</Text>
								<EventContentFields
									settings={ settings }
									update={ update }
								/>
							</Stack>
						) }
						{ current === 'calendar' && (
							<Stack direction="column" gap="lg">
								<RadioGroupControl
									label={ __(
										'Calendar location',
										'feriae'
									) }
									items={ [
										...( settings.register_event_type
											? [
													{
														value: 'archive',
														label: sprintf(
															/* translators: %s: URL */
															__(
																'The Events archive at %s',
																'feriae'
															),
															`${ config.homeUrl }${ settings.events_slug }/`
														),
													},
											  ]
											: [] ),
										{
											value: 'create',
											label: __(
												'Create a “Calendar” page with the calendar block',
												'feriae'
											),
										},
										{
											value: 'existing',
											label: __(
												'An existing page',
												'feriae'
											),
										},
									] }
									value={ mode }
									onValueChange={ ( value ) => {
										setPageMode( value );
										if ( value !== 'existing' ) {
											update( { calendar_page: 0 } );
										}
									} }
								/>
								{ mode === 'existing' ? (
									<DisplayFields
										settings={ settings }
										update={ update }
									/>
								) : (
									<RadioGroupControl
										label={ __( 'Default view', 'feriae' ) }
										items={ [
											{
												value: 'month',
												label: __(
													'Month grid',
													'feriae'
												),
											},
											{
												value: 'week',
												label: __( 'Week', 'feriae' ),
											},
											{
												value: 'day',
												label: __( 'Day', 'feriae' ),
											},
											{
												value: 'list',
												label: __( 'List', 'feriae' ),
											},
										] }
										value={
											settings.default_view || 'month'
										}
										onValueChange={ ( value ) =>
											update( { default_view: value } )
										}
									/>
								) }
							</Stack>
						) }
						{ current === 'modules' && (
							<Stack direction="column" gap="lg">
								<ModuleFields
									enabled={ modules }
									onChange={ setModules }
								/>
								<Text variant="body-sm">
									{ __(
										'Turn features on or off at any time in Events → Settings → Modules.',
										'feriae'
									) }
								</Text>
							</Stack>
						) }
						{ current === 'done' && (
							<Stack direction="column" gap="md">
								{ settings.register_event_type && (
									<Link
										href={ `${ config.adminUrl }post-new.php?post_type=feriae_event` }
									>
										{ __(
											'Add your first event',
											'feriae'
										) }
									</Link>
								) }
								{ config.postTypes
									.filter( ( type ) =>
										(
											settings.event_post_types || []
										).includes( type.name )
									)
									.map( ( type ) => (
										<Link
											key={ type.name }
											href={ `${ config.adminUrl }edit.php?post_type=${ type.name }` }
										>
											{ sprintf(
												/* translators: %s: post type name */
												__(
													'Open any item in %s and set a date in the Event panel',
													'feriae'
												),
												type.label
											) }
										</Link>
									) ) }
								<Link
									href={ `${ config.adminUrl }post-new.php?post_type=feriae_venue` }
								>
									{ __( 'Add a venue', 'feriae' ) }
								</Link>
								<Link href={ calendarUrl }>
									{ __( 'View your calendar', 'feriae' ) }
								</Link>
							</Stack>
						) }
					</Card.Content>
				</Card.Root>
				<Stack
					direction="row"
					gap="sm"
					justify="space-between"
					align="center"
				>
					{ current !== 'done' ? (
						<>
							<Button
								variant="minimal"
								onClick={ skip }
								disabled={ saving }
							>
								{ __(
									'Skip setup and use the defaults',
									'feriae'
								) }
							</Button>
							<Stack direction="row" gap="sm">
								{ step > 0 && (
									<Button
										variant="outline"
										onClick={ () => setStep( step - 1 ) }
										disabled={ saving }
									>
										{ __( 'Back', 'feriae' ) }
									</Button>
								) }
								<Button
									onClick={ next }
									loading={ saving }
									loadingAnnouncement={ __(
										'Saving',
										'feriae'
									) }
								>
									{ __( 'Continue', 'feriae' ) }
								</Button>
							</Stack>
						</>
					) : (
						<ButtonLink
							href={ config.settingsUrl }
							variant="outline"
						>
							{ __( 'Review all settings', 'feriae' ) }
						</ButtonLink>
					) }
				</Stack>
			</Stack>
		</Page>
	);
}
