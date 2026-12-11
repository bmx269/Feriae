import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import DesignControls, { previewAttributes } from '../shared/design-controls';

const TOGGLES = [
	[ 'showVenue', __( 'Venue', 'feriae' ) ],
	[ 'showOrganizers', __( 'Organizers', 'feriae' ) ],
	[ 'showCost', __( 'Cost', 'feriae' ) ],
	[ 'showCategories', __( 'Categories', 'feriae' ) ],
	[ 'showLinks', __( 'Calendar links', 'feriae' ) ],
];

export default function Edit( {
	attributes,
	setAttributes,
	context,
	clientId,
} ) {
	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Show', 'feriae' ) }>
					{ TOGGLES.map( ( [ key, label ] ) => (
						<ToggleControl
							key={ key }
							__nextHasNoMarginBottom
							label={ label }
							checked={ attributes[ key ] }
							onChange={ ( value ) =>
								setAttributes( { [ key ]: value } )
							}
						/>
					) ) }
					<p className="description">
						{ __(
							'The preview shows the last saved event details.',
							'feriae'
						) }
					</p>
				</PanelBody>
			</InspectorControls>
			<DesignControls
				block="details"
				attributes={ attributes }
				setAttributes={ setAttributes }
				clientId={ clientId }
			/>
			<div inert="">
				<ServerSideRender
					block="feriae/event-details"
					attributes={ previewAttributes( attributes ) }
					urlQueryArgs={
						context.postId ? { post_id: context.postId } : {}
					}
				/>
			</div>
		</div>
	);
}
