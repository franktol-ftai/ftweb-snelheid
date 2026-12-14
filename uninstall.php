<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'ftsn_settings' );
// De lokale fonts zijn al gewist bij het deactiveren.
