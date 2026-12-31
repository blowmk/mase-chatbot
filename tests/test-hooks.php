<?php
// Rulare: php tests/test-hooks.php [elementor|renderfail|throw|none]
// Încarcă modulul întreg, ca WordPress, și declanșează toate hook-urile: niciun callback lipsă, nicio eroare la salvare.
$dir = dirname( __DIR__ ) . '/';
require __DIR__ . '/stubs.php';
function is_front_page() { return false; } function is_home() { return false; } function wp_enqueue_style( ...$a ) {} function wp_add_inline_style( ...$a ) {} function wp_enqueue_script( ...$a ) {}
function wp_localize_script( $h, $name, $data ) { $GLOBALS['__cfg'] = $data; } function get_locale() { return 'en_US'; } function pll_current_language( $f = 'slug' ) { return $GLOBALS['__pll'] ?? false; }
 function fastcgi_finish_request_stub() {}
$live = json_decode( file_get_contents( __DIR__ . '/pagini-site.json' ), true );
require __DIR__ . '/elementor-stub.php'; elementor_stub( $argv[1] ?? 'elementor' );
require $dir . 'mase-chatbot.php';
$bad = 0; $n = 0;
foreach ( $GLOBALS['__actions'] as $hook => $list ) foreach ( $list as $l ) { $n++; if ( ! is_callable( $l[0] ) ) { $bad++; echo "CALLBACK LIPSĂ pe $hook: " . json_encode( $l[0] ) . "\n"; } }
echo "hook-uri înregistrate: $n, callback-uri lipsă: $bad\n";
foreach ( [ 'save_post', 'deleted_post', 'updated_post_meta', 'added_post_meta', 'mase_daily_check', 'mase_daily_reindex' ] as $h ) echo "  $h: " . count( $GLOBALS['__actions'][ $h ] ?? [] ) . " callback-uri\n";
mk_post( 17255, 'orar-licenta-semestrul-i', 'Orar Licență - Semestrul I', '<h1>Orar</h1><p>Anul universitar 2024/2025. ' . str_repeat( 'Orarul vechi al cursurilor și seminariilor. ', 8 ) . '</p><h2>Anul I</h2><a href="https://docs.google.com/spreadsheets/d/e/VECHI/pubhtml">Seria A</a>', $live['orar-licenta-semestrul-i']['widget'] );
mk_post( 700, 'anunt', 'Anunț', '<p>' . str_repeat( 'Un anunț oarecare pentru studenți. ', 6 ) . '</p>', null, 'post' );
do_action( 'init' );
echo 'după init: verificare programată=' . ( isset( $GLOBALS['__cron']['mase_daily_check'] ) ? 'da' : 'nu' ) . ', verificare imediată=' . ( isset( $GLOBALS['__cron']['mase_daily_check:single'] ) ? 'da' : 'nu' ) . "\n";
// salvarea unei pagini oarecare (testul cerut de IT după 1.3.3)
do_action( 'save_post', 700, get_post( 700 ), true ); echo "save_post anunț: OK\n";
do_action( 'save_post', 17255, get_post( 17255 ), true ); echo "save_post pagină Elementor: OK\n";
do_action( 'save_post', 424242, null, false ); echo "save_post ID inexistent: OK\n";
do_action( 'updated_post_meta', 5, 17255, '_elementor_data', 'x' ); do_action( 'added_post_meta', 6, 700, '_edit_lock', 'x' ); do_action( 'shutdown' ); echo "modificare meta + shutdown: OK\n";
do_action( 'deleted_post', 700 ); echo "deleted_post: OK\n";
$GLOBALS['__transients'] = []; do_action( 'mase_daily_check' ); echo 'mase_daily_check: OK, ultima verificare=' . json_encode( get_option( 'mase_last_check' ) ) . "\n";
do_action( 'mase_daily_reindex' ); echo 'mase_daily_reindex: OK, ultima indexare=' . get_option( 'mase_last_index' ) . "\n";
// rezerva fără WP-Cron: verificarea este scadentă după 26 de ore
$GLOBALS['__transients'] = []; $GLOBALS['__opt']['mase_last_check']['time'] = date( 'Y-m-d H:i:s', time() - 30 * 3600 ); $GLOBALS['__opt']['mase_last_index'] = date( 'Y-m-d H:i:s', time() - 3600 );
$before = count( $GLOBALS['__actions']['shutdown'] ?? [] ); do_action( 'template_redirect' ); $after = count( $GLOBALS['__actions']['shutdown'] ?? [] );
echo 'rezervă la vizită (verificare veche de 30h): ' . ( $after > $before ? 'programată' : 'NEPROGRAMATĂ' ) . "\n"; do_action( 'shutdown' );
$GLOBALS['__transients'] = []; $before = count( $GLOBALS['__actions']['shutdown'] ); do_action( 'template_redirect' ); echo 'rezervă la vizită (verificare recentă): ' . ( count( $GLOBALS['__actions']['shutdown'] ) > $before ? 'PROGRAMATĂ INUTIL' : 'nu rulează' ) . "\n";
$a = MASE_Settings::match_quick_answer( 'orar' ); echo 'răspuns orar: ' . mb_substr( $a['answer'], 0, 90 ) . "\n";
// fereastra: în engleză doar pe paginile pe care Polylang le dă ca fiind în engleză (WordPress însuși rulează în engleză pe site)
$cfg = function ( $pll ) { $GLOBALS['__pll'] = $pll; $GLOBALS['__cfg'] = null; do_action( 'wp_enqueue_scripts' ); return $GLOBALS['__cfg'] ?? []; };
$c_ro = $cfg( 'ro' ); $c_en = $cfg( 'en' ); $c_none = $cfg( false );
$ui_ok = ( $c_ro['lang'] ?? '' ) === 'ro' && strpos( $c_ro['greeting'] ?? '', 'Bună' ) !== false && ( $c_en['lang'] ?? '' ) === 'en' && strpos( $c_en['greeting'] ?? '', 'Hello' ) !== false
	&& ( $c_en['topics'][1]['label'] ?? '' ) === 'Timetable' && ( $c_none['lang'] ?? '' ) === 'ro' && ( $c_en['endpoint'] ?? '' ) === ( $c_ro['endpoint'] ?? 'x' );
