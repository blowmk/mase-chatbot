<?php
// Rulare: php tests/test-orar.php [elementor|renderfail]
// Scenariul de pe site (decembrie 2026): post_content vechi (2024/2025), conținutul nou doar în datele Elementor (widget HTML).
$dir = dirname( __DIR__ ) . '/'; $mode = $argv[1] ?? 'elementor';
require __DIR__ . '/stubs.php';
define( 'MASE_DIR', $dir ); define( 'MASE_VERSION', 'test' );
require $dir . 'includes/class-mase-settings.php'; require $dir . 'includes/class-mase-index.php';
$live = json_decode( file_get_contents( __DIR__ . '/pagini-site.json' ), true );
require __DIR__ . '/elementor-stub.php'; elementor_stub( $mode );
$old = function ( $title, $year, $groups ) { $h = "<h1>$title</h1><p>Anul universitar $year - Forma de învățământ cu frecvență. Orarul cursurilor și seminariilor pentru studenții facultății, pe ani de studiu și pe serii, în format Google Sheets.</p>";
	foreach ( [ 'Anul I', 'Anul II', 'Anul III' ] as $y ) { $h .= "<h2>$y</h2><ul>"; foreach ( $groups as $g ) $h .= '<li><a href="https://docs.google.com/spreadsheets/u/1/d/e/OLD-' . md5( $title . $y . $g ) . '/pubhtml">' . $g . '</a></li>'; $h .= '</ul>'; } return $h; };
mk_post( 17255, 'orar-licenta-semestrul-i', 'Orar Licență - Semestrul I', $old( 'Orar Licență - Semestrul I', '2024/2025', [ 'Seria A', 'Seria B', 'Seria C', 'Seria D', 'Seria Engleză' ] ), $live['orar-licenta-semestrul-i']['widget'] );
mk_post( 17316, 'orar-id-semestrul-i', 'Orar ID - Semestrul I', $old( 'Orar ID - Semestrul I', '2024/2025', [ 'Grupa 165', 'Grupa 166', 'Grupa 167', 'Grupa 168', 'Grupa 169' ] ), $live['orar-id-semestrul-i']['widget'] );
mk_post( 17300, 'orar-masterat-semestrul-1', 'Orar Masterat - Semestrul I', $old( 'Orar Masterat - Semestrul I', '2024/2025', [ 'Managementul afacerilor', 'Managementul proiectelor' ] ), $live['orar-masterat-semestrul-1']['widget'] );
// pagina de examene: salvată din editorul Elementor, deci copia text este la zi
mk_post( 17395, 'programarea-examenelor-semestrul-1', 'Programarea Examenelor', elementor_plain( $live['programarea-examenelor-semestrul-1']['widget'] ), $live['programarea-examenelor-semestrul-1']['widget'] );
mk_post( 12727, 'program-orar', 'Program Orar', elementor_plain( $live['program-orar']['widget'] ), $live['program-orar']['widget'] );
mk_post( 500, 'contact', 'Contact', '<h2>Secretariat</h2><p>' . str_repeat( 'Programul cu publicul al secretariatului este de luni până joi, între orele 11 și 13. ', 4 ) . '</p>' );
$n = MASE_Index::rebuild();
$src = []; foreach ( get_option( 'mase_page_meta', [] ) as $u => $m ) $src[ basename( $u ) ] = ( $m['year'] ?: '-' ) . ' ' . ( $m['updated'] ?: '-' ) . ' ' . ( $m['src'] ?? 'n/a' ) . ' => ' . MASE_Index::page_status( $m );
echo "pagini indexate: $n\n"; foreach ( $src as $k => $v ) if ( preg_match( '/orar|examen/', $k ) ) echo "  meta $k: $v\n";
$flows = get_option( 'mase_auto_flows', [] ); foreach ( $flows as $u => $pp ) if ( $pp ) echo '  pași ' . basename( $u ) . ': ' . count( $pp ) . "\n";
$site = []; foreach ( $live as $k => $v ) { preg_match_all( '#https://docs\.google\.com/[^"\s<)]+#', $v['widget'], $m ); $site = array_merge( $site, $m[0] ); }
$fail = 0;
foreach ( [ 'orar', 'a fost publicat orarul pentru semestrul 1?', 'examene', 'sunt programate examenele?' ] as $q ) {
	$a = MASE_Settings::match_quick_answer( $q ); if ( ! $a ) { echo "== $q: FĂRĂ RĂSPUNS RAPID\n"; $fail++; continue; }
	$leaves = []; $walk = function ( $nodes ) use ( &$walk, &$leaves ) { foreach ( $nodes as $nd ) { if ( ! empty( $nd['options'] ) ) $walk( $nd['options'] ); else $leaves[] = $nd['answer']; } }; $walk( $a['flow'] ?? [] );
	$on = 0; $warn = 0; foreach ( $leaves as $l ) { preg_match( '#https://docs\.google\.com/[^\s)]+#', $l, $m ); if ( $m && in_array( $m[0], $site, true ) ) $on++; if ( strpos( $l, '⚠️' ) !== false ) $warn++; }
	$want = $a['title'] === 'Orar' ? 33 : 7;
	if ( ( $a['period']['status'] ?? '' ) !== 'ok' || count( $leaves ) !== $want || $on !== $want || $warn !== 0 || strpos( $a['answer'], '✅' ) !== 0 ) $fail++;
	echo "== $q [{$a['title']}] status=" . ( $a['period']['status'] ?? '-' ) . ' | documente: ' . count( $leaves ) . " | existente pe site: $on | cu avertisment: $warn\n   " . str_replace( "\n", "\n   ", mb_substr( $a['answer'], 0, 330 ) ) . "\n";
}
if ( $mode !== 'none' ) echo 'redări Elementor: ' . \Elementor\Plugin::$instance->frontend->calls . "\n";
echo $fail ? "EȘEC: $fail răspunsuri greșite\n" : "OK\n"; exit( $fail ? 1 : 0 );
