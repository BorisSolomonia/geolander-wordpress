<?php
/** Standalone server behavior, no live HTTP, mail, bank calls or database. */
define( 'ABSPATH', __DIR__ );
define( 'WP_CLI', true );
define( 'GLC_STANDALONE_TEST', true );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'GLC_TRUST_CF_GEO', true );
ob_start(); // endpoint cookies must be emitted before test output.
$failures = 0;
$options = $transients = $meta = $calls = [];
$settings = [ 'payment_currency' => 'USD', 'payment_provider' => '', 'prepayment_percent' => 10,
	'whatsapp_number' => '+995551330414', 'handover_window_start' => '10:00', 'handover_window_end' => '20:00',
	'handover_default_time' => '12:00', 'out_of_hours_fee' => 15, 'tbilisi_airport_each_way' => 20,
	'tbilisi_city_each_way' => 10, 'kutaisi_each_way' => 80, 'batumi_each_way' => 100 ];
function check( $yes, $label ) { if ( ! $yes ) { ++$GLOBALS['failures']; } echo ( $yes ? 'PASS ' : 'FAIL ' ) . $label . "\n"; }
class WP_Error {
	public function __construct( public $code, public $message = '', public $data = [] ) {}
	public function get_error_message() { return $this->message; }
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $s, $domain = '' ) { return $s; }
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function add_option( $key, $value, ...$rest ) { if ( array_key_exists( $key, $GLOBALS['options'] ) ) { return false; } $GLOBALS['options'][ $key ] = $value; return true; }
function update_option( $key, $value, ...$rest ) { $changed = get_option( $key ) !== $value; $GLOBALS['options'][ $key ] = $value; return $changed; }
function delete_option( $key ) { unset( $GLOBALS['options'][ $key ] ); return true; }
function set_transient( $key, $value, $ttl ) { $GLOBALS['transients'][ $key ] = $value; }
function get_transient( $key ) { return $GLOBALS['transients'][ $key ] ?? false; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_salt( $scheme ) { return 'isolated-currency-test-salt'; }
function is_ssl() { return true; }
function rest_ensure_response( $data ) { return $data; }
function get_post_stati() { return [ 'publish' => 'publish', 'draft' => 'draft' ]; }
function get_posts( $args ) { return [ 1 ]; }
function get_post_meta( $id, $key, $single = false ) { $v = $GLOBALS['meta'][ $id ][ $key ] ?? ''; return $single ? $v : ( '' === $v ? [] : [ $v ] ); }
function update_post_meta( $id, $key, $value ) { $GLOBALS['meta'][ $id ][ $key ] = $value; return true; }
function get_the_title( $id ) { return 1 === $id ? 'Test car' : 'GL-1100'; }
function get_userdata( $id ) { return false; }
function wp_insert_post( $args ) { $GLOBALS['meta'][100] = $args['meta_input']; return 100; }
function wp_update_post( $args ) { return $args['ID']; }
function add_action( ...$args ) {}
function add_filter( $name, $callback, ...$args ) { $GLOBALS['filters'][ $name ] = $callback; }
function wp_mail( ...$args ) { $GLOBALS['calls'][] = 'mail-stub'; return false; }
function current_time( ...$args ) { return gmdate( 'Y-m-d H:i:s' ); }
function sanitize_email( $value ) { return $value; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function is_email( $value ) { return str_contains( $value, '@' ); }
function get_post( $id ) { return 1 === $id ? (object) [ 'ID' => 1, 'post_type' => 'car', 'post_status' => 'publish', 'post_title' => 'Test car' ] : null; }
class WP_REST_Request extends ArrayObject {
	public function offsetGet( mixed $key ): mixed { return $this->offsetExists( $key ) ? parent::offsetGet( $key ) : null; }
	public function get_route() { return '/geolander/v1/quote'; }
}
class Currency_Test_DB {
	public $options = 'wp_options';
	public function prepare( $query, ...$args ) { return $query; }
	public function get_var( $query ) { return null; }
}
$wpdb = new Currency_Test_DB();
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES ); }
function esc_attr( $value ) { return esc_html( $value ); }
function glc_ui( $key ) { return $GLOBALS['strings'][ $key ] ?? $key; }
function wp_remote_get( $url, $args ) { $GLOBALS['calls'][] = $url; return $GLOBALS['http']; }
function wp_remote_post( ...$args ) { throw new Exception( 'A payment network call must never happen in this suite.' ); }
function wp_remote_retrieve_response_code( $r ) { return $r['status']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
class GLC_Settings { public static function get( $key, $default = null ) { return $GLOBALS['settings'][ $key ] ?? $default; } }
class GLC_Partners { public static function partner_of( $id ) { return 0; } }
$inc = __DIR__ . '/../wp-content/plugins/geolander-core/includes/';
foreach ( [ 'exchange-rates', 'countries', 'currency', 'currency-migration', 'format', 'pricing', 'rental', 'price-store', 'gateways', 'booking-email', 'booking' ] as $file ) { require $inc . 'class-glc-' . $file . '.php'; }
$strings = require __DIR__ . '/../wp-content/themes/geolander/inc/strings-en.php';
$meta[1] = [ 'glc_price_from' => 20, 'glc_pricing' => [ [ 'from' => '01-01', 'to' => '12-31', 'label' => 'Year', 'rates' => [ 'd1_2' => 20, 'd3_4' => 18, 'd5_7' => 16, 'd8_12' => 15, 'd13_18' => 14, 'd19_30' => 13, 'd31p' => 12 ] ] ] ];

// The denomination migration touches no car rates, overrides, settings or fees.
$before = GLC_Currency_Migration::snapshot();
$dry = GLC_Currency_Migration::run();
check( 'USD' === GLC_Currency::base() && 'dry-run' === $dry['mode'], 'Dry run leaves legacy prices in USD' );
$migrated = GLC_Currency_Migration::run( 'apply' );
check( ! is_wp_error( $migrated ) && 'EUR' === GLC_Currency::base() && $before === GLC_Currency_Migration::snapshot(), 'Existing $20 becomes canonical EUR 20; every stored number, rule and fee is unchanged' );
check( $migrated['pricing_sha256'] === $migrated['after_sha256'], 'Before/after pricing SHA-256 match' );
check( get_option( GLC_Currency_Migration::BACKUP )['data'] === $before, 'Pricing backup is persisted before the EUR marker' );
check( GLC_Currency_Migration::run( 'apply' )['result'] === 'already applied; no changes', 'Migration is idempotent' );
check( ! is_wp_error( GLC_Currency_Migration::run( 'rollback' ) ) && 'USD' === GLC_Currency::base(), 'Unedited prices can be rolled back without arithmetic' );
GLC_Currency_Migration::run( 'apply' );
$meta[1]['glc_price_from'] = 21;
check( is_wp_error( GLC_Currency_Migration::run( 'rollback' ) ), 'Rollback refuses to relabel prices edited since migration' );
$meta[1]['glc_price_from'] = 20;

foreach ( [ 'GE' => 'EUR', 'DE' => 'EUR', 'US' => 'USD', 'CA' => 'USD', 'BR' => 'USD', 'MX' => 'USD', 'PR' => 'USD', 'CW' => 'USD', 'GF' => 'USD', 'GL' => 'USD', 'XX' => 'EUR', 'T1' => 'EUR', '' => 'EUR' ] as $country => $currency ) {
	check( GLC_Countries::currency( $country ) === $currency, 'Country ' . ( $country ?: 'unknown' ) . ' selects ' . $currency );
}
$_SERVER['HTTP_CF_IPCOUNTRY'] = 'US';
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
check( 'US' === GLC_Countries::visitor_country(), 'Trusted Cloudflare visitor country is used' );
$_SERVER['HTTP_USER_AGENT'] = 'Googlebot';
check( '' === GLC_Countries::visitor_country(), 'Crawler retains canonical EUR prices' );
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';

$date = gmdate( 'Y-m-d' );
$http = [ 'status' => 200, 'body' => '<Envelope><Cube time="' . $date . '"><Cube currency="USD" rate="1.18"/></Cube></Envelope>' ];
$fx = GLC_Exchange_Rates::refresh();
check( 1.18 === $fx['rate'] && $date === $fx['date'], 'ECB response is parsed and timestamped' );
$count = count( $calls );
GLC_Exchange_Rates::current(); GLC_Exchange_Rates::refresh();
check( count( $calls ) === $count, 'Daily rate cache prevents extra provider requests' );
$context = GLC_Currency::endpoint();
check( 'USD' === $context['currency'] && null !== GLC_Currency::read_context( $context['token'] ), 'American visitor receives a signed USD context' );
$_COOKIE['glc_currency_context'] = $context['token'];
$_SERVER['HTTP_CF_IPCOUNTRY'] = 'DE';
check( GLC_Currency::endpoint()['token'] === $context['token'], 'Navigation keeps currency and rate even if the edge country changes' );
check( null === GLC_Currency::read_context( $context['token'] . 'x' ), 'Tampered rate/currency context is refused' );
check( 23.6 === GLC_Currency::convert( 20, 'EUR', 'USD', $fx ) && null === GLC_Currency::convert( 30000, 'GEL', 'USD', $fx ), 'EUR 20 becomes USD 23.60; unrelated denominations cannot convert' );
check( '$20' === GLC_Format::money_exact( 20, 'en', 'USD' ) && '€20' === GLC_Format::money_exact( 20, 'en', 'EUR' ), 'Formatter uses the explicitly named source denomination' );

// Daily, duration-discount and seasonal arithmetic stay in the existing engine.
$base = GLC_Rental::quote( 1, '2027-01-01', '2027-01-02', 'tbilisi_office', 'tbilisi_office', '12:00', '12:00', $fx );
check( 20.0 === $base['rental_total'] && 'EUR' === $base['currency'], 'One-day canonical rental is EUR 20' );
$shown = GLC_Currency::present( $base, $context );
check( 23.6 === $shown['total'] && 20.0 === $shown['settlement']['total'], 'USD estimate and EUR amount due are both explicit' );
check( GLC_Currency::present( $shown, $context ) === $shown, 'A projected quote is not converted twice' );
$weekly = GLC_Rental::quote( 1, '2027-01-01', '2027-01-08', 'tbilisi_office', 'tbilisi_office', '12:00', '12:00', $fx );
check( 112.0 === $weekly['rental_total'], 'Seven-day duration discount remains 7 times EUR 16' );
$paid = GLC_Rental::quote( 1, '2027-01-01', '2027-01-02', 'tbilisi_airport', 'tbilisi_office', '09:00', '12:00', $fx );
check( 16.95 === $paid['pickup_fee'] && 12.71 === $paid['pickup_time_fee'] && 49.66 === $paid['total'], 'USD delivery and early fees retain their denomination and convert separately to EUR' );
$projected = GLC_Currency::present( $paid, $context );
check( 20.0 === $projected['pickup_fee'] && 15.0 === $projected['pickup_time_fee'], 'USD display uses the original USD fee amounts without a rounding round trip' );
check( $projected['total'] === round( array_sum( array_intersect_key( $projected, array_flip( GLC_Currency::AMOUNTS ) ) ), 2 ) && $projected['total'] === round( $projected['prepayment'] + $projected['balance'], 2 ), 'Rounded displayed lines, prepayment and balance add up exactly' );
$token = GLC_Currency::quote_token( 1, '2027-01-01', '2027-01-02', $shown );
check( $token !== GLC_Currency::quote_token( 1, '2027-01-01', '2027-01-03', $shown ), 'Quote fingerprint binds the rental dates' );

// No real message is sent: only a WhatsApp deep link is constructed.
$result = ( new GLC_Gateway_WhatsApp() )->checkout( 1, '2027-01-01', '2027-01-02', $shown, [ 'name' => 'Test', 'email' => 'test@example.test' ] );
check( ! is_wp_error( $result ) && str_contains( $result['message'], '$23.60' ) && str_contains( $result['message'], 'Payment currency: EUR' ) && str_contains( $result['message'], '€20' ), 'WhatsApp handoff shows the USD estimate and exact EUR amount due' );
check( 'EUR' === $meta[100]['glc_currency'] && 20.0 === $meta[100]['glc_total'] && 23.6 === $meta[100]['glc_display_quote']['total'], 'Booking stores canonical settlement and display snapshots separately' );
check( str_contains( GLC_Booking_Email::text(100), 'Payment currency: EUR' ) && str_contains( GLC_Booking_Email::text(100), '$23.60' ), 'Confirmation preserves both currencies from the saved booking' );
$meta[101] = $meta[100]; unset( $meta[101]['glc_currency'], $meta[101]['glc_display_quote'] );
check( str_contains( GLC_Booking_Email::text(101), 'Payment currency: USD' ), 'Legacy booking confirmation remains USD after migration' );
check( is_wp_error( ( new GLC_Gateway_BOG_iPay() )->checkout( 1, '2027-01-01', '2027-01-02', $shown ) ), 'Unreviewed bank gateway refuses EUR before making any payment call' );

$request = new WP_REST_Request( [ 'car' => 1, 'from' => '2027-01-01', 'to' => '2027-01-02',
	'pickup' => 'tbilisi_office', 'return' => 'tbilisi_office', 'pickup_time' => '12:00', 'return_time' => '12:00',
	'name' => 'Test', 'email' => 'test@example.test', 'currency_context' => $context['token'] ] );
$response = GLC_Booking::quote( $request );
check( 'USD' === $response['currency'] && 23.6 === $response['total'] && ! empty( $response['quote_token'] ), 'REST quote projects the signed context and returns a quote fingerprint' );
$request['quote_token'] = $response['quote_token'];
check( ! is_wp_error( GLC_Booking::checkout( $request ) ), 'Reviewed REST quote completes the WhatsApp handoff' );
$request['to'] = '2027-01-03';
check( is_wp_error( GLC_Booking::checkout( $request ) ), 'Changed dates reject checkout before logging or charging' );
$request['to'] = '2027-01-02';
$meta[1]['glc_pricing'][0]['rates']['d1_2'] = 21;
check( is_wp_error( GLC_Booking::checkout( $request ) ), 'An admin price edit after the quote rejects the stale checkout' );
$meta[1]['glc_pricing'][0]['rates']['d1_2'] = 20;
$request['currency_context'] .= 'tampered';
check( is_wp_error( GLC_Booking::quote( $request ) ), 'REST refuses a tampered currency context' );
GLC_Currency::init();
$headers = new class { public $values = []; public function header( $key, $value ) { $this->values[$key] = $value; } };
$filters['rest_post_dispatch']( $headers, null, $request );
check( 'private, no-store, max-age=0' === $headers->values['Cache-Control'], 'Visitor context and quote API responses cannot enter shared caches' );

// Outage: valid last observation, then expired/no observation. No invented rate.
$http = new WP_Error( 'offline' ); unset( $transients['glc_fx_checked'] );
check( GLC_Exchange_Rates::refresh() === $fx, 'Provider outage uses a valid last-known observation' );
check( null === GLC_Exchange_Rates::parse( '<!DOCTYPE bad><Cube time="' . $date . '"><Cube currency="USD" rate="1.18"/></Cube>' ), 'External-entity/DOCTYPE payloads are refused' );
$options[GLC_Exchange_Rates::OPTION]['date'] = gmdate( 'Y-m-d', time() - 8 * DAY_IN_SECONDS );
unset( $transients['glc_fx_checked'], $_COOKIE['glc_currency_context'] );
$_SERVER['HTTP_CF_IPCOUNTRY'] = 'US';
check( 'EUR' === GLC_Currency::endpoint()['currency'], 'Expired-rate outage falls back to EUR even for America' );
$old = $context; unset( $old['token'] );
$old['fx']['date'] = gmdate( 'Y-m-d', time() - 8 * DAY_IN_SECONDS );
$encoded = rtrim( strtr( base64_encode( wp_json_encode( $old ) ), '+/', '-_' ), '=' );
check( null === GLC_Currency::read_context( $encoded . '.' . hash_hmac( 'sha256', $encoded, wp_salt( 'auth' ) ) ), 'Even correctly signed contexts cannot use an expired observation' );
check( is_wp_error( GLC_Rental::quote( 1, '2027-01-01', '2027-01-02', 'tbilisi_airport', 'tbilisi_office', '12:00', '12:00' ) ), 'Paid USD-fee quotes fail safely without an applicable rate' );
check( is_array( GLC_Rental::quote( 1, '2027-01-01', '2027-01-02', 'tbilisi_office', 'tbilisi_office', '12:00', '12:00' ) ), 'EUR rental with no USD fees remains operational during an outage' );

echo "$failures failure(s)\n";
ob_end_flush();
exit( $failures ? 1 : 0 );
