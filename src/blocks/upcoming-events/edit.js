import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, RangeControl, ToggleControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import DesignControls, { previewAttributes } from '../shared/design-controls';
import CategoryPicker from '../shared/category-picker';

export default function Edit( { attributes, setAttributes, clientId } ) {
	const { count, categories } = attributes;

	const toggle = ( key, label ) => (
		<ToggleControl
			__nextHasNoMarginBottom
			label={ label }
			checked={ attributes[ key ] }
			onChange={ ( value ) => setAttributes( { [ key ]: value } ) }
		/>
	);

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'feriae' ) }>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Number of events', 'feriae' ) }
						min={ 1 }
						max={ 20 }
						value={ count }
						onChange={ ( value ) =>
							setAttributes( { count: value ?? 5 } )
						}
					/>
					<CategoryPicker
						value={ categories }
						onChange={ ( value ) =>
							setAttributes( { categories: value } )
						}
					/>
					{ toggle(
						'showImage',
						__( 'Show featured image', 'feriae' )
					) }
					{ toggle( 'showExcerpt', __( 'Show excerpt', 'feriae' ) ) }
					{ toggle( 'showVenue', __( 'Show venue', 'feriae' ) ) }
					{ toggle(
						'showViewAll',
						__( 'Show “View all events” link', 'feriae' )
					) }
				</PanelBody>
			</InspectorControls>
			<DesignControls
				block="upcoming"
				attributes={ attributes }
				setAttributes={ setAttributes }
				clientId={ clientId }
			/>
			<div inert="">
				<ServerSideRender
					block="feriae/upcoming-events"
					attributes={ previewAttributes( attributes ) }
				/>
			</div>
		</div>
	);
}
