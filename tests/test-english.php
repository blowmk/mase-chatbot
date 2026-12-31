<?php
// Rulare: php tests/test-english.php [elementor|renderfail]
// MASE în engleză: pagini englezești ale site-ului, răspunsuri rapide în engleză, alegerea limbii, date și texte.
$dir = dirname( __DIR__ ) . '/'; $mode = $argv[1] ?? 'elementor';
require __DIR__ . '/stubs.php';
define( 'MASE_DIR', $dir ); define( 'MASE_VERSION', 'test' );
require $dir . 'includes/class-mase-settings.php'; require $dir . 'includes/class-mase-index.php'; require $dir . 'includes/class-mase-log.php'; require $dir . 'includes/class-mase-chat.php';
$live = json_decode( file_get_contents( __DIR__ . '/pagini-site.json' ), true );
require __DIR__ . '/elementor-stub.php'; elementor_stub( $mode );
$ok = 0; $bad = 0;
function check( string $what, bool $cond, string $detail = '' ) { global $ok, $bad; if ( $cond ) { $ok++; } else { $bad++; echo "  EȘEC: $what" . ( $detail !== '' ? " — $detail" : '' ) . "\n"; } }

// paginile site-ului, în ambele limbi (conținutul real, din decembrie 2026)
$id = 17000;
foreach ( $live as $slug => $p ) mk_post( $id++, $slug, $p['title'] ?? $slug, elementor_plain( $p['widget'] ), $p['widget'] );
MASE_Settings::update( [ 'log_enabled' => 0, 'api_key' => 'test' ] );
MASE_Index::rebuild();

// 1) anul universitar și data ultimei actualizări se citesc și din paginile în engleză
$meta = get_option( 'mase_page_meta', [] );
foreach ( [ 'bachelors-schedule-semester-i', 'distance-learning-schedule-semester-i', 'masters-schedule-semester-i' ] as $slug ) {
	$m = $meta[ 'https://management.ase.ro/' . $slug ] ?? [];
	check( "an universitar în $slug", ( $m['year'] ?? '' ) === '2026/2027', json_encode( $m ) );
}
$m = $meta['https://management.ase.ro/exam-schedule-semester-i'] ?? [];
check( 'data actualizării în pagina de examene (engleză)', ( $m['updated'] ?? '' ) === '2026-12-15', json_encode( $m ) );
foreach ( [
	'Last updated: December 15, 2026' => '2026-12-15', 'December 15, 2026Last updated' => '2026-12-15', 'Updated on 3 March 2027' => '2027-03-03',
	'15 December 2026 · Last updated' => '2026-12-15', 'Last update: 1st of nothing' => '', 'Ultima actualizare: 25 noiembrie 2026' => '2026-11-25', '25.11.2026 Ultima actualizare' => '2026-11-25',
] as $txt => $want ) check( "dată din „{$txt}”", MASE_Index::page_meta( $txt )['updated'] === $want, MASE_Index::page_meta( $txt )['updated'] );
check( 'Academic year 2026–2027', MASE_Index::page_meta( 'Academic year 2026–2027 – Full-time studies' )['year'] === '2026/2027' );

