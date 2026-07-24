<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integration with بله (Bale) messenger bots.
 *
 * Docs: https://docs.bale.ai/
 */
class ETR_Bale {

	/**
	 * Send a plain text message to the configured Bale chat.
	 *
	 * A request can succeed at the HTTP level while Bale itself rejects the
	 * message (wrong chat id, bot never started by the user, revoked token,
	 * etc). We check the "ok" field in the JSON body, not just the transport
	 * result, so failures don't go unnoticed.
	 */
	public static function send_message( $text ) {
		$token   = get_option( 'etr_bale_token', '' );
		$chat_id = get_option( 'etr_bale_chat_id', '' );

		if ( empty( $token ) || empty( $chat_id ) ) {
			update_option( 'etr_bale_last_error', 'توکن یا Chat ID بله تنظیم نشده است.' );
			return false;
		}

		$url = "https://tapi.bale.ai/bot{$token}/sendMessage";

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
				'body'    => array(
					'chat_id'    => $chat_id,
					'text'       => $text,
					'parse_mode' => 'HTML',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$error = 'خطای شبکه: ' . $response->get_error_message();
			error_log( 'ETR Bale error: ' . $error );
			update_option( 'etr_bale_last_error', $error );
			return false;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || empty( $body['ok'] ) ) {
			$description = isset( $body['description'] ) ? $body['description'] : ( 'کد HTTP ' . $code );
			$error       = 'بله درخواست را رد کرد: ' . $description;
			error_log( 'ETR Bale error: ' . $error );
			update_option( 'etr_bale_last_error', $error );
			return false;
		}

		update_option( 'etr_bale_last_error', '' );
		return true;
	}

	/**
	 * Send a test message, used by the admin settings page.
	 */
	public static function send_test_message() {
		return self::send_message( '✅ ربات بله «مدیریت تاریخ انقضا» با موفقیت متصل شد.' );
	}
}
