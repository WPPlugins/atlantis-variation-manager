<?php
/**
 * Clean up when the plugin is deleted.
 *
 * The plugin stores no product data of its own; changes it makes to
 * variations are normal WooCommerce data and are kept.
 *
 * @package Atlantis_Variation_Manager
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'atlantis_vm_welcome' );
delete_metadata( 'user', 0, 'atlantis_vm_pro_notice_dismissed', '', true );