// 2) orarul și examenele în engleză: confirmare, documentele paginilor englezești, etichete curate
$docs = function ( array $slugs ) use ( $live ) { $o = []; foreach ( $slugs as $s ) { preg_match_all( '#https://docs\.google\.com/[^"\s<)]+#', $live[ $s ]['widget'], $mm ); $o = array_merge( $o, $mm[0] ); } return array_unique( $o ); };
$leaves = function ( array $flow ) { $o = []; $w = function ( $n ) use ( &$w, &$o ) { foreach ( $n as $x ) { if ( ! empty( $x['options'] ) ) $w( $x['options'] ); else $o[] = $x; } }; $w( $flow ); return $o; };
$labels = function ( array $flow ) { $o = []; $w = function ( $n ) use ( &$w, &$o ) { foreach ( $n as $x ) { $o[] = $x['label']; if ( ! empty( $x['options'] ) ) $w( $x['options'] ); } }; $w( $flow ); return $o; };
$cases = [
	[ 'en', 'timetable', 'Timetable', 33, [ 'bachelors-schedule-semester-i', 'distance-learning-schedule-semester-i', 'masters-schedule-semester-i' ], '✅ The timetable for semester I, academic year 2026/2027, is published on the site.' ],
	[ 'en', 'exams', 'Exam schedule', 7, [ 'exam-schedule-semester-i' ], '✅ The exam schedule for semester I, academic year 2026/2027, is published on the site (last updated: 15 December 2026).' ],
	[ 'ro', 'orar', 'Orar', 33, [ 'orar-licenta-semestrul-i', 'orar-id-semestrul-i', 'orar-masterat-semestrul-1' ], '✅ Orarul pentru semestrul I, anul universitar 2026/2027, este publicat pe site.' ],
	[ 'ro', 'examene', 'Programarea examenelor', 7, [ 'programarea-examenelor-semestrul-1' ], '✅ Programarea examenelor pentru semestrul I, anul universitar 2026/2027, este publicată pe site (ultima actualizare: 25 noiembrie 2026).' ],
];
foreach ( $cases as [ $lang, $q, $title, $n, $slugs, $start ] ) {
	$a = MASE_Settings::match_quick_answer( $q, $lang );
	check( "[$lang] „{$q}” are răspuns rapid", (bool) $a && $a['title'] === $title, $a['title'] ?? 'niciunul' );
	if ( ! $a ) continue;
	$lv = $leaves( $a['flow'] ?? [] ); $site = $docs( $slugs ); $on = 0;
	foreach ( $lv as $l ) { preg_match( '#https://docs\.google\.com/[^\s)]+#', $l['answer'], $mm ); if ( $mm && in_array( $mm[0], $site, true ) ) $on++; }
	check( "[$lang] „{$q}”: $n documente, toate de pe paginile în limba respectivă", count( $lv ) === $n && $on === $n, count( $lv ) . " documente, $on de pe site" );
	check( "[$lang] „{$q}”: începe cu confirmarea", strpos( $a['answer'], $start ) === 0, mb_substr( $a['answer'], 0, 170 ) );
	$glued = array_filter( $labels( $a['flow'] ), fn( $l ) => preg_match( '/(Year|Years|Anul) [\dI–\-]+[A-Z][a-z]|Google Doc|opens in|se deschide/u', $l ) );
	check( "[$lang] „{$q}”: etichete curate pe butoane", ! $glued, implode( ' | ', $glued ) );
	if ( $lang === 'en' ) check( "[en] „{$q}”: fără text în română", ! preg_match( '/Anul|Seria|Licență|Masterat|Orar|publicat|Alege/u', $a['answer'] . ' ' . implode( ' ', $labels( $a['flow'] ) ) ), implode( ' | ', array_slice( $labels( $a['flow'] ), 0, 8 ) ) );
}
$a = MASE_Settings::match_quick_answer( 'timetable', 'en' );
check( 'primul pas în engleză: programele', array_column( $a['flow'], 'label' ) === [ "Bachelor's full-time", "Bachelor's distance learning", "Master's" ], implode( ' | ', array_column( $a['flow'], 'label' ) ) );
check( 'al doilea pas în engleză: anii', array_column( $a['flow'][0]['options'], 'label' ) === [ 'Year 1', 'Year 2', 'Year 3' ], implode( ' | ', array_column( $a['flow'][0]['options'], 'label' ) ) );

// 3) limba răspunsului: cea în care scrie vizitatorul; dacă nu reiese din mesaj, limba paginii
foreach ( [
	[ 'Where can I find the timetable?', 'ro', 'en' ], [ 'Unde găsesc orarul?', 'en', 'ro' ], [ 'unde gasesc orarul', 'en', 'ro' ], [ 'timetable', 'ro', 'en' ], [ 'orar', 'en', 'ro' ],
	[ 'hello', 'ro', 'en' ], [ 'salut', 'en', 'ro' ], [ 'erasmus', 'en', 'en' ], [ 'erasmus', 'ro', 'ro' ], [ 'phd', 'en', 'en' ], [ 'contact', 'ro', 'ro' ], [ 'contact', 'en', 'en' ],
	[ 'How do I apply for a scholarship?', 'ro', 'en' ], [ 'cand se dau bursele', 'en', 'ro' ], [ 'i-am trimis cererea la secretariat', 'en', 'ro' ], [ 'What are the tuition fees?', 'ro', 'en' ],
	[ 'secretariat opening hours', 'ro', 'en' ], [ 'program secretariat', 'en', 'ro' ], [ 'secretariat', 'ro', 'ro' ], [ 'secretariat', 'en', 'en' ], [ 'the dean', 'ro', 'en' ], [ 'adresa facultatii', 'en', 'ro' ], [ 'office hours', 'ro', 'en' ], [ 'burse', 'en', 'ro' ], [ 'scholarships', 'ro', 'en' ], [ 'cazare camin', 'en', 'ro' ], [ 'Can I get a student certificate?', 'ro', 'en' ], [ 'vreau o adeverinta', 'en', 'ro' ], [ '2026', 'en', 'en' ], [ '2026', 'ro', 'ro' ],
] as [ $msg, $page, $want ] ) check( "limba pentru „{$msg}” pe pagină $page", MASE_Settings::detect_lang( $msg, $page ) === $want, MASE_Settings::detect_lang( $msg, $page ) );

