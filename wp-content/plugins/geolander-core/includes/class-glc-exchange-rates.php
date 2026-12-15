<?php
/** ECB reference rates. A failed refresh never replaces the last valid observation. */
defined( 'ABSPATH' ) || exit;

class GLC_Exchange_Rates {

	public const URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
	public const OPTION = 'glc_eur_usd_rate';
	public const MAX_AGE = 7 * DAY_IN_SECONDS;

	public static function init(): void {
		add_action( 'init', static function () {
			if ( ! wp_next_scheduled( 'glc_refresh_exchange_rate' ) ) {
				wp_schedule_event( time() + 60, 'daily', 'glc_refresh_exchange_rate' );
			}
		} );
		add_action( 'glc_refresh_exchange_rate', [ __CLASS__, 'refresh' ] );
	}

	/** Strict, bounded parsing; no external XML entities or network-capable XML parser. */
	public static function parse( string $xml, ?int $now = null ): ?array {
		$now ??= time();
		if ( strlen( $xml ) > 65536 || stripos( $xml, '<!DOCTYPE' ) !== false || stripos( $xml, '<!ENTITY' ) !== false
			|| ! preg_match( '/<Cube\s+time=[\'"](\d{4}-\d{2}-\d{2})[\'"]\s*>/', $xml, $date )
			|| ! preg_match( '/<Cube\s+currency=[\'"]USD[\'"]\s+rate=[\'"]([0-9]+(?:\.[0-9]+)?)[\'"]\s*\/>/', $xml, $rate ) ) {
			return null;
		}
		$out = [ 'rate' => (float) $rate[1], 'date' => $date[1], 'fetched_at' => $now, 'provider' => 'ECB' ];
		return self::valid( $out, $now ) ? $out : null;
	}

	public static function valid( $value, ?int $now = null ): bool {
		$now ??= time();
		if ( ! is_array( $value ) || ! is_numeric( $value['rate'] ?? null ) || ! is_finite( (float) $value['rate'] )
			|| (float) $value['rate'] <= 0 || ! preg_match( '/\A(\d{4})-(\d{2})-(\d{2})\z/', (string) ( $value['date'] ?? '' ), $d )
			|| ! checkdate( (int) $d[2], (int) $d[3], (int) $d[1] ) ) {
			return false;
		}
		$stamp = strtotime( $value['date'] . ' 00:00:00 UTC' );
		return $stamp <= $now && $stamp >= $now - self::MAX_AGE;
	}

	/** Daily refresh, hourly failure backoff, one fixed database lock across workers. */
	public static function refresh(): ?array {
		$last = get_option( self::OPTION, null );
		if ( get_transient( 'glc_fx_checked' ) ) {
			return self::valid( $last ) ? $last : null;
		}
		$locked = (int) get_option( 'glc_fx_lock', 0 );
		if ( $locked && $locked < time() - 60 ) {
			delete_option( 'glc_fx_lock' );
		}
		if ( ! add_option( 'glc_fx_lock', time(), '', false ) ) {
			return self::valid( $last ) ? $last : null;
		}
		try {
			set_transient( 'glc_fx_checked', 1, HOUR_IN_SECONDS );
			$response = wp_remote_get( self::URL, [ 'timeout' => 8, 'redirection' => 0, 'limit_response_size' => 65536 ] );
			if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
				$parsed = self::parse( wp_remote_retrieve_body( $response ) );
				if ( $parsed && ( ! self::valid( $last ) || $parsed['date'] >= $last['date'] ) ) {
					update_option( self::OPTION, $parsed, false );
					set_transient( 'glc_fx_checked', 1, DAY_IN_SECONDS );
					return $parsed;
				}
			}
			return self::valid( $last ) ? $last : null;
		} finally {
			delete_option( 'glc_fx_lock' );
		}
	}

	public static function current(): ?array {
		$last = get_option( self::OPTION, null );
		if ( self::valid( $last ) && (int) ( $last['fetched_at'] ?? 0 ) > time() - DAY_IN_SECONDS ) {
			return $last;
		}
		return self::refresh();
	}
}
