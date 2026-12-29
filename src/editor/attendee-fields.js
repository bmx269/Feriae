import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	Flex,
	Notice,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';

const TYPES = () => [
	{ value: 'text', label: __( 'Short text', 'feriae' ) },
	{ value: 'textarea', label: __( 'Long text', 'feriae' ) },
	{ value: 'email', label: __( 'Email', 'feriae' ) },
	{ value: 'tel', label: __( 'Phone', 'feriae' ) },
	{ value: 'url', label: __( 'Website', 'feriae' ) },
	{ value: 'number', label: __( 'Number', 'feriae' ) },
	{ value: 'date', label: __( 'Date', 'feriae' ) },
	{ value: 'select', label: __( 'Dropdown', 'feriae' ) },
	{ value: 'radio', label: __( 'One choice', 'feriae' ) },
	{
		value: 'checkbox',
		label: __( 'Checkboxes (or one “I agree” box)', 'feriae' ),
	},
];
const CHOICES = [ 'select', 'radio', 'checkbox' ];

/** Saved question sets, shared by every event (loaded once per editor). */
let setsRequest = null;
function useFieldSets() {
	const [ sets, setSets ] = useState( [] );
	useEffect( () => {
		setsRequest =
			setsRequest || apiFetch( { path: '/feriae/v1/field-sets' } );
		setsRequest.then( setSets ).catch( () => setSets( [] ) );
	}, [] );
	const save = async ( name, fields ) => {
		const saved = await apiFetch( {
			path: '/feriae/v1/field-sets',
			method: 'POST',
			data: { name, fields },
		} );
		setsRequest = Promise.resolve( saved );
		setSets( saved );
	};
	return [ sets, save ];
}

/**
 * One question.
 *
 * @param {Object}   props
 * @param {Object}   props.field    Definition.
 * @param {number}   props.index    Position.
 * @param {number}   props.count    Number of questions.
 * @param {Function} props.onChange Updates the definition.
 * @param {Function} props.onMove   Moves it by -1 or +1.
 * @param {Function} props.onRemove Removes it.
 */
