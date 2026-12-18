<?php
/**
 * Module base class.
 *
 * @package Feriae
 */

namespace Feriae\Modules;

defined( 'ABSPATH' ) || exit;

/**
 * Sensible defaults for optional Module methods.
 */
abstract class AbstractModule implements Module {

	public function requires(): array {
		return array();
	}

	public function install(): void {}

	public function version(): string {
		return '1';
	}

	/**
	 * WP-Cron hooks the module schedules. Feriae clears them when the module is
	 * switched off and when the plugin is deactivated or uninstalled, so boot()
	 * should schedule them again whenever they are missing.
	 *
	 * @return string[]
	 */
	public function cron_hooks(): array {
		return array();
	}

	/**
	 * Deletes what the module stored: posts, meta, options, tables. Runs on
	 * uninstall when the site owner chose to remove all data, whether or not
	 * the module is on, and without boot() having run, so hooks added in boot()
	 * are not there to do it.
	 */
	public function remove_data(): void {}
}
