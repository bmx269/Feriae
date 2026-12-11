/**
 * Settings → Filters: which filters calendars offer, in what order and how,
 * and how the "More filters" section behaves.
 */
import { __ } from '@wordpress/i18n';
import { Card, InputControl, Stack, Text } from '@wordpress/ui';
import SelectControl from './select-control';
import FilterList from '../blocks/shared/filter-list';

const config = window.feriaeAdmin || {};

/**
 * @param {Object}   props
 * @param {Object}   props.settings Current settings.
 * @param {Function} props.update   Receives partial settings.
 */
export default function FilterSettings( { settings, update } ) {
	const filters = {
		items: [],
		more_label: '',
		more_mode: 'auto',
		...( settings.filters || {} ),
	};
	const setFilter = ( key ) => ( value ) =>
		update( { filters: { ...filters, [ key ]: value } } );

	return (
		<Stack direction="column" gap="lg">
			<Card.Root>
				<Card.Header>
					<Card.Title>{ __( 'Filters', 'feriae' ) }</Card.Title>
				</Card.Header>
				<Card.Content>
					<Stack direction="column" gap="md">
						<Text variant="body-sm">
							{ __(
								'Choose what visitors can filter calendars by. Each Calendar block can also choose its own in its settings.',
								'feriae'
							) }
						</Text>
						<FilterList
							catalog={ config.filterCatalog || [] }
							items={ filters.items }
							onChange={ setFilter( 'items' ) }
						/>
					</Stack>
				</Card.Content>
			</Card.Root>
			<Card.Root>
				<Card.Header>
					<Card.Title>{ __( 'More filters', 'feriae' ) }</Card.Title>
				</Card.Header>
				<Card.Content>
					<Stack direction="column" gap="md">
						<Text variant="body-sm">
							{ __(
								'For filters placed under More filters.',
								'feriae'
							) }
						</Text>
						<SelectControl
							label={ __( 'More filters section', 'feriae' ) }
							items={ [
								{
									value: 'auto',
									label: __(
										'Behind a toggle, open while in use',
										'feriae'
									),
								},
								{
									value: 'closed',
									label: __(
										'Behind a toggle, closed',
										'feriae'
									),
								},
								{
									value: 'open',
									label: __(
										'Behind a toggle, open',
										'feriae'
									),
								},
								{
									value: 'inline',
									label: __(
										'Always shown, no toggle',
										'feriae'
									),
								},
							] }
							value={ filters.more_mode }
							onValueChange={ setFilter( 'more_mode' ) }
						/>
						{ filters.more_mode !== 'inline' && (
							<InputControl
								label={ __( 'Toggle label', 'feriae' ) }
								placeholder={ __( 'More filters', 'feriae' ) }
								value={ filters.more_label }
								onValueChange={ setFilter( 'more_label' ) }
							/>
						) }
					</Stack>
				</Card.Content>
			</Card.Root>
		</Stack>
	);
}
