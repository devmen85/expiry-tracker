<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ETR_Cron {

	const HOOK = 'etr_daily_expiry_check';

	// IANA timezone that every alert level's configured send hour is
	// interpreted in — always Tehran, regardless of whatever timezone the
	// WP site itself is configured with (Settings -> General -> Timezone).
	// The whole point of the per-level hour setting is "send at this hour,
	// Iran time", so it must not drift if the site timezone is something
	// else (or gets changed later).
	const TIMEZONE = 'Asia/Tehran';

	public function __construct() {
		add_action( self::HOOK, array( __CLASS__, 'run_check' ) );

		// Re-check on every load (cheap: wp_get_scheduled_event() is a single
		// read) so that if the scheduled event is ever lost — e.g. a host
		// that clears cron entries, a migration, or the plugin being updated
		// by overwriting files without a deactivate/reactivate cycle — it
		// gets rescheduled automatically instead of silently never running
		// again.
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	/**
	 * Schedule the recurring check to run every hour, if it isn't already.
	 *
	 * Since each alert level can now have its own send hour (Tehran time),
	 * a single fixed daily run no longer works — the WP-Cron event instead
	 * fires every hour just so it gets a chance to notice, on each tick,
	 * whether any level's configured hour matches the current hour in
	 * Tehran; run_check() does that matching and only actually sends
	 * anything for the level(s) that are due right now.
	 *
	 * If an older version of this plugin (or a stale event from before
	 * per-level hours existed) left the event scheduled on the old 'daily'
	 * recurrence, that's cleared and replaced so it actually starts
	 * checking every hour.
	 */
	public static function schedule_event() {
		$event = wp_get_scheduled_event( self::HOOK );

		if ( $event && 'hourly' !== $event->schedule ) {
			wp_unschedule_event( $event->timestamp, self::HOOK );
			$event = false;
		}

		if ( ! $event ) {
			wp_schedule_event( time(), 'hourly', self::HOOK );
		}
	}

	/**
	 * Current date/time in Tehran, regardless of the site's own configured
	 * timezone. Used both to decide which alert level(s) are due on a given
	 * hourly tick, and to compute "today"/"days remaining" consistently
	 * with that.
	 */
	private static function tehran_now() {
		return new DateTime( 'now', new DateTimeZone( self::TIMEZONE ) );
	}

	public static function ensure_scheduled() {
		self::schedule_event();
	}

	public static function clear_event() {
		$timestamp = wp_next_scheduled( self::HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::HOOK );
		}
	}

	/**
	 * Fallback levels used if the admin has never saved the setting yet
	 * (fresh install / upgrade from a version that only had one
	 * "days before" number) — matches the two-level example the feature
	 * shipped with: a yellow heads-up 20 days out, and a red urgent alert
	 * the day before. 'hour' (24h, Tehran time) defaults to 21 (9 PM),
	 * matching the single fixed hour this plugin always used before each
	 * level could have its own send time.
	 */
	const DEFAULT_LEVELS = array(
		array( 'days' => 20, 'color' => 'yellow', 'hour' => 21 ),
		array( 'days' => 1, 'color' => 'red', 'hour' => 21 ),
	);

	/**
	 * Metadata (emoji, Persian label, closing action text) for each
	 * supported alert color. Falls back to a generic look for any color
	 * key that isn't in this list, so a stray/legacy value in the option
	 * never breaks message formatting.
	 */
	private static function level_meta( $color ) {
		$map = array(
			'red'    => array(
				'emoji'   => '🔴',
				'label'   => 'هشدار قرمز',
				'closing' => '🧹 لطفاً این محصول را در اسرع‌وقت از سطح فروش یا یخچال جمع‌آوری کنید.',
			),
			'orange' => array(
				'emoji'   => '🟠',
				'label'   => 'هشدار نارنجی',
				'closing' => '🔎 تاریخ انقضای این محصول نزدیک است؛ برای جمع‌آوری یا تخفیف به‌موقع برنامه‌ریزی کنید.',
			),
			'yellow' => array(
				'emoji'   => '🟡',
				'label'   => 'هشدار زرد',
				'closing' => '📌 این محصول را زیر نظر داشته باشید تا از نزدیک‌شدن تاریخ انقضایش غافل نشوید.',
			),
			'green'  => array(
				'emoji'   => '🟢',
				'label'   => 'هشدار سبز',
				'closing' => '📌 این محصول را زیر نظر داشته باشید تا از نزدیک‌شدن تاریخ انقضایش غافل نشوید.',
			),
			'blue'   => array(
				'emoji'   => '🔵',
				'label'   => 'هشدار آبی',
				'closing' => '📌 این محصول را زیر نظر داشته باشید تا از نزدیک‌شدن تاریخ انقضایش غافل نشوید.',
			),
		);

		if ( isset( $map[ $color ] ) ) {
			return $map[ $color ];
		}

		return array(
			'emoji'   => '⚠️',
			'label'   => 'هشدار تاریخ انقضا',
			'closing' => '📌 این محصول را زیر نظر داشته باشید تا از نزدیک‌شدن تاریخ انقضایش غافل نشوید.',
		);
	}

	/**
	 * Read the configured alert levels (option etr_notify_levels — an
	 * array of ['days' => int, 'color' => string, 'hour' => int 0-23],
	 * saved by the settings page), sorted ascending by 'days' so the
	 * smallest (most urgent — e.g. "1 day before") comes first. Falls back
	 * to DEFAULT_LEVELS if the option is missing/empty, e.g. right after
	 * upgrading from a version that only had the single "days before"
	 * number (and no per-level hour at all).
	 */
	public static function get_levels() {
		$levels = get_option( 'etr_notify_levels', array() );

		if ( ! is_array( $levels ) || empty( $levels ) ) {
			$levels = self::DEFAULT_LEVELS;
		}

		$clean = array();
		foreach ( $levels as $level ) {
			if ( ! is_array( $level ) || ! isset( $level['days'] ) ) {
				continue;
			}
			$days = (int) $level['days'];
			if ( $days < 0 ) {
				continue;
			}
			$hour = isset( $level['hour'] ) ? (int) $level['hour'] : 21;
			if ( $hour < 0 || $hour > 23 ) {
				$hour = 21;
			}
			$clean[] = array(
				'days'  => $days,
				'color' => isset( $level['color'] ) ? sanitize_key( $level['color'] ) : 'red',
				'hour'  => $hour,
			);
		}

		if ( empty( $clean ) ) {
			$clean = self::DEFAULT_LEVELS;
		}

		usort(
			$clean,
			function ( $a, $b ) {
				return $a['days'] <=> $b['days'];
			}
		);

		return $clean;
	}

	/**
	 * Given how many days remain until an item's expiry, pick the most
	 * urgent configured level that already applies to it. $levels must be
	 * sorted ascending by 'days' (as get_levels() returns them) — the
	 * first level whose threshold is reached is the most urgent match,
	 * e.g. an item 0 days out matches the 1-day (red) level before the
	 * 20-day (yellow) one, and an item that's already 25 days overdue
	 * still matches the most urgent level rather than none at all.
	 */
	private static function match_level( $remaining_days, $levels ) {
		foreach ( $levels as $level ) {
			if ( $remaining_days <= $level['days'] ) {
				return $level;
			}
		}
		// Longer out than every configured level — shouldn't normally
		// happen since callers only pass items already filtered as due,
		// but fall back to the least urgent (last/largest) level.
		return end( $levels );
	}

	/**
	 * Stable identity for a level within a single get_levels() call, used
	 * to test "is this the same level" (e.g. "is this item's matched level
	 * one of the levels due this hour") without relying on object identity,
	 * since levels are plain arrays copied around by value.
	 */
	private static function level_key( $level ) {
		return $level['days'] . '|' . $level['color'];
	}

	/**
	 * Check for products expiring within any configured alert level
	 * (e.g. 20 days out = yellow, 1 day out = red), notify via every
	 * configured platform (Bale) with a message worded for that item's
	 * matched level, then run the forgotten-expiry auto-delete cleanup.
	 *
	 * Every due expiry entry is messaged again on every one of its level's
	 * daily runs — alerts are intentionally allowed to repeat (once per day,
	 * at that level's configured hour) for as long as the entry still
	 * exists and is due, instead of firing only once, so a forgotten item
	 * keeps reminding the admin until it's removed.
	 *
	 * Since each level can have its own send hour (Tehran time) and this is
	 * invoked every hour by WP-Cron (see schedule_event()), a given run
	 * only actually processes/sends for the level(s) whose configured hour
	 * matches the current hour in Tehran — an item that matches a level
	 * whose hour hasn't arrived yet this run is left for the tick that
	 * does match it.
	 *
	 * @param bool $force Used by the manual "run now" button in Settings to
	 *                    check and send for every configured level right
	 *                    away, ignoring each level's own configured hour —
	 *                    so the admin can verify the whole thing works
	 *                    without waiting for a level's actual scheduled
	 *                    hour to come around.
	 *
	 * Returns a small summary array so callers (the hourly WP-Cron hook, or
	 * the "run now" button in Settings) can both use it — the button uses
	 * this to show the admin exactly what happened, as proof the automatic
	 * check is working.
	 */
	public static function run_check( $force = false ) {
		$levels       = self::get_levels();
		$current_hour = (int) self::tehran_now()->format( 'G' );

		// The level(s) actually due this run: every level when forced (the
		// manual button), otherwise only the one(s) whose configured hour
		// (Tehran time) matches right now.
		$due_levels = array();
		foreach ( $levels as $level ) {
			if ( $force || $level['hour'] === $current_hour ) {
				$due_levels[ self::level_key( $level ) ] = $level;
			}
		}

		// The forgotten-expiry cleanup isn't tied to any particular level's
		// schedule, so it runs on every hourly tick regardless of whether a
		// level is due right now. delete_stale_expiries() is safe to call
		// repeatedly — an entry is deleted once it passes the grace period,
		// and every call after that simply finds nothing left to do.
		$deleted_count = self::cleanup_forgotten_expiries();

		if ( empty( $due_levels ) ) {
			// No configured level's send hour matches this hour — nothing
			// to check or send this tick.
			return array(
				'skipped'        => true,
				'target_date'    => '',
				'found'          => 0,
				'notified'       => 0,
				'deleted'        => $deleted_count,
				'failed'         => 0,
				'empty_notified' => false,
				'level_counts'   => array(),
			);
		}

		// The furthest-out level due this run (largest 'days') decides how
		// far ahead we need to query.
		$due_days_list = wp_list_pluck( $due_levels, 'days' );
		$max_days      = max( $due_days_list );
		$target_date   = date( 'Y-m-d', strtotime( "+{$max_days} day", current_time( 'timestamp' ) ) );
		$today_ymd     = date( 'Y-m-d', current_time( 'timestamp' ) );

		$due            = ETR_DB::get_due_expiries( $target_date );
		$found_count    = 0;
		$notified_count = 0;
		$empty_notified = false;
		$level_counts   = array();
		foreach ( $due_levels as $level ) {
			$level_counts[ $level['color'] ] = 0;
		}

		// Bucket every due item under its matched level, instead of sending
		// one Bale message per item — the admin wants every item that
		// shares a level (e.g. every "yellow" item) combined into a single
		// message rather than one message per product.
		$items_by_level = array();
		foreach ( $due as $item ) {
			$remaining_days = (int) round( ( strtotime( $item['expiry_date'] ) - strtotime( $today_ymd ) ) / DAY_IN_SECONDS );
			// Matched against the FULL level list (not just the due-now
			// ones) so an item is always classified into the same level it
			// would be regardless of which level(s) happen to be due this
			// hour — e.g. an item 1 day out still matches "red" even on an
			// hourly tick where only "yellow" is due, it's just skipped
			// below until red's own hour comes around.
			$level = self::match_level( $remaining_days, $levels );

			if ( ! isset( $due_levels[ self::level_key( $level ) ] ) ) {
				continue; // This item's level isn't due this hour yet.
			}

			$found_count++;

			$key = self::level_key( $level );
			if ( ! isset( $items_by_level[ $key ] ) ) {
				$items_by_level[ $key ] = array(
					'level' => $level,
					'items' => array(),
				);
			}
			$item['remaining_days']            = $remaining_days;
			$items_by_level[ $key ]['items'][] = $item;
		}

		// Send order: farthest-out level (e.g. blue) first, most urgent
		// (e.g. red) last — so the admin reads from least to most urgent.
		// Levels are sorted ascending by 'days' from get_levels(), so
		// reverse that for descending (farthest first) send order.
		$send_groups = array_values( $items_by_level );
		usort(
			$send_groups,
			function ( $a, $b ) {
				return $b['level']['days'] <=> $a['level']['days'];
			}
		);

		foreach ( $send_groups as $group ) {
			$level = $group['level'];
			$items = $group['items'];

			// Within a single level's message, also list farthest expiry
			// date first and nearest last.
			usort(
				$items,
				function ( $a, $b ) {
					return $b['remaining_days'] <=> $a['remaining_days'];
				}
			);

			$message = self::format_expiry_alert_group( $items, $level['color'] );
			$sent    = ETR_Notify::send_message( $message );

			if ( $sent ) {
				foreach ( $items as $item ) {
					$notified_count++;
					if ( isset( $level_counts[ $level['color'] ] ) ) {
						$level_counts[ $level['color'] ]++;
					}
					// Kept for reporting/history only — get_due_expiries()
					// no longer filters on this flag, so it does NOT stop
					// the next run from sending this same alert again.
					ETR_DB::mark_notified( $item['id'] );
				}
			}
		}

		if ( 0 === $found_count ) {
			// Nothing due for any of the level(s) whose hour is right now —
			// message the admin anyway so silence from the bot can't be
			// mistaken for a broken/unscheduled cron job.
			$empty_notified = ETR_Notify::send_message( self::format_no_expiry_alert( array_values( $due_levels ) ) );
		}

		// How many of this run's due entries were actually attempted just
		// now but failed to send, so the settings page can explain a
		// "found > sent" result instead of leaving the admin to guess why.
		$failed = $found_count - $notified_count;

		return array(
			'skipped'        => false,
			'target_date'    => $target_date,
			'found'          => $found_count,
			'notified'       => $notified_count,
			'deleted'        => $deleted_count,
			'failed'         => $failed,
			'empty_notified' => $empty_notified,
			'level_counts'   => $level_counts,
		);
	}

	/**
	 * Build the "nothing expiring" message sent when a level's scheduled
	 * hourly check finds no products due for the level(s) whose send hour
	 * matches right now — so a quiet bot reads as "checked, nothing found"
	 * instead of "did this even run?". Lists the level(s) that were just
	 * checked (e.g. "۲۰ روز قبل (زرد)") so the admin can see at a glance
	 * what this particular message covers.
	 */
	public static function format_no_expiry_alert( $levels ) {
		$divider = '┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄';

		$lines = array();
		foreach ( $levels as $level ) {
			$meta    = self::level_meta( $level['color'] );
			$lines[] = $meta['emoji'] . ' ' . ETR_Jalali::to_persian_digits( $level['days'] ) . ' روز قبل (' . $meta['label'] . ')';
		}

		return "📭 <b>گزارش بررسی روزانه‌ی تاریخ انقضا</b>\n"
			. $divider . "\n"
			. 'هیچ محصولی در هیچ‌کدام از سطوح هشدار زیر پیدا نشد:' . "\n"
			. implode( "\n", $lines ) . "\n"
			. $divider;
	}

	/**
	 * Build the "expiry alert" message text, used by the daily cron check.
	 * $color selects which level's wording/emoji is used (see
	 * level_meta()) so yellow/early alerts and red/urgent alerts read as
	 * distinct messages instead of identical text with a different date.
	 */
	public static function format_expiry_alert( $product_name, $product_article, $product_barcode, $expiry_date, $quantity = '', $color = 'red' ) {
		$divider     = '┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄';
		$jalali_date = ETR_Jalali::format_display( $expiry_date );
		$qty_line    = ! empty( $quantity ) ? "\n🔢 <b>تعداد:</b> " . esc_html( $quantity ) : '';
		$meta        = self::level_meta( $color );

		return $meta['emoji'] . ' <b>' . $meta['label'] . '</b>' . "\n"
			. $divider . "\n"
			. '📦 <b>محصول:</b> ' . esc_html( $product_name ) . "\n"
			. '🏷 <b>کد/ارتیکل:</b> ' . esc_html( $product_article ) . "\n"
			. '🔖 <b>بارکد:</b> ' . esc_html( $product_barcode ) . "\n"
			. '📅 <b>تاریخ انقضا:</b> ' . esc_html( $jalali_date )
			. $qty_line . "\n"
			. $divider . "\n"
			. $meta['closing'] . "\n"
			. $divider;
	}

	/**
	 * Build one combined "expiry alert" message for every item that matched
	 * the same level, so the admin gets a single Bale message per level
	 * (e.g. one message listing all "yellow" products) instead of one
	 * message per product. $items must already be sorted the way they
	 * should appear in the message (run_check() sorts farthest expiry date
	 * first, nearest last, before calling this).
	 */
	public static function format_expiry_alert_group( $items, $color = 'red' ) {
		$divider = '┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄';
		$meta    = self::level_meta( $color );

		$lines   = array();
		$lines[] = $meta['emoji'] . ' <b>' . $meta['label'] . '</b>';
		$lines[] = $divider;

		$last_index = count( $items ) - 1;
		foreach ( $items as $index => $item ) {
			$jalali_date = ETR_Jalali::format_display( $item['expiry_date'] );
			$qty_line    = ! empty( $item['quantity'] ) ? "\n🔢 <b>تعداد:</b> " . esc_html( $item['quantity'] ) : '';

			$lines[] = '📦 <b>محصول:</b> ' . esc_html( $item['product_name'] ) . "\n"
				. '🏷 <b>کد/ارتیکل:</b> ' . esc_html( $item['product_article'] ) . "\n"
				. '🔖 <b>بارکد:</b> ' . esc_html( $item['product_barcode'] ) . "\n"
				. '📅 <b>تاریخ انقضا:</b> ' . esc_html( $jalali_date )
				. $qty_line;

			if ( $index < $last_index ) {
				$lines[] = $divider;
			}
		}

		$lines[] = $divider;
		$lines[] = $meta['closing'];
		$lines[] = $divider;

		return implode( "\n", $lines );
	}

	/**
	 * Delete expiry dates that were forgotten: nobody removed them even
	 * though the configured grace period (default 30 days / ~1 month) has
	 * passed since the expiry date itself. Returns the number deleted.
	 */
	private static function cleanup_forgotten_expiries() {
		$days_after = (int) get_option( 'etr_auto_delete_days_after', 30 );
		if ( $days_after <= 0 ) {
			// 0 or a negative value disables the auto-delete feature.
			return 0;
		}

		return (int) ETR_DB::delete_stale_expiries( $days_after );
	}
}
