<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/** Setările modulului (o singură opțiune serializată: mase_settings). */
class MASE_Settings {
	const OPTION = 'mase_settings';

	public static function defaults(): array {
		return [
			'enabled'          => 1,
			'report_enabled'   => 1,
			'report_email'     => '',
			'home_mode'        => 'show', // pagina principală: show (mascota vizibilă), collapsed (ascunsă, doar săgeata), off (fără asistent)
			'api_key'          => '',
			'model'            => 'claude-haiku-5-5',
			'effort'           => 'low',
			'max_tokens'       => 1500,
			'title'            => 'MASE',
			'subtitle'         => 'Asistentul Facultății de Management',
			'greeting'         => "**Bună! Sunt MASE.**\nTe pot ajuta cu informații despre programe de studii, admitere, orar, examene, evenimente și alte resurse ale Facultății de Management din ASE București.",
			'topics'           => "Programe | cap | Ce programe de studii oferă facultatea (licență, masterat, doctorat)?\nOrar | cal | Unde găsesc orarul și cum este structurat anul universitar?\nExamene | doc | Cum se desfășoară sesiunile de examene, restanțele și contestațiile?\nAdmitere | info | Cum mă înscriu la admitere și ce acte sunt necesare?\nEvenimente | ev | Ce evenimente, conferințe și anunțuri are facultatea?\nAlte informații | q | Ce alte informații utile oferi: secretariat, adeverințe, burse, cămine, Erasmus?",
			'faq'              => '',
			'quick_answers'    => '',
			'post_types'       => 'post,page',
			'exclude_ids'      => '',
			'web_fallback'     => 0,
			'web_domains'      => 'management.ase.ro,ase.ro',
			'rate_limit'       => 20,
			'color'            => '#8c1a2d',
			'position'         => 'right',
			'launcher'         => 'mascot',
			'mascot'           => 'floating', // poza de pe pagină: plutind (cu tableta); în chat apare cealaltă poză
			'launcher_text'    => "Salut! Sunt MASE.\nCu ce te pot ajuta?",
			'offset_bottom'    => 96,
			'offset_side'      => 22,
			'stream'           => 0,
			'footer'           => 'Răspunsuri generate automat · informații oficiale: management.ase.ro',
			'log_enabled'      => 1,
			'index_interval'   => 'weekly',
			'update_repo'      => '',
			'auto_update'      => 1,
			'delete_on_uninstall' => 0,
		];
	}

	public static function all(): array {
		$saved = get_option( self::OPTION, [] );
		if ( ! is_array( $saved ) ) $saved = [];
		return array_merge( self::defaults(), $saved );
	}

	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	public static function update( array $values ): void {
		update_option( self::OPTION, array_merge( self::all(), $values ), false );
	}

	/** Cheia API, în ordinea priorității: variabila de mediu MASE_ANTHROPIC_KEY, constanta MASE_API_KEY, setarea din baza de date. */
	public static function api_key(): string {
		$env = self::env_key();
		if ( $env !== '' ) return $env;
		if ( defined( 'MASE_API_KEY' ) && MASE_API_KEY ) return trim( (string) MASE_API_KEY );
		return trim( (string) self::get( 'api_key' ) );
	}

	/** Cheia din mediul serverului (setată de IT: PHP-FPM env[] sau Apache SetEnv). */
	public static function env_key(): string {
		foreach ( [ getenv( 'MASE_ANTHROPIC_KEY' ), $_SERVER['MASE_ANTHROPIC_KEY'] ?? '', $_ENV['MASE_ANTHROPIC_KEY'] ?? '' ] as $v ) {
			if ( is_string( $v ) && trim( $v ) !== '' ) return trim( $v );
		}
		return '';
	}

	/** Amprentă mascată a cheii (primele 14 și ultimele 4 caractere + lungimea), pentru comparație cu consola Anthropic. */
	public static function api_key_fingerprint(): string {
		$k = self::api_key();
		if ( $k === '' ) return '';
		$len = strlen( $k );
		$warn = [];
		if ( preg_match( '/^["\']|["\']$/', $k ) ) $warn[] = 'conține ghilimele';
		if ( preg_match( '/\s/', $k ) ) $warn[] = 'conține spații sau rânduri noi';
		if ( strpos( $k, 'sk-ant-' ) !== 0 ) $warn[] = 'nu începe cu sk-ant-';
		$fp = ( $len > 22 ? substr( $k, 0, 14 ) . '…' . substr( $k, -4 ) : substr( $k, 0, 4 ) . '…' ) . ", {$len} caractere";
		return $warn ? $fp . ' — ATENȚIE: ' . implode( ', ', $warn ) : $fp;
	}

