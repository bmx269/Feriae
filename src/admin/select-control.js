/**
 * SelectControl that works in plain values.
 *
 * The SelectControl from `@wordpress/ui` takes and returns the whole item
 * ({ value, label }); our settings store the value string. Passing a string
 * in left the control showing nothing selected, and saving what came back
 * sent an object where the REST schema wants a string ("Invalid
 * parameter(s): feriae_settings"). Every screen uses this instead.
 *
 * An item with value '' (e.g. "Theme default") becomes the control's null
 * item, which it shows when nothing is chosen.
 */
import { SelectControl as BaseSelectControl } from '@wordpress/ui';

/**
 * @param {Object}   props
 * @param {Object[]} props.items         { value, label } items.
 * @param {string}   props.value         Selected value.
 * @param {Function} props.onValueChange Receives the selected value ('' for the null item).
 */
export default function SelectControl( {
	items = [],
	value,
	onValueChange,
	...props
} ) {
	const mapped = items.map( ( item ) =>
		item.value === '' ? { ...item, value: null } : item
	);
	const wanted = value === '' || value === undefined ? null : value;
	const selected =
		mapped.find( ( item ) => item.value === wanted ) ??
		mapped.find(
			( item ) =>
				wanted !== null && String( item.value ) === String( wanted )
		) ??
		null;
	return (
		<BaseSelectControl
			{ ...props }
			items={ mapped }
			value={ selected }
			onValueChange={ ( next ) => {
				const picked =
					next !== null && typeof next === 'object'
						? next.value
						: next;
				onValueChange?.( picked ?? '' );
			} }
		/>
	);
}
