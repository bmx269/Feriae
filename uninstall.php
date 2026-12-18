<?php
/**
 * Uninstall. Data is only removed when the "Remove all data on uninstall"
 * setting is on, so deleting the plugin to reinstall it never loses events.
 * On multisite each site's own setting decides for that site.
 *
 * @package Feriae
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/feriae.php';

// Checks the "Remove all data on uninstall" setting itself, on every site of a network.
Feriae\Installer::uninstall();