echo 'fereastra pe limbi: ' . ( $ui_ok ? 'OK' : 'GREȘIT ' . json_encode( [ $c_ro['lang'] ?? null, $c_en['lang'] ?? null, $c_none['lang'] ?? null ] ) ) . "\n";
// actualizarea automată: doar pentru MASE, doar cu depozit setat și opțiunea bifată
$item = (object) [ 'plugin' => 'mase-chatbot/mase-chatbot.php' ]; $other = (object) [ 'plugin' => 'elementor/elementor.php' ];
$r = [ MASE_Updater::auto_update( false, $item ), MASE_Updater::auto_update( false, $other ), MASE_Updater::auto_update( null, 'x' ) ];
MASE_Settings::update( [ 'update_repo' => 'owner/mase-chatbot' ] ); $r[] = MASE_Updater::auto_update( false, $item ); $r[] = MASE_Updater::auto_update( false, $other );
MASE_Settings::update( [ 'auto_update' => 0 ] ); $r[] = MASE_Updater::auto_update( false, $item );
$auto_ok = $r === [ false, false, null, true, false, false ]; echo 'actualizare automată: ' . ( $auto_ok ? 'OK' : 'GREȘIT ' . json_encode( $r ) ) . "\n";
$good = $bad === 0 && $auto_ok && $ui_ok && strpos( $a['answer'], ( $argv[1] ?? 'elementor' ) === 'none' ? '⚠️' : '✅' ) === 0;
echo $good ? "FĂRĂ ERORI\n" : "EȘEC\n"; exit( $good ? 0 : 1 );
