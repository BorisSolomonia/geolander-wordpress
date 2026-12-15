<?php
/** Visitor presentation is separate from stored rental rates and gateway settlement. */
defined( 'ABSPATH' ) || exit;

class GLC_Currency {
	public const BASE_OPTION = 'glc_base_currency';
	private const COOKIE = 'glc_currency_context';
	public const AMOUNTS = [ 'rental_total', 'pickup_fee', 'return_fee', 'pickup_time_fee', 'return_time_fee' ];

	/** Existing installations stay USD until the backed-up denomination migration is run. */
	public static function base(): string {
		return 'EUR' === get_option( self::BASE_OPTION, 'USD' ) ? 'EUR' : 'USD';
	}

	public static function init(): void {
		add_action( 'rest_api_init', static function () {
			register_rest_route( 'geolander/v1', '/currency', [
				'methods' => 'GET', 'permission_callback' => '__return_true',
				'callback' => [ __CLASS__, 'endpoint' ],
			] );
		} );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'assets' ] );
		// Also covers WP REST validation errors, before a callback has been reached.
		add_filter( 'rest_post_dispatch', static function ( $response, $server, $request ) {
			if ( preg_match( '#^/geolander(?:-agent)?/v1/(currency|quote|checkout)$#', $request->get_route() ) ) {
				$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
				$response->header( 'Vary', 'Origin, Cookie, CF-IPCountry' );
			}
			return $response;
		}, 10, 3 );
	}

	public static function assets(): void {
		wp_enqueue_script( 'glc-currency', GLC_URL . 'assets/currency.js', [], GLC_VERSION, [ 'strategy' => 'defer' ] );
		wp_localize_script( 'glc-currency', 'glcCurrencyConfig', [
			'endpoint' => rest_url( 'geolander/v1/currency' ),
			'locale' => GLC_I18n::locale(),
			'base' => self::base(),
		] );
	}

	public static function endpoint() {
		$context = self::read_context( (string) ( $_COOKIE[ self::COOKIE ] ?? '' ) );
		if ( ! $context ) {
			$fx = 'EUR' === self::base() ? GLC_Exchange_Rates::current() : null;
			$context = [
				'base' => self::base(),
				'currency' => 'EUR' === self::base() ? ( $fx ? GLC_Countries::currency( GLC_Countries::visitor_country() ) : 'EUR' ) : 'USD',
				'fx' => $fx,
				'expires' => time() + DAY_IN_SECONDS,
			];
		}
		$token = self::sign( $context );
		setcookie( self::COOKIE, $token, [
			'expires' => $context['expires'], 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax',
		] );
		return rest_ensure_response( $context + [ 'token' => $token ] );
	}

	private static function sign( array $payload ): string {
		$body = rtrim( strtr( base64_encode( wp_json_encode( $payload ) ), '+/', '-_' ), '=' );
		return $body . '.' . hash_hmac( 'sha256', $body, wp_salt( 'auth' ) );
	}

	public static function read_context( string $token ): ?array {
		if ( strlen( $token ) > 2048 || 1 !== substr_count( $token, '.' ) ) {
			return null;
		}
		[ $body, $signature ] = explode( '.', $token );
		if ( ! hash_equals( hash_hmac( 'sha256', $body, wp_salt( 'auth' ) ), $signature ) ) {
			return null;
		}
		$data = json_decode( (string) base64_decode( strtr( $body, '-_', '+/' ), true ), true );
		if ( ! is_array( $data ) || ( $data['base'] ?? '' ) !== self::base()
			|| (int) ( $data['expires'] ?? 0 ) <= time() || (int) $data['expires'] > time() + DAY_IN_SECONDS
			|| ! in_array( $data['currency'] ?? '', [ 'EUR', 'USD' ], true )
			|| ( null !== ( $data['fx'] ?? null ) && ! GLC_Exchange_Rates::valid( $data['fx'] ) )
			|| ( 'EUR' === self::base() && 'USD' === $data['currency'] && empty( $data['fx'] ) ) ) {
			return null;
		}
		return $data;
	}

	/** Only supported source/target pairs; the caller must name the source denomination. */
	public static function convert( float $amount, string $from, string $to, ?array $fx ): ?float {
		if ( ! is_finite( $amount ) ) {
			return null;
		}
		if ( $from === $to ) {
			return round( $amount, 2 );
		}
		if ( ! GLC_Exchange_Rates::valid( $fx ) ) {
			return null;
		}
		if ( 'EUR' === $from && 'USD' === $to ) {
			return round( $amount * (float) $fx['rate'], 2 );
		}
		return 'USD' === $from && 'EUR' === $to ? round( $amount / (float) $fx['rate'], 2 ) : null;
	}

	/** Build display lines from immutable base lines, then sum rounded lines (no cent drift). */
	public static function present( array $base, ?array $context = null ): array {
		if ( isset( $base['settlement'] ) ) {
			return $base; // Already projected; never multiply twice.
		}
		$out = $base;
		$currency = $context['currency'] ?? $base['currency'];
		foreach ( self::AMOUNTS as $key ) {
			// Display USD fees from their source to avoid a EUR round trip.
			$out[ $key ] = 'USD' === $currency && isset( $base['usd_fees'][ $key ] )
				? round( (float) $base['usd_fees'][ $key ], 2 )
				: self::convert( (float) $base[ $key ], $base['currency'], $currency, $context['fx'] ?? null );
		}
		unset( $out['usd_fees'] );
		$out['total'] = round( array_sum( array_intersect_key( $out, array_flip( self::AMOUNTS ) ) ), 2 );
		$out['prepayment'] = round( $out['total'] * (float) GLC_Settings::get( 'prepayment_percent', 10 ) / 100, 2 );
		$out['balance'] = round( $out['total'] - $out['prepayment'], 2 );
		$out['per_day_avg'] = self::convert( (float) $base['per_day_avg'], $base['currency'], $currency, $context['fx'] ?? null );
		foreach ( $out['breakdown'] as &$row ) {
			$row['rate'] = self::convert( (float) $row['rate'], $base['currency'], $currency, $context['fx'] ?? null );
		}
		unset( $row );
		$out['currency'] = $currency;
		$out['settlement'] = array_intersect_key( $base, array_flip( array_merge( self::AMOUNTS, [ 'currency', 'total', 'prepayment', 'balance' ] ) ) );
		$out['exchange_rate'] = $context['fx'] ?? $base['exchange_rate'] ?? null;
		return $out;
	}

	/** Binds a displayed quote to exact dates, handover choices, rates and settlement cents. */
	public static function quote_token( int $car, string $from, string $to, array $quote ): string {
		return hash_hmac( 'sha256', wp_json_encode( [ $car, $from, $to, $quote ] ), wp_salt( 'auth' ) );
	}

	public static function expired(): WP_Error {
		return new WP_Error( 'glc_currency_expired', __( 'The price or currency quote changed. Refresh the page and review the new total before booking.', 'geolander' ), [ 'status' => 409 ] );
	}
}
