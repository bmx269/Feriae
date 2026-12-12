/**
 * Event details for the classic editor: the block editor's sidebar panels,
 * in a box under the content. Changes are kept in a hidden field and saved
 * with the post (Update / Publish), through the same REST meta handler.
 */
import { createRoot, useState } from '@wordpress/element';
import { SlotFillProvider } from '@wordpress/components';
import { PluginArea } from '@wordpress/plugins';
import { __ } from '@wordpress/i18n';
import EventPanel from './event-panel';
import RsvpPanel from './rsvp-panel';
import TicketsPanel from './tickets-panel';
import RepeatPanel from './repeat-panel';
import './editor.scss';
import './classic.scss';

const config = window.feriae || {};

function Section( { title, children } ) {
	return (
		<section className="feriae-classic-event__section">
			<h3 className="feriae-classic-event__title">{ title }</h3>
			{ children }
		</section>
	);
}

function ClassicEventDetails() {
	const [ meta, setMetaState ] = useState( config.meta || {} );
	const field = document.getElementById( config.field );

	const setMeta = ( changes ) =>
		setMetaState( ( current ) => {
			const next = { ...current, ...changes };
			// Only what changed is saved, as in the block editor.
			const edited = Object.fromEntries(
				Object.keys( next )
					.filter(
						( key ) =>
							JSON.stringify( next[ key ] ) !==
							JSON.stringify( ( config.meta || {} )[ key ] )
					)
					.map( ( key ) => [ key, next[ key ] ] )
			);
			if ( field ) {
				field.value = Object.keys( edited ).length
					? JSON.stringify( edited )
					: '';
			}
			return next;
		} );

	const modules = config.modules || [];
	const props = { meta, setMeta, postId: config.postId, config };

	return (
		<SlotFillProvider>
			<div className="feriae-classic-event feriae-editor-panel">
				<p className="feriae-classic-event__hint">
					{ __(
						'Saved with the event when you click Publish or Update.',
						'feriae'
					) }
				</p>
				<Section title={ __( 'Event', 'feriae' ) }>
					<EventPanel
						{ ...props }
						postType={ config.postType }
						isDedicated
					/>
				</Section>
				{ modules.includes( 'recurrence' ) && (
					<Section title={ __( 'Repeat', 'feriae' ) }>
						<RepeatPanel { ...props } />
					</Section>
				) }
				{ modules.includes( 'rsvp' ) && (
					<Section title={ __( 'RSVP', 'feriae' ) }>
						<RsvpPanel { ...props } />
					</Section>
				) }
				{ modules.includes( 'tickets' ) && (
					<Section title={ __( 'Tickets', 'feriae' ) }>
						<TicketsPanel { ...props } />
					</Section>
				) }
			</div>
			{ /* Add-ons registered with scope "feriae" fill the panels' slots. */ }
			<PluginArea scope="feriae" />
		</SlotFillProvider>
	);
}

const root = document.getElementById( 'feriae-classic-event' );
if ( root ) {
	createRoot( root ).render( <ClassicEventDetails /> );
}
