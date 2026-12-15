<?php
/**
 * Seasonal, duration-tiered pricing engine.
 *
 * A car's price list is a set of seasons (MM-DD ranges, year-agnostic) each
 * holding seven day-rates keyed by total rental duration. A quote prices
 * every rental day at its own season's rate for the tier of the WHOLE
 * rental, so a trip spanning two seasons blends both rates.
 */

defined( 'ABSPATH' ) || exit;

class GLC_Pricing {

	public const TIERS = [ 'd1_2', 'd3_4', 'd5_7', 'd8_12', 'd13_18', 'd19_30', 'd31p' ];

	/** The one day a yearly MM-DD table cannot name, and the day whose season prices it. */
	private const LEAP_DAY         = '02-29';
	private const LEAP_DAY_READ_AS = '02-28';

	public const TIER_LABELS = [
		'd1_2'   => '1-2',
		'd3_4'   => '3-4',
		'd5_7'   => '5-7',
		'd8_12'  => '8-12',
		'd13_18' => '13-18',
		'd19_30' => '19-30',
		'd31p'   => '31+',
	];

	/**
	 * Legacy import shape → canonical shape. Defensive, not the root cause.
	 *
	 * `_migration/cars.json` stores a season as
	 * `{"period": "Apr 01 - Oct 31", "prices": {"days1To2": 50, …}}` while this
	 * class reads `from`/`to`/`rates` keyed `d1_2, d3_4, …`. `import.php` does
	 * convert between the two, so the original fleet is stored correctly — but
	 * anything that writes `glc_pricing` straight from a JSON payload (as
	 * `import-fleet.php` does) is one shape mismatch away from a season table
	 * that silently matches nothing, which collapses every AggregateOffer to the
	 * headline price or, when that is empty too, to zero.
	 *
	 * Normalising on READ means the engine cannot be broken by whichever shape
	 * happens to be in the database, now or after a future import.
	 *
	 * The actual cause of the published "$0/day" was simpler and is fixed in
	 * `import-fleet.php`: every sidecar is named `car.json.json`, the importer
	 * looked for `car.json`, and so no pricing was ever applied at all.
	 */
	public static function normalize( $pricing ): array {
		if ( ! is_array( $pricing ) ) {
			return [];
		}

		static $tier_alias = [
			'days1To2'   => 'd1_2',
			'days3To4'   => 'd3_4',
			'days5To7'   => 'd5_7',
			'days8To12'  => 'd8_12',
			'days13To18' => 'd13_18',
			'days19To30' => 'd19_30',
			'days31Plus' => 'd31p',
		];

		$out = [];
		foreach ( $pricing as $season ) {
			if ( ! is_array( $season ) ) {
				continue;
			}

			$rates = $season['rates'] ?? $season['prices'] ?? [];
			if ( is_array( $rates ) ) {
				foreach ( $tier_alias as $legacy => $canonical ) {
					if ( isset( $rates[ $legacy ] ) && ! isset( $rates[ $canonical ] ) ) {
						$rates[ $canonical ] = $rates[ $legacy ];
					}
				}
			}

			$from  = (string) ( $season['from'] ?? '' );
			$to    = (string) ( $season['to'] ?? '' );
			$label = (string) ( $season['label'] ?? $season['period'] ?? '' );

			// "Apr 01 - Oct 31" → from "04-01", to "10-31".
			if ( ( '' === $from || '' === $to ) && $label
				&& preg_match( '/^\s*([A-Za-z]{3,})\s+(\d{1,2})\s*[-–]\s*([A-Za-z]{3,})\s+(\d{1,2})\s*$/', $label, $m ) ) {
				$month = static function ( string $name ): string {
					$ts = strtotime( $name . ' 1 2001' );
					return $ts ? gmdate( 'm', $ts ) : '';
				};
				$mf = $month( $m[1] );
				$mt = $month( $m[3] );
				if ( '' !== $mf && '' !== $mt ) {
					$from = $mf . '-' . str_pad( $m[2], 2, '0', STR_PAD_LEFT );
					$to   = $mt . '-' . str_pad( $m[4], 2, '0', STR_PAD_LEFT );
				}
			}

			$out[] = [
				'label' => $label,
				'from'  => $from,
				'to'    => $to,
				'rates' => is_array( $rates ) ? $rates : [],
			];
		}
		return $out;
	}

	/** The car's season table, normalised. */
	public static function seasons( int $car_id ): array {
		return self::normalize( get_post_meta( $car_id, 'glc_pricing', true ) );
	}

