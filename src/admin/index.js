/**
 * Admin app: settings, setup wizard, and the importers, built on the
 * WordPress Design System (@wordpress/ui, @wordpress/admin-ui). Module screens
 * such as the attendee list are separate entries so their dependencies load
 * only where needed.
 */
import { createRoot } from '@wordpress/element';
import SettingsScreen from './settings-screen';
import SetupScreen from './setup-screen';
import ImportScreen from './import-screen';
import './admin.scss';

const root = document.getElementById( 'feriae-admin' );
if ( root ) {
	createRoot( root ).render(
		{
			setup: <SetupScreen />,
			import: <ImportScreen />,
		}[ root.dataset.screen ] || <SettingsScreen />
	);
}
