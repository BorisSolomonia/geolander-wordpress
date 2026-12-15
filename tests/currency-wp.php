<?php
/** Development database integration; use tests/tools/run-integration.ps1 to snapshot/restore. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'development' !== wp_get_environment_type() ) {
	exit( "Development WP-CLI only. This test changes pricing and booking data.\n" );
}
global $wpdb;
$currency_checks = [];
$currency_check = static function ( bool $ok, string $label ) use ( &$currency_checks ): void {
	$currency_checks[] = [ $ok, $label ];
};
$currency_rest = static function ( string $method, string $route, array $params = [] ): WP_REST_Response {
	$request = new WP_REST_Request( $method, '/geolander/v1/' . $route );
	$request->set_param( '_test', true );
	foreach ( $params as $key => $value ) { $request->set_param( $key, $value ); }
	// Mirror serve_request's post-dispatch stage while keeping HTTP isolated.
	return apply_filters( 'rest_post_dispatch', rest_do_request( $request ), rest_get_server(), $request );
};
// No real mail or external HTTP, including bank or IndexNow requests, is allowed.
add_filter( 'pre_wp_mail', '__return_false' );
add_filter( 'pre_http_request', static function ( $before, $args, $url ) {
	if ( GLC_Exchange_Rates::URL === $url ) {
		return [ 'headers' => [], 'response' => [ 'code' => 200, 'message' => 'OK' ],
			'body' => '<Envelope><Cube time="' . gmdate( 'Y-m-d' ) . '"><Cube currency="USD" rate="1.18"/></Cube></Envelope>' ];
	}
	return new WP_Error( 'currency_test_network', 'External requests disabled by currency integration test.' );
}, 10, 3 );
putenv( 'GLC_TRUST_CF_GEO=1' );
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
foreach ( [ GLC_Currency::BASE_OPTION, GLC_Currency_Migration::BACKUP, 'glc_currency_migration_lock', 'glc_fx_lock', GLC_Exchange_Rates::OPTION, 'glc_checkout_rate_limit' ] as $key ) { delete_option( $key ); }
delete_transient( 'glc_fx_checked' );
$currency_settings = (array) get_option( 'glc_settings', [] );
update_option( 'glc_settings', array_merge( $currency_settings, [
	'payment_currency' => 'USD', 'payment_provider' => '', 'whatsapp_number' => '+995555000999',
	'prepayment_percent' => '10', 'tbilisi_airport_each_way' => '20', 'out_of_hours_fee' => '15',
	'handover_window_start' => '10:00', 'handover_window_end' => '20:00', 'handover_default_time' => '12:00',
] ) );
$currency_table = [];
foreach ( [ [ '01-01', '06-30', 20 ], [ '07-01', '12-31', 40 ] ] as [ $from, $to, $rate ] ) {
	$currency_table[] = [ 'from' => $from, 'to' => $to, 'label' => GLC_Price_Store::season_label( $from, $to ), 'rates' => array_combine( GLC_Pricing::TIERS, [ $rate, $rate - 2, $rate - 4, $rate - 5, $rate - 6, $rate - 7, $rate - 8 ] ) ];
}
$currency_car = wp_insert_post( [ 'post_type' => 'car', 'post_status' => 'publish', 'post_title' => 'Currency integration fixture',
	'meta_input' => [ 'glc_pricing' => $currency_table, 'glc_price_from' => 20, 'glc_registration' => 'CURRENCY-TEST', 'glc_available' => 1 ] ], true );
if ( is_wp_error( $currency_car ) ) { WP_CLI::error( $currency_car->get_error_message() ); }
$currency_car = (int) $currency_car;
$currency_raw = static function () use ( $wpdb ) {
	return $wpdb->get_results( "SELECT pm.post_id, pm.meta_key, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE p.post_type='car' AND pm.meta_key IN ('glc_pricing','glc_price_from','glc_pricing_previous','glc_delivery_fees','glc_out_of_hours_fee','glc_rev') ORDER BY pm.meta_id", ARRAY_A );
};
$currency_before = $currency_raw();
$currency_settings_before = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name='glc_settings'" );
$currency_migrated = GLC_Currency_Migration::run( 'apply' );
$currency_check( ! is_wp_error( $currency_migrated ) && 'EUR' === GLC_Currency::base(), 'Actual database migration activates EUR' );
$currency_check( $currency_raw() === $currency_before && $currency_settings_before === $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name='glc_settings'" ), 'Every car price/fee/revision row and all existing settings remain byte-for-byte identical in SQL' );
$currency_check( get_option( GLC_Currency_Migration::BACKUP )['hash'] === $currency_migrated['after_sha256'], 'Persisted pricing backup matches post-migration SHA-256' );
$currency_check( ! is_wp_error( GLC_Currency_Migration::run( 'rollback' ) ) && 'USD' === GLC_Currency::base(), 'Database denomination rollback preserves the price rows' );
GLC_Currency_Migration::run( 'apply' );

$currency_context = null;
foreach ( [ 'GE' => 'EUR', 'DE' => 'EUR', 'US' => 'USD', 'CA' => 'USD', 'BR' => 'USD', 'MX' => 'USD', 'PR' => 'USD', 'XX' => 'EUR' ] as $country => $expected ) {
	unset( $_COOKIE['glc_currency_context'] );
	$_SERVER['HTTP_CF_IPCOUNTRY'] = $country;
	$response = $currency_rest( 'GET', 'currency' );
	$data = $response->get_data();
	$currency_check( 200 === $response->get_status() && $expected === $data['currency'], 'REST geolocation: ' . $country . ' selects ' . $expected );
	$currency_check( str_contains( $response->get_headers()['Cache-Control'] ?? '', 'no-store' ), 'REST country response cannot enter shared cache: ' . $country );
	if ( 'US' === $country ) { $currency_context = $data; }
}
$_COOKIE['glc_currency_context'] = $currency_context['token'];
$_SERVER['HTTP_CF_IPCOUNTRY'] = 'DE';
$currency_check( $currency_rest( 'GET', 'currency' )->get_data()['token'] === $currency_context['token'], 'Navigation preserves the signed visitor currency/rate' );
$currency_params = [ 'car' => $currency_car, 'from' => '2030-01-01', 'to' => '2030-01-02', 'pickup' => 'tbilisi_office', 'return' => 'tbilisi_office',
	'pickup_time' => '12:00', 'return_time' => '12:00', 'currency_context' => $currency_context['token'] ];
$currency_quote_response = $currency_rest( 'GET', 'quote', $currency_params );
$currency_quote = $currency_quote_response->get_data();
$currency_check( 200 === $currency_quote_response->get_status() && 23.6 === (float) $currency_quote['total'] && 20.0 === (float) $currency_quote['settlement']['total'], 'Actual REST quote displays USD 23.60 with EUR 20 due at fixture rate 1.18' );
$currency_booking = $currency_rest( 'POST', 'checkout', $currency_params + [ 'quote_token' => $currency_quote['quote_token'], 'name' => 'Currency test', 'email' => 'currency@example.test' ] );
$currency_result = $currency_booking->get_data();
$currency_check( 200 === $currency_booking->get_status() && str_contains( $currency_result['message'] ?? '', 'Payment currency: EUR' ), 'Actual REST checkout constructs a transparent WhatsApp handoff' );
$currency_bookings = get_posts( [ 'post_type' => 'booking_request', 'posts_per_page' => 1, 'meta_key' => 'glc_car_id', 'meta_value' => $currency_car, 'fields' => 'ids' ] );
$currency_booking_id = (int) ( $currency_bookings[0] ?? 0 );
$currency_stored = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='glc_total'", $currency_booking_id ) );
$currency_check( 20.0 === (float) $currency_stored && 'EUR' === get_post_meta( $currency_booking_id, 'glc_currency', true )
	&& '12:00' === get_post_meta( $currency_booking_id, 'glc_pickup_time', true ) && 1 === (int) get_post_meta( $currency_booking_id, 'glc_days', true ), 'SQL booking settlement preserves the exact amount, currency, time and duration' );
$currency_check( str_contains( GLC_Booking_Email::text( $currency_booking_id ), '$23.60' ) && str_contains( GLC_Booking_Email::text( $currency_booking_id ), 'Payment currency: EUR' ), 'Confirmation uses saved EUR settlement and USD display snapshot' );
$currency_week = GLC_Rental::quote( $currency_car, '2030-01-01', '2030-01-08', 'tbilisi_office', 'tbilisi_office', '12:00', '12:00' );
$currency_season = GLC_Rental::quote( $currency_car, '2030-06-30', '2030-07-02', 'tbilisi_office', 'tbilisi_office', '12:00', '12:00' );
$currency_check( 112.0 === $currency_week['total'] && 60.0 === $currency_season['total'], 'Duration discount and cross-season rental arithmetic remain unchanged' );

// The same store the administrator uses must accept EUR numbers unchanged.
$currency_table[0]['rates']['d1_2'] = 21;
$currency_edited = GLC_Price_Store::write( $currency_car, [ 'pricing' => $currency_table ], [ 'source' => 'cli', 'rev' => GLC_Price_Store::rev( $currency_car ) ] );
$currency_check( ! is_wp_error( $currency_edited ) && 21.0 === (float) GLC_Price_Store::read_pricing( $currency_car )[0]['rates']['d1_2'], 'Admin price store persists EUR 21 as 21, without an exchange multiplication' );
$currency_check( str_contains( glc_admin_t( 'metabox_pricing_title' ), 'EUR' ), 'Administrator rate editor names the canonical EUR denomination' );
$currency_stale = $currency_rest( 'POST', 'checkout', $currency_params + [ 'quote_token' => $currency_quote['quote_token'], 'name' => 'Currency test', 'email' => 'currency@example.test' ] );
$currency_check( 409 === $currency_stale->get_status(), 'Actual REST checkout rejects a quote superseded by an admin edit' );
$currency_check( is_wp_error( GLC_Currency_Migration::run( 'rollback' ) ), 'Rollback refuses a changed database rather than relabeling new EUR edits' );
$currency_sheet = GLC_Partner_Excel::sheets( [ $currency_car ], 0 );
$currency_check( in_array( 'base_currency', $currency_sheet['Meta'][0], true ) && 'EUR' === $currency_sheet['Meta'][1][4] && 'USD' === $currency_sheet['Meta'][1][5], 'Excel metadata distinguishes EUR rental prices from USD fees' );
$currency_check( is_wp_error( ( new GLC_Gateway_BOG_iPay() )->checkout( $currency_car, '2030-01-01', '2030-01-02', $currency_quote ) ), 'EUR bank checkout is refused before any payment request' );

$currency_failed = 0;
foreach ( $currency_checks as [ $ok, $label ] ) {
	WP_CLI::log( ( $ok ? 'PASS ' : 'FAIL ' ) . $label );
	if ( ! $ok ) { ++$currency_failed; }
}
if ( $currency_failed ) { WP_CLI::error( $currency_failed . ' currency integration checks failed.' ); }
WP_CLI::success( 'Currency database and booking integration passed.' );