	/**
	 * Is this car genuinely priced?
	 *
	 * Nothing that advertises a price — schema, meta description, /pricing.md,
	 * /llms.txt, the fleet card — may render a number for a car where this
	 * returns false. No price is a legitimate state; a price of zero is a false
	 * statement about the business, and it was being served to search engines
	 * and to every AI crawler robots.txt invites.
	 */
	public static function is_priced( int $car_id ): bool {
		[ $low, $high ] = self::rate_range( $car_id );
		return $low > 0 && $high > 0;
	}

	public static function tier_for_days( int $days ): string {
		return match ( true ) {
			$days <= 2  => 'd1_2',
			$days <= 4  => 'd3_4',
			$days <= 7  => 'd5_7',
			$days <= 12 => 'd8_12',
			$days <= 18 => 'd13_18',
			$days <= 30 => 'd19_30',
			default     => 'd31p',
		};
	}

	/**
	 * Find the season row covering a date. Seasons wrap year boundaries
	 * (e.g. Dec 25 – Jan 05), so compare on MM-DD ordinals.
	 *
	 * 29 February is read as 28 February. A season table is saved against the 365
	 * days of an ordinary year (GLC_Price_Store), so no row can name the leap day;
	 * read this way, a table that covers an ordinary year covers a leap year too.
	 */
	public static function season_for_date( array $pricing, DateTimeImmutable $date ): ?array {
		$md = $date->format( 'm-d' );
		if ( self::LEAP_DAY === $md ) {
			$md = self::LEAP_DAY_READ_AS;
		}
		foreach ( $pricing as $season ) {
			$from = $season['from'] ?? '';
			$to   = $season['to'] ?? '';
			if ( ! $from || ! $to ) {
				continue;
			}
			$in_range = $from <= $to
				? ( $md >= $from && $md <= $to )
				: ( $md >= $from || $md <= $to ); // wraps New Year
			if ( $in_range ) {
				return $season;
			}
		}
		return null;
	}

