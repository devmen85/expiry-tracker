<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends a notification through every messaging platform the admin has
 * configured (currently Bale). Callers should go through here instead of
 * talking to ETR_Bale directly, so new platforms only need to be wired up
 * in one place.
 */
class ETR_Notify {

	/**
	 * Send $text to every configured platform.
	 * Returns true if at least one platform accepted the message.
	 */
	public static function send_message( $text ) {
		$bale_configured = ( '' !== get_option( 'etr_bale_token', '' ) ) && ( '' !== get_option( 'etr_bale_chat_id', '' ) );

		$sent_anywhere = false;

		if ( $bale_configured && ETR_Bale::send_message( $text ) ) {
			$sent_anywhere = true;
		}

		return $sent_anywhere;
	}
}
