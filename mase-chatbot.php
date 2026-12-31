<?php
/**
 * Plugin Name: MASE – Asistentul Facultății de Management
 * Plugin URI:  https://management.ase.ro
 * Description: Chatbot pentru site-ul Facultății de Management (ASE București). Răspunde din conținutul site-ului și din FAQ, cu Claude API.
 * Version:     1.5.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author:      Facultatea de Management, ASE București
 * License:     GPL-2.0-or-later
 * Text Domain: mase-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MASE_VERSION', '1.5.0' );
define( 'MASE_FILE', __FILE__ );
define( 'MASE_DIR', plugin_dir_path( __FILE__ ) );
define( 'MASE_URL', plugin_dir_url( __FILE__ ) );

require_once MASE_DIR . 'vendor/autoload.php';
require_once MASE_DIR . 'includes/class-mase-settings.php';
require_once MASE_DIR . 'includes/class-mase-http-client.php';
require_once MASE_DIR . 'includes/class-mase-index.php';
require_once MASE_DIR . 'includes/class-mase-log.php';
require_once MASE_DIR . 'includes/class-mase-chat.php';
require_once MASE_DIR . 'includes/class-mase-admin.php';
require_once MASE_DIR . 'includes/class-mase-updater.php';

register_activation_hook( __FILE__, function () {
	MASE_Index::create_table();
	MASE_Log::create_table();
	if ( ! wp_next_scheduled( 'mase_daily_reindex' ) ) {
		wp_schedule_event( time() + 300, MASE_Settings::get( 'index_interval' ) === 'daily' ? 'daily' : 'weekly', 'mase_daily_reindex' );
	}
	// prima indexare rulează în fundal, la câteva secunde după activare
	wp_schedule_single_event( time() + 10, 'mase_daily_reindex' );
	MASE_Updater::clear_caches();
} );
// la fiecare schimbare de versiune a fișierelor (upload manual, FTP), cache-urile se golesc o singură dată
add_action( 'init', function () {
	if ( get_option( 'mase_installed_version' ) !== MASE_VERSION ) {
		update_option( 'mase_installed_version', MASE_VERSION, false );
		MASE_Index::create_table();
		MASE_Log::create_table();
		MASE_Updater::clear_caches();
		// după actualizare, conținutul se recitește o dată în fundal, fără să fie nevoie de „Reindexează acum”
		delete_option( 'mase_last_check' );
		if ( ! wp_next_scheduled( 'mase_daily_check' ) ) wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'mase_daily_check' );
		wp_schedule_single_event( time() + 20, 'mase_daily_check' );
	}
} );

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'mase_daily_reindex' );
	wp_clear_scheduled_hook( 'mase_daily_check' );
} );

add_action( 'mase_daily_reindex', [ 'MASE_Index', 'rebuild' ] );
// verificarea zilnică: recitește paginile și actualizează în index doar ce s-a schimbat (inclusiv orarul și examenele)
add_action( 'mase_daily_check', function () {
	if ( get_transient( 'mase_reindex_lock' ) ) return; // o altă verificare este deja în curs
	set_transient( 'mase_reindex_lock', 1, 15 * MINUTE_IN_SECONDS );
	try {
		@set_time_limit( 300 );
		MASE_Index::daily_check();
		delete_transient( 'mase_reindex_lock' );
	} catch ( Throwable $e ) {
		error_log( 'MASE: eroare la verificarea zilnică: ' . $e->getMessage() );
	}
} );
add_action( 'mase_daily_reindex', [ 'MASE_Log', 'send_report' ], 20 );

/** Rezervă fără WP-Cron: dacă indexul este mai vechi decât intervalul, se reconstruiește după trimiterea unui răspuns către vizitator. */
add_action( 'template_redirect', function () {
	if ( is_admin() || get_transient( 'mase_reindex_lock' ) ) return;
	$interval = MASE_Settings::get( 'index_interval' ) === 'daily' ? DAY_IN_SECONDS : WEEK_IN_SECONDS;
	$last = get_option( 'mase_last_index', '' );
	$full = ! $last || strtotime( $last ) <= time() - $interval - HOUR_IN_SECONDS;
	if ( ! $full ) {
		// reindexarea completă nu este scadentă; verificarea zilnică a modificărilor este?
		$chk = get_option( 'mase_last_check', [] );
		$chk_time = is_array( $chk ) && ! empty( $chk['time'] ) ? strtotime( $chk['time'] ) : 0;
		// o pagină tocmai salvată așteaptă verificarea (dacă WP-Cron nu a rulat-o deja în ~2 minute)
		$due = (int) get_option( 'mase_check_due', 0 );
		if ( ! ( $due && $due < time() - 2 * MINUTE_IN_SECONDS ) && $chk_time > time() - DAY_IN_SECONDS - 2 * HOUR_IN_SECONDS ) return;
	}
	set_transient( 'mase_reindex_lock', 1, 15 * MINUTE_IN_SECONDS );
	add_action( 'shutdown', function () use ( $full ) {
		try {
			if ( function_exists( 'fastcgi_finish_request' ) ) fastcgi_finish_request();
			@set_time_limit( 300 );
			if ( $full ) MASE_Index::rebuild();
			MASE_Index::daily_check();
		} catch ( Throwable $e ) {
			error_log( 'MASE: eroare la reindexarea de rezervă: ' . $e->getMessage() );
		}
	} );
} );
if ( method_exists( 'MASE_Index', 'on_save_post' ) ) add_action( 'save_post', [ 'MASE_Index', 'on_save_post' ], 20, 2 );
if ( method_exists( 'MASE_Index', 'on_delete_post' ) ) add_action( 'deleted_post', [ 'MASE_Index', 'on_delete_post' ] );
// conținut Elementor scris direct în baza de date (import, script, REST), fără salvarea obișnuită a paginii
if ( method_exists( 'MASE_Index', 'on_meta_change' ) ) {
	add_action( 'updated_post_meta', [ 'MASE_Index', 'on_meta_change' ], 20, 3 );
	add_action( 'added_post_meta', [ 'MASE_Index', 'on_meta_change' ], 20, 3 );
}

