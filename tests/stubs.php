<?php
// Stub-uri minime de WordPress pentru testarea modulului MASE în afara unui site real.
error_reporting( E_ALL );
define( 'ABSPATH', '/tmp/' );
define( 'DAY_IN_SECONDS', 86400 ); define( 'WEEK_IN_SECONDS', 604800 ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'MINUTE_IN_SECONDS', 60 );
define( 'ARRAY_A', 'ARRAY_A' );
$GLOBALS['__opt'] = []; $GLOBALS['__posts'] = []; $GLOBALS['__meta'] = []; $GLOBALS['__actions'] = []; $GLOBALS['__now'] = strtotime( '2026-12-09 12:00:00' );
$GLOBALS['__urls'] = []; $GLOBALS['__transients'] = []; $GLOBALS['__cron'] = [];
class WP_Post { public $ID; public $post_content = ''; public $post_title = ''; public $post_type = 'page'; public $post_status = 'publish'; public $post_name = '';
	function __construct( $a = [] ) { foreach ( $a as $k => $v ) $this->$k = $v; } }
class WP_REST_Request { private $p = []; function __construct( $m = 'POST', $r = '' ) {} function set_param( $k, $v ) { $this->p[ $k ] = $v; } function get_param( $k ) { return $this->p[ $k ] ?? null; } }
class WP_REST_Response { public $data; public $status; function __construct( $d = null, $s = 200 ) { $this->data = $d; $this->status = $s; } }
class WP_Query { public $posts = []; function __construct( $args ) {
	$ids = []; foreach ( $GLOBALS['__posts'] as $p ) if ( $p->post_status === 'publish' && in_array( $p->post_type, (array) $args['post_type'], true ) && ! in_array( $p->ID, $args['post__not_in'] ?? [], true ) ) $ids[] = $p->ID;
	$this->posts = array_slice( $ids, ( ( $args['paged'] ?? 1 ) - 1 ) * 100, 100 ); } }
class FakeDB { public $prefix = 'wp_'; public $rows = []; public $writes = 0;
	function get_charset_collate() { return ''; }
	function query( $sql ) { if ( preg_match( '/DELETE FROM \S+ WHERE post_id NOT IN \(([\d,]+)\)/', $sql, $m ) ) { $keep = array_map( 'intval', explode( ',', $m[1] ) ); $this->rows = array_values( array_filter( $this->rows, fn( $r ) => in_array( $r['post_id'], $keep, true ) ) ); } elseif ( preg_match( '/^DELETE FROM \S+$/', trim( $sql ) ) ) $this->rows = []; return true; }
	function delete( $t, $where ) { $this->rows = array_values( array_filter( $this->rows, fn( $r ) => $r['post_id'] !== (int) $where['post_id'] ) ); return true; }
	function insert( $t, $row ) { $this->rows[] = $row; $this->writes++; return true; }
	function get_var( $sql ) { return strpos( $sql, 'DISTINCT' ) ? count( array_unique( array_column( $this->rows, 'post_id' ) ) ) : count( $this->rows ); }
	function prepare( $q, ...$a ) { return $q; } function get_results( $q, $o = null ) { return []; } function get_row( $q, $o = null ) { return [ 'total' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'cache_read' => 0, 'web_searches' => 0 ]; } function get_col( $q ) { return []; } }
