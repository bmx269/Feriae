import { __ } from '@wordpress/i18n';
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
import useSettings from './use-settings';
import TicketsSettings from './tickets-settings';
import AppearanceFields from './appearance-fields';
import FilterSettings from './filter-settings';
import {
	AttributeFields,
	DisplayFields,
	EventContentFields,
	FormatFields,
	ModuleFields,
} from './fields';

const config = window.feriaeAdmin || {};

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

const TABS = [
	'content',
	'display',
	'appearance',
	'filters',
	'tickets',
	'modules',
	'advanced',
];

/**
 * The open tab lives in the URL (&tab=appearance), so a refresh, a shared
 * link, or Back returns to it.
 *
 * @return {[string, Function]} Current tab and a setter.
 */
function useTabInUrl() {
	const read = () => {
		const tab = new URLSearchParams( window.location.search ).get( 'tab' );
		return TABS.includes( tab ) ? tab : 'content';
	};
	const [ tab, setTab ] = useState( read );
	useEffect( () => {
		const onPop = () => setTab( read() );
		window.addEventListener( 'popstate', onPop );
		return () => window.removeEventListener( 'popstate', onPop );
	}, [] );
	const change = ( next ) => {
		if ( next === tab ) {
			return;
		}
		const url = new URL( window.location.href );
		if ( next === 'content' ) {
			url.searchParams.delete( 'tab' );
		} else {
			url.searchParams.set( 'tab', next );
		}
		window.history.pushState( {}, '', url );
		setTab( next );
	};
	return [ tab, change ];
}

export default function SettingsScreen() {
	const state = useSettings();
	const {
		settings,
		update,
		modules,
		setModules,
		save,
		saving,
		error,
		dirty,
	} = state;
	const [ saved, setSaved ] = useState( false );
	const [ tab, setTab ] = useTabInUrl();

	if ( ! settings ) {
		return error ? (
			<Notice.Root intent="error">
				<Notice.Description>{ error.message }</Notice.Description>
			</Notice.Root>
		) : (
			<Spinner />
		);
	}

	const onSave = async () => {
		setSaved( false );
		setSaved( await save() );
	};

	return (
		<Page
			title={ __( 'Feriae Settings', 'feriae' ) }
			actions={
				<Stack direction="row" gap="sm" align="center">
					<span
						className="feriae-admin__unsaved"
						role="status"
						aria-live="polite"
					>
						{ dirty && __( 'Unsaved changes', 'feriae' ) }
					</span>
					<ButtonLink
						variant="outline"
						href={ `${ config.adminUrl }admin.php?page=feriae-setup` }
					>
						{ __( 'Run setup wizard', 'feriae' ) }
					</ButtonLink>
					<Button
						onClick={ onSave }
						loading={ saving }
						loadingAnnouncement={ __( 'Saving', 'feriae' ) }
					>
						{ __( 'Save changes', 'feriae' ) }
					</Button>
				</Stack>
			}
			hasPadding
		>
			<Stack direction="column" gap="lg" className="feriae-admin__body">
				{ saved && ! dirty && (
					<Notice.Root intent="success">
						<Notice.Description>
							{ __( 'Settings saved.', 'feriae' ) }
						</Notice.Description>
					</Notice.Root>
				) }
				{ error && (
					<Notice.Root intent="error">
						<Notice.Description>
							{ error.message }
						</Notice.Description>
					</Notice.Root>
				) }
				<Tabs.Root
					value={
						tab === 'tickets' && ! modules.includes( 'tickets' )
							? 'content'
							: tab
					}
					onValueChange={ setTab }
				>
					<Tabs.List>
						<Tabs.Tab value="content">
							{ __( 'Event content', 'feriae' ) }
						</Tabs.Tab>
						<Tabs.Tab value="display">
							{ __( 'Display', 'feriae' ) }
						</Tabs.Tab>
						<Tabs.Tab value="appearance">
							{ __( 'Appearance', 'feriae' ) }
						</Tabs.Tab>
						<Tabs.Tab value="filters">
							{ __( 'Filters', 'feriae' ) }
						</Tabs.Tab>
						{ modules.includes( 'tickets' ) && (
							<Tabs.Tab value="tickets">
								{ __( 'Tickets', 'feriae' ) }
							</Tabs.Tab>
						) }
						<Tabs.Tab value="modules">
							{ __( 'Modules', 'feriae' ) }
						</Tabs.Tab>
						<Tabs.Tab value="advanced">
							{ __( 'Advanced', 'feriae' ) }
						</Tabs.Tab>
					</Tabs.List>
					<Tabs.Panel value="content">
						<Stack direction="column" gap="lg">
							<Section
								title={ __( 'Where events live', 'feriae' ) }
							>
								<EventContentFields
									settings={ settings }
									update={ update }
								/>
							</Section>
							<Section
								title={ __( 'Event attributes', 'feriae' ) }
							>
								<AttributeFields
									settings={ settings }
									update={ update }
								/>
							</Section>
						</Stack>
					</Tabs.Panel>
					<Tabs.Panel value="display">
						<Stack direction="column" gap="lg">
							<Section title={ __( 'Calendar', 'feriae' ) }>
								<DisplayFields
									settings={ settings }
									update={ update }
								/>
							</Section>
							<Section title={ __( 'Formats', 'feriae' ) }>
								<FormatFields
									settings={ settings }
									update={ update }
								/>
							</Section>
						</Stack>
					</Tabs.Panel>
					<Tabs.Panel value="appearance">
						<AppearanceFields
							settings={ settings }
							update={ update }
						/>
					</Tabs.Panel>
					<Tabs.Panel value="filters">
						<FilterSettings
							settings={ settings }
							update={ update }
						/>
					</Tabs.Panel>
					<Tabs.Panel value="tickets">
						<Section title={ __( 'Tickets', 'feriae' ) }>
							<TicketsSettings
								settings={ settings }
								update={ update }
							/>
						</Section>
					</Tabs.Panel>
					<Tabs.Panel value="modules">
						<Section title={ __( 'Modules', 'feriae' ) }>
							<Stack direction="column" gap="md">
								<Text variant="body-sm">
									{ __(
										'Turn features on or off. Modules that others depend on are enabled automatically.',
										'feriae'
									) }
								</Text>
								<ModuleFields
									enabled={ modules }
									onChange={ setModules }
								/>
							</Stack>
						</Section>
					</Tabs.Panel>
					<Tabs.Panel value="advanced">
						<Section title={ __( 'Uninstall', 'feriae' ) }>
							<SwitchControl
								label={ __(
									'Delete all event data when the plugin is deleted',
									'feriae'
								) }
								description={ __(
									'Removes events, venues, organizers, categories, and settings. On existing post types only the event fields are removed; the posts are kept.',
									'feriae'
								) }
								checked={ !! settings.remove_data_on_uninstall }
								onCheckedChange={ ( checked ) =>
									update( {
										remove_data_on_uninstall: checked,
									} )
								}
							/>
						</Section>
					</Tabs.Panel>
				</Tabs.Root>
			</Stack>
		</Page>
	);
}