add_action( 'rest_api_init', [ 'MASE_Chat', 'register_routes' ] );
add_action( 'wp_enqueue_scripts', 'mase_enqueue_widget' );
add_action( 'admin_menu', [ 'MASE_Admin', 'menu' ] );
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! current_user_can( 'manage_options' ) ) return;
	$on = (bool) MASE_Settings::get( 'enabled' );
	$bar->add_node( [ 'id' => 'mase-state', 'title' => '<span style="color:' . ( $on ? '#8cf59b' : '#ff8a8a' ) . '">● MASE ' . ( $on ? 'pornit' : 'oprit' ) . '</span>', 'href' => admin_url( 'admin.php?page=mase' ) ] );
}, 90 );
add_action( 'admin_init', [ 'MASE_Admin', 'handle_actions' ] );
MASE_Updater::init();

/** Încarcă widgetul pe paginile publice (dacă este activat în setări). */
function mase_enqueue_widget() {
	$s = MASE_Settings::all();
	if ( empty( $s['enabled'] ) || is_admin() ) {
		return;
	}
	$is_home = is_front_page() || is_home();
	if ( $is_home && $s['home_mode'] === 'off' ) {
		return; // dezactivat pe pagina principală
	}
	wp_enqueue_style( 'mase-widget', MASE_URL . 'assets/widget.css', [], MASE_VERSION );
	// poziția butonului: deasupra butonului „sus” al temei (back-to-top), configurabilă din setări
	$ob = max( 0, (int) $s['offset_bottom'] );
	$os = max( 0, (int) $s['offset_side'] );
	wp_add_inline_style( 'mase-widget', sprintf( ':root{--mase-c:%s;--mase-ob:%dpx;--mase-os:%dpx}', esc_attr( $s['color'] ), $ob, $os ) );
	wp_enqueue_script( 'mase-widget', MASE_URL . 'assets/widget.js', [], MASE_VERSION, true );
	// textele ferestrei în limba paginii: engleză pe paginile în limba engleză ale site-ului, română pe celelalte
	$ui = MASE_Settings::ui( mase_page_lang() );
	wp_localize_script( 'mase-widget', 'MASE_CFG', [
		'endpoint'   => esc_url_raw( rest_url( 'mase/v1/chat' ) ),
		'assets'     => MASE_URL . 'assets/img/',
		'lang'       => $ui['lang'],
		'title'      => $ui['title'],
		'subtitle'   => $ui['subtitle'],
		'greeting'   => $ui['greeting'],
		'topics'     => $ui['topics'],
		'color'      => $s['color'],
		'position'   => $s['position'],
		'launcher'   => $s['launcher'],
		'mascot'     => $s['mascot'],
		'startHidden'=> $is_home && $s['home_mode'] === 'collapsed',
		'launcherText' => $ui['launcherText'],
		'stream'     => (bool) $s['stream'],
		'footer'     => $ui['footer'],
		'placeholder'=> $ui['placeholder'],
	] );
}

/**
 * Limba paginii afișate: „en” doar când modulul de traducere al site-ului (Polylang sau WPML) spune că pagina este în engleză.
 * Fără un astfel de modul rămâne „ro”, oricare ar fi limba în care este instalat WordPress.
 */
function mase_page_lang(): string {
	$l = '';
	try {
		if ( function_exists( 'pll_current_language' ) ) $l = (string) pll_current_language( 'slug' );
		if ( $l === '' && defined( 'ICL_SITEPRESS_VERSION' ) ) $l = (string) apply_filters( 'wpml_current_language', '' );
		$l = (string) apply_filters( 'mase_page_lang', $l );
	} catch ( Throwable $e ) {
		$l = '';
	}
	return stripos( $l, 'en' ) === 0 ? 'en' : 'ro';
}
