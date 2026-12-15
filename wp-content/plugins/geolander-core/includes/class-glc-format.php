<?php
/**
 * Locale-aware formatting for money, numbers, and dates.
 *
 * Prices, totals, and rental dates were rendered with US conventions on every
 * locale — number_format() (1,234) and a hardcoded "$" prefix — so a French or
 * Georgian visitor saw "$1,234" where their locale expects "1 234 $". Dates were
 * printed as raw ISO ("2026-07-20"). This centralises the rules so every render
 * path formats per the visitor's active locale.
 *
 * Deliberately does NOT use PHP's intl NumberFormatter: the ext-intl extension
 * is not present in the wordpress:php8.3-apache image, so intl calls would fatal
 * in production. These rules are a small, explicit table instead — the site has
	 * seven known locales. Source denominations are explicit and conversion lives
	 * in GLC_Currency, separate from this formatter.
 */

defined( 'ABSPATH' ) || exit;

class GLC_Format {

	/**
	 * Per-locale conventions.
	 *  sep         — thousands separator
	 *  sym_before  — currency symbol before the amount (true) or after (false)
	 *  date        — date() pattern; non-English locales use numeric months so we
	 *                never leak English month names ("Jul") into a localized page.
	 */
	private const RULES = [
		'en' => [ 'sep' => ',',        'sym_before' => true,  'date' => 'M j, Y' ],
		'ka' => [ 'sep' => ' ',        'sym_before' => false, 'date' => 'd.m.Y' ],
		'ru' => [ 'sep' => ' ',        'sym_before' => false, 'date' => 'd.m.Y' ],
		'uk' => [ 'sep' => ' ',        'sym_before' => false, 'date' => 'd.m.Y' ],
		'fr' => [ 'sep' => ' ',        'sym_before' => false, 'date' => 'd/m/Y' ],
		'ar' => [ 'sep' => ',',        'sym_before' => false, 'date' => 'd/m/Y' ],
		'zh' => [ 'sep' => ',',        'sym_before' => true,  'date' => 'Y-m-d' ],
	];

	private const FALLBACK = 'en';

	private static function rules( ?string $locale = null ): array {
		$locale = $locale ?: ( class_exists( 'GLC_I18n' ) ? GLC_I18n::locale() : self::FALLBACK );
		return self::RULES[ $locale ] ?? self::RULES[ self::FALLBACK ];
	}

	/** Explicit source currency, otherwise the canonical rental denomination. */
	private static function symbol( ?string $currency = null ): string {
		$currency ??= class_exists( 'GLC_Currency' ) ? GLC_Currency::base() : ( class_exists( 'GLC_Settings' ) ? GLC_Settings::get( 'payment_currency', 'USD' ) : 'USD' );
		$currency = $currency ?: 'USD';
		return [ 'USD' => '$', 'EUR' => '€', 'GEL' => '₾', 'GBP' => '£' ][ $currency ] ?? $currency;
	}

	/** A plain number with locale thousands separators. No decimals by design. */
	public static function number( float $value, ?string $locale = null ): string {
		$r = self::rules( $locale );
		return number_format( $value, 0, '.', $r['sep'] );
	}

	/** A price, e.g. "$1,234" (en) or "1 234 $" (fr/ka/ru). */
	public static function money( float $value, ?string $locale = null, ?string $currency = null ): string {
		$r      = self::rules( $locale );
		$amount = self::number( $value, $locale );
		$symbol = self::symbol( $currency );
		return $r['sym_before'] ? $symbol . $amount : $amount . ' ' . $symbol;
	}

	/** Money that preserves cents when a calculated amount is not a whole unit. */
	public static function money_exact( float $value, ?string $locale = null, ?string $currency = null ): string {
		if ( abs( $value - round( $value ) ) < 0.001 ) {
			return self::money( $value, $locale, $currency );
		}
		$r       = self::rules( $locale );
		$decimal = in_array( $locale ?: ( class_exists( 'GLC_I18n' ) ? GLC_I18n::locale() : self::FALLBACK ), [ 'ka', 'ru', 'uk', 'fr' ], true ) ? ',' : '.';
		$amount  = number_format( $value, 2, $decimal, $r['sep'] );
		$symbol  = self::symbol( $currency );
		return $r['sym_before'] ? $symbol . $amount : $amount . ' ' . $symbol;
	}

	/** Safe visible markup. Immutable source amounts prevent repeated hydration converting twice. */
	public static function money_html( float $value, ?string $locale = null, ?string $currency = null ): string {
		$currency ??= class_exists( 'GLC_Currency' ) ? GLC_Currency::base() : 'USD';
		return '<span data-glc-money="' . esc_attr( (string) $value ) . '" data-currency="' . esc_attr( $currency ) . '">'
			. esc_html( self::money_exact( $value, $locale, $currency ) ) . '</span>';
	}

	/** Escape translated sentence text while retaining the controlled price spans. */
	public static function money_pattern( string $pattern, float ...$amounts ): string {
		return sprintf( esc_html( $pattern ), ...array_map( [ __CLASS__, 'money_html' ], $amounts ) );
	}

	/** An ISO Y-m-d date rendered per locale; returns input unchanged if unparseable. */
	public static function date( string $iso, ?string $locale = null ): string {
		try {
			$d = new DateTimeImmutable( $iso );
		} catch ( Exception ) {
			return $iso;
		}
		return $d->format( self::rules( $locale )['date'] );
	}

	/**
	 * Headline range low/high as raw numbers.
	 *
	 * The floor is derived from the cheapest actually-bookable car rather than the
	 * settings value, because the two had drifted: the fleet title tag advertised
	 * "$26" while the hero and llms.txt said "$28". A visitor who clicks a "$26"
	 * snippet and lands on "$28" has been handed a free reason to distrust the
	 * site. This is the one place that can guarantee copy, title, schema
	 * priceRange and llms.txt agree. The settings value stays as the fallback for
	 * a fleet with no priced cars at all.
	 */
	public static function range(): array {
		$min = class_exists( 'GLC_Pricing' ) ? GLC_Pricing::fleet_floor() : 0.0;
		$max = class_exists( 'GLC_Pricing' ) ? GLC_Pricing::fleet_ceiling() : 0.0;
		if ( $min <= 0 ) {
			$min = (float) GLC_Settings::get( 'price_min', 26 );
		}
		if ( $max <= 0 ) {
			$max = (float) GLC_Settings::get( 'price_max', 90 );
		}
		return [ $min, $max ];
	}

	/** Headline range rendered for the active locale, e.g. "$28 – $120". */
	public static function range_display( ?string $locale = null ): string {
		[ $low, $high ] = self::range();
		return self::money_exact( $low, $locale ) . ' – ' . self::money_exact( $high, $locale );
	}

	/** The rules the front-end JS needs so client-side updates match the server. */
	public static function js_config( ?string $locale = null ): array {
		$r = self::rules( $locale );
		$active_locale = $locale ?: ( class_exists( 'GLC_I18n' ) ? GLC_I18n::locale() : self::FALLBACK );
		return [
			'sep'        => $r['sep'],
			'decimal'    => in_array( $active_locale, [ 'ka', 'ru', 'uk', 'fr' ], true ) ? ',' : '.',
			'symBefore'  => $r['sym_before'],
			'symbol'     => self::symbol(),
			'datePattern'=> $r['date'],
		];
	}
}
