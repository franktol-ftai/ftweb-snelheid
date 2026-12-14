<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'ftsn_settings' );
delete_option( 'ftsn_scan' );
// De lokale fonts zijn al gewist bij het deactiveren.