function Question( { field, index, count, onChange, onMove, onRemove } ) {
	const name =
		field.label ||
		sprintf(
			/* translators: %d: question number */
			__( 'Question %d', 'feriae' ),
			index + 1
		);
	return (
		<fieldset className="feriae-editor-panel__question">
			<legend>{ name }</legend>
			<Flex direction="column" gap={ 3 }>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Type', 'feriae' ) }
					value={ field.type }
					options={ TYPES() }
					onChange={ ( type ) => onChange( { type } ) }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Question', 'feriae' ) }
					rows={ 2 }
					value={ field.label }
					onChange={ ( label ) => onChange( { label } ) }
				/>
				{ CHOICES.includes( field.type ) && (
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Options, one per line', 'feriae' ) }
						help={
							field.type === 'checkbox'
								? __(
										'Leave empty for a single “I agree” checkbox.',
										'feriae'
								  )
								: undefined
						}
						rows={ 3 }
						value={ ( field.options || [] ).join( '\n' ) }
						onChange={ ( value ) =>
							onChange( { options: value.split( '\n' ) } )
						}
					/>
				) }
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Help text', 'feriae' ) }
					value={ field.help || '' }
					onChange={ ( help ) => onChange( { help } ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Required', 'feriae' ) }
					checked={ !! field.required }
					onChange={ ( required ) => onChange( { required } ) }
				/>
				<Flex justify="flex-start" wrap>
					<Button
						size="compact"
						variant="tertiary"
						disabled={ index === 0 }
						accessibleWhenDisabled
						onClick={ () => onMove( -1 ) }
						label={ sprintf(
							/* translators: %s: question */
							__( 'Move “%s” up', 'feriae' ),
							name
						) }
					>
						{ __( 'Up', 'feriae' ) }
					</Button>
					<Button
						size="compact"
						variant="tertiary"
						disabled={ index === count - 1 }
						accessibleWhenDisabled
						onClick={ () => onMove( 1 ) }
						label={ sprintf(
							/* translators: %s: question */
							__( 'Move “%s” down', 'feriae' ),
							name
						) }
					>
						{ __( 'Down', 'feriae' ) }
					</Button>
					<Button
						size="compact"
						variant="tertiary"
						isDestructive
						onClick={ onRemove }
						label={ sprintf(
							/* translators: %s: question */
							__( 'Remove “%s”', 'feriae' ),
							name
						) }
					>
						{ __( 'Remove', 'feriae' ) }
					</Button>
				</Flex>
			</Flex>
		</fieldset>
	);
}

/**
 * Questions asked of each person on an RSVP or ticket, plus whether each
 * person gives their own name and email. Saved with the RSVP settings or the
 * ticket type; answers are stored per attendee.
 *
 * @param {Object}   props
 * @param {Array}    props.fields   Definitions.
 * @param {string}   props.details  "none", "optional", or "required".
 * @param {Function} props.onChange Receives { fields } or { attendee_details }.
 * @param {string}   props.forWhom  "guest" (RSVP) or "ticket".
 */
export default function AttendeeFields( {
	fields = [],
	details = 'none',
	onChange,
	forWhom = 'ticket',
} ) {
	const [ sets, saveSet ] = useFieldSets();
	const [ setName, setSetName ] = useState( '' );
	const [ saveError, setSaveError ] = useState( '' );
	const onSaveSet = async () => {
		setSaveError( '' );
		try {
			await saveSet( setName.trim(), fields );
			setSetName( '' );
		} catch ( e ) {
			setSaveError(
				e.message || __( 'Could not save the question set.', 'feriae' )
			);
		}
	};
	const setFields = ( next ) => onChange( { fields: next } );
	const update = ( index, changes ) =>
		setFields(
			fields.map( ( f, i ) => ( i === index ? { ...f, ...changes } : f ) )
		);
	const move = ( index, by ) => {
		const next = [ ...fields ];
		const [ item ] = next.splice( index, 1 );
		next.splice( index + by, 0, item );
		setFields( next );
	};

	return (
		<Flex
			direction="column"
			gap={ 3 }
			className="feriae-editor-panel__fields"
		>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={
					forWhom === 'guest'
						? __( 'Each guest’s name and email', 'feriae' )
						: __( 'Each ticket holder’s name and email', 'feriae' )
				}
				value={ details }
				options={ [
					{ value: 'none', label: __( 'Don’t ask', 'feriae' ) },
					{
						value: 'optional',
						label: __( 'Optional', 'feriae' ),
					},
					{
						value: 'required',
						label: __( 'Required', 'feriae' ),
					},
				] }
				onChange={ ( value ) =>
					onChange( { attendee_details: value } )
				}
			/>
			{ fields.map( ( field, index ) => (
				<Question
					// Positions are stable enough here: reordering re-renders every row.
					key={ index }
					field={ field }
					index={ index }
					count={ fields.length }
					onChange={ ( changes ) => update( index, changes ) }
					onMove={ ( by ) => move( index, by ) }
					onRemove={ () =>
						setFields( fields.filter( ( _, i ) => i !== index ) )
					}
				/>
			) ) }
			<Flex justify="flex-start" wrap>
				<Button
					variant="secondary"
					size="compact"
					onClick={ () =>
						setFields( [
							...fields,
							{
								type: 'text',
								label: '',
								required: false,
								help: '',
								options: [],
							},
						] )
					}
				>
					{ __( 'Add question', 'feriae' ) }
				</Button>
			</Flex>
			{ sets.length > 0 && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Use a saved question set', 'feriae' ) }
					help={ __( 'Replaces the questions above.', 'feriae' ) }
					value=""
					options={ [
						{ value: '', label: __( 'Choose…', 'feriae' ) },
						...sets.map( ( set, i ) => ( {
							value: String( i ),
							label: set.name,
						} ) ),
					] }
					onChange={ ( value ) =>
						value !== '' &&
						setFields(
							sets[ Number( value ) ].fields.map( ( f ) => ( {
								...f,
							} ) )
						)
					}
				/>
			) }
			{ fields.length > 0 && (
				<Flex align="flex-end">
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Save these questions as a set',
							'feriae'
						) }
						value={ setName }
						onChange={ setSetName }
					/>
					<Button
						variant="secondary"
						size="compact"
						disabled={ ! setName.trim() }
						accessibleWhenDisabled
						onClick={ onSaveSet }
					>
						{ __( 'Save set', 'feriae' ) }
					</Button>
				</Flex>
			) }
			{ saveError && (
				<Notice status="error" isDismissible={ false }>
					{ saveError }
				</Notice>
			) }
		</Flex>
	);
}