	/**
	 * Quote a rental. Returns null when input is invalid or no rates exist.
	 *
	 * A day no season covers, or a season with no price for this rental length,
	 * gives no quote at all. It used to be priced at the car's headline "from"
	 * price, which is empty on imported cars: the day then cost nothing and the
	 * total silently held a free day. GLC_Price_Store refuses to save a table with
	 * such a hole, so a stored table never reaches that branch.
	 *
	 * @return array{days:int, tier:string, total:float, per_day_avg:float, breakdown:array}|null
	 */
	public static function quote( int $car_id, string $from, string $to ): ?array {
		// DateTime accepts relative dates and silently rolls February 30 into
		// March. All callers must price exactly the calendar dates they supplied.
		foreach ( [ $from, $to ] as $date ) {
			if ( ! preg_match( '/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts )
				|| ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
				return null;
			}
		}
		$zone  = new DateTimeZone( 'UTC' );
		$start = new DateTimeImmutable( $from, $zone );
		$end   = new DateTimeImmutable( $to, $zone );
		if ( $end <= $start ) {
			return null;
		}

		$days = (int) $start->diff( $end )->days;
		if ( $days < 1 ) {
			return null;
		}

		$pricing = self::seasons( $car_id );
		if ( ! $pricing ) {
			return null;
		}

		$tier      = self::tier_for_days( $days );
		$total     = 0.0;
		$breakdown = [];

		foreach ( self::calendar_days( $start, $end, $days ) as [ $day, $count ] ) {
			$season = self::season_for_date( $pricing, $day );
			$rate   = $season ? (float) ( $season['rates'][ $tier ] ?? 0 ) : 0.0;
			if ( $rate <= 0 ) {
				return null;
			}
			$total += $rate * $count;
			$label  = $season['label'] ?? '';
			if ( ! isset( $breakdown[ $label ] ) ) {
				$breakdown[ $label ] = [ 'days' => 0, 'rate' => $rate ];
			}
			$breakdown[ $label ]['days'] += $count;
		}

		return [
			'days'        => $days,
			'tier'        => $tier,
			'total'       => round( $total, 2 ),
			'per_day_avg' => round( $total / $days, 2 ),
			'breakdown'   => $breakdown,
			'currency'    => class_exists( 'GLC_Currency' ) ? GLC_Currency::base() : 'USD',
		];
	}

	/**
	 * Count repeated month/day values instead of walking thousands of years.
	 * Short rentals keep their chronological order. Longer ranges need at most
	 * 366 season lookups, with Gregorian century rules applied to February 29.
	 * This bounds public quote work without imposing a new rental-length policy.
	 */
	private static function calendar_days( DateTimeImmutable $start, DateTimeImmutable $end, int $days ): iterable {
		if ( $days <= 366 ) {
			for ( $day = $start; $day < $end; $day = $day->modify( '+1 day' ) ) {
				yield [ $day, 1 ];
			}
			return;
		}
		$first_year = (int) $start->format( 'Y' );
		$last_year  = (int) $end->format( 'Y' );
		$first_md   = $start->format( 'm-d' );
		$last_md    = $end->format( 'm-d' );
		$leaps      = static fn( int $year ): int => intdiv( $year, 4 ) - intdiv( $year, 100 ) + intdiv( $year, 400 );
		$day        = new DateTimeImmutable( '2000-01-01', new DateTimeZone( 'UTC' ) );
		for ( $i = 0; $i < 366; $i++, $day = $day->modify( '+1 day' ) ) {
			$md    = $day->format( 'm-d' );
			$first = $first_year + (int) ( $md < $first_md );
			$last  = $last_year - (int) ( $md >= $last_md );
			$count = self::LEAP_DAY === $md ? $leaps( $last ) - $leaps( $first - 1 ) : $last - $first + 1;
			if ( $count > 0 ) {
				yield [ $day, $count ];
			}
		}
	}

	/**
	 * Lowest and highest day-rate across all seasons/tiers (for schema offers).
	 *
	 * Returns [0.0, 0.0] when the car has no usable rate anywhere — callers MUST
	 * treat that as "unpriced" and omit the price entirely rather than printing
	 * a zero. Use is_priced() for that check.
	 */
	public static function rate_range( int $car_id ): array {
		$rates = [];
		foreach ( self::seasons( $car_id ) as $season ) {
			foreach ( (array) ( $season['rates'] ?? [] ) as $r ) {
				if ( (float) $r > 0 ) {
					$rates[] = (float) $r;
				}
			}
		}
		if ( ! $rates ) {
			$from = (float) get_post_meta( $car_id, 'glc_price_from', true );
			return $from > 0 ? [ $from, $from ] : [ 0.0, 0.0 ];
		}
		return [ min( $rates ), max( $rates ) ];
	}

	/**
	 * The cheapest day-rate across the whole published fleet — the single source
	 * of truth for the advertised "from $N/day" floor.
	 *
	 * The site previously advertised $26 in one place and $28 in another because
	 * the title tag read a settings value while the copy read another. Deriving
	 * it from the cheapest actually-bookable car means the snippet, the hero, the
	 * schema priceRange and llms.txt cannot disagree again.
	 */
	public static function fleet_floor(): float {
		static $floor = null;
		if ( null !== $floor ) {
			return $floor;
		}
		$lows = [];
		foreach ( get_posts( [
			'post_type'      => 'car',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		] ) as $car_id ) {
			[ $low ] = self::rate_range( (int) $car_id );
			if ( $low > 0 ) {
				$lows[] = $low;
			}
		}
		$floor = $lows ? min( $lows ) : 0.0;
		return $floor;
	}

	/**
	 * Per-tier rates for one car: [ season label => [ tier => rate ] ], only
	 * seasons that carry a positive rate for the requested tiers. Used by the
	 * long-term rates block; zero and missing rates are dropped, never printed.
	 */
	public static function tier_rates( int $car_id, array $tiers ): array {
		$out = [];
		foreach ( self::seasons( $car_id ) as $season ) {
			$row = [];
			foreach ( $tiers as $tier ) {
				$rate = (float) ( $season['rates'][ $tier ] ?? 0 );
				if ( $rate > 0 ) {
					$row[ $tier ] = $rate;
				}
			}
			if ( $row ) {
				$out[ (string) ( $season['label'] ?: ( $season['from'] . ' – ' . $season['to'] ) ) ] = $row;
			}
		}
		return $out;
	}

	/** Cheapest positive day-rate across the fleet for ONE duration tier (e.g. 'd31p'). 0.0 when none. */
	public static function tier_floor( string $tier ): float {
		$lows = [];
		foreach ( get_posts( [ 'post_type' => 'car', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ] ) as $car_id ) {
			foreach ( self::tier_rates( (int) $car_id, [ $tier ] ) as $row ) {
				$lows[] = $row[ $tier ];
			}
		}
		return $lows ? min( $lows ) : 0.0;
	}

	/** Highest real day-rate across published, priced vehicles. */
	public static function fleet_ceiling(): float {
		static $ceiling = null;
		if ( null !== $ceiling ) {
			return $ceiling;
		}
		$highs = [];
		foreach ( get_posts( [
			'post_type'      => 'car',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		] ) as $car_id ) {
			[ , $high ] = self::rate_range( (int) $car_id );
			if ( $high > 0 ) {
				$highs[] = $high;
			}
		}
		$ceiling = $highs ? max( $highs ) : 0.0;
		return $ceiling;
	}
}
