<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Indexul de căutare: conținutul paginilor și articolelor, împărțit în fragmente,
 * cu index FULLTEXT în MySQL. Se verifică zilnic (WP-Cron) și la fiecare salvare sau modificare de pagină.
 */
class MASE_Index {
	const MAX_CHUNK = 1800;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'mase_chunks';
	}

	public static function create_table(): void {
		global $wpdb;
		$t = self::table();
		$charset = $wpdb->get_charset_collate();
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$t} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			post_id BIGINT UNSIGNED NOT NULL,
			url VARCHAR(500) NOT NULL,
			title TEXT NOT NULL,
			heading TEXT NOT NULL,
			content MEDIUMTEXT NOT NULL,
			norm MEDIUMTEXT NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY post_id (post_id),
			FULLTEXT KEY norm_ft (norm)
		) ENGINE=InnoDB {$charset}" );
	}

	/** Timpul (secunde) folosit în cererea curentă pentru redarea paginilor Elementor; peste limită se folosește citirea directă. */
	private static $render_spent = 0.0;
	const RENDER_BUDGET = 25.0;
	/** De unde a fost citită ultima pagină: 'content' (textul WordPress), 'elementor' (datele Elementor), 'render' (pagina redată). */
	public static $last_source = 'content';
	private static $text_cache = [];
	private static $hashes = null;
	private static $changed = 0;
	private static $meta_queue = [];
	private static $html_widgets = 0;

	/** Amprentele conținutului indexat (post_id => md5), ca verificarea zilnică să rescrie doar paginile schimbate. */
	private static function &hashes(): array {
		if ( self::$hashes === null ) {
			$h = get_option( 'mase_content_hashes', [] );
			self::$hashes = is_array( $h ) ? $h : [];
		}
		return self::$hashes;
	}

	private static function save_hashes(): void {
		if ( self::$hashes !== null ) update_option( 'mase_content_hashes', self::$hashes, false );
	}

	/**
	 * Verificarea zilnică: recitește toate paginile publicate, rescrie în index doar pe cele al căror conținut s-a schimbat
	 * și reîmprospătează pașii automați (orar, examene). Prinde și modificările făcute fără butonul de salvare din WordPress.
	 */
	public static function daily_check(): int {
		delete_option( 'mase_check_due' );
		self::$changed = 0;
		self::rebuild( false );
		update_option( 'mase_last_check', [ 'time' => current_time( 'mysql' ), 'changed' => self::$changed ], false );
		return self::$changed;
	}

	/** Reindexează conținutul publicat. Cu $force = false se rescriu doar paginile schimbate. Returnează numărul de pagini din index. */
	public static function rebuild( $force = true ): int {
		global $wpdb;
		$force = $force !== false; // apelat și din WP-Cron, fără argumente utile
		self::create_table();
		$types = MASE_Settings::post_types();
		if ( ! $types ) return 0;
		$exclude = MASE_Settings::exclude_ids();
		$count = 0;
		$paged = 1;
		$seen = [];
		do {
			$q = new WP_Query( [
				'post_type'      => $types,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'paged'          => $paged,
				'post__not_in'   => $exclude,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'lang'           => '', // Polylang: paginile din toate limbile, indiferent de limba în care rulează cererea
			] );
			foreach ( $q->posts as $pid ) {
				$seen[] = (int) $pid;
				if ( self::index_post( (int) $pid, ! $force ) ) $count++;
			}
			$paged++;
		} while ( count( $q->posts ) === 100 );

		// fragmentele paginilor care nu mai există / nu mai sunt publicate
		$t = self::table();
		if ( $seen ) {
			$in = implode( ',', array_map( 'intval', $seen ) );
			$wpdb->query( "DELETE FROM {$t} WHERE post_id NOT IN ({$in})" );
		} else {
			$wpdb->query( "DELETE FROM {$t}" );
		}
		// amprentele paginilor care nu mai sunt publicate
		$h = &self::hashes();
		$h = array_intersect_key( $h, array_flip( $seen ) );
		self::save_hashes();
		if ( $force ) {
			update_option( 'mase_last_index', current_time( 'mysql' ), false );
			update_option( 'mase_last_check', [ 'time' => current_time( 'mysql' ), 'changed' => -1 ], false ); // -1 = reindexare completă
		}
		update_option( 'mase_index_count', $count, false );
		self::refresh_auto_flows();
		self::check_sources();
		return $count;
	}

	/**
	 * Verificarea discrepanțelor: pentru fiecare răspuns rapid cu „sursa: URL”, se compară conținutul actual al paginii
	 * cu cel de la ultima confirmare. Paginile schimbate apar în pagina MASE la „De verificat”, până sunt confirmate.
	 */
	public static function check_sources(): void {
		$known = get_option( 'mase_source_hashes', [] );
		if ( ! is_array( $known ) ) $known = [];
		$flags = [];
		foreach ( MASE_Settings::quick_answers() as $q ) {
			if ( empty( $q['source'] ) ) continue;
			$post_id = url_to_postid( $q['source'] );
			$post = $post_id ? get_post( $post_id ) : null;
			if ( ! $post ) { $flags[ $q['title'] ] = [ 'source' => $q['source'], 'reason' => 'pagina nu a fost găsită pe site' ]; continue; }
			$hash = md5( self::extract_text( $post ) );
			if ( ! isset( $known[ $q['source'] ] ) ) { $known[ $q['source'] ] = $hash; continue; } // prima întâlnire: se memorează
			if ( $known[ $q['source'] ] !== $hash ) $flags[ $q['title'] ] = [ 'source' => $q['source'], 'reason' => 'pagina s-a schimbat de la ultima confirmare' ];
		}
		update_option( 'mase_source_hashes', $known, false );
		update_option( 'mase_source_flags', $flags, false );
	}

	/** Confirmă că răspunsurile rapide au fost verificate față de paginile curente. */
	public static function confirm_sources(): void {
		$known = [];
		foreach ( MASE_Settings::quick_answers() as $q ) {
			if ( empty( $q['source'] ) ) continue;
			$post_id = url_to_postid( $q['source'] );
			$post = $post_id ? get_post( $post_id ) : null;
			if ( $post ) $known[ $q['source'] ] = md5( self::extract_text( $post ) );
		}
		update_option( 'mase_source_hashes', $known, false );
		update_option( 'mase_source_flags', [], false );
	}

	/** La salvarea unei pagini publicate: se reindexează pagina și se reîmprospătează pașii automați / anul documentelor. */
	public static function on_save_post( $post_id, $post = null ): void {
		try {
			$post = $post instanceof WP_Post ? $post : get_post( $post_id );
			if ( ! $post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) return;
			if ( ! in_array( $post->post_type, MASE_Settings::post_types(), true ) ) return;
			global $wpdb;
			if ( $post->post_status !== 'publish' ) {
				$wpdb->delete( self::table(), [ 'post_id' => (int) $post_id ], [ '%d' ] );
				$h = &self::hashes(); unset( $h[ (int) $post_id ] ); self::save_hashes();
				return;
			}
			self::index_post( (int) $post_id );
			self::save_hashes();
			self::refresh_auto_flows();
			self::check_sources();
			self::request_check();
		} catch ( Throwable $e ) {
			// indexarea nu trebuie să blocheze niciodată salvarea paginii
			error_log( 'MASE: eroare la reindexarea paginii ' . $post_id . ': ' . $e->getMessage() );
		}
	}

	/**
	 * După o salvare, pagina se mai verifică o dată într-o cerere separată (WP-Cron sau prima vizită), unde poate fi citită
	 * exact cum o vede vizitatorul: în timpul salvării din editor Elementor nu permite redarea paginii aflate în lucru.
	 */
	public static function request_check(): void {
		if ( get_option( 'mase_check_due' ) ) return;
		update_option( 'mase_check_due', time(), false );
		if ( function_exists( 'wp_schedule_single_event' ) ) wp_schedule_single_event( time() + 30, 'mase_daily_check' );
	}

	/**
	 * Conținutul Elementor al unei pagini a fost scris direct (import, script, REST), fără salvarea obișnuită:
	 * pagina se reindexează la finalul cererii, când toate datele sunt deja în baza de date.
	 */
	public static function on_meta_change( $meta_id, $post_id = 0, $meta_key = '' ): void {
		try {
			if ( $meta_key !== '_elementor_data' || ! $post_id ) return;
			if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) return;
			if ( ! self::$meta_queue ) add_action( 'shutdown', [ __CLASS__, 'flush_meta_queue' ], 5 );
			self::$meta_queue[ (int) $post_id ] = true;
		} catch ( Throwable $e ) {
			error_log( 'MASE: eroare la urmărirea modificării paginii ' . $post_id . ': ' . $e->getMessage() );
		}
	}

	public static function flush_meta_queue(): void {
		$ids = array_keys( self::$meta_queue );
		self::$meta_queue = [];
		foreach ( $ids as $id ) {
			clean_post_cache( $id );
			self::on_save_post( $id );
		}
	}

	public static function on_delete_post( $post_id ): void {
		try {
			global $wpdb;
			$wpdb->delete( self::table(), [ 'post_id' => (int) $post_id ], [ '%d' ] );
			$h = &self::hashes();
			if ( isset( $h[ (int) $post_id ] ) ) { unset( $h[ (int) $post_id ] ); self::save_hashes(); }
		} catch ( Throwable $e ) {
			error_log( 'MASE: eroare la ștergerea din index a paginii ' . $post_id . ': ' . $e->getMessage() );
		}
	}

	/** Semestrul curent: 2 între 10 februarie și 31 august, altfel 1. */
	public static function semester( ?int $ts = null ): int {
		$ts = $ts ?? current_time( 'timestamp' );
		$md = (int) wp_date( 'nd', $ts ); // luna+zi, ex. 210 = 10 februarie
		return ( $md >= 210 && $md <= 831 ) ? 2 : 1;
	}

	/** Anul universitar (ex. „2026/2027”) pentru un moment dat; anul universitar începe în septembrie. */
	public static function academic_year( ?int $ts = null ): string {
		$ts = $ts ?? current_time( 'timestamp' );
		$y = (int) wp_date( 'Y', $ts ); $m = (int) wp_date( 'n', $ts );
		$start = $m >= 9 ? $y : $y - 1;
		return $start . '/' . ( $start + 1 );
	}

	/**
	 * Din textul unei pagini: anul universitar declarat („Anul universitar 2026/2027”) și data „Ultima actualizare”.
	 * Returnează ['year' => '2026/2027'|'', 'updated' => 'Y-m-d'|''].
	 */
	public static function page_meta( string $text ): array {
		$meta = [ 'year' => '', 'updated' => '' ];
		if ( preg_match( '/(?:an(?:ul)?\s+universitar|academic\s+year)\D{0,12}(20\d\d)\s*[-–\/]\s*(20\d\d)/iu', $text, $m ) && (int) $m[2] === (int) $m[1] + 1 ) {
			$meta['year'] = $m[1] . '/' . $m[2];
		} elseif ( preg_match( '/\b(20\d\d)\s*[-–\/]\s*(20\d\d)\b/u', $text, $m ) && (int) $m[2] === (int) $m[1] + 1 ) {
			$meta['year'] = $m[1] . '/' . $m[2];
		}
		$months = [ 'ianuarie' => 1, 'februarie' => 2, 'martie' => 3, 'aprilie' => 4, 'mai' => 5, 'iunie' => 6, 'iulie' => 7, 'august' => 8, 'septembrie' => 9, 'octombrie' => 10, 'noiembrie' => 11, 'decembrie' => 12,
			'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6, 'july' => 7, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12 ];
		$label = '(?:ultima\s+actualizare|actualizat[ăa]?(?:\s+(?:la|pe|în|in))?|last\s+updated?|updated(?:\s+on)?)';
		$date  = '(\d{1,2})\s*[\.\/\-]?\s*([a-zăâîșț]+|\d{1,2})\s*[\.\/\-]?\s*(20\d\d)'; // 25 noiembrie 2026, 15 December 2026, 25.11.2026
		$usdate = '([a-z]+)\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(20\d\d)';                           // December 15, 2026
		// „Ultima actualizare: 25 noiembrie 2026” sau, în casetele cu cifra deasupra etichetei, „25 noiembrie 2026 Ultima actualizare”
		$sep = '[\s\|\-–:·]{0,4}';
		foreach ( [ [ $label . '\D{0,6}' . $date, 0 ], [ $date . $sep . $label, 0 ], [ $label . '\W{0,6}' . $usdate, 1 ], [ $usdate . $sep . $label, 1 ] ] as [ $re, $us ] ) {
			if ( ! preg_match( '/' . $re . '/iu', $text, $m ) ) continue;
			[ $d, $mo, $y ] = $us ? [ $m[2], $m[1], $m[3] ] : [ $m[1], $m[2], $m[3] ];
			$mon = is_numeric( $mo ) ? (int) $mo : ( $months[ mb_strtolower( $mo ) ] ?? 0 );
			$day = (int) $d;
			if ( $mon >= 1 && $mon <= 12 && $day >= 1 && $day <= 31 ) { $meta['updated'] = sprintf( '%04d-%02d-%02d', (int) $y, $mon, $day ); break; }
		}
		return $meta;
	}

	/**
	 * Starea documentelor unei pagini față de anul universitar curent:
	 * 'ok' (anul curent), 'old' (an trecut / neactualizată din anul trecut), 'unknown' (nu reiese din pagină).
	 */
	public static function page_status( array $meta ): string {
		$cur = (int) substr( self::academic_year(), 0, 4 );
		if ( ! empty( $meta['year'] ) ) return (int) substr( $meta['year'], 0, 4 ) >= $cur ? 'ok' : 'old';
		if ( ! empty( $meta['updated'] ) ) {
			$ts = strtotime( $meta['updated'] );
			return $ts && (int) substr( self::academic_year( $ts ), 0, 4 ) >= $cur ? 'ok' : 'old';
		}
		return 'unknown';
	}

	/** Metadatele (an universitar, ultima actualizare) ale paginilor folosite în răspunsurile rapide (sursa: și >>). */
	public static function refresh_page_meta(): void {
		$txt = MASE_Settings::quick_text( 'ro' ) . "\n" . MASE_Settings::quick_text( 'en' ); // paginile din ambele limbi
		preg_match_all( '/^(?:>>|(?:sursa|source)\s*:)\s*(https?:\/\/\S+)/mu', $txt, $mm );
		$out = [];
		foreach ( array_unique( $mm[1] ) as $url ) {
			$post_id = url_to_postid( $url );
			$post = $post_id ? get_post( $post_id ) : null;
			if ( ! $post ) continue;
			$meta = self::page_meta( self::extract_text( $post, true ) );
			$meta['src'] = self::$last_source;
			$out[ untrailingslashit( $url ) ] = $meta;
		}
		update_option( 'mase_page_meta', $out, false );
	}

	/** Paginile folosite cu ">> URL | Prefix" în răspunsurile rapide: titlurile și butoanele lor devin pași ghidați. */
	public static function refresh_auto_flows(): void {
		$txt = MASE_Settings::quick_text( 'ro' ) . "\n" . MASE_Settings::quick_text( 'en' ); // paginile din ambele limbi
		if ( ! preg_match_all( '/^>>\s*(https?:\/\/\S+)\s*\|/mu', $txt, $mm ) ) { update_option( 'mase_auto_flows', [], false ); self::refresh_page_meta(); return; }
		$out = [];
		foreach ( array_unique( $mm[1] ) as $url ) {
			$post_id = url_to_postid( $url );
			$post = $post_id ? get_post( $post_id ) : null;
			if ( ! $post ) continue;
			$out[ untrailingslashit( $url ) ] = self::page_paths( self::extract_text( $post, true ) );
		}
		update_option( 'mase_auto_flows', $out, false );
		self::refresh_page_meta();
	}

	/**
	 * Din textul Markdown al unei pagini: fiecare titlu (##/###) devine un pas, fiecare document de sub el o opțiune finală.
	 * Etichetele butoanelor se scurtează automat (fără „Document Google · se deschide…”, fără partea comună tuturor linkurilor din grup).
	 */
	public static function page_paths( string $text ): array {
		$groups = []; // titlu => [[eticheta, url], ...] (titlurile repetate se unesc)
		$heading = '';
		foreach ( explode( "\n", $text ) as $line ) {
			if ( preg_match( '/^#{2,4}\s+(.*)/', $line, $m ) ) {
				$h = trim( preg_replace( '/^\d+\s*[\/\.\)]\s*/', '', trim( $m[1] ) ) ); // „01 / Licență” -> „Licență”
				$heading = preg_match( '/^(anul|an |year)/iu', $h ) ? mb_convert_case( mb_strtolower( $h ), MB_CASE_TITLE, 'UTF-8' ) : $h;
				$heading = preg_replace( [ '/\bIii\b/', '/\bIi\b/' ], [ 'III', 'II' ], $heading );
				continue;
			}
			if ( $heading !== '' && preg_match_all( '/\[([^\]]{1,120})\]\((https?:\/\/[^)]+)\)/u', $line, $lm, PREG_SET_ORDER ) ) {
				foreach ( $lm as $l ) {
					if ( ! preg_match( '/docs\.google\.com|drive\.google\.com|\.pdf(\?|$)/i', $l[2] ) ) continue;
					$label = preg_replace( '/\s*(Document Google|Google Doc|Google Sheet|Foaie Google|Deschide|Open)\b.*$/iu', '', trim( $l[1] ) );
					$label = trim( preg_replace( '/[\s·→\-–]+$/u', '', $label ) );
					if ( $label === '' ) $label = $heading;
					$groups[ $heading ][] = [ $label, $l[2] ];
				}
			}
		}
		$paths = [];
		foreach ( $groups as $h => $links ) {
			if ( count( $links ) === 1 ) {
				$paths[] = [ 'path' => [ $h ], 'answer' => '[' . $h . '](' . $links[0][1] . ')' ];
				continue;
			}
			// partea comună de la finalul etichetelor („… – Programarea Examenelor”) nu aduce informație pe butoane
			$labels = array_column( $links, 0 );
			$suffix = self::common_suffix( $labels );
			foreach ( $links as $l ) {
				$short = $suffix !== '' ? trim( preg_replace( '/[\s\-–,:]+$/u', '', mb_substr( $l[0], 0, mb_strlen( $l[0] ) - mb_strlen( $suffix ) ) ) ) : $l[0];
				if ( mb_strlen( $short ) < 2 ) $short = $l[0];
				$paths[] = [ 'path' => [ $h, $short ], 'answer' => '[' . $h . ' – ' . $l[0] . '](' . $l[1] . ')' ];
			}
		}
		return $paths;
	}

	/** Sufixul comun (pe cuvinte) al unei liste de etichete. */
	private static function common_suffix( array $labels ): string {
		$words = array_map( fn( $l ) => array_reverse( preg_split( '/\s+/u', trim( $l ) ) ), $labels );
		$out = [];
		for ( $i = 0; ; $i++ ) {
			$w = $words[0][ $i ] ?? null;
			if ( $w === null ) break;
			foreach ( $words as $ws ) if ( ( $ws[ $i ] ?? null ) !== $w ) break 2;
			$out[] = $w;
		}
		return implode( ' ', array_reverse( $out ) );
	}

	/** Indexează o pagină: șterge fragmentele vechi și le scrie pe cele noi. */
	public static function index_post( int $post_id, bool $only_if_changed = false ): bool {
		global $wpdb;
		$post = get_post( $post_id );
		if ( ! $post ) return false;
		$text = self::extract_text( $post );
		$h = &self::hashes();
		$hash = md5( $text );
		if ( $only_if_changed && isset( $h[ $post_id ] ) && $h[ $post_id ] === $hash ) return true; // neschimbată de la ultima indexare
		$wpdb->delete( self::table(), [ 'post_id' => $post_id ], [ '%d' ] );
		if ( mb_strlen( $text ) < 80 ) { unset( $h[ $post_id ] ); return false; }
		$h[ $post_id ] = $hash;
		self::$changed++;
		$title = wp_strip_all_tags( get_the_title( $post ) );
		$url = get_permalink( $post );
		$now = current_time( 'mysql' );
		foreach ( self::split_chunks( $text ) as $chunk ) {
			$heading = $chunk['heading'] !== '' ? $chunk['heading'] : $title;
			$wpdb->insert( self::table(), [
				'post_id'    => $post_id,
				'url'        => $url,
				'title'      => $title,
				'heading'    => $heading,
				'content'    => $chunk['text'],
				'norm'       => self::normalize( $title . ' ' . $heading . ' ' . $chunk['text'] ),
				'updated_at' => $now,
			], [ '%d', '%s', '%s', '%s', '%s', '%s', '%s' ] );
		}
		return true;
	}

	/**
	 * Textul unei pagini ca Markdown simplu (titluri cu #, liste cu -).
	 * La paginile Elementor, ce vede vizitatorul vine din meta _elementor_data; câmpul post_content este doar o copie text,
	 * care rămâne în urmă când pagina este modificată altfel decât din editorul Elementor. De aceea copia se folosește
	 * doar cât timp corespunde datelor Elementor; altfel se citește pagina redată sau direct datele Elementor.
	 * Cu $visitor_view = true (paginile de orar / examene) se preferă întotdeauna pagina redată.
	 */
	public static function extract_text( WP_Post $post, bool $visitor_view = false ): string {
		$html = (string) $post->post_content;
		$el = get_post_meta( $post->ID, '_elementor_data', true );
		$key = $post->ID . ':' . ( $visitor_view ? 'v' : 'c' ) . ':' . md5( $html . '|' . ( is_string( $el ) ? $el : '' ) );
		if ( isset( self::$text_cache[ $key ] ) ) { self::$last_source = self::$text_cache[ $key ][1]; return self::$text_cache[ $key ][0]; }
		$source = 'content';
		if ( $el && is_string( $el ) ) {
			$data = json_decode( $el, true );
			self::$html_widgets = 0;
			$from_data = is_array( $data ) ? self::elementor_text( $data ) : '';
			$html_page = self::$html_widgets > 0; // pagină construită din widgeturi „HTML”: datele Elementor sunt chiar codul afișat
			$has_data = mb_strlen( trim( wp_strip_all_tags( $from_data ) ) ) >= 80;
			// fără Elementor activ, site-ul afișează chiar post_content, deci acela este conținutul corect
			$builder = class_exists( '\Elementor\Plugin' ) && get_post_meta( $post->ID, '_elementor_edit_mode', true ) === 'builder';
			$thin = mb_strlen( wp_strip_all_tags( $html ) ) < 200;
			// la paginile de orar / examene, orice diferență față de datele Elementor contează (o dată sau un link schimbat)
			$stale = $builder && $has_data && ! $thin && ( ( $visitor_view && $html_page ) || self::content_is_stale( $html, $from_data, $visitor_view ) );
			if ( $builder && ( $visitor_view || $thin || $stale ) ) {
				$rendered = self::elementor_render( (int) $post->ID );
				if ( mb_strlen( trim( wp_strip_all_tags( preg_replace( '/<(script|style)[^>]*>.*?<\/\1>/is', '', $rendered ) ) ) ) >= 80 ) {
					$html = $rendered; $source = 'render';
				}
			}
			if ( $source === 'content' && ( $thin || $stale ) && $from_data !== '' && ( $has_data || $thin ) ) {
				$html = $from_data; $source = 'elementor';
			}
		}
		self::$last_source = $source;
		$text = self::html_to_text( $html, $source !== 'content' );
		if ( count( self::$text_cache ) > 400 ) self::$text_cache = [];
		self::$text_cache[ $key ] = [ $text, $source ];
		return $text;
	}

	/**
	 * Copia text (post_content) nu mai corespunde paginii Elementor: linkurile sau cuvintele din datele Elementor lipsesc din ea.
	 */
	private static function content_is_stale( string $content, string $from_data, bool $strict = false ): bool {
		$content = html_entity_decode( $content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// orice link din pagina Elementor care lipsește din copie înseamnă copie rămasă în urmă
		if ( preg_match_all( '/<a\b[^>]*href=["\'](https?:\/\/[^"\']+)["\']|\]\((https?:\/\/[^)\s]+)\)/i', $from_data, $m ) ) {
			foreach ( array_unique( array_filter( array_merge( $m[1], $m[2] ) ) ) as $u ) {
				$u = rtrim( html_entity_decode( $u, ENT_QUOTES, 'UTF-8' ), '/' );
				if ( $u !== '' && strpos( $content, $u ) === false ) return true;
			}
		}
		// la fel, dacă o parte din cuvintele și cifrele paginii (date, ani, nume) lipsesc din copie
		$strip = fn( $h ) => self::normalize( wp_strip_all_tags( preg_replace( [ '/<(script|style)[^>]*>.*?<\/\1>/is', '/<[^>]+>/' ], ' ', $h ) ) );
		$have = array_flip( explode( ' ', $strip( $content ) ) );
		$words = array_slice( array_unique( array_filter( explode( ' ', $strip( $from_data ) ), fn( $w ) => strlen( $w ) >= 3 || ctype_digit( $w ) ) ), 0, 800 );
		if ( count( $words ) >= 12 ) {
			$missing = 0;
			foreach ( $words as $w ) if ( ! isset( $have[ $w ] ) ) $missing++;
			if ( $strict ? $missing > 0 : $missing / count( $words ) > 0.05 ) return true;
		}
		return false;
	}

	/** Pagina Elementor exact cum este afișată vizitatorilor (HTML). Șir gol dacă Elementor nu este disponibil sau redarea eșuează. */
	private static function elementor_render( int $post_id ): string {
		if ( self::$render_spent > self::RENDER_BUDGET || ! class_exists( '\Elementor\Plugin' ) ) return '';
		$t0 = microtime( true );
		$level = ob_get_level();
		$html = '';
		try {
			$plugin = isset( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance : null;
			if ( $plugin && isset( $plugin->frontend ) && is_object( $plugin->frontend ) && method_exists( $plugin->frontend, 'get_builder_content_for_display' ) ) {
				ob_start();
				$html = (string) $plugin->frontend->get_builder_content_for_display( $post_id );
			}
		} catch ( Throwable $e ) {
			$html = '';
			error_log( 'MASE: pagina ' . $post_id . ' nu a putut fi redată prin Elementor: ' . $e->getMessage() );
		}
		while ( ob_get_level() > $level ) ob_end_clean();
		self::$render_spent += microtime( true ) - $t0;
		// mesajele de eroare ale Elementor (ex. redare din interiorul editorului) nu sunt conținut
		if ( $html === '' || strpos( $html, 'elementor-alert' ) !== false ) return '';
		return $html;
	}

	/** HTML -> Markdown simplu. $spaced: pune spațiu între etichetele alăturate (casete de tip „valoare + etichetă”). */
	private static function html_to_text( string $html, bool $spaced = false ): string {
		$html = strip_shortcodes( $html );
		$html = preg_replace( '/<!--.*?-->/s', '', $html );
		$html = preg_replace( '/<(script|style|svg|noscript)[^>]*>.*?<\/\1>/is', '', $html );
		if ( $spaced ) $html = preg_replace( '/(<\/(?:b|strong|span|em|i|a|small|label)>)(?=<)/i', '$1 ', $html );
		// linkurile (butoane, documente) rămân în text ca [text](url), ca asistentul să le poată da direct
		$html = preg_replace_callback( '/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', function ( $m ) {
			$url = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
			$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[2] ) ) );
			if ( $text === '' || ! preg_match( '#^https?://#i', $url ) ) return ' ' . $text . ' ';
			return ' [' . $text . '](' . esc_url_raw( $url ) . ') ';
		}, $html );
		// titluri și elemente de listă -> marcaje Markdown, apoi restul tagurilor devin rânduri noi
		$html = preg_replace( '/<h1[^>]*>(.*?)<\/h1>/is', "\n# $1\n", $html );
		$html = preg_replace( '/<h2[^>]*>(.*?)<\/h2>/is', "\n## $1\n", $html );
		$html = preg_replace( '/<h[3-6][^>]*>(.*?)<\/h[3-6]>/is', "\n### $1\n", $html );
		$html = preg_replace( '/<li[^>]*>(.*?)<\/li>/is', "\n- $1\n", $html );
		$html = preg_replace( '/<(br|\/p|\/div|\/tr|\/td|\/th|\/section|\/article)[^>]*>/i', "\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/[ \t]+\)/', ')', $text );
		$lines = [];
		foreach ( preg_split( '/\r?\n/', $text ) as $line ) {
			$line = trim( preg_replace( '/[ \t\x{00A0}]+/u', ' ', $line ) );
			if ( $line !== '' && ( ! $lines || end( $lines ) !== $line ) ) $lines[] = $line;
		}
		return implode( "\n", $lines );
	}

	/** Adună textele din structura JSON a Elementor. */
	private static function elementor_text( array $nodes ): string {
		$out = '';
		$text_keys = [ 'title', 'editor', 'text', 'description', 'heading', 'tab_title', 'tab_content', 'item_title', 'content', 'subtitle', 'caption', 'description_text', 'title_text', 'inner_text', 'button_text' ];
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) continue;
			$settings = $node['settings'] ?? [];
			if ( is_array( $settings ) ) {
				// buton / element cu link: [text](url)
				$link = $settings['link']['url'] ?? '';
				if ( is_string( $link ) && preg_match( '#^https?://#i', $link ) ) {
					$label = '';
					foreach ( [ 'text', 'button_text', 'title', 'title_text' ] as $lk ) {
						if ( ! empty( $settings[ $lk ] ) && is_string( $settings[ $lk ] ) ) { $label = wp_strip_all_tags( $settings[ $lk ] ); break; }
					}
					if ( $label !== '' ) {
						$out .= '<p>[' . $label . '](' . esc_url_raw( $link ) . ")</p>\n";
						unset( $settings['text'], $settings['button_text'] );
					}
				}
				// widgetul „HTML”: conținutul este chiar codul paginii
				if ( ( $node['widgetType'] ?? '' ) === 'html' && ! empty( $settings['html'] ) && is_string( $settings['html'] ) ) {
					$out .= $settings['html'] . "\n";
					self::$html_widgets++;
				}
				foreach ( $settings as $k => $v ) {
					if ( is_string( $v ) && in_array( $k, $text_keys, true ) && mb_strlen( $v ) > 2 ) {
						$tag = ( $k === 'title' || $k === 'heading' || $k === 'title_text' ) ? '<h3>' : '<p>';
						$out .= $tag . $v . ( $tag === '<h3>' ? '</h3>' : '</p>' ) . "\n";
					} elseif ( is_array( $v ) ) {
						// liste de elemente (tab-uri, acordeoane, carduri)
						foreach ( $v as $item ) {
							if ( ! is_array( $item ) ) continue;
							foreach ( $item as $ik => $iv ) {
								if ( is_string( $iv ) && in_array( $ik, $text_keys, true ) && mb_strlen( $iv ) > 2 ) {
									$out .= '<p>' . $iv . "</p>\n";
								}
							}
						}
					}
				}
			}
			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$out .= self::elementor_text( $node['elements'] );
			}
		}
		return $out;
	}

	/** Împarte textul în fragmente după titluri, cu o lungime maximă. */
	public static function split_chunks( string $text ): array {
		$out = [];
		$heading = '';
		$buf = [];
		$flush = function () use ( &$out, &$buf, &$heading ) {
			$t = trim( implode( "\n", $buf ) );
			if ( $t !== '' ) {
				$len = mb_strlen( $t );
				for ( $i = 0; $i < $len; $i += self::MAX_CHUNK ) {
					$out[] = [ 'heading' => $heading, 'text' => mb_substr( $t, $i, self::MAX_CHUNK ) ];
				}
			}
			$buf = [];
		};
		foreach ( explode( "\n", $text ) as $line ) {
			if ( preg_match( '/^#{1,3}\s+(.*)/', $line, $m ) ) {
				$flush();
				$heading = trim( $m[1] );
			}
			$buf[] = $line;
		}
		$flush();
		return $out;
	}

	/** Litere mici, fără diacritice, doar litere/cifre – forma în care se caută. */
	public static function normalize( string $s ): string {
		$s = mb_strtolower( remove_accents( $s ) );
		$s = preg_replace( '/[^a-z0-9]+/', ' ', $s );
		return trim( $s );
	}

	private const STOPWORDS = [ 'si','sau','de','la','in','pe','cu','pentru','din','ce','care','cum','cand','unde','este','sunt','un','o','al','ai','ale','a','se','sa','mai','ca','nu','da','despre','prin','fi','am','are','aveti','vreau','pot','poti','exista','imi','mi','ma','te','va','vi','ne','the','and','for','what','how','where','when','is','are','can' ];
	private const SUFFIXES = [ 'urilor','urile','ului','ilor','elor','uri','ele','ile','lor','ul','le','ii','ea','a','i','e' ];

	/** Rădăcina aproximativă a unui cuvânt românesc, pentru căutare cu prefix. */
	public static function stem( string $t ): string {
		foreach ( self::SUFFIXES as $suf ) {
			$l = strlen( $t ) - strlen( $suf );
			if ( $l >= 4 && substr( $t, -strlen( $suf ) ) === $suf ) return substr( $t, 0, $l );
		}
		return $t;
	}

	public static function query_terms( string $question ): array {
		$terms = [];
		foreach ( explode( ' ', self::normalize( $question ) ) as $t ) {
			if ( strlen( $t ) < 3 || in_array( $t, self::STOPWORDS, true ) ) continue;
			$s = self::stem( $t );
			if ( ! in_array( $s, $terms, true ) ) $terms[] = $s;
		}
		return $terms;
	}

	/** Cele mai relevante fragmente pentru o întrebare. */
	public static function search( string $question, int $limit = 4 ): array {
		global $wpdb;
		$terms = self::query_terms( $question );
		if ( ! $terms ) return [];
		$match = implode( ' ', array_map( fn( $t ) => $t . '*', $terms ) );
		$t = self::table();
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT url, title, heading, content, MATCH(norm) AGAINST (%s IN BOOLEAN MODE) AS score
			 FROM {$t} WHERE MATCH(norm) AGAINST (%s IN BOOLEAN MODE)
			 ORDER BY score DESC LIMIT %d",
			$match, $match, $limit
		), ARRAY_A );
		return is_array( $rows ) ? $rows : [];
	}

	public static function stats(): array {
		global $wpdb;
		$t = self::table();
		return [
			'chunks'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" ),
			'pages'      => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$t}" ),
			'last_index' => get_option( 'mase_last_index', '' ),
		];
	}
}
