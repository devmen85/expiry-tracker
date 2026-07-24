<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gregorian → Jalali (Shamsi) conversion, for displaying dates to the admin
 * in messages/reports. This is the PHP twin of the conversion already used
 * client-side in assets/js/etr-scan-expiry.js and etr-expiry-report.js —
 * same algorithm, kept here so server-rendered text (Bale
 * messages) shows the same Persian date the admin sees in the calendar
 * widgets, instead of a raw Gregorian "Y-m-d" string.
 */
class ETR_Jalali {

	/**
	 * Convert a Gregorian y/m/d into [ jy, jm, jd ].
	 */
	public static function to_jalali( $gy, $gm, $gd ) {
		$g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
		$gy2   = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
		$days  = 355666 + ( 365 * $gy ) + (int) ( ( $gy2 + 3 ) / 4 ) - (int) ( ( $gy2 + 99 ) / 100 )
			+ (int) ( ( $gy2 + 399 ) / 400 ) + $gd + $g_d_m[ $gm - 1 ];

		$jy    = -1595 + ( 33 * (int) ( $days / 12053 ) );
		$days %= 12053;
		$jy   += 4 * (int) ( $days / 1461 );
		$days %= 1461;

		if ( $days > 365 ) {
			$jy  += (int) ( ( $days - 1 ) / 365 );
			$days = ( $days - 1 ) % 365;
		}

		if ( $days < 186 ) {
			$jm = 1 + (int) ( $days / 31 );
			$jd = 1 + ( $days % 31 );
		} else {
			$jm = 7 + (int) ( ( $days - 186 ) / 30 );
			$jd = 1 + ( ( $days - 186 ) % 30 );
		}

		return array( $jy, $jm, $jd );
	}

	/**
	 * Swap ASCII digits for Persian ones (۰-۹).
	 */
	public static function to_persian_digits( $value ) {
		$fa = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
		return strtr( (string) $value, array( '0' => $fa[0], '1' => $fa[1], '2' => $fa[2], '3' => $fa[3], '4' => $fa[4], '5' => $fa[5], '6' => $fa[6], '7' => $fa[7], '8' => $fa[8], '9' => $fa[9] ) );
	}

	/**
	 * Convert a "Y-m-d" Gregorian date string straight to a display-ready
	 * Jalali string, e.g. "۱۲/۵/۱۴۰۴" — day/month/year, all numeric. The
	 * result is prefixed with an invisible Left-to-Right Mark (U+200E) so
	 * day/month/year always renders in that order even when embedded in
	 * Persian (RTL) text — without it, some RTL contexts (Bale messages,
	 * admin/report pages) can visually re-order slash-separated numbers.
	 * Falls back to the original string if it isn't a parseable date, so
	 * a bad/empty value never turns into a fatal error inside a
	 * notification message.
	 */
	public static function format_display( $gregorian_ymd ) {
		if ( empty( $gregorian_ymd ) ) {
			return '';
		}

		$parts = explode( '-', $gregorian_ymd );
		if ( count( $parts ) !== 3 ) {
			return $gregorian_ymd;
		}

		list( $gy, $gm, $gd ) = array_map( 'intval', $parts );

		if ( ! checkdate( $gm, $gd, $gy ) ) {
			return $gregorian_ymd;
		}

		list( $jy, $jm, $jd ) = self::to_jalali( $gy, $gm, $gd );

		if ( $jm < 1 || $jm > 12 ) {
			return $gregorian_ymd;
		}

		return "\xE2\x80\x8E" . self::to_persian_digits( $jd ) . '/' . self::to_persian_digits( $jm ) . '/' . self::to_persian_digits( $jy );
	}
}
