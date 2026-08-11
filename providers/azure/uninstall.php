<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'wp_object_azure_settings' );
// Remote objects and attachment manifests are deliberately retained.