// 4) întrebări în engleză -> subiectul potrivit
foreach ( [
	'Where can I find the timetable?' => 'Timetable', 'When are the exams scheduled?' => 'Exam schedule', 'exam schedule' => 'Exam schedule', 'How do I apply for admission?' => 'Admission',
	'What study programmes does the faculty offer?' => 'Study programmes', "master's admission" => "Master's admission", 'How do I apply for a master?' => "Master's admission", 'bachelor admission' => "Bachelor's admission",
	'secretariat opening hours' => 'Secretariat', 'who is the dean' => 'Faculty leadership', 'scholarships' => 'Scholarships', 'tuition fees' => 'Fees', 'student accommodation' => 'Accommodation',
	'internship' => 'Internships', 'erasmus' => 'Erasmus and mobility', 'phd' => 'Doctorate', 'thesis guide' => "Bachelor's thesis and dissertation", 'diploma supplement' => 'Study documents and diplomas',
	'student certificate' => 'Student certificates', 'language certificate' => "Master's admission", 'my grades' => 'Personal page, grades and academic record', 'winter holiday' => 'Structure of the academic year and holidays',
	'What can you help me with?' => 'About MASE', 'hello' => 'Greetings and thanks', 'thank you' => 'Greetings and thanks', 'What events and announcements does the faculty have?' => 'Announcements and events',
	'where is the faculty' => 'Contact and address', 'application form for transfer' => 'Applications and forms', 'jobs after graduation' => 'Career and employment',
] as $q => $title ) { $a = MASE_Settings::match_quick_answer( $q, 'en' ); check( "[en] „{$q}” -> $title", $a && $a['title'] === $title, $a['title'] ?? 'niciun răspuns rapid' ); }
// cheile foarte scurte se potrivesc doar ca un cuvânt întreg
check( '„history department” nu este un salut', ( MASE_Settings::match_quick_answer( 'history department', 'en' )['title'] ?? '' ) !== 'Greetings and thanks' );
check( '„hi” este un salut', ( MASE_Settings::match_quick_answer( 'hi', 'en' )['title'] ?? '' ) === 'Greetings and thanks' );
check( '„pasaport” nu este un salut', ( MASE_Settings::match_quick_answer( 'pasaport', 'ro' )['title'] ?? '' ) !== 'Salut și mulțumiri' );
check( '„pa” este un salut', ( MASE_Settings::match_quick_answer( 'pa', 'ro' )['title'] ?? '' ) === 'Salut și mulțumiri' );
// subiectele (butoanele) implicite ale ferestrei primesc răspuns rapid, fără cost, în limba lor
foreach ( [ 'ro', 'en' ] as $l ) foreach ( MASE_Settings::topics( $l ) as $t ) { $a = MASE_Settings::match_quick_answer( $t['q'], MASE_Settings::detect_lang( $t['q'], $l ) ); check( "[$l] subiectul „{$t['label']}” are răspuns rapid în limba lui", (bool) $a && MASE_Settings::detect_lang( $t['q'], $l ) === $l, $t['q'] ); }

// 5) aceleași subiecte în ambele limbi, fiecare cu chei și răspuns
$ro = MASE_Settings::quick_answers( 'ro' ); $en = MASE_Settings::quick_answers( 'en' );
check( 'același număr de subiecte în română și în engleză', count( $ro ) === count( $en ) && count( $en ) >= 30, count( $ro ) . ' / ' . count( $en ) );
foreach ( $en as $q ) {
	check( "[en] „{$q['title']}” are chei și răspuns", $q['keys'] && ( $q['answer'] !== '' || $q['flow'] ) );
	check( "[en] „{$q['title']}” nu conține text în română", ! preg_match( '/\b(și|sau|pentru|este|sunt|către|anul universitar)\b/u', $q['answer'] ), mb_substr( $q['answer'], 0, 90 ) );
}

// 6) textele ferestrei
$u = MASE_Settings::ui( 'en' ); $r = MASE_Settings::ui( 'ro' );
check( 'fereastra în engleză', $u['lang'] === 'en' && strpos( $u['greeting'], 'Hello' ) !== false && $u['topics'][1]['label'] === 'Timetable' && $u['placeholder'] === 'Type a message...' && strpos( $u['launcherText'], 'How can I help' ) !== false, json_encode( $u, JSON_UNESCAPED_UNICODE ) );
check( 'fereastra în română rămâne neschimbată', $r['lang'] === 'ro' && strpos( $r['greeting'], 'Bună' ) !== false && $r['topics'][1]['label'] === 'Orar' && $r['placeholder'] === 'Scrie un mesaj...' );
check( 'data în română / engleză', MASE_Settings::date_text( '2026-12-15', 'ro' ) === '15 decembrie 2026' && MASE_Settings::date_text( '2026-12-15', 'en' ) === '15 December 2026' && MASE_Settings::date_text( '', 'ro' ) === '' );

