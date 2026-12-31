<?php
// Rulare: php tests/test-index.php [elementor|renderfail|alert|throw]
// Verificarea zilnică, modificări de meta, etichete, robustețe.
$dir = dirname( __DIR__ ) . '/'; $mode = $argv[1] ?? 'elementor';
require __DIR__ . '/stubs.php';
define( 'MASE_DIR', $dir ); define( 'MASE_VERSION', 'test' );
require $dir . 'includes/class-mase-settings.php'; require $dir . 'includes/class-mase-index.php';
$live = json_decode( file_get_contents( __DIR__ . '/pagini-site.json' ), true );
require __DIR__ . '/elementor-stub.php'; elementor_stub( $mode );
$ok = 0; $bad = 0; function check( $name, $cond ) { global $ok, $bad; if ( $cond ) $ok++; else { $bad++; echo "  EȘEC: $name\n"; } }
mk_post( 17255, 'orar-licenta-semestrul-i', 'Orar Licență - Semestrul I', elementor_plain( $live['orar-licenta-semestrul-i']['widget'] ), $live['orar-licenta-semestrul-i']['widget'] );
mk_post( 17316, 'orar-id-semestrul-i', 'Orar ID - Semestrul I', '', $live['orar-id-semestrul-i']['widget'] ); // post_content gol
mk_post( 17300, 'orar-masterat-semestrul-1', 'Orar Masterat - Semestrul I', elementor_plain( $live['orar-masterat-semestrul-1']['widget'] ), $live['orar-masterat-semestrul-1']['widget'] );
mk_post( 17395, 'programarea-examenelor-semestrul-1', 'Programarea Examenelor', elementor_plain( $live['programarea-examenelor-semestrul-1']['widget'] ), $live['programarea-examenelor-semestrul-1']['widget'] );
for ( $i = 1; $i <= 40; $i++ ) mk_post( 600 + $i, "pagina-$i", "Pagina $i", "<h2>Subiectul $i</h2><p>" . str_repeat( "Informații despre subiectul numărul $i pentru studenții facultății. ", 5 ) . '</p>', null, $i % 2 ? 'page' : 'post' );
$db = $GLOBALS['wpdb'];

// 1) prima verificare: totul intră în index
$c1 = MASE_Index::daily_check(); check( 'prima verificare indexează toate paginile', $c1 === 44 );
$w = $db->writes; $c2 = MASE_Index::daily_check(); check( 'a doua verificare nu rescrie nimic', $c2 === 0 && $db->writes === $w );
check( 'copie text la zi => se folosește post_content', ( MASE_Index::extract_text( get_post( 17255 ) ) !== '' ) && MASE_Index::$last_source === 'content' );
MASE_Index::extract_text( get_post( 17316 ) ); check( 'post_content gol => pagina redată sau date Elementor', MASE_Index::$last_source === ( $mode === 'elementor' ? 'render' : 'elementor' ) );

