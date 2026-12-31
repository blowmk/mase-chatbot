<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Actualizare din WordPress, fără reinstalare manuală.
 * Verifică ultima versiune publicată (GitHub Releases) și o oferă WordPress-ului ca actualizare obișnuită.
 * Cu „Actualizare automată” bifată, WordPress o instalează singur (de două ori pe zi verifică și instalează actualizările).
 * Setările, cheia și indexul rămân neatinse: WordPress înlocuiește doar fișierele modulului.
 */
class MASE_Updater {
	const TRANSIENT = 'mase_update_check';
	const CACHE_HOURS = 3;

	/** Depozitul GitHub care publică versiunile, ex. "owner/mase-chatbot". Se poate suprascrie cu define('MASE_UPDATE_REPO', ...). */
	public static function repo(): string {
		if ( defined( 'MASE_UPDATE_REPO' ) && MASE_UPDATE_REPO ) return (string) MASE_UPDATE_REPO;
		return (string) MASE_Settings::get( 'update_repo' );
	}

	public static function init(): void {
		add_filter( 'pre_set_site_transient_update_plugins', [ __CLASS__, 'inject_update' ] );
		add_filter( 'auto_update_plugin', [ __CLASS__, 'auto_update' ], 10, 2 );
		add_filter( 'plugins_api', [ __CLASS__, 'plugin_info' ], 10, 3 );
		add_filter( 'upgrader_source_selection', [ __CLASS__, 'fix_folder_name' ], 10, 4 );
		add_action( 'upgrader_process_complete', [ __CLASS__, 'after_update' ], 10, 2 );
	}

	/** Ultima versiune publicată: ['version', 'zip', 'url', 'notes', 'published'] sau null. */
	public static function latest( bool $force = false ): ?array {
		$repo = self::repo();
		$is_url = (bool) preg_match( '#^https://#i', $repo );
		if ( $repo === '' || ( ! $is_url && ! preg_match( '#^[\w.-]+/[\w.-]+$#', $repo ) ) ) return null;
		$cached = get_transient( self::TRANSIENT );
		if ( ! $force && is_array( $cached ) && ( $cached['repo'] ?? '' ) === $repo ) return $cached['data'];
		$endpoint = $is_url ? $repo : "https://api.github.com/repos/{$repo}/releases/latest";
		$res = wp_remote_get( $endpoint, [
			'timeout' => 10,
			'headers' => [ 'Accept' => 'application/vnd.github+json, application/json', 'User-Agent' => 'MASE-Chatbot/' . MASE_VERSION ],
		] );
		$data = null;
		if ( ! is_wp_error( $res ) && (int) wp_remote_retrieve_response_code( $res ) === 200 ) {
			$j = json_decode( wp_remote_retrieve_body( $res ), true );
			// manifest propriu: {"version":"1.2.0","zip":"https://.../mase-chatbot.zip","url":"...","notes":"..."}
			if ( $is_url && is_array( $j ) && ! empty( $j['version'] ) && ! empty( $j['zip'] ) ) {
				$data = [ 'version' => (string) $j['version'], 'zip' => (string) $j['zip'], 'url' => (string) ( $j['url'] ?? '' ), 'notes' => (string) ( $j['notes'] ?? '' ), 'published' => (string) ( $j['published'] ?? '' ) ];
			} elseif ( is_array( $j ) && ! empty( $j['tag_name'] ) ) {
				$zip = '';
				foreach ( $j['assets'] ?? [] as $a ) {
					if ( ( $a['name'] ?? '' ) === 'mase-chatbot.zip' ) { $zip = $a['browser_download_url']; break; }
				}
				if ( $zip !== '' ) {
					$data = [
						'version'   => ltrim( (string) $j['tag_name'], 'vV' ),
						'zip'       => $zip,
						'url'       => (string) ( $j['html_url'] ?? '' ),
						'notes'     => (string) ( $j['body'] ?? '' ),
						'published' => (string) ( $j['published_at'] ?? '' ),
					];
				}
			}
		}
		set_transient( self::TRANSIENT, [ 'repo' => $repo, 'data' => $data ], self::CACHE_HOURS * HOUR_IN_SECONDS );
		return $data;
	}