	/** De unde vine cheia: env | const | option | '' (lipsă). */
	public static function api_key_source(): string {
		if ( self::env_key() !== '' ) return 'env';
		if ( defined( 'MASE_API_KEY' ) && MASE_API_KEY ) return 'const';
		if ( trim( (string) self::get( 'api_key' ) ) !== '' ) return 'option';
		return '';
	}

	/** FAQ-ul de bază: din setări sau, dacă este gol, din knowledge/faq.md. */
	public static function faq(): string {
		$faq = trim( (string) self::get( 'faq' ) );
		if ( $faq === '' ) {
			$file = MASE_DIR . 'knowledge/faq.md';
			$faq = file_exists( $file ) ? (string) file_get_contents( $file ) : '';
		}
		return $faq;
	}

	/**
	 * Răspunsurile rapide: blocuri care încep cu "# Titlu", urmate de o linie "chei: a, b, c" și de răspuns (Markdown).
	 * Se servesc direct din WordPress, fără apel la model.
	 */
	public static function quick_answers(): array {
		$out = [];
		$cur = null;
		// o valoare goală salvată din greșeală nu dezactivează răspunsurile rapide: se folosesc cele implicite
		$txt = trim( (string) self::get( 'quick_answers' ) );
		if ( $txt === '' ) $txt = self::default_quick_answers();
		foreach ( preg_split( '/\r?\n/', $txt ) as $line ) {
			if ( preg_match( '/^#\s+(.+)/', $line, $m ) ) {
				if ( $cur ) $out[] = $cur;
				$cur = [ 'title' => trim( $m[1] ), 'keys' => [], 'answer' => '' ];
			} elseif ( $cur && preg_match( '/^chei\s*:\s*(.+)/iu', $line, $m ) ) {
				$cur['keys'] = array_values( array_filter( array_map( fn( $k ) => MASE_Index::normalize( $k ), explode( ',', $m[1] ) ) ) );
			} elseif ( $cur && preg_match( '/^sursa\s*:\s*(https?:\/\/\S+)/iu', $line, $m ) ) {
				$cur['source'] = untrailingslashit( trim( $m[1] ) ); // pagina de pe site din care provine răspunsul (se urmărește la actualizare)
				$cur['pages'][] = $cur['source'];
			} elseif ( $cur && preg_match( '/^scurt\s*:\s*(\d+)/iu', $line, $m ) ) {
				$cur['max_words'] = (int) $m[1]; // se potrivește doar cu mesaje de cel mult N cuvinte (saluturi, „cine ești”)
			} elseif ( $cur && preg_match( '/^actual\s*:\s*(.+)/iu', $line, $m ) ) {
				$cur['fresh_text'] = trim( $m[1] ); // confirmare afișată când documentele paginii sunt din anul universitar curent
			} elseif ( $cur && preg_match( '/^vechi\s*:\s*(.+)/iu', $line, $m ) ) {
				$cur['stale_text'] = trim( $m[1] ); // mesaj afișat când documentele paginii sunt din anul universitar trecut
			} elseif ( $cur && preg_match( '/^>>\s*(https?:\/\/\S+)\s*\|\s*([^|]*?)\s*(?:\|\s*sem(?:estrul)?\s*([12]))?\s*$/iu', $line, $m ) ) {
				// pași generați automat din pagina indicată (titluri + butoane), reîmprospătați la fiecare reindexare;
				// „| sem 1” / „| sem 2” la final: linia se folosește doar în semestrul respectiv (comutare automată în februarie / septembrie)
				if ( ! empty( $m[3] ) && (int) $m[3] !== MASE_Index::semester() ) continue;
				$auto = get_option( 'mase_auto_flows', [] );
				$key = untrailingslashit( $m[1] );
				$cur['pages'][] = $key;
				$cur['flow_pages'][] = $key; // paginile cu pași activi decid dacă documentele sunt din anul curent
				foreach ( ( is_array( $auto ) ? ( $auto[ $key ] ?? [] ) : [] ) as $pp ) {
					$prefix = trim( $m[2] ) === '' ? [] : [ trim( $m[2] ) ]; // fără prefix: titlurile paginii sunt primul pas
					$cur['paths'][] = [ 'path' => array_merge( $prefix, $pp['path'] ), 'answer' => $pp['answer'] ];
				}
			} elseif ( $cur && preg_match( '/^>\s*(.+?)\s*\|\s*(.+)$/u', $line, $m ) ) {
				// pas ghidat: "> Opțiune 1 > Opțiune 2 | răspuns final"
				$cur['paths'][] = [ 'path' => array_map( 'trim', explode( '>', $m[1] ) ), 'answer' => trim( $m[2] ) ];
			} elseif ( $cur ) {
				$cur['answer'] .= $line . "\n";
			}
		}
		if ( $cur ) $out[] = $cur;
		$meta = get_option( 'mase_page_meta', [] );
		if ( ! is_array( $meta ) ) $meta = [];
		foreach ( $out as &$q ) {
			$q['answer'] = trim( $q['answer'] );
			$q['flow'] = ! empty( $q['paths'] ) ? self::build_flow( $q['paths'] ) : null;
			unset( $q['paths'] );
			if ( $q['flow'] ) self::apply_period( $q, $meta );
			unset( $q['pages'], $q['flow_pages'], $q['stale_text'], $q['fresh_text'] );
		}
		return array_values( array_filter( $out, fn( $q ) => $q['keys'] && ( $q['answer'] !== '' || $q['flow'] ) ) );
	}

