<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/** Jurnalul întrebărilor (fără date personale: IP-ul este păstrat doar ca hash scurt). */
class MASE_Log {
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'mase_log';
	}

	public static function create_table(): void {
		global $wpdb;
		$t = self::table();
		$charset = $wpdb->get_charset_collate();
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$t} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			created_at DATETIME NOT NULL,
			question VARCHAR(500) NOT NULL,
			source VARCHAR(10) NOT NULL,
			answered TINYINT(1) NOT NULL DEFAULT 1,
			input_tokens INT UNSIGNED NOT NULL DEFAULT 0,
			output_tokens INT UNSIGNED NOT NULL DEFAULT 0,
			cache_read INT UNSIGNED NOT NULL DEFAULT 0,
			web_searches SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
			ip_hash CHAR(12) NOT NULL DEFAULT '',
			PRIMARY KEY (id),
			KEY created_at (created_at)
		) ENGINE=InnoDB {$charset}" );
	}

	public static function add( array $row ): void {
		global $wpdb;
		if ( ! MASE_Settings::get( 'log_enabled' ) ) return;
		$wpdb->insert( self::table(), [
			'created_at'    => current_time( 'mysql' ),
			'question'      => mb_substr( (string) ( $row['question'] ?? '' ), 0, 500 ),
			'source'        => (string) ( $row['source'] ?? '' ),
			'answered'      => (int) ( $row['answered'] ?? 1 ),
			'input_tokens'  => (int) ( $row['input_tokens'] ?? 0 ),
			'output_tokens' => (int) ( $row['output_tokens'] ?? 0 ),
			'cache_read'    => (int) ( $row['cache_read'] ?? 0 ),
			'web_searches'  => (int) ( $row['web_searches'] ?? 0 ),
			'duration_ms'   => (int) ( $row['duration_ms'] ?? 0 ),
			'ip_hash'       => substr( hash( 'sha256', (string) ( $row['ip'] ?? '' ) . wp_salt() ), 0, 12 ),
		] );
	}

	public static function stats( int $days = 30 ): array {
		global $wpdb;
		$t = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT COUNT(*) n, SUM(input_tokens) i, SUM(output_tokens) o, SUM(cache_read) c, SUM(web_searches) w,
			        SUM(source='db') s_db, SUM(source='faq') s_faq, SUM(source='web') s_web, SUM(source='rapid') s_rapid, SUM(answered=0) failed
			 FROM {$t} WHERE created_at >= %s", $since ), ARRAY_A );
		$recent = $wpdb->get_results( $wpdb->prepare(
			"SELECT created_at, question, source, answered, web_searches, duration_ms FROM {$t} ORDER BY id DESC LIMIT %d", 50 ), ARRAY_A );
		return [ 'summary' => $row ?: [], 'recent' => $recent ?: [] ];
	}

	/** Jurnalul ca CSV (fără hash-ul IP), pentru analiză în afara site-ului. */
	public static function export_csv( int $days = 365 ): string {
		global $wpdb;
		$t = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT created_at, question, source, answered, input_tokens, output_tokens, cache_read, web_searches, duration_ms FROM {$t} WHERE created_at >= %s ORDER BY id ASC", $since ), ARRAY_A );
		$fh = fopen( 'php://temp', 'w+' );
		fwrite( $fh, "\xEF\xBB\xBF" ); // BOM, ca Excel să citească diacriticele
		fputcsv( $fh, [ 'data', 'intrebare', 'sursa', 'raspuns', 'tokeni_intrare', 'tokeni_iesire', 'cache', 'cautari_web', 'durata_ms' ] );
		foreach ( $rows ?: [] as $r ) {
			fputcsv( $fh, [ $r['created_at'], $r['question'], $r['source'], $r['answered'] ? 'da' : 'nu', $r['input_tokens'], $r['output_tokens'], $r['cache_read'], $r['web_searches'], $r['duration_ms'] ] );
		}
		rewind( $fh );
		$csv = stream_get_contents( $fh );
		fclose( $fh );
		return $csv;
	}

	/**
	 * Raport pentru ultimele N zile: cele mai frecvente întrebări (grupate după forma normalizată),
	 * întrebările fără răspuns și cele care au ajuns la model (candidate pentru răspunsuri rapide).
	 */
	public static function report( int $days = 7 ): array {
		global $wpdb;
		$t = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT question, source, answered FROM {$t} WHERE created_at >= %s ORDER BY id DESC LIMIT 5000", $since ), ARRAY_A ) ?: [];
		$groups = []; $failed = []; $model = [];
		foreach ( $rows as $r ) {
			// cheie de grupare: cuvintele normalizate și reduse la rădăcină („orarul anul 2” = „orar anul 2”)
			$k = implode( ' ', array_map( [ 'MASE_Index', 'stem' ], array_filter( explode( ' ', MASE_Index::normalize( $r['question'] ) ) ) ) );
			if ( $k === '' ) continue;
			if ( ! isset( $groups[ $k ] ) ) $groups[ $k ] = [ 'q' => $r['question'], 'n' => 0, 'sources' => [] ];
			$groups[ $k ]['n']++;
			$groups[ $k ]['sources'][ $r['source'] ] = ( $groups[ $k ]['sources'][ $r['source'] ] ?? 0 ) + 1;
			if ( ! $r['answered'] ) $failed[ $k ] = $r['question'];
			if ( in_array( $r['source'], [ 'db', 'faq', 'web' ], true ) ) $model[ $k ] = ( $model[ $k ] ?? 0 ) + 1;
		}
		uasort( $groups, fn( $a, $b ) => $b['n'] <=> $a['n'] );
		arsort( $model );
		return [ 'days' => $days, 'total' => count( $rows ), 'top' => array_slice( $groups, 0, 20, true ), 'failed' => array_slice( $failed, 0, 30, true ), 'model' => array_slice( $model, 0, 20, true ), 'groups' => $groups ];
	}

	/** Trimite raportul săptămânal pe e-mail (la reindexarea programată), dacă este activat. */
	public static function send_report(): void {
		if ( ! MASE_Settings::get( 'report_enabled' ) || ! MASE_Settings::get( 'log_enabled' ) ) return;
		$last = (int) get_option( 'mase_last_report', 0 );
		if ( $last && $last > time() - 6 * DAY_IN_SECONDS ) return; // cel mult o dată pe săptămână
		$r = self::report( 7 );
		$to = MASE_Settings::get( 'report_email' ) ?: get_option( 'admin_email' );
		$s = MASE_Log::stats( 7 )['summary'];
		$cost = self::estimate_cost( MASE_Settings::get( 'model' ), (int) ( $s['i'] ?? 0 ), (int) ( $s['o'] ?? 0 ), (int) ( $s['c'] ?? 0 ), (int) ( $s['w'] ?? 0 ) );
		$lines = [ 'MASE – raport săptămânal (' . wp_date( 'd.m.Y' ) . ')', '',
			sprintf( 'Întrebări în ultimele 7 zile: %d (rapide: %d, din site: %d, din FAQ: %d, web: %d, fără răspuns: %d). Cost estimat: %.2f $.',
				(int) ( $s['n'] ?? 0 ), (int) ( $s['s_rapid'] ?? 0 ), (int) ( $s['s_db'] ?? 0 ), (int) ( $s['s_faq'] ?? 0 ), (int) ( $s['s_web'] ?? 0 ), (int) ( $s['failed'] ?? 0 ), $cost ), '' ];
		$lines[] = 'CELE MAI FRECVENTE ÎNTREBĂRI:';
		foreach ( $r['top'] as $g ) $lines[] = sprintf( '  %dx  %s  [%s]', $g['n'], $g['q'], implode( ', ', array_map( fn( $k, $v ) => "$k:$v", array_keys( $g['sources'] ), $g['sources'] ) ) );
		$lines[] = ''; $lines[] = 'AU AJUNS LA MODEL (candidate pentru răspunsuri rapide, fără cost):';
		foreach ( $r['model'] as $k => $n ) $lines[] = sprintf( '  %dx  %s', $n, $r['groups'][ $k ]['q'] );
		$lines[] = ''; $lines[] = 'FĂRĂ RĂSPUNS:';
		foreach ( $r['failed'] as $q ) $lines[] = '  - ' . $q;
		$lines[] = ''; $lines[] = 'Jurnalul complet (CSV) se descarcă din WordPress → MASE → „Exportă jurnalul”.';
		wp_mail( $to, 'MASE – raport săptămânal: ' . (int) ( $s['n'] ?? 0 ) . ' întrebări', implode( "\n", $lines ) );
		update_option( 'mase_last_report', time(), false );
	}

	/** Cost estimat în USD pentru un model, din tokeni. */
	public static function estimate_cost( string $model, int $in, int $out, int $cache_read, int $web ): float {
		$price = [ // $ per 1M tokeni: input, output, cache read
			'claude-haiku-5-5'  => [ 0.10, 0.50, 0.01 ],
			'claude-sonnet-5-5' => [ 2.00, 10.00, 0.20 ],
			'claude-opus-5-5'   => [ 4.00, 20.00, 0.20 ],
		][ $model ] ?? [ 0.10, 0.50, 0.01 ];
		return $in * $price[0] / 1e6 + $out * $price[1] / 1e6 + $cache_read * $price[2] / 1e6 + $web * 0.01;
	}
}
