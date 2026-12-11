/**
 * Design controls for Feriae blocks: the options under Settings → Appearance,
 * set for one block. Each is stored in the block's "design" attribute and
 * printed as a CSS custom property on that block, so it beats the site-wide
 * setting. Empty means "as the site has it".
 *
 * Colours go in the block's Color panel, the rest in Styles panels. Both
 * are tools panels, so an option shows once added from the panel's menu.
 * Palette colours are stored by reference ("var:preset|color|slug"), so a
 * change to the theme palette carries through.
 */
import { __ } from '@wordpress/i18n';
/*
 * The block's own Color panel and Styles tools panels are built from these.
 * Core blocks use the same components and WordPress 7.1 has no stable
 * export for them yet, so this is the only way to put the options where
 * the editor puts its own.
 */
/* eslint-disable @wordpress/no-unsafe-wp-apis */
import {
	InspectorControls,
	__experimentalColorGradientSettingsDropdown as ColorGradientSettingsDropdown,
	__experimentalUseMultipleOriginColorsAndGradients as useMultipleOriginColorsAndGradients,
} from '@wordpress/block-editor';
import {
	SelectControl,
	__experimentalToolsPanel as ToolsPanel,
	__experimentalToolsPanelItem as ToolsPanelItem,
	__experimentalUnitControl as UnitControl,
} from '@wordpress/components';
/* eslint-enable @wordpress/no-unsafe-wp-apis */

import { fromPicker, toPicker } from './colors';

/** Field types and limits from the server (Appearance::fields()). */
const FIELDS = window.feriaeDesign?.fields || {};

const COLOR_LABELS = {
	accent: __( 'Accent', 'feriae' ),
	on_accent: __( 'Text on accent', 'feriae' ),
	muted: __( 'Secondary text', 'feriae' ),
	border: __( 'Borders', 'feriae' ),
	grid: __( 'Grid lines', 'feriae' ),
	surface: __( 'Shaded areas', 'feriae' ),
	today: __( 'Today marker', 'feriae' ),
	on_today: __( 'Text on today marker', 'feriae' ),
	focus: __( 'Focus ring', 'feriae' ),
	input_border: __( 'Form field borders', 'feriae' ),
	error: __( 'Errors', 'feriae' ),
	popup_background: __( 'Popup background', 'feriae' ),
	popup_text: __( 'Popup text', 'feriae' ),
	popup_border: __( 'Popup border', 'feriae' ),
	filters_background: __( 'Filter bar background', 'feriae' ),
	filters_border: __( 'Filter bar border', 'feriae' ),
	more_background: __( '“More filters” background', 'feriae' ),
	more_border: __( '“More filters” border', 'feriae' ),
};

const SIZE_LABELS = {
	radius: __( 'Corner radius', 'feriae' ),
	border_width: __( 'Border width', 'feriae' ),
	day_height: __( 'Month day height', 'feriae' ),
	week_height: __( 'Week day height', 'feriae' ),
	title_size: __( 'Title size', 'feriae' ),
	event_size: __( 'Event text size', 'feriae' ),
	popup_width: __( 'Width', 'feriae' ),
	popup_radius: __( 'Corner radius', 'feriae' ),
	popup_title_size: __( 'Title size', 'feriae' ),
	popup_size: __( 'Text size', 'feriae' ),
	popup_backdrop: __( 'Backdrop darkness', 'feriae' ),
	more_radius: __( '“More filters” corner radius', 'feriae' ),
};

