/**
 * Settings → Appearance: calendar, event, popup, and filter styles, the filter
 * bar's contents, and a live preview of the site's calendar page.
 *
 * Every option is optional: empty means "as the theme has it". The preview
 * asks the server for the CSS (the same code the site uses) and swaps it into
 * the previewed page, so what you see is what visitors get.
 */
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { ColorIndicator, ColorPalette, Dropdown } from '@wordpress/components';
import {
	Button,
	Card,
	CheckboxControl,
	InputControl,
	InputLayout,
	Spinner,
	Stack,
	Text,
} from '@wordpress/ui';
import SelectControl from './select-control';
import { PRESET, fromPicker, toPicker } from '../blocks/shared/colors';
import { useEffect, useRef, useState } from '@wordpress/element';

const config = window.feriaeAdmin || {};

function Section( { title, description, children } ) {
	return (
		<Card.Root>
			<Card.Header>
				<Card.Title>{ title }</Card.Title>
			</Card.Header>
			<Card.Content>
				<Stack direction="column" gap="lg">
					{ description && (
						<Text variant="body-sm">{ description }</Text>
					) }
					{ children }
				</Stack>
			</Card.Content>
		</Card.Root>
	);
}

/**
 * A color option: swatch button opening the theme palette and a custom picker.
 *
 * @param {Object}   props
 * @param {string}   props.label    Label.
 * @param {string}   props.help     Optional description.
 * @param {string}   props.value    Hex color, or '' for the theme default.
 * @param {Function} props.onChange Receives a hex color or ''.
 */
function ColorField( { label, help, value: stored, onChange } ) {
	const palette = config.palette || [];
	const value = toPicker( stored, palette );
	const name = stored?.startsWith( PRESET )
		? palette.find( ( c ) => PRESET + c.slug === stored )?.name
		: stored;
	return (
		<div className="feriae-color-field">
			<Dropdown
				popoverProps={ { placement: 'bottom-start' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<button
						type="button"
						className="feriae-color-field__toggle"
						onClick={ onToggle }
						aria-expanded={ isOpen }
					>
						<ColorIndicator
							colorValue={ value || undefined }
							className={ value ? '' : 'is-default' }
						/>
						<span className="feriae-color-field__text">
							<span className="feriae-color-field__label">
								{ label }
							</span>
							<span className="feriae-color-field__value">
								{ name || __( 'Theme default', 'feriae' ) }
							</span>
						</span>
					</button>
				) }
				renderContent={ () => (
					<div className="feriae-color-field__popover">
						<ColorPalette
							colors={ palette }
							value={ value || undefined }
							onChange={ ( color ) =>
								onChange( fromPicker( color, palette ) )
							}
							clearable
							__experimentalIsRenderedInSidebar
						/>
					</div>
				) }
			/>
			{ help && (
				<Text variant="body-sm" className="feriae-color-field__help">
					{ help }
				</Text>
			) }
		</div>
	);
}

/**
 * A size option in px or rem; empty for the theme default.
 *
 * @param {Object}   props
 * @param {string}   props.label    Label.
 * @param {string}   props.unit     "px", "rem", or "%".
 * @param {*}        props.value    Number or ''.
 * @param {Function} props.onChange Receives a number or ''.
 * @param {number}   props.max      Upper bound.
 */
function SizeField( { label, unit, value, onChange, max } ) {
	return (
		<InputControl
			label={ label }
			type="number"
			min={ 0 }
			max={ max }
			step={ 'rem' === unit ? 0.5 : 1 }
			placeholder={ __( 'Theme default', 'feriae' ) }
			value={ value ?? '' }
			onValueChange={ ( next ) =>
				onChange(
					next === '' || next === undefined ? '' : Number( next )
				)
			}
			suffix={
				<InputLayout.Slot>
					<Text variant="body-md">{ unit }</Text>
				</InputLayout.Slot>
			}
		/>
	);
}

