<?php
/** Geographic containment comes from Unicode CLDR, never from language or currency. */
defined( 'ABSPATH' ) || exit;

class GLC_Countries {
	public static function currency( string $country ): string {
		$country = strtoupper( trim( $country ) );
		static $groups = null;
		if ( null === $groups ) {
			$data = json_decode( (string) file_get_contents( __DIR__ . '/../data/territory-containment.json' ), true );
			$groups = $data['supplemental']['territoryContainment'] ?? [];
		}
		$contains = static function ( string $region ) use ( &$contains, $groups, $country ): bool {
			foreach ( $groups[ $region ]['_contains'] ?? [] as $child ) {
				if ( $child === $country || ( ctype_digit( $child ) && $contains( $child ) ) ) {
					return true;
				}
			}
			return false;
		};
		return preg_match( '/\A[A-Z]{2}\z/', $country ) && $contains( '019' ) ? 'USD' : 'EUR';
	}

	public static function visitor_country(): string {
		// Production enters through Cloudflare Tunnel, with no public origin port.
		// Other deployments must opt in only after restricting origin access.
		$trusted = defined( 'GLC_TRUST_CF_GEO' ) ? GLC_TRUST_CF_GEO : '1' === getenv( 'GLC_TRUST_CF_GEO' );
		// Crawlers retain canonical EUR body prices as well as EUR JSON-LD.
		if ( preg_match( '/bot|crawler|spider|slurp|preview/i', (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) ) {
			return '';
		}
		return $trusted ? (string) ( $_SERVER['HTTP_CF_IPCOUNTRY'] ?? '' ) : '';
	}
}
