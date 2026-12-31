<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;
global $wpdb;
// Datele (setări, cheie, index, jurnal) se păstrează la ștergerea modulului, ca o reinstalare să nu ceară reconfigurarea.
// Se șterg doar dacă opțiunea „Șterge toate datele la dezinstalare” a fost bifată în setări.
$settings = get_option( 'mase_settings', [] );
wp_clear_scheduled_hook( 'mase_daily_reindex' );
wp_clear_scheduled_hook( 'mase_daily_check' );
if ( empty( $settings['delete_on_uninstall'] ) ) {
	return;
}
delete_option( 'mase_settings' );
delete_option( 'mase_last_index' );
delete_option( 'mase_index_count' );
foreach ( [ 'mase_content_hashes', 'mase_last_check', 'mase_check_due', 'mase_auto_flows', 'mase_page_meta', 'mase_source_hashes', 'mase_source_flags', 'mase_last_report', 'mase_installed_version' ] as $mase_opt ) delete_option( $mase_opt );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mase_chunks" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mase_log" );
delete_transient( 'mase_update_check' );
