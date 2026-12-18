<?php
/**
 * Runs when the add-on is deleted under Plugins: removes the meeting links
 * it stored. The keys are written out here because the Module class needs
 * Feriae, which may be inactive or already deleted. Keep them in step with
 * Module::META_KEY and Module::PRIVATE_KEY.
 *
 * @package FeriaeOnlineEvents
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_post_meta_by_key( '_feriae_online_events_url' );
delete_post_meta_by_key( '_feriae_online_events_private' );