	/**
	 * Pentru răspunsurile cu pași ghidați: verifică dacă documentele paginilor folosite sunt din anul universitar curent.
	 * Dacă sunt din anul trecut, adaugă un avertisment în răspuns și în fiecare document; dacă nu se poate stabili, cere verificarea anului.
	 */
	private static function apply_period( array &$q, array $meta ): void {
		$status = 'unknown'; $year = ''; $updated = '';
		foreach ( array_unique( ! empty( $q['flow_pages'] ) ? $q['flow_pages'] : ( $q['pages'] ?? [] ) ) as $url ) {
			$pm = $meta[ untrailingslashit( $url ) ] ?? null;
			if ( ! $pm ) continue;
			$st = MASE_Index::page_status( $pm );
			if ( $st === 'old' || ( $st === 'ok' && $status !== 'old' ) ) {
				$status = $st; $year = $pm['year'] ?: $year; $updated = $pm['updated'] ?: $updated;
			}
		}
		$cur = MASE_Index::academic_year();
		if ( $status === 'old' ) {
			if ( $year === '' && $updated !== '' ) $year = MASE_Index::academic_year( (int) strtotime( $updated ) );
			$date = $updated !== '' ? wp_date( 'j F Y', (int) strtotime( $updated ) ) : '';
			$text = $q['stale_text'] ?? 'Documentele de mai jos sunt din anul universitar {an}{data}. Cele pentru {an_curent} nu au fost încă publicate pe site; când apar, apar automat și aici.';
			$text = strtr( $text, [ '{an}' => $year, '{an_curent}' => $cur, '{data}' => $date !== '' ? ' (ultima actualizare: ' . $date . ')' : '' ] );
			$q['answer'] = '⚠️ **Atenție:** ' . $text . ( $q['answer'] !== '' ? "\n\n" . $q['answer'] : '' );
			self::append_leaf_note( $q['flow'], '⚠️ Document din anul universitar ' . $year . ', nu cel pentru ' . $cur . '.' );
		} elseif ( $status === 'ok' ) {
			// documentele sunt la zi: răspunsul confirmă explicit că sunt publicate
			$date = $updated !== '' ? wp_date( 'j F Y', (int) strtotime( $updated ) ) : '';
			$text = $q['fresh_text'] ?? 'Documentele pentru anul universitar {an_curent} sunt publicate pe site{data}.';
			$text = strtr( $text, [ '{an}' => $cur, '{an_curent}' => $cur, '{semestru}' => MASE_Index::semester() === 2 ? 'II' : 'I', '{data}' => $date !== '' ? ' (ultima actualizare: ' . $date . ')' : '' ] );
			$q['answer'] = '✅ ' . $text . ( $q['answer'] !== '' ? "\n\n" . $q['answer'] : '' );
		} elseif ( $status === 'unknown' ) {
			$q['answer'] .= ( $q['answer'] !== '' ? "\n\n" : '' ) . 'Verifică în document anul universitar și semestrul (anul curent: ' . $cur . ').';
		}
		$q['period'] = [ 'status' => $status, 'year' => $year, 'updated' => $updated ];
	}

	private static function append_leaf_note( array &$nodes, string $note ): void {
		foreach ( $nodes as &$n ) {
			if ( ! empty( $n['options'] ) ) self::append_leaf_note( $n['options'], $note );
			elseif ( isset( $n['answer'] ) ) $n['answer'] .= "\n\n" . $note;
		}
	}

