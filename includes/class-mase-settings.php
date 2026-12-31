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
			// engleză: pe paginile în limba engleză ale site-ului fereastra și răspunsurile rapide apar în engleză
			'english'          => 1,
			'subtitle_en'      => 'The Faculty of Management Assistant',
			'greeting_en'      => "**Hello! I'm MASE.**\nI can help you with information about study programmes, admission, timetables, exams, events and other resources of the Faculty of Management, Bucharest University of Economic Studies.",
			'topics_en'        => "Programmes | cap | What study programmes does the faculty offer?\nTimetable | cal | Where can I find the timetable?\nExams | doc | When are the exams scheduled?\nAdmission | info | How do I apply for admission?\nEvents | ev | What events and announcements does the faculty have?\nOther information | q | What can you help me with?",
			'launcher_text_en' => "Hi! I'm MASE.\nHow can I help you?",
			'footer_en'        => 'Automatically generated answers · official information: management.ase.ro',
			'quick_answers_en' => '',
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
	public static function quick_answers( string $lang = 'ro' ): array {
		$out = [];
		$cur = null;
		$lang = $lang === 'en' ? 'en' : 'ro';
		$txt = self::quick_text( $lang );
		foreach ( preg_split( '/\r?\n/', $txt ) as $line ) {
			if ( preg_match( '/^#\s+(.+)/', $line, $m ) ) {
				if ( $cur ) $out[] = $cur;
				$cur = [ 'title' => trim( $m[1] ), 'keys' => [], 'answer' => '' ];
			} elseif ( $cur && preg_match( '/^(?:chei|keys)\s*:\s*(.+)/iu', $line, $m ) ) {
				$cur['keys'] = array_values( array_filter( array_map( fn( $k ) => MASE_Index::normalize( $k ), explode( ',', $m[1] ) ) ) );
			} elseif ( $cur && preg_match( '/^(?:sursa|source)\s*:\s*(https?:\/\/\S+)/iu', $line, $m ) ) {
				$cur['source'] = untrailingslashit( trim( $m[1] ) ); // pagina de pe site din care provine răspunsul (se urmărește la actualizare)
				$cur['pages'][] = $cur['source'];
			} elseif ( $cur && preg_match( '/^(?:scurt|short)\s*:\s*(\d+)/iu', $line, $m ) ) {
				$cur['max_words'] = (int) $m[1]; // se potrivește doar cu mesaje de cel mult N cuvinte (saluturi, „cine ești”)
			} elseif ( $cur && preg_match( '/^(?:actual|current)\s*:\s*(.+)/iu', $line, $m ) ) {
				$cur['fresh_text'] = trim( $m[1] ); // confirmare afișată când documentele paginii sunt din anul universitar curent
			} elseif ( $cur && preg_match( '/^(?:vechi|outdated)\s*:\s*(.+)/iu', $line, $m ) ) {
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
			if ( $q['flow'] ) self::apply_period( $q, $meta, $lang );
			unset( $q['pages'], $q['flow_pages'], $q['stale_text'], $q['fresh_text'] );
		}
		return array_values( array_filter( $out, fn( $q ) => $q['keys'] && ( $q['answer'] !== '' || $q['flow'] ) ) );
	}

	/**
	 * Pentru răspunsurile cu pași ghidați: verifică dacă documentele paginilor folosite sunt din anul universitar curent.
	 * Dacă sunt din anul trecut, adaugă un avertisment în răspuns și în fiecare document; dacă nu se poate stabili, cere verificarea anului.
	 */
	private static function apply_period( array &$q, array $meta, string $lang = 'ro' ): void {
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
		$t = self::texts( $lang );
		$date = $updated !== '' ? self::date_text( $updated, $lang ) : '';
		$date = $date !== '' ? sprintf( $t['updated'], $date ) : '';
		// în texte se pot folosi atât numele românești, cât și cele englezești ale câmpurilor
		$fill = fn( string $text, string $y ) => strtr( $text, [
			'{an}' => $y, '{year}' => $y, '{an_curent}' => $cur, '{current_year}' => $cur,
			'{semestru}' => MASE_Index::semester() === 2 ? 'II' : 'I', '{semester}' => MASE_Index::semester() === 2 ? 'II' : 'I',
			'{data}' => $date, '{date}' => $date,
		] );
		if ( $status === 'old' ) {
			if ( $year === '' && $updated !== '' ) $year = MASE_Index::academic_year( (int) strtotime( $updated ) );
			$q['answer'] = $t['warn'] . $fill( $q['stale_text'] ?? $t['stale'], $year ) . ( $q['answer'] !== '' ? "\n\n" . $q['answer'] : '' );
			self::append_leaf_note( $q['flow'], sprintf( $t['leaf'], $year, $cur ) );
		} elseif ( $status === 'ok' ) {
			// documentele sunt la zi: răspunsul confirmă explicit că sunt publicate
			$q['answer'] = '✅ ' . $fill( $q['fresh_text'] ?? $t['fresh'], $cur ) . ( $q['answer'] !== '' ? "\n\n" . $q['answer'] : '' );
		} elseif ( $status === 'unknown' ) {
			$q['answer'] .= ( $q['answer'] !== '' ? "\n\n" : '' ) . sprintf( $t['check'], $cur );
		}
		$q['period'] = [ 'status' => $status, 'year' => $year, 'updated' => $updated ];
	}

	/** Textele fixe ale răspunsurilor și mesajele de eroare, în română și în engleză. */
	public static function texts( string $lang = 'ro' ): array {
		if ( $lang === 'en' ) return [
			'warn'    => '⚠️ **Please note:** ',
			'stale'   => 'The documents below are from academic year {year}{date}. Those for {current_year} have not been published on the site yet; when they are, they will appear here automatically.',
			'fresh'   => 'The documents for academic year {current_year} are published on the site{date}.',
			'leaf'    => '⚠️ Document from academic year %1$s, not the one for %2$s.',
			'check'   => 'Check the academic year and the semester in the document (current year: %s).',
			'updated' => ' (last updated: %s)',
			'paused'  => 'MASE is paused at the moment. We will be back soon.',
			'rate'    => 'Too many messages. Please try again in a minute.',
			'format'  => 'Invalid conversation format.',
			'nokey'   => 'The assistant is not configured (the API key is missing).',
			'refusal' => 'I cannot answer this question. Please contact the faculty secretariat.',
			'config'  => 'The assistant is not configured correctly. Please contact the site administrator.',
			'busy'    => 'The assistant is very busy right now. Please try again in a few moments.',
			'temp'    => 'A temporary error occurred. Please try again.',
			'error'   => 'An unexpected error occurred. Please try again.',
			'placeholder' => 'Type a message...',
		];
		return [
			'warn'    => '⚠️ **Atenție:** ',
			'stale'   => 'Documentele de mai jos sunt din anul universitar {an}{data}. Cele pentru {an_curent} nu au fost încă publicate pe site; când apar, apar automat și aici.',
			'fresh'   => 'Documentele pentru anul universitar {an_curent} sunt publicate pe site{data}.',
			'leaf'    => '⚠️ Document din anul universitar %1$s, nu cel pentru %2$s.',
			'check'   => 'Verifică în document anul universitar și semestrul (anul curent: %s).',
			'updated' => ' (ultima actualizare: %s)',
			'paused'  => 'MASE este momentan în pauză. Revenim în curând.',
			'rate'    => 'Prea multe mesaje. Încercați din nou peste un minut.',
			'format'  => 'Format invalid al conversației.',
			'nokey'   => 'Asistentul nu este configurat (lipsește cheia API).',
			'refusal' => 'Nu pot răspunde la această întrebare. Vă rugăm să contactați secretariatul facultății.',
			'config'  => 'Asistentul nu este configurat corect. Contactați administratorul site-ului.',
			'busy'    => 'Asistentul este foarte solicitat acum. Reîncercați în câteva momente.',
			'temp'    => 'A apărut o eroare temporară. Vă rugăm să reîncercați.',
			'error'   => 'A apărut o eroare neașteptată. Vă rugăm să reîncercați.',
			'placeholder' => 'Scrie un mesaj...',
		];
	}

	/**
	 * Data scrisă în cuvinte („15 decembrie 2026” / „15 December 2026”), cu numele lunii din modul:
	 * nu depinde de limba în care rulează WordPress în momentul cererii.
	 */
	public static function date_text( $date, string $lang = 'ro' ): string {
		$ts = is_int( $date ) ? $date : (int) strtotime( (string) $date );
		if ( $ts <= 0 ) return '';
		$months = $lang === 'en'
			? [ 1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ]
			: [ 1 => 'ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie', 'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie' ];
		// date de tip „an-lună-zi” (din pagini) se citesc fără fus orar; momentele (acum) în fusul site-ului
		$f = is_int( $date ) ? 'wp_date' : 'gmdate';
		return (int) $f( 'j', $ts ) . ' ' . $months[ (int) $f( 'n', $ts ) ] . ' ' . $f( 'Y', $ts );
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
		// două cuvinte care încap pe buton („Master's Programmes”, „Învățământ la Distanță”) rămân întregi: „MP” sau „ÎD” nu spun nimic
		if ( mb_strlen( $acr ) === 2 && mb_strlen( $label ) <= 22 && ! $en ) return $label;
		return $acr . ( $en ? ' (EN)' : '' );
	}

	/**
	 * Răspunsul rapid potrivit pentru un mesaj, sau null. Doar pentru mesaje scurte, ca întrebările complexe să ajungă la model.
	 * $score primește lungimea cheii potrivite (0 = nicio potrivire).
	 */
	public static function match_quick_answer( string $message, string $lang = 'ro', &$score = null ): ?array {
		$norm = ' ' . MASE_Index::normalize( $message ) . ' ';
		$words = count( array_filter( explode( ' ', trim( $norm ) ) ) );
		$score = 0;
		if ( $words > 14 ) return null; // întrebările lungi, cu context, merg la model
		// câștigă răspunsul cu cea mai specifică (lungă) cheie; la egalitate, cheia care apare prima în mesaj
		$best = null; $best_len = 0; $best_pos = PHP_INT_MAX;
		foreach ( self::quick_answers( $lang ) as $q ) {
			if ( ! empty( $q['max_words'] ) && $words > $q['max_words'] ) continue;
			foreach ( $q['keys'] as $k ) {
				if ( $k === '' ) continue;
				$len = strlen( $k );
				// cheile foarte scurte („hi”, „ok”, „bac”) se potrivesc doar ca un cuvânt întreg, nu ca început de cuvânt
				$pos = strpos( $norm, ' ' . $k . ( $len <= 3 ? ' ' : '' ) );
				if ( $pos === false ) continue;
				if ( $len > $best_len || ( $len === $best_len && $pos < $best_pos ) ) { $best = $q; $best_len = $len; $best_pos = $pos; }
			}
		}
		$score = $best_len;
		return $best;
	}

	private const EN_WORDS = [ 'the','where','what','when','how','who','which','why','is','do','does','did','can','could','would','should','will','my','me','we','you','your','find','for','to','of','on','at','and','or','please','there','it','this','that','these','with','about','need','want','have','has','get','much','many','any','from','be','not','if','but','by',
		'hello','hi','hey','thanks','thank','timetable','schedule','exam','exams','admission','admissions','apply','scholarship','scholarships','fee','fees','tuition','bachelor','degree','thesis','faculty','university','accommodation','internship','deadline','english','hours','opening','office','open','programme','programmes','programs','courses','year','grades','certificate','application','form','dean','housing','holiday','holidays','career','events','news','address','phone' ];
	private const RO_WORDS = [ 'unde','cum','cand','ce','care','cine','cat','cata','cate','cati','de','la','pe','cu','si','sau','sa','se','nu','este','sunt','pot','poti','pentru','din','despre','vreau','imi','ma','mai','trebuie','daca','dar','ale','un','unei','unui','aveti','exista','gasesc','fost','voi','as','am',
		'salut','buna','multumesc','mersi','orar','orarul','examen','examene','admitere','bursa','burse','taxa','taxe','licenta','facultate','facultatea','cazare','camin','cerere','adeverinta','secretariatul','engleza','program','programul','anul','ore','adresa','telefon' ];

	/**
	 * Limba în care se răspunde: cea în care scrie vizitatorul, iar când nu reiese din mesaj, limba paginii pe care se află.
	 * Fără apel la model: diacritice, cuvinte de legătură și, la egalitate, limba în care există un răspuns rapid pentru mesaj.
	 */
	public static function detect_lang( string $message, string $page_lang = 'ro' ): string {
		if ( ! self::get( 'english' ) ) return 'ro';
		$page_lang = $page_lang === 'en' ? 'en' : 'ro';
		if ( preg_match( '/[ăâîșțşţ]/iu', $message ) ) return 'ro';
		$words = array_filter( explode( ' ', MASE_Index::normalize( $message ) ), 'strlen' );
		$en = count( array_intersect( $words, self::EN_WORDS ) );
		$ro = count( array_intersect( $words, self::RO_WORDS ) );
		if ( $en !== $ro ) return $en > $ro ? 'en' : 'ro';
		$s_en = 0; $s_ro = 0;
		self::match_quick_answer( $message, 'en', $s_en );
		self::match_quick_answer( $message, 'ro', $s_ro );
		if ( $s_en !== $s_ro && ( $s_en === 0 || $s_ro === 0 ) ) return $s_en > 0 ? 'en' : 'ro';
		return $page_lang;
	}

	/** Textul răspunsurilor rapide pentru o limbă: din setări sau, dacă este gol, documentația implicită din modul. */
	public static function quick_text( string $lang = 'ro' ): string {
		// o valoare goală salvată din greșeală nu dezactivează răspunsurile rapide: se folosesc cele implicite
		$txt = trim( (string) self::get( $lang === 'en' ? 'quick_answers_en' : 'quick_answers' ) );
		return $txt !== '' ? $txt : self::default_quick_answers( $lang );
	}

	/** Răspunsurile rapide implicite: knowledge/raspunsuri-rapide.md (română) și knowledge/quick-answers-en.md (engleză). */
	public static function default_quick_answers( string $lang = 'ro' ): string {
		$file = MASE_DIR . ( $lang === 'en' ? 'knowledge/quick-answers-en.md' : 'knowledge/raspunsuri-rapide.md' );
		return file_exists( $file ) ? (string) file_get_contents( $file ) : '';
	}

	/** Textele ferestrei de chat pentru o limbă (titlu, întâmpinare, subiecte, bula mascotei, subsol). */
	public static function ui( string $lang = 'ro' ): array {
		$s = self::all();
		$en = $lang === 'en' && ! empty( $s['english'] );
		$pick = fn( string $k ) => $en && trim( (string) $s[ $k . '_en' ] ) !== '' ? $s[ $k . '_en' ] : $s[ $k ];
		return [
			'lang'         => $en ? 'en' : 'ro',
			'title'        => $s['title'],
			'subtitle'     => $pick( 'subtitle' ),
			'greeting'     => $pick( 'greeting' ),
			'topics'       => self::topics( $en ? 'en' : 'ro' ),
			'launcherText' => $en ? $s['launcher_text_en'] : $s['launcher_text'],
			'footer'       => $pick( 'footer' ),
			'placeholder'  => self::texts( $en ? 'en' : 'ro' )['placeholder'],
		];
	}

	/** Subiectele din widget: "Etichetă | iconiță | întrebare trimisă", una pe linie. */
	public static function topics( string $lang = 'ro' ): array {
		$out = [];
		$txt = $lang === 'en' ? trim( (string) self::get( 'topics_en' ) ) : '';
		if ( $txt === '' ) $txt = (string) self::get( 'topics' );
		foreach ( preg_split( '/\r?\n/', $txt ) as $line ) {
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