const POPUP_LABELS = {
	image: __( 'Featured image', 'feriae' ),
	categories: __( 'Categories', 'feriae' ),
	status: __( 'Cancelled or postponed notice', 'feriae' ),
	date: __( 'Date and time', 'feriae' ),
	venue: __( 'Location: venue', 'feriae' ),
	address: __( 'Location: address', 'feriae' ),
	organizers: __( 'Organizers', 'feriae' ),
	cost: __( 'Cost', 'feriae' ),
	excerpt: __( 'Description', 'feriae' ),
	links: __( 'Registration, RSVP, and ticket links', 'feriae' ),
	website: __( 'Event website link', 'feriae' ),
	ics: __( 'Download .ics link', 'feriae' ),
	google: __( 'Add to Google Calendar link', 'feriae' ),
	link: __( '“View event” button', 'feriae' ),
};

/**
 * Which elements the popup shows, and in what order.
 *
 * @param {Object}   props
 * @param {Object}   props.popup    { elements: [{ key, show }], button_label }.
 * @param {Function} props.onChange Receives the changed popup options.
 */
function PopupContents( { popup, onChange } ) {
	const elements = popup.elements || [];
	const setElements = ( next ) => onChange( { ...popup, elements: next } );
	const move = ( index, by ) => {
		const next = [ ...elements ];
		const [ item ] = next.splice( index, 1 );
		next.splice( index + by, 0, item );
		setElements( next );
	};
	return (
		<Stack direction="column" gap="lg">
			<ol className="feriae-popup-elements">
				{ elements.map( ( item, index ) => (
					<li key={ item.key }>
						<CheckboxControl
							label={ POPUP_LABELS[ item.key ] || item.key }
							checked={ !! item.show }
							onCheckedChange={ ( show ) =>
								setElements(
									elements.map( ( e ) =>
										e.key === item.key ? { ...e, show } : e
									)
								)
							}
						/>
						<span className="feriae-popup-elements__move">
							<Button
								variant="minimal"
								size="small"
								disabled={ index === 0 }
								onClick={ () => move( index, -1 ) }
							>
								<span aria-hidden="true">↑</span>
								<span className="screen-reader-text">
									{ sprintf(
										/* translators: %s: element name */
										__( 'Move %s up', 'feriae' ),
										POPUP_LABELS[ item.key ]
									) }
								</span>
							</Button>
							<Button
								variant="minimal"
								size="small"
								disabled={ index === elements.length - 1 }
								onClick={ () => move( index, 1 ) }
							>
								<span aria-hidden="true">↓</span>
								<span className="screen-reader-text">
									{ sprintf(
										/* translators: %s: element name */
										__( 'Move %s down', 'feriae' ),
										POPUP_LABELS[ item.key ]
									) }
								</span>
							</Button>
						</span>
					</li>
				) ) }
			</ol>
			<div className="feriae-appearance__grid">
				<SelectControl
					label={ __( 'Labels', 'feriae' ) }
					description={ __(
						'A label beside each detail, as calendar apps show them.',
						'feriae'
					) }
					items={ [
						{ value: 'none', label: __( 'None', 'feriae' ) },
						{
							value: 'text',
							label: __( 'Text (When, Where, …)', 'feriae' ),
						},
						{ value: 'icons', label: __( 'Icons', 'feriae' ) },
					] }
					value={ popup.labels || 'none' }
					onValueChange={ ( labels ) =>
						onChange( { ...popup, labels } )
					}
				/>
				<InputControl
					label={ __( 'Button label', 'feriae' ) }
					placeholder={ __( 'View event', 'feriae' ) }
					value={ popup.button_label || '' }
					onValueChange={ ( value ) =>
						// eslint-disable-next-line camelcase -- stored setting key.
						onChange( { ...popup, button_label: value } )
					}
				/>
			</div>
		</Stack>
	);
}

const choices = ( items ) => [
	{ value: '', label: __( 'Theme default', 'feriae' ) },
	...items,
];