const CHOICES = {
	today_shape: {
		label: __( 'Today marker', 'feriae' ),
		options: {
			circle: __( 'Circle', 'feriae' ),
			rounded: __( 'Rounded square', 'feriae' ),
			square: __( 'Square', 'feriae' ),
		},
	},
	event_shape: {
		label: __( 'Event shape', 'feriae' ),
		options: {
			square: __( 'Square', 'feriae' ),
			rounded: __( 'Rounded', 'feriae' ),
			pill: __( 'Pill', 'feriae' ),
		},
	},
	timed_style: {
		label: __( 'Events with a time', 'feriae' ),
		options: {
			stripe: __( 'Coloured stripe', 'feriae' ),
			filled: __( 'Filled, like all-day events', 'feriae' ),
		},
	},
	list_style: {
		label: __( 'List view', 'feriae' ),
		options: {
			tile: __( 'Coloured date tile', 'feriae' ),
			stripe: __( 'Stripe on a shaded tile', 'feriae' ),
			card: __( 'Whole card coloured', 'feriae' ),
		},
	},
	badge_shape: {
		label: __( 'Category badges', 'feriae' ),
		options: {
			pill: __( 'Pill', 'feriae' ),
			rounded: __( 'Rounded', 'feriae' ),
			square: __( 'Square', 'feriae' ),
		},
	},
	popup_shadow: {
		label: __( 'Shadow', 'feriae' ),
		options: {
			none: __( 'None', 'feriae' ),
			soft: __( 'Soft', 'feriae' ),
			strong: __( 'Strong', 'feriae' ),
		},
	},
	choice_style: {
		label: __( 'Filter choices', 'feriae' ),
		options: {
			checkboxes: __( 'Checkboxes', 'feriae' ),
			pills: __( 'Pill buttons', 'feriae' ),
		},
	},
};

/**
 * What each block offers. Text and background colours are the block's own
 * Color settings, so they aren't repeated here.
 */
export const DESIGN = {
	calendar: {
		colors: [
			'accent',
			'on_accent',
			'muted',
			'border',
			'grid',
			'surface',
			'today',
			'on_today',
			'focus',
			'input_border',
			'popup_background',
			'popup_text',
			'popup_border',
			'filters_background',
			'filters_border',
			'more_background',
			'more_border',
		],
		panels: [
			{
				title: __( 'Calendar', 'feriae' ),
				fields: [
					'radius',
					'border_width',
					'day_height',
					'week_height',
					'today_shape',
					'event_shape',
					'timed_style',
					'list_style',
					'badge_shape',
					'title_size',
					'event_size',
				],
			},
			{
				title: __( 'Popup', 'feriae' ),
				fields: [
					'popup_width',
					'popup_radius',
					'popup_shadow',
					'popup_backdrop',
					'popup_title_size',
					'popup_size',
				],
			},
			{
				title: __( 'Filters', 'feriae' ),
				fields: [ 'choice_style', 'more_radius' ],
			},
		],
	},
	upcoming: {
		colors: [
			'accent',
			'on_accent',
			'muted',
			'border',
			'surface',
			'focus',
		],
		panels: [
			{
				title: __( 'Event list', 'feriae' ),
				fields: [ 'radius', 'list_style' ],
			},
		],
	},
	details: {
		colors: [
			'accent',
			'on_accent',
			'muted',
			'border',
			'surface',
			'focus',
			'input_border',
			'error',
		],
		panels: [
			{
				title: __( 'Details and forms', 'feriae' ),
				fields: [ 'radius', 'border_width', 'badge_shape' ],
			},
		],
	},
};

const UNITS = { px: 'px', rem: 'rem', percent: '%' };

/**
 * All palette colours the editor offers, flattened.
 *
 * @param {Array} origins From useMultipleOriginColorsAndGradients().colors.
 * @return {Array<{slug: string, color: string}>} Colours.
 */
function flatten( origins ) {
	return ( origins || [] ).flatMap( ( origin ) => origin.colors || [] );
}

function FieldControl( { name, value, onChange } ) {
	const field = FIELDS[ name ] || {};
	if ( CHOICES[ name ] ) {
		const choice = CHOICES[ name ];
		return (
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ choice.label }
				value={ value ?? '' }
				options={ [
					{ value: '', label: __( 'Site default', 'feriae' ) },
					...Object.entries( choice.options ).map(
						( [ key, label ] ) => ( { value: key, label } )
					),
				] }
				onChange={ onChange }
			/>
		);
	}
	const unit = UNITS[ field.type ] || 'px';
	return (
		<UnitControl
			__next40pxDefaultSize
			label={ SIZE_LABELS[ name ] || name }
			units={ [ { value: unit, label: unit } ] }
			min={ field.min ?? 0 }
			max={ field.max ?? 100 }
			step={ 'rem' === unit ? 0.25 : 1 }
			placeholder={ __( 'Site default', 'feriae' ) }
			value={ value === undefined || value === '' ? '' : value + unit }
			onChange={ ( next ) => {
				const number = parseFloat( next );
				onChange( Number.isNaN( number ) ? '' : number );
			} }
		/>
	);
}

