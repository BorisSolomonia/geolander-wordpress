<?php
/** Explicit CLI denomination migration: no arithmetic and no price/fee writes. */
defined( 'ABSPATH' ) || exit;

class GLC_Currency_Migration {
	public const BACKUP = 'glc_currency_backup_v1';
	private const PRICE_META = [ 'glc_pricing', 'glc_price_from', 'glc_pricing_previous', 'glc_delivery_fees', 'glc_out_of_hours_fee', 'glc_rev' ];
	private const SETTINGS = [ 'payment_currency', 'payment_provider', 'prepayment_percent', 'price_min', 'price_max', 'tbilisi_city_each_way', 'tbilisi_airport_each_way', 'kutaisi_each_way', 'batumi_each_way', 'out_of_hours_fee', 'rate_min_plausible', 'rate_max_plausible', 'fee_max_plausible' ];

	public static function snapshot(): array {
		$out = [ 'cars' => [], 'settings' => [] ];
		$ids = get_posts( [ 'post_type' => 'car', 'post_status' => array_keys( get_post_stati() ), 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ] );
		foreach ( $ids as $id ) {
			foreach ( self::PRICE_META as $key ) {
				// Preserve every stored value, including absent and duplicate meta rows.
				$out['cars'][ $id ][ $key ] = get_post_meta( $id, $key, false );
			}
		}
		foreach ( self::SETTINGS as $key ) {
			$out['settings'][ $key ] = GLC_Settings::get( $key );
		}
		return $out;
	}

	public static function run( string $mode = 'dry-run' ): array|WP_Error {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return new WP_Error( 'glc_cli_only', 'Run this migration with WP-CLI.' );
		}
		if ( ! in_array( $mode, [ 'dry-run', 'apply', 'rollback' ], true ) ) {
			return new WP_Error( 'glc_currency_mode', 'Use dry-run, apply, or rollback.' );
		}
		$before = self::snapshot();
		$hash = hash( 'sha256', serialize( $before ) );
		$report = [ 'mode' => $mode, 'base' => GLC_Currency::base(), 'cars' => count( $before['cars'] ), 'pricing_sha256' => $hash, 'fees_currency' => 'USD', 'numerical_price_writes' => 0 ];
		if ( 'dry-run' === $mode ) {
			return $report;
		}
		if ( ! add_option( 'glc_currency_migration_lock', time(), '', false ) ) {
			return new WP_Error( 'glc_currency_lock', 'A currency migration is already running. Inspect a stale lock before removing it.' );
		}
		try {
			$backup = get_option( self::BACKUP, null );
			if ( 'rollback' === $mode ) {
				if ( ! $backup || 'EUR' !== GLC_Currency::base() ) {
					return new WP_Error( 'glc_currency_backup', 'No applied EUR migration to roll back.' );
				}
				if ( $hash !== $backup['hash'] ) {
					return new WP_Error( 'glc_currency_edited', 'Prices, fees, fleet or pricing settings changed after migration. Review the backup before re-denominating edited prices; automatic rollback refused.' );
				}
				if ( ! update_option( GLC_Currency::BASE_OPTION, 'USD', false ) ) {
					return new WP_Error( 'glc_currency_marker', 'The USD marker could not be restored.' );
				}
				return $report + [ 'result' => 'USD restored; numerical amounts unchanged; booking currency snapshots retained' ];
			}
			if ( 'EUR' === GLC_Currency::base() ) {
				return $report + [ 'result' => 'already applied; no changes' ];
			}
			if ( 'USD' !== GLC_Settings::get( 'payment_currency', 'USD' ) || 'bog_ipay' === GLC_Settings::get( 'payment_provider' ) ) {
				return new WP_Error( 'glc_currency_gateway', 'Expected USD legacy prices and WhatsApp booking. Review the active bank gateway and settlement currency before migration.' );
			}
			if ( $backup && $hash !== $backup['hash'] ) {
				return new WP_Error( 'glc_currency_backup', 'An earlier backup exists for different pricing. Archive and review it before a new migration.' );
			}
			if ( ! $backup ) {
				$backup = [ 'version' => 1, 'created_at' => gmdate( 'c' ), 'hash' => $hash, 'data' => $before ];
				if ( ! add_option( self::BACKUP, $backup, '', false ) ) {
					return new WP_Error( 'glc_currency_backup', 'Could not persist the pricing backup. Nothing migrated.' );
				}
			}
			// The only business-data write is one atomic option update. Legacy
			// booking records with no currency always render as USD; new records
			// carry their own settlement currency. Never rewrite booking amounts.
			if ( $hash !== hash( 'sha256', serialize( self::snapshot() ) ) ) {
				return new WP_Error( 'glc_currency_integrity', 'Pricing changed during the backup. Nothing migrated; inspect the backup before retrying.' );
			}
			if ( ! update_option( GLC_Currency::BASE_OPTION, 'EUR', false ) ) {
				return new WP_Error( 'glc_currency_marker', 'The EUR marker could not be saved. Nothing migrated.' );
			}
			return $report + [ 'result' => 'EUR applied', 'after_sha256' => hash( 'sha256', serialize( self::snapshot() ) ) ];
		} finally {
			delete_option( 'glc_currency_migration_lock' );
		}
	}
}