	/** Transformă listele de căi în arbore de opțiuni: [ ['label' => ..., 'options' => [...] | 'answer' => ...], ... ]. */
	private static function build_flow( array $paths ): array {
		$tree = [];
		foreach ( $paths as $p ) {
			$node =& $tree;
			$n = count( $p['path'] );
			foreach ( $p['path'] as $i => $label ) {
				$idx = null;
				$plain = trim( preg_replace( '/\s*\[[^\]]{1,12}\]\s*$/u', '', $label ) );
				foreach ( $node as $k => $child ) if ( $child['label'] === $plain ) { $idx = $k; break; }
				if ( $idx === null ) {
					$short = self::short_label( $label );
					$label = trim( preg_replace( '/\s*\[[^\]]{1,12}\]\s*$/u', '', $label ) ); // „[MAP]” explicit nu rămâne în numele complet
					$node[] = [ 'label' => $label ];
					$idx = array_key_last( $node );
					if ( $short !== $label ) $node[ $idx ]['short'] = $short;
				}
				if ( $i === $n - 1 ) {
					$node[ $idx ]['answer'] = $p['answer'];
				} else {
					if ( ! isset( $node[ $idx ]['options'] ) ) $node[ $idx ]['options'] = [];
					$node =& $node[ $idx ]['options'];
				}
			}
			unset( $node );
		}
		return $tree;
	}

	/**
	 * Eticheta scurtă a unui buton (pentru mobil): „Managementul afacerilor prin proiecte” -> „MAP”.
	 * Se poate forța cu „[MAP]” la finalul etichetei; textele scurte (≤ 18 caractere) rămân neschimbate.
	 */
	public static function short_label( string $label ): string {
		if ( preg_match( '/\[([^\]]{1,12})\]\s*$/u', $label, $m ) ) return trim( $m[1] );
		if ( mb_strlen( $label ) <= 18 ) return $label;
		$en = preg_match( '/\((business|english|engleză|engleza)[^)]*\)/iu', $label );
		$base = preg_replace( '/\s*\([^)]*\)\s*/u', ' ', $label );
		$stop = [ 'si', 'și', 'in', 'în', 'de', 'prin', 'a', 'al', 'ai', 'ale', 'la', 'pentru', 'cu', 'the', 'of', 'and', 'for' ];
		$acr = '';
		foreach ( preg_split( '/[\s\-\/,]+/u', $base ) as $w ) {
			$w = trim( $w );
			if ( $w === '' || in_array( MASE_Index::normalize( $w ), $stop, true ) ) continue;
			$acr .= mb_strtoupper( mb_substr( $w, 0, 1 ) );
		}
		if ( mb_strlen( $acr ) < 2 ) return $label;
		return $acr . ( $en ? ' (EN)' : '' );
	}

	/** Răspunsul rapid potrivit pentru un mesaj, sau null. Doar pentru mesaje scurte, ca întrebările complexe să ajungă la model. */
	public static function match_quick_answer( string $message ): ?array {
		$norm = ' ' . MASE_Index::normalize( $message ) . ' ';
		$words = count( array_filter( explode( ' ', trim( $norm ) ) ) );
		if ( $words > 14 ) return null; // întrebările lungi, cu context, merg la model
		// câștigă răspunsul cu cea mai specifică (lungă) cheie; la egalitate, cheia care apare prima în mesaj
		$best = null; $best_len = 0; $best_pos = PHP_INT_MAX;
		foreach ( self::quick_answers() as $q ) {
			if ( ! empty( $q['max_words'] ) && $words > $q['max_words'] ) continue;
			foreach ( $q['keys'] as $k ) {
				if ( $k === '' ) continue;
				$pos = strpos( $norm, ' ' . $k );
				if ( $pos === false ) continue;
				$len = strlen( $k );
				if ( $len > $best_len || ( $len === $best_len && $pos < $best_pos ) ) { $best = $q; $best_len = $len; $best_pos = $pos; }
			}
		}
		return $best;
	}

	/** Răspunsurile rapide implicite, din knowledge/raspunsuri-rapide.md (documentația întrebărilor frecvente). */
	public static function default_quick_answers(): string {
		$file = MASE_DIR . 'knowledge/raspunsuri-rapide.md';
		return file_exists( $file ) ? (string) file_get_contents( $file ) : '';
	}

	/** Subiectele din widget: "Etichetă | iconiță | întrebare trimisă", una pe linie. */
	public static function topics(): array {
		$out = [];
		foreach ( preg_split( '/\r?\n/', (string) self::get( 'topics' ) ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) < 3 || $parts[0] === '' ) continue;
			$out[] = [ 'label' => $parts[0], 'icon' => $parts[1], 'q' => $parts[2] ];
		}
		return $out;
	}

	public static function web_domains(): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) self::get( 'web_domains' ) ) ) ) );
	}

	public static function post_types(): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) self::get( 'post_types' ) ) ) ) );
	}

	public static function exclude_ids(): array {
		return array_values( array_filter( array_map( 'intval', explode( ',', (string) self::get( 'exclude_ids' ) ) ) ) );
	}
}