$GLOBALS['wpdb'] = new FakeDB();
function get_option( $k, $d = false ) { return $GLOBALS['__opt'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['__opt'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['__opt'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['__transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['__transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['__transients'][ $k ] ); return true; }
function get_post( $id = null ) { if ( $id instanceof WP_Post ) return $id; return $GLOBALS['__posts'][ (int) $id ] ?? null; }
function get_post_meta( $id, $k = '', $single = false ) { return $GLOBALS['__meta'][ (int) $id ][ $k ] ?? ''; }
function get_the_title( $p ) { return get_post( $p )->post_title; }
function get_permalink( $p ) { return 'https://management.ase.ro/' . get_post( $p )->post_name . '/'; }
function url_to_postid( $url ) { $slug = basename( rtrim( parse_url( $url, PHP_URL_PATH ) ?? '', '/' ) ); foreach ( $GLOBALS['__posts'] as $p ) if ( $p->post_name === $slug ) return $p->ID; return 0; }
function wp_is_post_revision( $id ) { return false; } function wp_is_post_autosave( $id ) { return false; }
function clean_post_cache( $id ) {}
function wp_strip_all_tags( $s, $rb = false ) { $s = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $s ); return trim( strip_tags( $s ) ); }
function strip_shortcodes( $s ) { return preg_replace( '/\[[a-z_\-]+[^\]]*\]/i', '', $s ); }
function esc_url_raw( $u ) { return $u; } function esc_url( $u ) { return $u; } function esc_html( $s ) { return htmlspecialchars( (string) $s ); } function esc_attr( $s ) { return htmlspecialchars( (string) $s ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s ); } function __( $s, $d = '' ) { return $s; }
function untrailingslashit( $s ) { return rtrim( $s, '/\\' ); } function trailingslashit( $s ) { return untrailingslashit( $s ) . '/'; }
function remove_accents( $s ) { return strtr( $s, [ 'ă'=>'a','â'=>'a','î'=>'i','ș'=>'s','ş'=>'s','ț'=>'t','ţ'=>'t','Ă'=>'A','Â'=>'A','Î'=>'I','Ș'=>'S','Ş'=>'S','Ț'=>'T','Ţ'=>'T','é'=>'e','–'=>'-' ] ); }
function current_time( $type ) { return $type === 'timestamp' ? $GLOBALS['__now'] : date( 'Y-m-d H:i:s', $GLOBALS['__now'] ); }
function wp_date( $fmt, $ts = null ) { $ts = $ts ?? $GLOBALS['__now']; return date( $fmt, $ts ); } // ca pe site: numele lunilor vin în engleză
function add_action( $h, $cb, $prio = 10, $n = 1 ) { $GLOBALS['__actions'][ $h ][] = [ $cb, $prio, $n ]; return true; }
function add_filter( $h, $cb, $prio = 10, $n = 1 ) { return add_action( $h, $cb, $prio, $n ); }
function do_action( $h, ...$args ) { $list = $GLOBALS['__actions'][ $h ] ?? []; usort( $list, fn( $a, $b ) => $a[1] <=> $b[1] ); if ( ! $args ) $args = [ '' ];
	foreach ( $list as $l ) { if ( ! is_callable( $l[0] ) ) throw new Error( "Callback invalid pe hook-ul $h" ); call_user_func_array( $l[0], array_slice( $args, 0, $l[2] ) ); } }
function apply_filters( $h, $v ) { return $v; }
function register_activation_hook( $f, $cb ) { $GLOBALS['__actions']['__activate'][] = [ $cb, 10, 0 ]; } function register_deactivation_hook( $f, $cb ) { $GLOBALS['__actions']['__deactivate'][] = [ $cb, 10, 0 ]; }
function wp_next_scheduled( $h ) { return $GLOBALS['__cron'][ $h ] ?? false; }
function wp_schedule_event( $t, $r, $h ) { $GLOBALS['__cron'][ $h ] = $t; return true; } function wp_schedule_single_event( $t, $h ) { $GLOBALS['__cron'][ $h . ':single' ] = $t; return true; }
function wp_clear_scheduled_hook( $h ) { unset( $GLOBALS['__cron'][ $h ] ); }
function plugin_dir_path( $f ) { return dirname( $f ) . '/'; } function plugin_dir_url( $f ) { return 'https://management.ase.ro/wp-content/plugins/mase-chatbot/'; } function plugin_basename( $f ) { return 'mase-chatbot/mase-chatbot.php'; }
function is_admin() { return false; } function current_user_can( $c ) { return true; } function home_url( $p = '' ) { return 'https://management.ase.ro' . $p; } function admin_url( $p = '' ) { return 'https://management.ase.ro/wp-admin/' . $p; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); } function wp_parse_args( $a, $d ) { return array_merge( $d, (array) $a ); }
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); } function get_bloginfo( $k = '' ) { return 'Facultatea de Management'; }
function rest_url( $p = '' ) { return 'https://management.ase.ro/wp-json/' . $p; } function get_post_types( $a = [], $o = 'names' ) { return [ 'page' => 'page', 'post' => 'post' ]; }
function mk_post( int $id, string $slug, string $title, string $content, ?string $widget_html = null, string $type = 'page' ) {
	$GLOBALS['__posts'][ $id ] = new WP_Post( [ 'ID' => $id, 'post_name' => $slug, 'post_title' => $title, 'post_content' => $content, 'post_type' => $type ] );
	if ( $widget_html !== null ) set_widget( $id, $widget_html );
}
function set_widget( int $id, string $widget_html ) {
	$GLOBALS['__meta'][ $id ]['_elementor_edit_mode'] = 'builder';
	$GLOBALS['__meta'][ $id ]['_elementor_data'] = json_encode( [ [ 'id' => 'c1', 'elType' => 'container', 'settings' => [], 'elements' => [ [ 'id' => 'w1', 'elType' => 'widget', 'widgetType' => 'html', 'settings' => [ 'html' => $widget_html ], 'elements' => [] ] ] ] ] );
}
/** Copia text pe care Elementor o scrie în post_content la salvarea din editor (DB::get_plain_text_from_data). */
function elementor_plain( string $h ) { $h = preg_replace( '/<\/?div[^>]*\>/i', '', $h ); $h = preg_replace( '/<\/?span[^>]*\>/i', '', $h ); $h = preg_replace( '#<script(.*?)>(.*?)</script>#is', '', $h );
	$h = preg_replace( '/<i [^>]*><\\/i[^>]*>/', '', $h ); $h = preg_replace( '/ class=".*?"/', '', $h ); return trim( preg_replace( '/(^[\r\n]*|[\r\n]+)[\s\t]*[\r\n]+/', "\n", $h ) ); }

function wp_mail( ...$a ) { $GLOBALS['__mail'][] = $a; return true; } function is_email( $e ) { return strpos( (string) $e, '@' ) !== false; }