/**
 * Live preview: the site's calendar page showing the unsaved settings.
 *
 * Every change is sent to the server as a draft (kept for this admin only);
 * the previewed page renders with the draft. Style-only changes swap the CSS
 * in place; anything that changes the markup (popup contents, filters,
 * display options) reloads the page, reopening the popup if one was open.
 *
 * @param {Object} props
 * @param {Object} props.settings Unsaved settings.
 */
function Preview( { settings } ) {
	const frame = useRef();
	const markup = useRef( null );
	const reopen = useRef( '' );
	const [ css, setCss ] = useState( null );
	const [ token, setToken ] = useState( '' );
	const [ reload, setReload ] = useState( 0 );
	const [ loaded, setLoaded ] = useState( 0 );
	const [ view, setView ] = useState( 'month' );

	useEffect( () => {
		const timer = setTimeout( () => {
			apiFetch( {
				path: '/feriae/v1/appearance/preview',
				method: 'POST',
				data: { settings },
			} )
				.then( ( result ) => {
					setCss( result.css );
					setToken( result.token );
					// Everything but the styles changes markup: reload once the draft is stored.
					// Some styles switch classes on the calendar, so they count.
					const { timed_style: timed, list_style: list } =
						settings.appearance || {};
					const key = JSON.stringify( {
						...settings,
						appearance: {
							timed,
							list,
							title: !! settings.appearance?.title_size,
						},
					} );
					if ( markup.current !== null && markup.current !== key ) {
						const doc = frame.current?.contentDocument;
						reopen.current =
							doc?.querySelector(
								'dialog.feriae-popup[open] .feriae-popup__title'
							)?.textContent || '';
						setReload( ( n ) => n + 1 );
					}
					markup.current = key;
				} )
				.catch( () => {} );
		}, 300 );
		return () => clearTimeout( timer );
	}, [ settings ] );

	const showPopup = () => {
		const doc = frame.current?.contentDocument;
		doc?.querySelector(
			'.feriae-calendar [aria-haspopup="dialog"]'
		)?.click();
	};

	useEffect( () => {
		const doc = frame.current?.contentDocument;
		if ( ! doc || css === null ) {
			return;
		}
		// Replace the saved appearance CSS, so cleared options fall back too.
		let style = doc.getElementById( 'feriae-appearance-inline-css' );
		if ( ! style ) {
			style = doc.createElement( 'style' );
			style.id = 'feriae-appearance-inline-css';
			doc.head.appendChild( style );
		}
		style.textContent = css;
	}, [ css, loaded ] );

	if ( ! config.calendarUrl ) {
		return null;
	}
	const url = new URL( config.calendarUrl );
	url.searchParams.set( 'feriae_view', view );
	url.searchParams.set( 'feriae_preview', token );
	const popups = settings.click_action === 'popup';

	return (
		<div className="feriae-appearance__preview">
			<Stack direction="row" gap="sm" justify="space-between" wrap="wrap">
				<Stack direction="row" gap="sm" align="center">
					<Text variant="heading-sm">
						{ __( 'Preview', 'feriae' ) }
					</Text>
					{ [
						[ 'month', __( 'Month', 'feriae' ) ],
						[ 'list', __( 'List', 'feriae' ) ],
					].map( ( [ id, label ] ) => (
						<Button
							key={ id }
							size="small"
							variant={ view === id ? 'solid' : 'outline' }
							aria-pressed={ view === id }
							onClick={ () => setView( id ) }
						>
							{ label }
						</Button>
					) ) }
					{ popups && (
						<Button
							size="small"
							variant="outline"
							onClick={ showPopup }
						>
							{ __( 'Show a popup', 'feriae' ) }
						</Button>
					) }
				</Stack>
				<Text variant="body-sm">
					{ popups
						? __(
								'Shows your changes before you save them. Visitors see them after “Save changes”.',
								'feriae'
						  )
						: __(
								'Shows your changes before you save them. Visitors see them after “Save changes”. To preview the popup, choose “Show a summary popup” in the Display tab.',
								'feriae'
						  ) }
				</Text>
			</Stack>
			{ token ? (
				<iframe
					key={ `${ reload }-${ view }` }
					ref={ frame }
					title={ __( 'Calendar preview', 'feriae' ) }
					src={ url.toString() }
					onLoad={ () => {
						const doc = frame.current?.contentDocument;
						if ( doc ) {
							// The page as visitors see it: no admin bar, opened at the calendar.
							const chrome = doc.createElement( 'style' );
							chrome.textContent =
								'#wpadminbar{display:none!important}html{margin-top:0!important}';
							doc.head.appendChild( chrome );
							doc.querySelector(
								'.feriae-calendar'
							)?.scrollIntoView();
							// The popup was open before the reload: open it again.
							const title = reopen.current;
							reopen.current = '';
							if ( title ) {
								[
									...doc.querySelectorAll(
										'.feriae-calendar [aria-haspopup="dialog"]'
									),
								]
									.find( ( el ) =>
										el.textContent.includes( title )
									)
									?.click();
							}
						}
						setLoaded( ( n ) => n + 1 );
					} }
				/>
			) : (
				<div className="feriae-appearance__loading">
					<Spinner />
				</div>
			) }
		</div>
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.settings Current settings.
 * @param {Function} props.update   Receives partial settings.
 */
export default function AppearanceFields( { settings, update } ) {
	const appearance = settings.appearance || {};
	const filters = {
		category: true,
		search: true,
		weekdays: true,
		hidden_attributes: [],
		more_label: '',
		more_mode: 'auto',
		...( settings.filters || {} ),
	};
	const set = ( key ) => ( value ) => {
		const next = { ...appearance, [ key ]: value };
		if ( value === '' || value === undefined ) {
			delete next[ key ];
		}
		update( { appearance: next } );
	};
	const setFilter = ( key ) => ( value ) =>
		update( { filters: { ...filters, [ key ]: value } } );
	const color = ( key, label, help ) => (
		<ColorField
			label={ label }
			help={ help }
			value={ appearance[ key ] || '' }
			onChange={ set( key ) }
		/>
	);

	return (
		<div className="feriae-appearance">
			<Stack
				direction="column"
				gap="lg"
				className="feriae-appearance__controls"
			>
				<Stack
					direction="row"
					gap="sm"
					justify="space-between"
					wrap="wrap"
				>
					<Text variant="body-sm">
						{ __(
							'Anything left on “Theme default” follows your theme, including colors it changes later.',
							'feriae'
						) }
					</Text>
					<Button
						variant="outline"
						size="small"
						onClick={ () => update( { appearance: {} } ) }
						disabled={ ! Object.keys( appearance ).length }
					>
						{ __( 'Reset all styles', 'feriae' ) }
					</Button>
				</Stack>

				<Section title={ __( 'Calendar colors', 'feriae' ) }>
					<div className="feriae-appearance__grid">
						{ color(
							'accent',
							__( 'Accent', 'feriae' ),
							__(
								'Buttons, the current view, focus outlines.',
								'feriae'
							)
						) }
						{ color(
							'on_accent',
							__( 'Text on accent', 'feriae' )
						) }
						{ color( 'text', __( 'Text', 'feriae' ) ) }
						{ color( 'background', __( 'Background', 'feriae' ) ) }
						{ color(
							'muted',
							__( 'Secondary text', 'feriae' ),
							__(
								'Other months’ dates, venues, notes.',
								'feriae'
							)
						) }
						{ color(
							'surface',
							__( 'Shaded days', 'feriae' ),
							__( 'Days outside the month.', 'feriae' )
						) }
						{ color( 'today', __( 'Today marker', 'feriae' ) ) }
						{ color(
							'on_today',
							__( 'Today marker text', 'feriae' )
						) }
						{ color(
							'focus',
							__( 'Focus ring', 'feriae' ),
							__(
								'The outline on whatever has keyboard focus. Defaults to the accent.',
								'feriae'
							)
						) }
					</div>
				</Section>

				<Section title={ __( 'Borders and shape', 'feriae' ) }>
					<div className="feriae-appearance__grid">
						{ color(
							'border',
							__( 'Borders', 'feriae' ),
							__(
								'Buttons, panels, list dividers, event details.',
								'feriae'
							)
						) }
						{ color(
							'grid',
							__( 'Grid lines', 'feriae' ),
							__(
								'Between days in the month and week views.',
								'feriae'
							)
						) }
						<SizeField
							label={ __( 'Border width', 'feriae' ) }
							unit="px"
							max={ 8 }
							value={ appearance.border_width }
							onChange={ set( 'border_width' ) }
						/>
						<SizeField
							label={ __( 'Corner radius', 'feriae' ) }
							unit="px"
							max={ 48 }
							value={ appearance.radius }
							onChange={ set( 'radius' ) }
						/>
						<SizeField
							label={ __( 'Day height (month)', 'feriae' ) }
							unit="rem"
							max={ 20 }
							value={ appearance.day_height }
							onChange={ set( 'day_height' ) }
						/>
						<SizeField
							label={ __( 'Day height (week)', 'feriae' ) }
							unit="rem"
							max={ 30 }
							value={ appearance.week_height }
							onChange={ set( 'week_height' ) }
						/>
						<SelectControl
							label={ __( 'Today marker', 'feriae' ) }
							items={ choices( [
								{
									value: 'circle',
									label: __( 'Circle', 'feriae' ),
								},
								{
									value: 'rounded',
									label: __( 'Rounded square', 'feriae' ),
								},
								{
									value: 'square',
									label: __( 'Square', 'feriae' ),
								},
							] ) }
							value={ appearance.today_shape || '' }
							onValueChange={ set( 'today_shape' ) }
						/>
						<SelectControl
							label={ __(
								'Category badges and pills',
								'feriae'
							) }
							items={ choices( [
								{
									value: 'pill',
									label: __( 'Pill', 'feriae' ),
								},
								{
									value: 'rounded',
									label: __( 'Rounded', 'feriae' ),
								},
								{
									value: 'square',
									label: __( 'Square', 'feriae' ),
								},
							] ) }
							value={ appearance.badge_shape || '' }
							onValueChange={ set( 'badge_shape' ) }
						/>
					</div>
				</Section>

				<Section
					title={ __( 'Forms', 'feriae' ) }
					description={ __(
						'RSVP, ticket, and waitlist forms, and the filter bar’s fields.',
						'feriae'
					) }
				>
					<div className="feriae-appearance__grid">
						{ color(
							'input_border',
							__( 'Field borders', 'feriae' ),
							__( 'Defaults to the text color.', 'feriae' )
						) }
						{ color(
							'error',
							__( 'Errors', 'feriae' ),
							__(
								'The border on a field that needs fixing.',
								'feriae'
							)
						) }
					</div>
				</Section>

				<Section
					title={ __( 'Text sizes', 'feriae' ) }
					description={ __(
						'In pixels. Empty follows your theme.',
						'feriae'
					) }
				>
					<div className="feriae-appearance__grid">
						<SizeField
							label={ __( 'Calendar title', 'feriae' ) }
							unit="px"
							max={ 72 }
							value={ appearance.title_size }
							onChange={ set( 'title_size' ) }
						/>
						<SizeField
							label={ __( 'Events in the grid', 'feriae' ) }
							unit="px"
							max={ 32 }
							value={ appearance.event_size }
							onChange={ set( 'event_size' ) }
						/>
						<SizeField
							label={ __( 'Popup title', 'feriae' ) }
							unit="px"
							max={ 72 }
							value={ appearance.popup_title_size }
							onChange={ set( 'popup_title_size' ) }
						/>
						<SizeField
							label={ __( 'Popup text', 'feriae' ) }
							unit="px"
							max={ 32 }
							value={ appearance.popup_size }
							onChange={ set( 'popup_size' ) }
						/>
					</div>
				</Section>

				<Section
					title={ __( 'Events', 'feriae' ) }
					description={ __(
						'Events take their category’s color (Events → Event Categories). The default color is for events without one.',
						'feriae'
					) }
				>
					<div className="feriae-appearance__grid">
						{ color(
							'event',
							__( 'Default event color', 'feriae' )
						) }
						<SelectControl
							label={ __( 'Event shape', 'feriae' ) }
							items={ choices( [
								{
									value: 'square',
									label: __( 'Square', 'feriae' ),
								},
								{
									value: 'rounded',
									label: __( 'Rounded', 'feriae' ),
								},
								{
									value: 'pill',
									label: __( 'Pill', 'feriae' ),
								},
							] ) }
							value={ appearance.event_shape || '' }
							onValueChange={ set( 'event_shape' ) }
						/>
						<SelectControl
							label={ __( 'Events with a time', 'feriae' ) }
							items={ choices( [
								{
									value: 'stripe',
									label: __( 'Colored stripe', 'feriae' ),
								},
								{
									value: 'filled',
									label: __(
										'Filled, like all-day events',
										'feriae'
									),
								},
							] ) }
							value={ appearance.timed_style || '' }
							onValueChange={ set( 'timed_style' ) }
						/>
						<SelectControl
							label={ __( 'List view', 'feriae' ) }
							description={ __(
								'How events in the list and day views, and the Upcoming Events block, show their color.',
								'feriae'
							) }
							items={ [
								{
									value: '',
									label: __( 'Colored date tile', 'feriae' ),
								},
								{
									value: 'stripe',
									label: __( 'Stripe on the date', 'feriae' ),
								},
								{
									value: 'card',
									label: __( 'Whole card filled', 'feriae' ),
								},
							] }
							value={ appearance.list_style || '' }
							onValueChange={ set( 'list_style' ) }
						/>
					</div>
				</Section>

				<Section
					title={ __( 'Popup contents', 'feriae' ) }
					description={ __(
						'What the event popup shows, top to bottom: the same details calendar apps get from the iCal feed and “Add to Google Calendar”. Each event chooses a short summary or its full details as the description (Event panel in the editor). Used when “When someone selects an event” is set to a popup (Display tab).',
						'feriae'
					) }
				>
					<PopupContents
						popup={ settings.popup || {} }
						onChange={ ( popup ) => update( { popup } ) }
					/>
				</Section>

				<Section title={ __( 'Popup style', 'feriae' ) }>
					<div className="feriae-appearance__grid">
						{ color(
							'popup_background',
							__( 'Background', 'feriae' )
						) }
						{ color( 'popup_text', __( 'Text', 'feriae' ) ) }
						{ color( 'popup_border', __( 'Border', 'feriae' ) ) }
						<SizeField
							label={ __( 'Width', 'feriae' ) }
							unit="rem"
							max={ 60 }
							value={ appearance.popup_width }
							onChange={ set( 'popup_width' ) }
						/>
						<SizeField
							label={ __( 'Corner radius', 'feriae' ) }
							unit="px"
							max={ 48 }
							value={ appearance.popup_radius }
							onChange={ set( 'popup_radius' ) }
						/>
						<SelectControl
							label={ __( 'Shadow', 'feriae' ) }
							items={ choices( [
								{
									value: 'none',
									label: __( 'None', 'feriae' ),
								},
								{
									value: 'soft',
									label: __( 'Soft', 'feriae' ),
								},
								{
									value: 'strong',
									label: __( 'Strong', 'feriae' ),
								},
							] ) }
							value={ appearance.popup_shadow || '' }
							onValueChange={ set( 'popup_shadow' ) }
						/>
						<SizeField
							label={ __( 'Page dimming', 'feriae' ) }
							unit="%"
							max={ 90 }
							value={ appearance.popup_backdrop }
							onChange={ set( 'popup_backdrop' ) }
						/>
					</div>
				</Section>

				<Section
					title={ __( 'Filters', 'feriae' ) }
					description={ __(
						'Shown above calendars that have filters turned on (Calendar block settings).',
						'feriae'
					) }
				>
					<Stack direction="column" gap="md">
						<Text variant="heading-sm">
							{ __( 'What the filter bar offers', 'feriae' ) }
						</Text>
						<CheckboxControl
							label={ __( 'Category menu', 'feriae' ) }
							checked={ !! filters.category }
							onCheckedChange={ setFilter( 'category' ) }
						/>
						<CheckboxControl
							label={ __( 'Search', 'feriae' ) }
							checked={ !! filters.search }
							onCheckedChange={ setFilter( 'search' ) }
						/>
						<CheckboxControl
							label={ __( 'Day of the week', 'feriae' ) }
							checked={ !! filters.weekdays }
							onCheckedChange={ setFilter( 'weekdays' ) }
						/>
						{ ( config.attributeTaxonomies || [] ).map(
							( item ) => (
								<CheckboxControl
									key={ item.value }
									label={ item.label }
									description={ __(
										'Event attribute',
										'feriae'
									) }
									checked={
										! filters.hidden_attributes.includes(
											item.value
										)
									}
									onCheckedChange={ ( checked ) =>
										setFilter( 'hidden_attributes' )(
											checked
												? filters.hidden_attributes.filter(
														( t ) =>
															t !== item.value
												  )
												: [
														...filters.hidden_attributes,
														item.value,
												  ]
										)
									}
								/>
							)
						) }
					</Stack>
					<div className="feriae-appearance__grid">
						<SelectControl
							label={ __(
								'Day and attribute filters',
								'feriae'
							) }
							items={ [
								{
									value: 'auto',
									label: __(
										'Behind a toggle, open while in use',
										'feriae'
									),
								},
								{
									value: 'closed',
									label: __(
										'Behind a toggle, closed',
										'feriae'
									),
								},
								{
									value: 'open',
									label: __(
										'Behind a toggle, open',
										'feriae'
									),
								},
								{
									value: 'inline',
									label: __(
										'Always shown, no toggle',
										'feriae'
									),
								},
							] }
							value={ filters.more_mode }
							onValueChange={ setFilter( 'more_mode' ) }
						/>
						{ filters.more_mode !== 'inline' && (
							<InputControl
								label={ __( 'Toggle label', 'feriae' ) }
								placeholder={ __( 'More filters', 'feriae' ) }
								value={ filters.more_label }
								onValueChange={ setFilter( 'more_label' ) }
							/>
						) }
						<SelectControl
							label={ __( 'Choices look like', 'feriae' ) }
							items={ choices( [
								{
									value: 'checkboxes',
									label: __( 'Checkboxes', 'feriae' ),
								},
								{
									value: 'pills',
									label: __( 'Buttons', 'feriae' ),
								},
							] ) }
							value={ appearance.choice_style || '' }
							onValueChange={ set( 'choice_style' ) }
						/>
					</div>
					<div className="feriae-appearance__grid">
						{ color(
							'filters_background',
							__( 'Filter bar background', 'feriae' )
						) }
						{ color(
							'filters_border',
							__( 'Filter bar border', 'feriae' )
						) }
						{ color(
							'more_background',
							sprintf(
								/* translators: %s: the toggle's label, e.g. "More filters" */
								__( '“%s” background', 'feriae' ),
								filters.more_label ||
									__( 'More filters', 'feriae' )
							)
						) }
						{ color(
							'more_border',
							sprintf(
								/* translators: %s: the toggle's label */
								__( '“%s” border', 'feriae' ),
								filters.more_label ||
									__( 'More filters', 'feriae' )
							)
						) }
						<SizeField
							label={ sprintf(
								/* translators: %s: the toggle's label */
								__( '“%s” corner radius', 'feriae' ),
								filters.more_label ||
									__( 'More filters', 'feriae' )
							) }
							unit="px"
							max={ 48 }
							value={ appearance.more_radius }
							onChange={ set( 'more_radius' ) }
						/>
					</div>
				</Section>
			</Stack>
			<Preview settings={ settings } />
		</div>
	);
}
