import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	CheckboxControl,
	ExternalLink,
	PanelBody,
	RangeControl,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import DesignControls, { previewAttributes } from '../shared/design-controls';
import CategoryPicker from '../shared/category-picker';
import FilterList, { mergeFilterItems } from '../shared/filter-list';

const VIEWS = [
	{ value: 'month', label: __( 'Month', 'feriae' ) },
	{ value: 'week', label: __( 'Week', 'feriae' ) },
	{ value: 'day', label: __( 'Day', 'feriae' ) },
	{ value: 'list', label: __( 'List', 'feriae' ) },
];

/**
 * Whether the calendar shows filters, and which: the site's (Settings →
 * Filters) or its own list.
 *
 * @param {Object}   props
 * @param {Object}   props.attributes    Block attributes.
 * @param {Function} props.setAttributes Attribute setter.
 */
function FiltersPanel( { attributes, setAttributes } ) {
	const { showFilters, filterItems = [] } = attributes;
	const data = window.feriaeFilters || {};
	const catalog = data.catalog || [];
	const useSite = ! filterItems.length;
	const where = __( 'Events → Settings → Filters', 'feriae' );

	return (
		<PanelBody title={ __( 'Filters', 'feriae' ) }>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Show filter and search', 'feriae' ) }
				checked={ showFilters }
				onChange={ ( value ) =>
					setAttributes( { showFilters: value } )
				}
			/>
			{ showFilters && (
				<>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Use the site’s filters', 'feriae' ) }
						checked={ useSite }
						disabled={ ! catalog.length }
						onChange={ ( value ) =>
							setAttributes( {
								filterItems: value
									? []
									: mergeFilterItems( catalog, data.site ),
							} )
						}
					/>
					<p>
						{ __( 'Site filters:', 'feriae' ) }{ ' ' }
						{ data.settingsUrl ? (
							<ExternalLink href={ data.settingsUrl }>
								{ where }
							</ExternalLink>
						) : (
							where
						) }
					</p>
					{ ! useSite && (
						<FilterList
							catalog={ catalog }
							items={ filterItems }
							onChange={ ( value ) =>
								setAttributes( { filterItems: value } )
							}
						/>
					) }
				</>
			) }
		</PanelBody>
	);
}

export default function Edit( { attributes, setAttributes, clientId } ) {
	const {
		views,
		defaultView,
		categories,
		showLegend,
		perPage,
		headingLevel,
	} = attributes;

	const toggleView = ( view, checked ) => {
		const next = checked
			? [ ...views, view ]
			: views.filter( ( v ) => v !== view );
		if ( next.length ) {
			setAttributes( { views: next } );
		}
	};

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Views', 'feriae' ) }>
					{ VIEWS.map( ( view ) => (
						<CheckboxControl
							key={ view.value }
							__nextHasNoMarginBottom
							label={ view.label }
							checked={ views.includes( view.value ) }
							onChange={ ( checked ) =>
								toggleView( view.value, checked )
							}
						/>
					) ) }
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Default view', 'feriae' ) }
						value={ defaultView }
						options={ [
							{
								value: '',
								label: __( 'Site default', 'feriae' ),
							},
							...VIEWS.filter( ( v ) =>
								views.includes( v.value )
							),
						] }
						onChange={ ( value ) =>
							setAttributes( { defaultView: value } )
						}
					/>
				</PanelBody>
				<PanelBody title={ __( 'Filter', 'feriae' ) }>
					<CategoryPicker
						value={ categories }
						onChange={ ( value ) =>
							setAttributes( { categories: value } )
						}
					/>
				</PanelBody>
				<PanelBody title={ __( 'Display', 'feriae' ) }>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Selecting an event', 'feriae' ) }
						value={ attributes.clickAction }
						options={ [
							{
								value: '',
								label: __( 'Site default', 'feriae' ),
							},
							{
								value: 'page',
								label: __( 'Go to the event page', 'feriae' ),
							},
							{
								value: 'popup',
								label: __( 'Show a summary popup', 'feriae' ),
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { clickAction: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Show filter and search', 'feriae' ) }
						checked={ attributes.showFilters }
						onChange={ ( value ) =>
							setAttributes( { showFilters: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Show category colour legend', 'feriae' ) }
						checked={ showLegend }
						onChange={ ( value ) =>
							setAttributes( { showLegend: value } )
						}
					/>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Events per page (list view)', 'feriae' ) }
						help={ __( '0 uses the site setting.', 'feriae' ) }
						min={ 0 }
						max={ 50 }
						value={ perPage }
						onChange={ ( value ) =>
							setAttributes( { perPage: value ?? 0 } )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Heading level', 'feriae' ) }
						value={ String( headingLevel ) }
						options={ [ 1, 2, 3, 4, 5, 6 ].map( ( level ) => ( {
							value: String( level ),
							label: `H${ level }`,
						} ) ) }
						onChange={ ( value ) =>
							setAttributes( { headingLevel: Number( value ) } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<DesignControls
				block="calendar"
				attributes={ attributes }
				setAttributes={ setAttributes }
				clientId={ clientId }
			/>
			<div inert="">
				<ServerSideRender
					block="feriae/calendar"
					attributes={ previewAttributes( attributes ) }
				/>
			</div>
		</div>
	);
}
