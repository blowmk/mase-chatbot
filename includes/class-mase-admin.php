<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/** Pagina de administrare: setări, reindexare, statistici și jurnal. */
class MASE_Admin {
	public static function menu(): void {
		add_menu_page( 'MASE', 'MASE', 'manage_options', 'mase', [ __CLASS__, 'page' ], 'dashicons-format-chat', 58 );
	}

	public static function handle_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) return;
		// index gol (prima instalare sau cron neexecutat): se reconstruiește o dată, la deschiderea administrării
		if ( empty( $_POST['mase_action'] ) && ! get_transient( 'mase_reindex_lock' ) && ( MASE_Index::stats()['pages'] ?? 0 ) === 0 ) {
			set_transient( 'mase_reindex_lock', 1, 15 * MINUTE_IN_SECONDS );
			MASE_Index::rebuild();
		}
		if ( empty( $_POST['mase_action'] ) ) return;
		check_admin_referer( 'mase_admin' );
		$action = sanitize_key( $_POST['mase_action'] );
		if ( $action === 'save' ) {
			$f = wp_unslash( $_POST );
			$v = [
				'enabled'      => empty( $f['enabled'] ) ? 0 : 1,
				'home_mode'    => in_array( $f['home_mode'] ?? '', [ 'show', 'collapsed', 'off' ], true ) ? $f['home_mode'] : 'show',
				'model'        => in_array( $f['model'] ?? '', [ 'claude-haiku-5-5', 'claude-sonnet-5-5', 'claude-opus-5-5' ], true ) ? $f['model'] : 'claude-haiku-5-5',
				'effort'       => in_array( $f['effort'] ?? '', [ 'low', 'medium', 'high' ], true ) ? $f['effort'] : 'low',
				'max_tokens'   => max( 256, min( 8000, (int) ( $f['max_tokens'] ?? 1500 ) ) ),
				'title'        => sanitize_text_field( $f['title'] ?? 'MASE' ),
				'subtitle'     => sanitize_text_field( $f['subtitle'] ?? '' ),
				'greeting'     => sanitize_textarea_field( $f['greeting'] ?? '' ),
				'topics'       => sanitize_textarea_field( $f['topics'] ?? '' ),
				'faq'          => wp_kses_post( $f['faq'] ?? '' ),
				'quick_answers'=> wp_kses_post( $f['quick_answers'] ?? '' ),
				'post_types'   => sanitize_text_field( $f['post_types'] ?? 'post,page' ),
				'exclude_ids'  => sanitize_text_field( $f['exclude_ids'] ?? '' ),
				'web_fallback' => empty( $f['web_fallback'] ) ? 0 : 1,
				'web_domains'  => sanitize_text_field( $f['web_domains'] ?? '' ),
				'rate_limit'   => max( 1, min( 200, (int) ( $f['rate_limit'] ?? 20 ) ) ),
				'color'        => sanitize_hex_color( $f['color'] ?? '#8c1a2d' ) ?: '#8c1a2d',
				'position'     => ( $f['position'] ?? 'right' ) === 'left' ? 'left' : 'right',
				'launcher'     => ( $f['launcher'] ?? 'mascot' ) === 'button' ? 'button' : 'mascot',
				'mascot'       => ( $f['mascot'] ?? 'floating' ) === 'standing' ? 'standing' : 'floating',
				'launcher_text'=> sanitize_textarea_field( $f['launcher_text'] ?? '' ),
				'offset_bottom'=> max( 0, min( 600, (int) ( $f['offset_bottom'] ?? 96 ) ) ),
				'offset_side'  => max( 0, min( 600, (int) ( $f['offset_side'] ?? 22 ) ) ),
				'stream'       => empty( $f['stream'] ) ? 0 : 1,
				'footer'       => sanitize_text_field( $f['footer'] ?? '' ),
				'log_enabled'  => empty( $f['log_enabled'] ) ? 0 : 1,
				'report_enabled' => empty( $f['report_enabled'] ) ? 0 : 1,
				'report_email' => sanitize_email( $f['report_email'] ?? '' ),
				'index_interval' => ( $f['index_interval'] ?? 'weekly' ) === 'daily' ? 'daily' : 'weekly',
				'update_repo'  => sanitize_text_field( $f['update_repo'] ?? '' ),
				'auto_update'  => empty( $f['auto_update'] ) ? 0 : 1,
				'delete_on_uninstall' => empty( $f['delete_on_uninstall'] ) ? 0 : 1,
			];
			// setările pentru engleză se salvează doar dacă formularul le conține (o pagină deschisă înaintea actualizării nu le are)
			if ( ! empty( $f['has_en'] ) ) {
				$v += [
					'english'          => empty( $f['english'] ) ? 0 : 1,
					'subtitle_en'      => sanitize_text_field( $f['subtitle_en'] ?? '' ),
					'greeting_en'      => sanitize_textarea_field( $f['greeting_en'] ?? '' ),
					'topics_en'        => sanitize_textarea_field( $f['topics_en'] ?? '' ),
					'launcher_text_en' => sanitize_textarea_field( $f['launcher_text_en'] ?? '' ),
					'footer_en'        => sanitize_text_field( $f['footer_en'] ?? '' ),
					'quick_answers_en' => wp_kses_post( $f['quick_answers_en'] ?? '' ),
				];
			}
			if ( ! empty( $f['api_key'] ) && MASE_Settings::env_key() === '' ) {
				$v['api_key'] = trim( sanitize_text_field( $f['api_key'] ) );
			}
			MASE_Settings::update( $v );
			wp_clear_scheduled_hook( 'mase_daily_reindex' );
			wp_schedule_event( time() + 300, $v['index_interval'] === 'daily' ? 'daily' : 'weekly', 'mase_daily_reindex' );
			MASE_Index::refresh_auto_flows();
			add_settings_error( 'mase', 'saved', 'Setările au fost salvate.', 'updated' );
		} elseif ( $action === 'toggle_enabled' ) {
			$on = ! MASE_Settings::get( 'enabled' );
			MASE_Settings::update( [ 'enabled' => $on ? 1 : 0 ] );
			MASE_Updater::clear_caches();
			add_settings_error( 'mase', 'toggle', $on ? 'MASE este PORNIT: apare pe site și răspunde.' : 'MASE este OPRIT: nu apare pe site și nu răspunde la nicio cerere (zero cost).', 'updated' );
		} elseif ( $action === 'export_log' ) {
			$csv = MASE_Log::export_csv( 365 );
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="mase-jurnal-' . wp_date( 'Y-m-d' ) . '.csv"' );
			echo $csv; // phpcs:ignore
			exit;
		} elseif ( $action === 'send_report' ) {
			update_option( 'mase_last_report', 0, false );
			MASE_Log::send_report();
			add_settings_error( 'mase', 'report', 'Raportul a fost trimis la ' . esc_html( MASE_Settings::get( 'report_email' ) ?: get_option( 'admin_email' ) ) . '.', 'updated' );
		} elseif ( $action === 'reindex' ) {
			$n = MASE_Index::rebuild();
			add_settings_error( 'mase', 'reindexed', "Index reconstruit: {$n} pagini.", 'updated' );
		} elseif ( $action === 'clear_key' ) {
			MASE_Settings::update( [ 'api_key' => '' ] );
			add_settings_error( 'mase', 'key', 'Cheia API a fost ștearsă.', 'updated' );
		} elseif ( $action === 'confirm_sources' ) {
			MASE_Index::confirm_sources();
			add_settings_error( 'mase', 'src', 'Răspunsurile rapide au fost marcate ca verificate față de paginile curente.', 'updated' );
		} elseif ( $action === 'clear_cache' ) {
			$done = MASE_Updater::clear_caches();
			add_settings_error( 'mase', 'cache', $done ? 'Cache golit: ' . esc_html( implode( ', ', $done ) ) . '.' : 'Niciun cache de golit.', 'updated' );
		} elseif ( $action === 'check_update' ) {
			$latest = MASE_Updater::latest( true );
			wp_clean_plugins_cache( true );
			if ( function_exists( 'wp_update_plugins' ) ) wp_update_plugins(); // WordPress află imediat de versiunea nouă
			if ( ! $latest ) add_settings_error( 'mase', 'upd', 'Nu am putut citi versiunile publicate. Verificați depozitul de actualizări din setări.', 'error' );
			elseif ( version_compare( $latest['version'], MASE_VERSION, '>' ) ) add_settings_error( 'mase', 'upd', 'Versiune nouă disponibilă: ' . esc_html( $latest['version'] ) . '. ' . ( MASE_Settings::get( 'auto_update' ) ? 'Se instalează singură în cel mult 12 ore' : 'Actualizarea automată este oprită' ) . '; o puteți instala imediat cu „Actualizează acum”. Setările și cheia rămân neschimbate.', 'updated' );
			else add_settings_error( 'mase', 'upd', 'Aveți ultima versiune (' . MASE_VERSION . ').', 'updated' );
		} elseif ( $action === 'test' ) {
			$q = sanitize_text_field( $f['test_q'] ?? 'Ce programe de masterat există?' );
			$req = new WP_REST_Request( 'POST', '/mase/v1/chat' );
			$req->set_param( 'messages', [ [ 'role' => 'user', 'content' => $q ] ] );
			$res = MASE_Chat::handle( $req );
			$data = $res instanceof WP_REST_Response ? $res->get_data() : $res;
			set_transient( 'mase_test_result', [ 'q' => $q, 'r' => $data ], 300 );
		}
	}

	public static function page(): void {
		$s = MASE_Settings::all();
		$idx = MASE_Index::stats();
		$log = MASE_Log::stats( 30 );
		$sum = $log['summary'];
		$cost = MASE_Log::estimate_cost( $s['model'], (int) ( $sum['i'] ?? 0 ), (int) ( $sum['o'] ?? 0 ), (int) ( $sum['c'] ?? 0 ), (int) ( $sum['w'] ?? 0 ) );
		$test = get_transient( 'mase_test_result' );
		delete_transient( 'mase_test_result' );
		$key_source = MASE_Settings::api_key_source();
		$key_set = $key_source !== '';
		$key_const = $key_source === 'const';
		$key_env = $key_source === 'env';
		$key_labels = [ 'env' => 'setată în variabila de mediu a serverului (MASE_ANTHROPIC_KEY)', 'const' => 'setată în wp-config.php (MASE_API_KEY)', 'option' => 'setată în baza de date (din acest formular)' ];
		$last_error = get_transient( 'mase_last_error' );
		// verificare rapidă a conexiunii de ieșire către API (fără cheie: HTTP 401 înseamnă că serverul ajunge la Anthropic)
		$probe = wp_remote_get( 'https://api.anthropic.com/v1/models', [ 'timeout' => 6, 'headers' => [ 'anthropic-version' => '2023-06-01' ] ] );
		if ( is_wp_error( $probe ) ) {
			$conn = '<span style="color:#b32d2e">BLOCATĂ: ' . esc_html( $probe->get_error_message() ) . '</span>';
		} else {
			$code = (int) wp_remote_retrieve_response_code( $probe );
			$conn = in_array( $code, [ 200, 401, 403 ], true ) ? 'OK (serverul ajunge la api.anthropic.com, HTTP ' . $code . ')' : '<span style="color:#b32d2e">răspuns neașteptat HTTP ' . $code . '</span>';
		}
		settings_errors( 'mase' );
		?>
		<div class="wrap">
		<h1>MASE – Asistentul Facultății de Management</h1>
		<?php $on = (bool) $s['enabled']; ?>
		<div style="display:flex;align-items:center;gap:16px;margin:12px 0 18px;padding:14px 18px;max-width:900px;border-left:5px solid <?php echo $on ? '#1a7f37' : '#b32d2e'; ?>;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.08)">
			<div style="font-size:16px"><strong>Stare:</strong> <span style="font-weight:700;color:<?php echo $on ? '#1a7f37' : '#b32d2e'; ?>"><?php echo $on ? 'PORNIT' : 'OPRIT'; ?></span>
				<span class="description" style="margin-left:8px"><?php echo $on ? 'MASE apare pe site și răspunde vizitatorilor.' : 'MASE nu apare pe site și nu răspunde (pauză, zero cost). Indexarea săptămânală continuă.'; ?></span></div>
			<form method="post" style="margin-left:auto"><?php wp_nonce_field( 'mase_admin' ); ?><input type="hidden" name="mase_action" value="toggle_enabled">
				<button class="button button-hero <?php echo $on ? '' : 'button-primary'; ?>" style="<?php echo $on ? 'border-color:#b32d2e;color:#b32d2e' : ''; ?>" onclick="return confirm('<?php echo $on ? 'Opriți MASE pe site?' : 'Porniți MASE pe site?'; ?>')"><?php echo $on ? '⏻ Oprește MASE' : '⏻ Pornește MASE'; ?></button></form>
		</div>

		<h2 class="title">Stare</h2>
		<table class="widefat" style="max-width:900px"><tbody>
			<tr><td><strong>Cheie API</strong></td><td><?php echo $key_set ? esc_html( $key_labels[ $key_source ] ) . ' · <code>' . esc_html( MASE_Settings::api_key_fingerprint() ) . '</code>' : '<span style="color:#b32d2e">lipsește</span>'; ?>
				<p class="description">Comparați amprenta cu cheia din consola Anthropic (Keys &amp; access). Dacă diferă, valoarea de pe server nu este cheia corectă.</p></td></tr>
			<tr><td><strong>Conexiune către Anthropic</strong></td><td><?php echo $conn; ?> · PHP <?php echo esc_html( PHP_VERSION ); ?>, curl <?php echo function_exists( 'curl_version' ) ? esc_html( curl_version()['version'] ) : '<span style="color:#b32d2e">lipsă</span>'; ?></td></tr>
			<?php if ( $last_error ) : ?>
			<tr><td><strong>Ultima eroare API</strong></td><td><code><?php echo esc_html( $last_error['class'] ); ?></code> la <?php echo esc_html( $last_error['time'] ); ?>: <?php echo esc_html( $last_error['message'] ); ?></td></tr>
			<?php endif; ?>
			<tr><td><strong>Răspunsuri rapide</strong></td><td><?php $qa = MASE_Settings::quick_answers(); echo count( $qa ), ' active: ', esc_html( implode( ', ', array_column( $qa, 'title' ) ) ); $m = MASE_Settings::match_quick_answer( 'orar' ); echo $m ? ' · test „orar” → ' . esc_html( $m['title'] ) . ' ✓' : ' · <span style="color:#b32d2e">test „orar” nu se potrivește</span>'; ?></td></tr>
			<?php $flags = get_option( 'mase_source_flags', [] ); if ( is_array( $flags ) && $flags ) : ?>
			<tr><td><strong style="color:#b32d2e">De verificat</strong></td><td>Paginile-sursă ale acestor răspunsuri rapide s-au schimbat; recitiți răspunsul și, dacă este corect, confirmați:
				<ul style="margin:6px 0 8px 18px;list-style:disc"><?php foreach ( $flags as $t => $f ) : ?><li><strong><?php echo esc_html( $t ); ?></strong> – <a href="<?php echo esc_url( $f['source'] ); ?>" target="_blank"><?php echo esc_html( $f['source'] ); ?></a> (<?php echo esc_html( $f['reason'] ); ?>)</li><?php endforeach; ?></ul>
				<form method="post" style="display:inline"><?php wp_nonce_field( 'mase_admin' ); ?><input type="hidden" name="mase_action" value="confirm_sources"><button class="button">Am verificat, totul este corect</button></form></td></tr>
			<?php endif; ?>
			<tr><td><strong>Index conținut</strong></td><td><?php echo (int) $idx['pages']; ?> pagini, <?php echo (int) $idx['chunks']; ?> fragmente, ultima actualizare: <?php echo esc_html( $idx['last_index'] ?: 'niciodată' ); ?>; următoarea: <?php $nx = wp_next_scheduled( 'mase_daily_reindex' ); echo $nx ? esc_html( wp_date( 'd.m.Y H:i', $nx ) ) : 'neprogramată'; ?> (<?php echo $s['index_interval'] === 'daily' ? 'zilnic' : 'săptămânal'; ?>)<?php $af = get_option( 'mase_auto_flows', [] ); if ( is_array( $af ) && $af ) echo ' · pași automați din ' . count( $af ) . ' pagini'; ?>
				<div style="margin-top:6px"><strong>Verificare zilnică a modificărilor:</strong> <?php $ck = get_option( 'mase_last_check', [] ); if ( is_array( $ck ) && ! empty( $ck['time'] ) ) { echo 'ultima: ' . esc_html( $ck['time'] ) . ( (int) ( $ck['changed'] ?? 0 ) < 0 ? ' (reindexare completă)' : ' (' . (int) $ck['changed'] . ' pagini actualizate în index)' ); } else { echo 'în curs sau încă nerulată'; } $nc = wp_next_scheduled( 'mase_daily_check' ); echo '; următoarea: ' . ( $nc ? esc_html( wp_date( 'd.m.Y H:i', $nc ) ) : 'la prima vizită de mâine' ); ?>. <span class="description">Paginile se recitesc și la fiecare salvare sau modificare; reindexarea completă de mai sus rămâne ca plasă de siguranță.</span></div>
				<?php $pm = get_option( 'mase_page_meta', [] ); if ( is_array( $pm ) && $pm ) : ?>
				<div style="margin-top:6px">Anul universitar curent: <strong><?php echo esc_html( MASE_Index::academic_year() ); ?></strong>. Documentele paginilor folosite în pașii ghidați:
				<ul style="margin:4px 0 6px 18px;list-style:disc"><?php foreach ( $pm as $u => $m ) : $st = MASE_Index::page_status( $m ); ?><li><a href="<?php echo esc_url( $u ); ?>" target="_blank"><?php echo esc_html( str_replace( home_url(), '', $u ) ); ?></a> – <?php echo $m['year'] ? 'an ' . esc_html( $m['year'] ) : 'anul nu apare în pagină'; echo $m['updated'] ? ', actualizată ' . esc_html( wp_date( 'd.m.Y', (int) strtotime( $m['updated'] ) ) ) : ''; ?>: <?php echo $st === 'ok' ? '<strong style="color:#1a7f37">actuale</strong>' : ( $st === 'old' ? '<strong style="color:#b32d2e">din anul trecut</strong> – vizitatorii primesc avertisment' : '<strong style="color:#996800">nedeterminat</strong> – vizitatorii sunt rugați să verifice anul' ); $src = $m['src'] ?? ''; if ( $src ) echo ' <span class="description">(citită din ' . ( $src === 'render' ? 'pagina afișată vizitatorilor' : ( $src === 'elementor' ? 'datele Elementor' : 'textul paginii' ) ) . ')</span>'; ?></li><?php endforeach; ?></ul>
				<span class="description">Scrieți în pagină „Anul universitar 2026/2027” sau „Ultima actualizare: 15 ianuarie 2027” și starea se actualizează automat. Când documentele sunt actuale, răspunsul confirmă vizitatorului că sunt publicate.</span></div>
				<?php endif; ?>
				<form method="post" style="display:inline;margin-left:12px"><?php wp_nonce_field( 'mase_admin' ); ?><input type="hidden" name="mase_action" value="reindex"><button class="button">Reindexează acum</button></form></td></tr>
			<tr><td><strong>Versiune modul</strong></td><td><?php echo MASE_VERSION; ?> · <?php $up = MASE_Updater::repo() ? MASE_Updater::latest() : null; $newer = $up && version_compare( $up['version'], MASE_VERSION, '>' ); echo $up ? ( $newer ? '<strong style="color:#b32d2e">versiune nouă: ' . esc_html( $up['version'] ) . '</strong> – ' . ( $s['auto_update'] ? 'se instalează singură în cel mult 12 ore' : 'actualizarea automată este oprită' ) : 'la zi' ) : ( MASE_Updater::repo() ? 'versiunile publicate nu au putut fi citite' : 'depozitul de actualizări nu este setat' ); echo MASE_Updater::repo() ? ( $s['auto_update'] ? ' · <span style="color:#1a7f37">actualizare automată pornită</span>' : ' · actualizare automată oprită' ) : ''; ?>
				<?php if ( $newer && current_user_can( 'update_plugins' ) ) : ?><a class="button button-primary" style="margin-left:12px" href="<?php echo esc_url( MASE_Updater::update_url() ); ?>">Actualizează acum</a><?php endif; ?>
				<form method="post" style="display:inline;margin-left:12px"><?php wp_nonce_field( 'mase_admin' ); ?><input type="hidden" name="mase_action" value="check_update"><button class="button">Caută actualizări</button></form>
				<form method="post" style="display:inline;margin-left:6px"><?php wp_nonce_field( 'mase_admin' ); ?><input type="hidden" name="mase_action" value="clear_cache"><button class="button">Golește cache-urile</button></form>
				<p class="description">După orice actualizare, cache-ul de pagini și OPcache se golesc automat. Dacă widgetul arată vechi pe site, apăsați „Golește cache-urile”.</p></td></tr>
			<tr><td><strong>Ultimele 30 de zile</strong></td><td><?php echo (int) ( $sum['n'] ?? 0 ); ?> întrebări (rapide, fără cost: <?php echo (int) ( $sum['s_rapid'] ?? 0 ); ?>, din site: <?php echo (int) ( $sum['s_db'] ?? 0 ); ?>, din FAQ: <?php echo (int) ( $sum['s_faq'] ?? 0 ); ?>, cu căutare web: <?php echo (int) ( $sum['s_web'] ?? 0 ); ?>, fără răspuns: <?php echo (int) ( $sum['failed'] ?? 0 ); ?>) · cost estimat: <?php echo number_format( $cost, 2 ); ?> $</td></tr>
		</tbody></table>

		<?php if ( $test ) : ?>
			<h2 class="title">Rezultatul testului</h2>
			<div style="max-width:900px;background:#fff;border:1px solid #ccd0d4;padding:12px 16px">
				<p><strong>Întrebare:</strong> <?php echo esc_html( $test['q'] ); ?></p>
				<?php if ( ! empty( $test['r']['answer'] ) ) : ?>
					<p><strong>Răspuns (sursă: <?php echo esc_html( $test['r']['source'] ); ?>):</strong></p>
					<div style="white-space:pre-wrap"><?php echo esc_html( $test['r']['answer'] ); ?></div>
				<?php else : ?>
					<p style="color:#b32d2e"><?php echo esc_html( $test['r']['error'] ?? 'Fără răspuns.' ); ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<form method="post" style="max-width:900px">
		<?php wp_nonce_field( 'mase_admin' ); ?>
		<h2 class="title">Conexiunea cu Claude</h2>
		<table class="form-table">
			<tr><th>Cheie API Anthropic</th><td>
				<?php if ( $key_env ) : ?>
					<p><strong>Setată în variabila de mediu a serverului (MASE_ANTHROPIC_KEY).</strong> Se administrează de Direcția TI&amp;C; nu se introduce aici.</p>
				<?php else : ?>
					<?php if ( $key_const ) : ?><em>Definită în wp-config.php; câmpul de mai jos este ignorat.</em><br><?php endif; ?>
					<input type="password" name="api_key" class="regular-text" placeholder="<?php echo $key_set ? '•••••••• (setată; completați doar pentru a o schimba)' : 'sk-ant-...'; ?>" autocomplete="new-password">
					<p class="description">Recomandat: cheia ca variabilă de mediu pe server (<code>MASE_ANTHROPIC_KEY</code>, setată de IT) sau <code>define('MASE_API_KEY', '...');</code> în wp-config.php. Câmpul de aici o stochează în baza de date.</p>
				<?php endif; ?></td></tr>
			<tr><th>Model</th><td><select name="model">
				<?php foreach ( [ 'claude-haiku-5-5' => 'Claude Haiku 5.5 – cel mai ieftin (~0,05 cenți/întrebare)', 'claude-sonnet-5-5' => 'Claude Sonnet 5.5 – echilibrat (~0,5 cenți)', 'claude-opus-5-5' => 'Claude Opus 5.5 – cel mai capabil (~1 cent)' ] as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['model'], $k ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?></select></td></tr>
			<tr><th>Efort</th><td><select name="effort"><?php foreach ( [ 'low', 'medium', 'high' ] as $e ) : ?><option value="<?php echo $e; ?>" <?php selected( $s['effort'], $e ); ?>><?php echo $e; ?></option><?php endforeach; ?></select> <span class="description">low este potrivit pentru conversație</span></td></tr>
			<tr><th>Lungime maximă răspuns (tokeni)</th><td><input type="number" name="max_tokens" value="<?php echo (int) $s['max_tokens']; ?>" min="256" max="8000"></td></tr>
			<tr><th>Căutare live de rezervă</th><td><label><input type="checkbox" name="web_fallback" value="1" <?php checked( $s['web_fallback'] ); ?>> Când indexul site-ului nu are nimic relevant, modelul poate căuta pe web (1 cent/căutare), doar pe domeniile de mai jos. Implicit oprit: costă de 20 de ori mai mult decât o întrebare obișnuită și poate aduce documente vechi (regulamente din alți ani), în contradicție cu site-ul.</label><br>
				<input type="text" name="web_domains" class="regular-text" value="<?php echo esc_attr( $s['web_domains'] ); ?>"></td></tr>
			<tr><th>Limită mesaje / minut / vizitator</th><td><input type="number" name="rate_limit" value="<?php echo (int) $s['rate_limit']; ?>" min="1" max="200"></td></tr>
			<tr><th>Răspuns în flux (SSE)</th><td><label><input type="checkbox" name="stream" value="1" <?php checked( $s['stream'] ); ?>> Experimental: afișează răspunsul pe măsură ce este scris. Funcționează doar dacă serverul nu bufferizează ieșirea PHP; altfel lăsați debifat.</label></td></tr>
			<tr><th>Actualizări</th><td><input type="text" name="update_repo" class="regular-text" value="<?php echo esc_attr( $s['update_repo'] ); ?>" placeholder="owner/mase-chatbot">
				<p class="description">Depozitul GitHub public (<code>owner/mase-chatbot</code>) sau adresa unui manifest JSON (<code>https://…/mase-update.json</code>) din care WordPress ia versiunile noi. Setările, cheia și indexul nu sunt afectate de actualizări.</p>
				<label><input type="checkbox" name="auto_update" value="1" <?php checked( $s['auto_update'] ); ?>> Actualizare automată: WordPress instalează singur versiunile noi (verifică de două ori pe zi), fără încărcare de arhive</label></td></tr>
			<tr><th>La ștergerea modulului</th><td><label><input type="checkbox" name="delete_on_uninstall" value="1" <?php checked( $s['delete_on_uninstall'] ); ?>> Șterge și setările, cheia, indexul și jurnalul (implicit se păstrează, ca o reinstalare să nu ceară reconfigurare)</label></td></tr>
			<tr><th>Jurnal întrebări</th><td><label><input type="checkbox" name="log_enabled" value="1" <?php checked( $s['log_enabled'] ); ?>> Păstrează întrebările (fără date personale) pentru statistici</label></td></tr>
			<tr><th>Raport săptămânal</th><td><label><input type="checkbox" name="report_enabled" value="1" <?php checked( $s['report_enabled'] ); ?>> Trimite pe e-mail, o dată pe săptămână, cele mai frecvente întrebări, cele ajunse la model și cele fără răspuns</label>
				<p><input type="email" name="report_email" class="regular-text" value="<?php echo esc_attr( $s['report_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"> <span class="description">Gol = adresa administratorului site-ului.</span></p></td></tr>
		</table>

		<h2 class="title">Conținut</h2>
		<table class="form-table">
			<tr><th>Actualizarea informațiilor</th><td><select name="index_interval"><option value="weekly" <?php selected( $s['index_interval'], 'weekly' ); ?>>o dată pe săptămână</option><option value="daily" <?php selected( $s['index_interval'], 'daily' ); ?>>zilnic</option></select>
				<p class="description">Reindexează paginile site-ului și regenerează pașii ghidați (orar etc.) din paginile marcate cu <code>&gt;&gt; URL | Prefix</code> în răspunsurile rapide. Oricum, fiecare pagină salvată se reindexează imediat.</p></td></tr>
			<tr><th>Tipuri de conținut indexate</th><td><input type="text" name="post_types" class="regular-text" value="<?php echo esc_attr( $s['post_types'] ); ?>"> <span class="description">separate prin virgulă, ex. post,page</span></td></tr>
			<tr><th>ID-uri de pagini excluse</th><td><input type="text" name="exclude_ids" class="regular-text" value="<?php echo esc_attr( $s['exclude_ids'] ); ?>"> <span class="description">ex. pagini de test, separate prin virgulă</span></td></tr>
			<tr><th>Răspunsuri rapide (fără cost)</th><td><textarea name="quick_answers" rows="16" class="large-text code" placeholder="Gol = se folosește documentația implicită din modul (knowledge/raspunsuri-rapide.md), cu ~30 de subiecte"><?php echo esc_textarea( $s['quick_answers'] ); ?></textarea>
				<p class="description">Se servesc direct din WordPress, fără apel la Anthropic. Format: o linie <code># Titlu</code>, o linie <code>chei: cuvânt1, cuvânt2</code> (dacă mesajul scurt al vizitatorului conține unul din cuvinte, primește acest răspuns), apoi răspunsul în Markdown, cu linkuri <code>[text](url)</code>. Pași ghidați cu butoane: linii <code>&gt; Opțiune &gt; Subopțiune | răspuns final</code>, sau <code>&gt;&gt; URL | Prefix</code> pentru pași generați automat din pagina respectivă. Liniile <code>actual: text</code> și <code>vechi: text</code> dau mesajul afișat când documentele paginii sunt din anul curent, respectiv din anul trecut. O linie <code>sursa: URL</code> leagă răspunsul de pagina de pe site: când pagina se schimbă, răspunsul apare la „De verificat”. O linie <code>vechi: text</code> este mesajul afișat când documentele paginii sunt din anul universitar trecut (variabile: <code>{an}</code>, <code>{an_curent}</code>, <code>{data}</code>). Aceleași răspunsuri sunt date și modelului, pentru întrebările mai complexe.</p></td></tr>
			<tr><th>FAQ de bază (Markdown)</th><td><textarea name="faq" rows="14" class="large-text code" placeholder="Gol = se folosește knowledge/faq.md din modul"><?php echo esc_textarea( $s['faq'] ); ?></textarea>
				<p class="description">Informații generale care nu sunt (sau nu sunt clar) pe site: secretariat, program, proceduri. Este trimis modelului la fiecare întrebare (din cache).</p></td></tr>
		</table>

		<h2 class="title">Widget</h2>
		<table class="form-table">
			<tr><th>Activ pe site</th><td><label><input type="checkbox" name="enabled" value="1" <?php checked( $s['enabled'] ); ?>> Afișează butonul MASE pe toate paginile</label></td></tr>
			<tr><th>Pe pagina principală</th><td><select name="home_mode"><option value="show" <?php selected( $s['home_mode'], 'show' ); ?>>mascota vizibilă (ca pe celelalte pagini)</option><option value="collapsed" <?php selected( $s['home_mode'], 'collapsed' ); ?>>ascunsă în dreapta – apare doar săgeata, vizitatorul o aduce pe ecran</option><option value="off" <?php selected( $s['home_mode'], 'off' ); ?>>dezactivat pe pagina principală</option></select>
				<p class="description">Pe orice pagină vizitatorul poate ascunde mascota cu X; rămâne o săgeată la marginea ecranului cu care o readuce. Alegerea lui se păstrează pe durata vizitei.</p></td></tr>
			<tr><th>Titlu</th><td><input type="text" name="title" class="regular-text" value="<?php echo esc_attr( $s['title'] ); ?>"></td></tr>
			<tr><th>Subtitlu</th><td><input type="text" name="subtitle" class="regular-text" value="<?php echo esc_attr( $s['subtitle'] ); ?>"></td></tr>
			<tr><th>Mesaj de întâmpinare</th><td><textarea name="greeting" rows="3" class="large-text"><?php echo esc_textarea( $s['greeting'] ); ?></textarea></td></tr>
			<tr><th>Subiecte (butoane)</th><td><textarea name="topics" rows="7" class="large-text code"><?php echo esc_textarea( $s['topics'] ); ?></textarea>
				<p class="description">Un subiect pe linie: <code>Etichetă | iconiță | întrebarea trimisă</code>. Iconițe: cap, cal, doc, info, ev, q.</p></td></tr>
			<tr><th>Culoare</th><td><input type="text" name="color" value="<?php echo esc_attr( $s['color'] ); ?>" class="small-text"> <span class="description">burgundy implicit: #8c1a2d</span></td></tr>
			<tr><th>Buton de deschidere</th><td><select name="launcher"><option value="mascot" <?php selected( $s['launcher'], 'mascot' ); ?>>mascota MASE cu bulă de text (ca la ase.ro)</option><option value="button" <?php selected( $s['launcher'], 'button' ); ?>>buton rotund</option></select>
				<select name="mascot" style="margin-left:6px"><option value="floating" <?php selected( $s['mascot'], 'floating' ); ?>>pe pagină: mascota plutind (cu tableta); în chat: în picioare</option><option value="standing" <?php selected( $s['mascot'], 'standing' ); ?>>pe pagină: în picioare; în chat: plutind</option></select>
				<p><textarea name="launcher_text" rows="2" class="regular-text" placeholder="Salut! Sunt MASE.&#10;Cu ce te pot ajuta?"><?php echo esc_textarea( $s['launcher_text'] ); ?></textarea><br><span class="description">Textul din bula de deasupra mascotei (o linie nouă = rând nou). Gol = fără bulă. Mascota și bula dispar cât timp chatul este deschis.</span></p></td></tr>
			<tr><th>Poziție</th><td><select name="position"><option value="right" <?php selected( $s['position'], 'right' ); ?>>dreapta</option><option value="left" <?php selected( $s['position'], 'left' ); ?>>stânga</option></select></td></tr>
			<tr><th>Distanța butonului</th><td>de jos: <input type="number" name="offset_bottom" value="<?php echo (int) $s['offset_bottom']; ?>" min="0" max="600" class="small-text"> px · lateral: <input type="number" name="offset_side" value="<?php echo (int) $s['offset_side']; ?>" min="0" max="600" class="small-text"> px
				<p class="description">Implicit 96 px de jos, ca butonul MASE să stea deasupra butonului „sus” al temei. Măriți valoarea dacă se suprapun.</p></td></tr>
			<tr><th>Text subsol</th><td><input type="text" name="footer" class="large-text" value="<?php echo esc_attr( $s['footer'] ); ?>"></td></tr>
		</table>
		<h2 class="title">Limba engleză</h2>
		<input type="hidden" name="has_en" value="1">
		<table class="form-table">
			<tr><th>Engleză automată</th><td><label><input type="checkbox" name="english" value="1" <?php checked( $s['english'] ); ?>> Pe paginile în limba engleză ale site-ului, fereastra MASE și răspunsurile rapide apar în engleză</label>
				<p class="description">Limba paginii se ia de la site (Polylang). Indiferent de pagină, dacă vizitatorul scrie în engleză primește răspunsul în engleză, iar dacă scrie în română, în română. Debifat: MASE rămâne doar în română.</p></td></tr>
			<tr><th>Subtitlu</th><td><input type="text" name="subtitle_en" class="regular-text" value="<?php echo esc_attr( $s['subtitle_en'] ); ?>"></td></tr>
			<tr><th>Mesaj de întâmpinare</th><td><textarea name="greeting_en" rows="3" class="large-text"><?php echo esc_textarea( $s['greeting_en'] ); ?></textarea></td></tr>
			<tr><th>Subiecte (butoane)</th><td><textarea name="topics_en" rows="7" class="large-text code"><?php echo esc_textarea( $s['topics_en'] ); ?></textarea>
				<p class="description">Același format ca la subiectele în română. Gol = se folosesc subiectele în română.</p></td></tr>
			<tr><th>Textul din bula mascotei</th><td><textarea name="launcher_text_en" rows="2" class="regular-text" placeholder="Hi! I'm MASE.&#10;How can I help you?"><?php echo esc_textarea( $s['launcher_text_en'] ); ?></textarea></td></tr>
			<tr><th>Text subsol</th><td><input type="text" name="footer_en" class="large-text" value="<?php echo esc_attr( $s['footer_en'] ); ?>"></td></tr>
			<tr><th>Răspunsuri rapide în engleză (fără cost)</th><td><textarea name="quick_answers_en" rows="12" class="large-text code" placeholder="Gol = se folosește documentația implicită din modul (knowledge/quick-answers-en.md), cu aceleași subiecte ca în română"><?php echo esc_textarea( $s['quick_answers_en'] ); ?></textarea>
				<p class="description">Același format ca răspunsurile rapide în română; liniile se pot scrie și cu numele englezești: <code>keys:</code>, <code>source:</code>, <code>current:</code>, <code>outdated:</code>, <code>short:</code>. Pașii ghidați (<code>&gt;&gt; URL | Prefix</code>) se iau din paginile în limba engleză ale site-ului.</p></td></tr>
		</table>
		<p><button class="button button-primary" name="mase_action" value="save">Salvează setările</button>
		<?php if ( $key_source === 'option' ) : ?> <button class="button" name="mase_action" value="clear_key" onclick="return confirm('Ștergeți cheia API?')">Șterge cheia</button><?php endif; ?></p>
		</form>

		<h2 class="title">Test rapid</h2>
		<form method="post" style="max-width:900px"><?php wp_nonce_field( 'mase_admin' ); ?>
			<input type="text" name="test_q" class="regular-text" value="Ce programe de masterat există?">
			<button class="button" name="mase_action" value="test">Întreabă pe MASE</button>
			<p class="description">Trimite întrebarea exact ca widgetul și afișează răspunsul aici. Consumă credit API.</p>
		</form>

		<h2 class="title">Ultimele întrebări</h2>
		<form method="post" style="margin:0 0 8px"><?php wp_nonce_field( 'mase_admin' ); ?><button class="button" name="mase_action" value="export_log">Exportă jurnalul (CSV, ultimele 12 luni)</button> <button class="button" name="mase_action" value="send_report">Trimite raportul săptămânal acum</button></form>
		<table class="widefat striped" style="max-width:900px"><thead><tr><th>Data</th><th>Întrebare</th><th>Sursă</th><th>Web</th><th>Durată</th></tr></thead><tbody>
		<?php if ( ! $log['recent'] ) : ?><tr><td colspan="5">Nicio întrebare încă.</td></tr><?php endif; ?>
		<?php foreach ( $log['recent'] as $r ) : ?>
			<tr><td><?php echo esc_html( $r['created_at'] ); ?></td><td><?php echo esc_html( $r['question'] ); ?></td><td><?php echo esc_html( $r['source'] ); ?><?php echo $r['answered'] ? '' : ' (fără răspuns)'; ?></td><td><?php echo (int) $r['web_searches']; ?></td><td><?php echo number_format( $r['duration_ms'] / 1000, 1 ); ?> s</td></tr>
		<?php endforeach; ?>
		</tbody></table>
		</div>
		<?php
	}
}