// 2) secretariatul schimbă un document direct în datele Elementor (fără salvare din editor)
$new = str_replace( '2PACX-1vRk8FwVP43j_hRbNlRUloNT2rRDbxzzhXnKAFJ2eORhJsO_drt3C5Gd39N3DyGFjg', 'DOCUMENT-NOU-SERIA-A', $live['orar-licenta-semestrul-i']['widget'], $cnt );
check( 'link de test găsit', $cnt === 1 );
set_widget( 17255, $new );
MASE_Index::on_meta_change( 1, 17255, '_elementor_data' ); MASE_Index::flush_meta_queue();
$fl = json_encode( get_option( 'mase_auto_flows' ) ); check( 'un singur link schimbat în date ajunge în pașii de orar imediat', strpos( $fl, 'DOCUMENT-NOU-SERIA-A' ) !== false );
check( 'după modificare se cere verificarea într-o cerere separată', (int) get_option( 'mase_check_due' ) > 0 && isset( $GLOBALS['__cron']['mase_daily_check:single'] ) );
// doar o dată schimbată în pagină (fără niciun link nou)
$dt = str_replace( '25 noiembrie 2026', '7 decembrie 2026', $live['programarea-examenelor-semestrul-1']['widget'], $cnt2 ); check( 'data de test găsită', $cnt2 === 1 );
set_widget( 17395, $dt ); MASE_Index::on_meta_change( 2, 17395, '_elementor_data' ); MASE_Index::flush_meta_queue();
check( 'doar data schimbată => ultima actualizare nouă', ( get_option( 'mase_page_meta' )['https://management.ase.ro/programarea-examenelor-semestrul-1']['updated'] ?? '' ) === '2026-12-07' );
// 3) schimbare majoră fără niciun hook (scriere directă în baza de date): o prinde verificarea zilnică
$big = str_replace( [ 'pubhtml', '2026/2027' ], [ 'pubhtml?v=2', '2026/2027' ], $live['orar-masterat-semestrul-1']['widget'] );
set_widget( 17300, $big ); $c3 = MASE_Index::daily_check();
check( 'verificarea zilnică prinde modificarea fără hook', $c3 >= 1 && $c3 <= 2 && substr_count( json_encode( get_option( 'mase_auto_flows' ) ), 'pubhtml?v=2' ) >= 10 );
// 4) pagină trecută în ciornă / ștearsă
$GLOBALS['__posts'][601]->post_status = 'draft'; MASE_Index::on_save_post( 601, $GLOBALS['__posts'][601] );
check( 'ciorna iese din index', ! in_array( 601, array_column( $db->rows, 'post_id' ), true ) && ! isset( get_option( 'mase_content_hashes' )[601] ) );
MASE_Index::on_delete_post( 602 ); check( 'pagina ștearsă iese din index', ! in_array( 602, array_column( $db->rows, 'post_id' ), true ) );
// 5) date Elementor corupte / neașteptate nu produc erori
$GLOBALS['__meta'][603]['_elementor_data'] = '{corupt'; $GLOBALS['__meta'][604]['_elementor_data'] = '"text"'; $GLOBALS['__meta'][605]['_elementor_data'] = [ 'array' ]; $GLOBALS['__meta'][606]['_elementor_data'] = '[]';
foreach ( [ 603, 604, 605, 606 ] as $id ) { $GLOBALS['__meta'][ $id ]['_elementor_edit_mode'] = 'builder'; $t = MASE_Index::extract_text( get_post( $id ), true ); check( "date corupte $id ($mode) => text din pagină", strpos( $t, 'Subiectul' ) !== false ); }
MASE_Index::on_meta_change( 1, 0, '_elementor_data' ); MASE_Index::on_meta_change( 1, 603, '_alt_meta' ); MASE_Index::on_save_post( 999999 ); MASE_Index::on_delete_post( 999999 ); check( 'apeluri cu ID-uri inexistente', true );
// 6) data „Ultima actualizare” în ambele forme + an
$pm = fn( $t ) => MASE_Index::page_meta( $t );
check( 'dată după etichetă', $pm( 'Ultima actualizare: 15 ianuarie 2027' )['updated'] === '2027-01-15' );
check( 'dată înaintea etichetei', $pm( "Semestrul I Sesiune\nAn universitar\n25 noiembrie 2026 Ultima actualizare" )['updated'] === '2026-11-25' );
check( 'dată lipită de etichetă', $pm( '25 noiembrie 2026Ultima actualizare' )['updated'] === '2026-11-25' );
check( 'dată numerică', $pm( 'Actualizat la 03.02.2027' )['updated'] === '2027-02-03' );
check( 'fără dată', $pm( 'Programarea examenelor' )['updated'] === '' && $pm( 'Programarea examenelor' )['year'] === '' );
check( 'an universitar', $pm( 'Anul universitar 2026/2027 - Învățământ la Distanță' )['year'] === '2026/2027' );
check( 'cifre întâmplătoare nu sunt dată', $pm( 'Sala 2026 Ultima actualizare' )['updated'] === '' );
// 7) etichetele butoanelor nu sunt lipite („Anul IManagement”)
foreach ( [ 'orar', 'examene' ] as $q ) { $a = MASE_Settings::match_quick_answer( $q ); $glued = 0; $walk = function ( $n ) use ( &$walk, &$glued ) { foreach ( $n as $x ) { if ( preg_match( '/Anul I+[A-Z][a-z]/u', $x['label'] ) ) $glued++; if ( ! empty( $x['options'] ) ) $walk( $x['options'] ); } }; $walk( $a['flow'] ); check( "etichete curate la $q", $glued === 0 ); }
echo "REZULTAT: $ok verificări reușite, $bad eșuate\n"; exit( $bad ? 1 : 0 );
