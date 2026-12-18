<?php
/**
 * Plugin Name:       Feriae Online Events (example)
 * Description:       Sample Feriae module: adds an online meeting link to events. Copy it to start your own add-on.
 * Version:           1.0.0
 * Requires at least: 7.1
 * Requires PHP:      8.2
 * Requires Plugins:  feriae
 * Author:            Trent Stromkins
 * Author URI:        https://github.com/bmx269
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       feriae-online-events
 *
 * This file only registers the module. Everything the module does lives in
 * includes/class-module.php, and only runs once a site owner switches the
 * module on under Events → Settings → Modules.
 *
 * @package FeriaeOnlineEvents
 */

namespace FeriaeOnlineEvents;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.0';
const FILE    = __FILE__;

/*
 * Feriae asks for its modules on plugins_loaded (priority 20), so this filter
 * works whichever plugin WordPress loads first. The class is loaded inside the
 * callback because Feriae\Modules\AbstractModule only exists when Feriae is
 * active; if Feriae is off, this file does nothing.
 */
add_filter(
	'feriae/modules',
	static function ( array $modules ): array {
		require_once __DIR__ . '/includes/class-module.php';
		$modules[] = new Module();
		return $modules;
	}
);
