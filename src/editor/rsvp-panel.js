import { __, _n, sprintf } from '@wordpress/i18n';
import {
	ExternalLink,
	Flex,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { DateField } from './event-panel';
import AttendeeFields from './attendee-fields';

const DEFAULTS = {
	enabled: false,
	capacity: 0,
	max_per_response: 2,
	deadline: '',
	allow_not_going: true,
	show_count: true,
	waitlist: false,
	attendee_details: 'none',
	fields: [],
};

/**
 * Whether the event repeats (each date then has its own places).
 *
 * @param {Object} meta Post meta.
 * @return {boolean} Repeats.
 */
export const repeats = ( meta ) =>
	!! (
		meta._feriae_recurrence?.rrule ||
		meta._feriae_recurrence?.rdates?.length
	);

/**
 * Live "12 going · 8 spots left" summary for published events. A repeating
 * event's dates each have their own, so it links to the attendee list
 * (which filters by date) instead.
 *
 * @param {Object}  props
 * @param {number}  props.postId  Event id.
 * @param {Object}  props.config  Editor config.
 * @param {boolean} props.repeats Whether the event repeats.
 */
function Summary( { postId, config, repeats: perDate } ) {
	const [ summary, setSummary ] = useState( null );
	const status = useSelect(
		( select ) =>
			// The classic editor has no editor store post: its status comes with the page.
			// By name: the classic editor has no editor store (nor loads it).
			select( 'core/editor' )?.getEditedPostAttribute( 'status' ) ??
			window.feriae?.postStatus,
		[]
	);
	const isSaving = useSelect(
		( select ) => !! select( 'core/editor' )?.isSavingPost(),
		[]
	);

	useEffect( () => {
		if ( status !== 'publish' || isSaving || perDate ) {
			return;
		}
		apiFetch( { path: `/feriae/v1/events/${ postId }/rsvp` } )
			.then( setSummary )
			.catch( () => setSummary( null ) );
	}, [ postId, status, isSaving, perDate ] );

	const attendees = (
		<span className="feriae-rsvp-links">
			<ExternalLink href={ `${ config.attendeesUrl }&event=${ postId }` }>
				{ __( 'Attendees', 'feriae' ) }
			</ExternalLink>{ ' ' }
			{ /* A repeating event's dates each have a list; the screen lists them. */ }
			<ExternalLink
				href={
					perDate
						? config.checkInUrl
						: `${ config.checkInUrl }&event=${ postId }&sequence=0`
				}
			>
				{ __( 'Check-in', 'feriae' ) }
			</ExternalLink>
		</span>
	);
	if ( perDate ) {
		return status === 'publish' ? (
			<Flex justify="space-between" wrap>
				<span>{ __( 'Counted per date.', 'feriae' ) }</span>
				{ attendees }
			</Flex>
		) : null;
	}
	if ( ! summary ) {
		return null;
	}
	return (
		<Flex justify="space-between" wrap>
			<span>
				{ summary.going !== null &&
					sprintf(
						/* translators: %d: people going */
						_n( '%d going', '%d going', summary.going, 'feriae' ),
						summary.going
					) }
				{ summary.remaining !== null &&
					` · ${ sprintf(
						/* translators: %d: spots left */
						_n(
							'%d spot left',
							'%d spots left',
							summary.remaining,
							'feriae'
						),
						summary.remaining
					) }` }
			</span>
			{ attendees }
		</Flex>
	);
}

export default function RsvpPanel( { meta, setMeta, postId, config } ) {
	const rsvp = { ...DEFAULTS, ...( meta._feriae_rsvp || {} ) };
	const update = ( changes ) =>
		setMeta( { _feriae_rsvp: { ...rsvp, ...changes } } );

	return (
		<Flex direction="column" gap={ 4 }>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Take RSVPs', 'feriae' ) }
				help={ __(
					'Adds an RSVP form to the event page. Free for attendees.',
					'feriae'
				) }
				checked={ rsvp.enabled }
				onChange={ ( enabled ) => update( { enabled } ) }
			/>
			{ rsvp.enabled && (
				<>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						min={ 0 }
						label={ __( 'Capacity', 'feriae' ) }
						help={
							repeats( meta )
								? __(
										'For each date. 0 means unlimited.',
										'feriae'
								  )
								: __( '0 means unlimited.', 'feriae' )
						}
						value={ String( rsvp.capacity ) }
						onChange={ ( value ) =>
							update( {
								capacity: Math.max(
									0,
									parseInt( value, 10 ) || 0
								),
							} )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'People per response', 'feriae' ) }
						help={ __( 'Lets people bring guests.', 'feriae' ) }
						value={ String( rsvp.max_per_response ) }
						options={ [ 1, 2, 3, 4, 5, 6, 8, 10 ].map( ( n ) => ( {
							value: String( n ),
							label: String( n ),
						} ) ) }
						onChange={ ( value ) =>
							update( { max_per_response: Number( value ) } )
						}
					/>
					<DateField
						label={ __( 'RSVP deadline', 'feriae' ) }
						value={ rsvp.deadline }
						emptyLabel={ __( 'When the event starts', 'feriae' ) }
						onChange={ ( deadline ) => update( { deadline } ) }
						onClear={ () => update( { deadline: '' } ) }
						is12Hour={ config.timeFormat12h }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Offer “Not going”', 'feriae' ) }
						checked={ rsvp.allow_not_going }
						onChange={ ( value ) =>
							update( { allow_not_going: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Show how many are going', 'feriae' ) }
						checked={ rsvp.show_count }
						onChange={ ( value ) =>
							update( { show_count: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Waitlist when full', 'feriae' ) }
						help={ __(
							'People join a queue and are confirmed automatically when a spot opens up.',
							'feriae'
						) }
						checked={ !! rsvp.waitlist }
						onChange={ ( value ) => update( { waitlist: value } ) }
					/>
					<h3 className="feriae-editor-panel__subhead">
						{ __( 'Questions for each person', 'feriae' ) }
					</h3>
					<AttendeeFields
						fields={ rsvp.fields }
						details={ rsvp.attendee_details }
						forWhom="guest"
						onChange={ update }
					/>
					<Summary
						postId={ postId }
						config={ config }
						repeats={ repeats( meta ) }
					/>
				</>
			) }
		</Flex>
	);
}