// 7) cererea de chat, cap-coadă (răspunsuri rapide, fără apel la model)
$ask = function ( string $msg, ?string $lang ) { $req = new WP_REST_Request( 'POST', '/mase/v1/chat' ); $req->set_param( 'messages', [ [ 'role' => 'user', 'content' => $msg ] ] ); if ( $lang !== null ) $req->set_param( 'lang', $lang );
	$r = MASE_Chat::handle( $req ); return $r instanceof WP_REST_Response ? (array) $r->data : $r; };
$r = $ask( 'timetable', 'en' );   check( 'chat: pagină în engleză, „timetable”', ( $r['lang'] ?? '' ) === 'en' && strpos( $r['answer'] ?? '', '✅ The timetable' ) === 0 && count( $r['flow'] ?? [] ) === 3, json_encode( array_diff_key( $r, [ 'flow' => 1 ] ), JSON_UNESCAPED_UNICODE ) );
$r = $ask( 'Where can I find the timetable for the first semester?', 'ro' ); check( 'chat: pagină în română, întrebare în engleză', ( $r['lang'] ?? '' ) === 'en' && strpos( $r['answer'] ?? '', '✅ The timetable' ) === 0, mb_substr( $r['answer'] ?? json_encode( $r ), 0, 90 ) );
$r = $ask( 'orar', 'en' );        check( 'chat: pagină în engleză, întrebare în română', ( $r['lang'] ?? '' ) === 'ro' && strpos( $r['answer'] ?? '', '✅ Orarul' ) === 0, mb_substr( $r['answer'] ?? json_encode( $r ), 0, 90 ) );
$r = $ask( 'orar', null );        check( 'chat: fără limbă trimisă (versiune veche a ferestrei)', ( $r['lang'] ?? '' ) === 'ro' && strpos( $r['answer'] ?? '', '✅ Orarul' ) === 0 );
$r = $ask( '', 'en' );            check( 'chat: mesaj de eroare în engleză', ( $r['error'] ?? '' ) === 'Invalid conversation format.', json_encode( $r, JSON_UNESCAPED_UNICODE ) );
$r = $ask( '', 'ro' );            check( 'chat: mesaj de eroare în română', ( $r['error'] ?? '' ) === 'Format invalid al conversației.' );

// 8) engleza oprită din setări: totul rămâne în română
MASE_Settings::update( [ 'english' => 0 ] );
check( 'engleză oprită: fereastra în română', MASE_Settings::ui( 'en' )['lang'] === 'ro' && strpos( MASE_Settings::ui( 'en' )['greeting'], 'Bună' ) !== false );
$r = $ask( 'timetable', 'en' );   check( 'engleză oprită: răspuns în română', ( $r['lang'] ?? '' ) === 'ro' && strpos( $r['answer'] ?? '', '✅ Orarul' ) === 0, mb_substr( $r['answer'] ?? json_encode( $r ), 0, 90 ) );
MASE_Settings::update( [ 'english' => 1 ] );

// 9) documente vechi pe pagina în engleză -> avertisment în engleză, cu anul corect
set_widget( 17005, str_replace( '2026/2027', '2025/2026', $live['bachelors-schedule-semester-i']['widget'] ) );
$GLOBALS['__posts'][17005]->post_content = elementor_plain( str_replace( '2026/2027', '2025/2026', $live['bachelors-schedule-semester-i']['widget'] ) );
check( 'pagina modificată este cea de orar în engleză', $GLOBALS['__posts'][17005]->post_name === 'bachelors-schedule-semester-i', $GLOBALS['__posts'][17005]->post_name );
MASE_Index::rebuild();
$a = MASE_Settings::match_quick_answer( 'timetable', 'en' );
check( 'orar vechi în engleză: avertisment', strpos( $a['answer'], '⚠️ **Please note:** The timetable for academic year 2026/2027 has not been published on the site yet. The timetable below is from academic year 2025/2026.' ) === 0, mb_substr( $a['answer'], 0, 200 ) );
$lv = $leaves( $a['flow'] );
check( 'orar vechi în engleză: fiecare document are nota', count( array_filter( $lv, fn( $l ) => strpos( $l['answer'], '⚠️ Document from academic year 2025/2026, not the one for 2026/2027.' ) !== false ) ) === count( $lv ) );
check( 'orarul în română nu este afectat', strpos( MASE_Settings::match_quick_answer( 'orar', 'ro' )['answer'], '✅ Orarul' ) === 0 );

echo "REZULTAT: $ok verificări reușite, $bad eșuate\n"; exit( $bad ? 1 : 0 );