	public static function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) return $transient;
		$latest = self::latest();
		$slug = plugin_basename( MASE_FILE ); // mase-chatbot/mase-chatbot.php
		if ( $latest && version_compare( $latest['version'], MASE_VERSION, '>' ) ) {
			$transient->response[ $slug ] = (object) [
				'slug'        => 'mase-chatbot',
				'plugin'      => $slug,
				'new_version' => $latest['version'],
				'url'         => $latest['url'],
				'package'     => $latest['zip'],
				'tested'      => get_bloginfo( 'version' ),
				'requires_php'=> '8.1',
			];
		} else {
			unset( $transient->response[ $slug ] );
			$transient->no_update[ $slug ] = (object) [ 'slug' => 'mase-chatbot', 'plugin' => $slug, 'new_version' => MASE_VERSION, 'url' => '', 'package' => '' ];
		}
		return $transient;
	}

	/** Actualizare automată: WordPress instalează singur versiunile noi ale MASE, dacă opțiunea este bifată și depozitul este setat. */
	public static function auto_update( $update, $item ) {
		try {
			if ( ! is_object( $item ) || ( $item->plugin ?? '' ) !== plugin_basename( MASE_FILE ) ) return $update;
			if ( ! MASE_Settings::get( 'auto_update' ) || self::repo() === '' ) return $update; // rămâne alegerea făcută în lista de module
			return true;
		} catch ( Throwable $e ) {
			return $update;
		}
	}

	/** Adresa din administrare care instalează acum versiunea nouă (același lucru ca „Update now” din lista de module). */
	public static function update_url(): string {
		$slug = plugin_basename( MASE_FILE );
		return wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $slug ) ), 'upgrade-plugin_' . $slug );
	}

	/** Fereastra „View version details” din Plugins. */
	public static function plugin_info( $result, string $action, $args ) {
		if ( $action !== 'plugin_information' || ( $args->slug ?? '' ) !== 'mase-chatbot' ) return $result;
		$latest = self::latest();
		if ( ! $latest ) return $result;
		return (object) [
			'name'          => 'MASE – Asistentul Facultății de Management',
			'slug'          => 'mase-chatbot',
			'version'       => $latest['version'],
			'author'        => 'Facultatea de Management, ASE București',
			'homepage'      => $latest['url'],
			'download_link' => $latest['zip'],
			'requires_php'  => '8.1',
			'last_updated'  => $latest['published'],
			'sections'      => [ 'description' => 'Chatbot pentru site-ul Facultății de Management.', 'changelog' => nl2br( esc_html( $latest['notes'] ) ) ],
		];
	}

	/** Arhiva descărcată trebuie să se dezarhiveze în folderul „mase-chatbot”, ca WordPress să înlocuiască modulul existent. */
	public static function fix_folder_name( $source, $remote_source, $upgrader, $hook_extra ) {
		if ( ( $hook_extra['plugin'] ?? '' ) !== plugin_basename( MASE_FILE ) ) return $source;
		$desired = trailingslashit( $remote_source ) . 'mase-chatbot/';
		if ( untrailingslashit( $source ) === untrailingslashit( $desired ) ) return $source;
		global $wp_filesystem;
		if ( $wp_filesystem && $wp_filesystem->move( $source, $desired, true ) ) return $desired;
		return $source;
	}

	/**
	 * Golește cache-urile care pot servi fișiere sau pagini vechi după o actualizare:
	 * OPcache (codul PHP), cache-ul de pagini (WP Fastest Cache, LiteSpeed, W3TC, WP Super Cache, WP Rocket) și cache-ul de obiecte.
	 */
	public static function clear_caches(): array {
		$done = [];
		if ( function_exists( 'opcache_reset' ) && @opcache_reset() ) $done[] = 'OPcache';
		if ( function_exists( 'wpfc_clear_all_cache' ) ) { wpfc_clear_all_cache( true ); $done[] = 'WP Fastest Cache'; }
		if ( class_exists( 'LiteSpeed_Cache_API' ) && method_exists( 'LiteSpeed_Cache_API', 'purge_all' ) ) { LiteSpeed_Cache_API::purge_all(); $done[] = 'LiteSpeed'; }
		if ( function_exists( 'w3tc_flush_all' ) ) { w3tc_flush_all(); $done[] = 'W3 Total Cache'; }
		if ( function_exists( 'wp_cache_clear_cache' ) ) { wp_cache_clear_cache(); $done[] = 'WP Super Cache'; }
		if ( function_exists( 'rocket_clean_domain' ) ) { rocket_clean_domain(); $done[] = 'WP Rocket'; }
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) { autoptimizeCache::clearall(); $done[] = 'Autoptimize'; }
		if ( function_exists( 'wp_cache_flush' ) ) { wp_cache_flush(); $done[] = 'cache obiecte'; }
		return $done;
	}

	/** După actualizare: tabelele se creează dacă lipsesc, cache-urile se golesc. */
	public static function after_update( $upgrader, $hook_extra ): void {
		if ( ( $hook_extra['type'] ?? '' ) !== 'plugin' ) return;
		$plugins = (array) ( $hook_extra['plugins'] ?? [] );
		if ( ! in_array( plugin_basename( MASE_FILE ), $plugins, true ) ) return;
		delete_transient( self::TRANSIENT );
		MASE_Index::create_table();
		MASE_Log::create_table();
		if ( ! wp_next_scheduled( 'mase_daily_reindex' ) ) wp_schedule_event( time() + 300, 'daily', 'mase_daily_reindex' );
		self::clear_caches();
	}
}