/**
 * The block's design controls.
 *
 * @param {Object}   props
 * @param {string}   props.block         Key in DESIGN.
 * @param {Object}   props.attributes    Block attributes.
 * @param {Function} props.setAttributes Block setter.
 * @param {string}   props.clientId      Block client ID.
 */
export default function DesignControls( {
	block,
	attributes,
	setAttributes,
	clientId,
} ) {
	const spec = DESIGN[ block ];
	const design = attributes.design || {};
	const origins = useMultipleOriginColorsAndGradients();
	const colors = flatten( origins.colors );

	const set = ( changes ) => {
		const next = { ...design, ...changes };
		Object.keys( next ).forEach( ( key ) => {
			if ( next[ key ] === '' || next[ key ] === undefined ) {
				delete next[ key ];
			}
		} );
		setAttributes( { design: next } );
	};
	const clear = ( keys ) =>
		set( Object.fromEntries( keys.map( ( key ) => [ key, '' ] ) ) );

	return (
		<>
			<InspectorControls group="color">
				<ColorGradientSettingsDropdown
					__experimentalIsRenderedInSidebar
					panelId={ clientId }
					settings={ spec.colors.map( ( key ) => ( {
						label: COLOR_LABELS[ key ],
						colorValue: toPicker( design[ key ], colors ),
						onColorChange: ( picked ) =>
							set( { [ key ]: fromPicker( picked, colors ) } ),
						isShownByDefault: 'accent' === key,
						// The Color panel's "Reset all": clear this block's colours.
						resetAllFilter: () => ( {
							design: Object.fromEntries(
								Object.entries( design ).filter(
									( [ name ] ) =>
										! spec.colors.includes( name )
								)
							),
						} ),
						clearable: true,
					} ) ) }
					{ ...origins }
				/>
			</InspectorControls>
			<InspectorControls group="styles">
				{ spec.panels.map( ( panel ) => (
					<ToolsPanel
						key={ panel.title }
						label={ panel.title }
						resetAll={ () => clear( panel.fields ) }
						panelId={ clientId }
					>
						{ panel.fields.map( ( name ) => (
							<ToolsPanelItem
								key={ name }
								label={
									CHOICES[ name ]?.label ||
									SIZE_LABELS[ name ] ||
									name
								}
								hasValue={ () =>
									design[ name ] !== undefined &&
									design[ name ] !== ''
								}
								onDeselect={ () => clear( [ name ] ) }
								panelId={ clientId }
							>
								<FieldControl
									name={ name }
									value={ design[ name ] }
									onChange={ ( value ) =>
										set( { [ name ]: value } )
									}
								/>
							</ToolsPanelItem>
						) ) }
					</ToolsPanel>
				) ) }
			</InspectorControls>
		</>
	);
}

/**
 * Attributes for the editor's server-rendered preview. The editor already
 * puts the block's spacing and border on its own wrapper, so sending them
 * again would double them; colours and type stay, so the preview can carry
 * the block's colours into the calendar and its popup as the site does.
 *
 * @param {Object} attributes Block attributes.
 * @return {Object} Attributes for ServerSideRender.
 */
export function previewAttributes( attributes ) {
	const { style, borderColor, ...rest } = attributes;
	const kept = {};
	if ( style?.color ) {
		kept.color = style.color;
	}
	if ( style?.typography ) {
		kept.typography = style.typography;
	}
	return Object.keys( kept ).length ? { ...rest, style: kept } : rest;
}
