/**
 * Edits which filters a calendar offers, in what order, with what label, how
 * each is shown, and where it sits. Used by Settings → Filters and by the
 * Calendar block's sidebar, so it only uses `@wordpress/components`.
 */
import { __, sprintf } from '@wordpress/i18n';
import { speak } from '@wordpress/a11y';
import {
	Button,
	Flex,
	FlexItem,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { chevronDown, chevronUp } from '@wordpress/icons';
import { useEffect, useRef } from '@wordpress/element';

/**
 * Human labels for the display ids a catalog entry can offer.
 *
 * @return {Object<string, string>} Display id => label.
 */
export function displayLabels() {
	return {
		dropdown: __( 'Dropdown', 'feriae' ),
		radio: __( 'Radio buttons', 'feriae' ),
		checkbox: __( 'Checkboxes', 'feriae' ),
		buttons: __( 'Buttons', 'feriae' ),
		toggle: __( 'On/off switch', 'feriae' ),
		search: __( 'Search box', 'feriae' ),
	};
}

const PLACES = [ 'bar', 'more' ];

/**
 * One stored item made valid for its catalog entry.
 *
 * @param {Object}  entry  Catalog entry.
 * @param {Object}  stored Stored item, or undefined for the entry's defaults.
 * @param {boolean} show   Show value when nothing is stored.
 * @return {Object} Item.
 */
function normalize( entry, stored, show ) {
	const displays = entry.displays || [];
	const display =
		stored && displays.includes( stored.display )
			? stored.display
			: entry.display || displays[ 0 ] || '';
	const place =
		stored && PLACES.includes( stored.place )
			? stored.place
			: entry.place || 'bar';
	return {
		key: entry.key,
		show: stored ? !! stored.show : show,
		label: stored && typeof stored.label === 'string' ? stored.label : '',
		display,
		place,
	};
}

/**
 * The full, ordered list of items for a catalog: stored items first in their
 * order (unknown keys dropped), then catalog entries not stored yet, hidden.
 * With nothing stored at all, the catalog's own order and defaults are used
 * (shown, unless the entry says `show: false`).
 *
 * @param {Object[]} catalog Catalog entries, in default order.
 * @param {Object[]} stored  Stored items.
 * @return {Object[]} Items.
 */
export function mergeFilterItems( catalog = [], stored = [] ) {
	const byKey = new Map( catalog.map( ( entry ) => [ entry.key, entry ] ) );
	if ( ! Array.isArray( stored ) || ! stored.length ) {
		return catalog.map( ( entry ) =>
			normalize( entry, undefined, entry.show ?? true )
		);
	}
	const seen = new Set();
	const items = [];
	for ( const item of stored ) {
		const entry = item && byKey.get( item.key );
		if ( ! entry || seen.has( entry.key ) ) {
			continue;
		}
		seen.add( entry.key );
		items.push( normalize( entry, item, false ) );
	}
	for ( const entry of catalog ) {
		if ( ! seen.has( entry.key ) ) {
			items.push( normalize( entry, undefined, false ) );
		}
	}
	return items;
}

const rowStyle = {
	margin: 0,
	padding: '12px 0',
	borderBottom: '1px solid #ddd',
};

/**
 * @param {Object}   props
 * @param {Object[]} props.catalog  Catalog entries ({ key, label, group, displays, display, place, note }).
 * @param {Object[]} props.items    Stored items; merged with the catalog before editing.
 * @param {Function} props.onChange Receives the full, ordered list of items.
 */
export default function FilterList( { catalog = [], items = [], onChange } ) {
	const list = mergeFilterItems( catalog, items );
	const byKey = new Map( catalog.map( ( entry ) => [ entry.key, entry ] ) );
	const labels = displayLabels();
	const buttons = useRef( {} );
	const refocus = useRef( null );

	// Reordering moves the row's DOM node, which drops focus: put it back on
	// the button that was pressed, so it can be pressed again.
	useEffect( () => {
		if ( refocus.current ) {
			buttons.current[ refocus.current ]?.focus();
			refocus.current = null;
		}
	} );

	const set = ( index, patch ) =>
		onChange(
			list.map( ( item, i ) =>
				i === index ? { ...item, ...patch } : item
			)
		);

	const move = ( index, by, name ) => {
		const to = index + by;
		if ( to < 0 || to >= list.length ) {
			return;
		}
		const next = [ ...list ];
		const [ item ] = next.splice( index, 1 );
		next.splice( to, 0, item );
		refocus.current = `${ item.key }:${ by < 0 ? 'up' : 'down' }`;
		onChange( next );
		speak(
			sprintf(
				/* translators: 1: filter name, 2: new position, 3: number of filters */
				__( '%1$s moved to position %2$d of %3$d.', 'feriae' ),
				name,
				to + 1,
				next.length
			),
			'assertive'
		);
	};

	return (
		<ol className="feriae-filter-list" style={ { margin: 0, padding: 0 } }>
			{ list.map( ( item, index ) => {
				const entry = byKey.get( item.key );
				const name = entry.label;
				const displays = entry.displays || [];
				return (
					<li
						key={ item.key }
						className="feriae-filter-list__item"
						style={ { ...rowStyle, listStyle: 'none' } }
					>
						<Flex align="flex-start" gap={ 2 }>
							<FlexItem isBlock>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ name }
									help={ entry.note || undefined }
									checked={ item.show }
									onChange={ ( show ) =>
										set( index, { show } )
									}
								/>
							</FlexItem>
							<FlexItem>
								<Flex gap={ 1 }>
									{ [
										{
											dir: 'up',
											by: -1,
											icon: chevronUp,
											edge: index === 0,
											label: sprintf(
												/* translators: %s: filter name */
												__( 'Move %s up', 'feriae' ),
												name
											),
										},
										{
											dir: 'down',
											by: 1,
											icon: chevronDown,
											edge: index === list.length - 1,
											label: sprintf(
												/* translators: %s: filter name */
												__( 'Move %s down', 'feriae' ),
												name
											),
										},
									].map(
										( { dir, by, icon, edge, label } ) => (
											<Button
												key={ dir }
												ref={ ( node ) => {
													buttons.current[
														`${ item.key }:${ dir }`
													] = node;
												} }
												size="small"
												icon={ icon }
												label={ label }
												disabled={ edge }
												accessibleWhenDisabled
												onClick={ () =>
													move( index, by, name )
												}
											/>
										)
									) }
								</Flex>
							</FlexItem>
						</Flex>
						{ item.show && (
							<div
								className="feriae-filter-list__options"
								style={ {
									display: 'grid',
									// Side by side on the settings page, stacked in the block sidebar.
									gridTemplateColumns:
										'repeat(auto-fit, minmax(180px, 1fr))',
									gap: '12px',
									marginTop: '12px',
								} }
							>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ sprintf(
										/* translators: %s: filter name */
										__( '%s label', 'feriae' ),
										name
									) }
									placeholder={ name }
									value={ item.label }
									onChange={ ( label ) =>
										set( index, { label } )
									}
								/>
								{ displays.length > 1 && (
									<SelectControl
										__next40pxDefaultSize
										__nextHasNoMarginBottom
										label={ sprintf(
											/* translators: %s: filter name */
											__( '%s shown as', 'feriae' ),
											name
										) }
										value={ item.display }
										options={ displays.map( ( id ) => ( {
											value: id,
											label: labels[ id ] || id,
										} ) ) }
										onChange={ ( display ) =>
											set( index, { display } )
										}
									/>
								) }
								<SelectControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ sprintf(
										/* translators: %s: filter name */
										__( '%s placement', 'feriae' ),
										name
									) }
									value={ item.place }
									options={ [
										{
											value: 'bar',
											label: __( 'Filter bar', 'feriae' ),
										},
										{
											value: 'more',
											label: __(
												'More filters',
												'feriae'
											),
										},
									] }
									onChange={ ( place ) =>
										set( index, { place } )
									}
								/>
							</div>
						) }
					</li>
				);
			} ) }
		</ol>
	);
}
