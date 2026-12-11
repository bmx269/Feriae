/**
 * Colours chosen from the theme palette are stored by reference
 * ("var:preset|color|slug"), so a change to the palette carries through;
 * custom colours as hex.
 */
export const PRESET = 'var:preset|color|';

/**
 * @param {string} stored Hex or palette reference.
 * @param {Array}  colors Flattened palette.
 * @return {string|undefined} A colour the picker can show.
 */
export function toPicker( stored, colors ) {
	if ( ! stored ) {
		return undefined;
	}
	if ( stored.startsWith( PRESET ) ) {
		const slug = stored.slice( PRESET.length );
		return colors.find( ( c ) => c.slug === slug )?.color;
	}
	return stored;
}

/**
 * @param {string|undefined} picked Colour from the picker.
 * @param {Array}            colors Flattened palette.
 * @return {string} Palette reference, hex, or '' to clear.
 */
export function fromPicker( picked, colors ) {
	if ( ! picked ) {
		return '';
	}
	const preset = colors.find(
		( c ) => c.color?.toLowerCase() === picked.toLowerCase()
	);
	return preset ? PRESET + preset.slug : picked;
}
