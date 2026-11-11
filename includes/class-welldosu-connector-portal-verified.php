<?php
/**
 * Which customers' e-mail addresses this shop can prove, for the customer portal.
 *
 * The portal treats a signed-in shop customer as the person behind an e-mail address only when this site
 * says so in the signed hand-off (`verified: true`). Otherwise the portal asks its quick check before it
 * shows anything, because a shop that lets anyone register would otherwise hand a stranger the quotes and
 * invoices of whoever's address they typed.
 *
 * An address is proved one way here: the customer set their password through the link WordPress or
 * WooCommerce e-mailed to it. That is recorded as user meta holding the address that was proved, and it
 * counts only while it equals the account's current e-mail address, so changing the address ends it. A shop
 * that proves addresses another way (e-mail confirmation at checkout, a membership plugin) says so with the
 * `welldosu_portal_email_verified` filter.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Records which customer e-mail addresses are proved, and answers whether one is. */
final class Welldosu_Connector_Portal_Verified {

	/** User meta: the address the customer proved they can read, by setting their password through the link e-mailed to it. */
	public const META_KEY = 'welldosu_verified_email';

	/** Register hooks. */
	public static function register(): void {
		// WordPress's own reset and set-password screens, and WooCommerce's lost-password form on My Account.
		add_action( 'after_password_reset', array( self::class, 'on_password_set' ), 10, 1 );
		add_action( 'woocommerce_customer_reset_password', array( self::class, 'on_password_set' ), 10, 1 );
		add_action( 'profile_update', array( self::class, 'on_profile_update' ), 10, 2 );
	}

	/**
	 * An address as it is compared: trimmed and lower-case.
	 *
	 * @param mixed $email The address, or anything else (which gives '').
	 */
	public static function normalise( $email ): string {
		return is_string( $email ) ? strtolower( trim( $email ) ) : '';
	}

	/**
	 * A customer set their password through the reset link: the link went to the e-mail address on the
	 * account, so the person who used it can read that mailbox.
	 *
	 * @param mixed $user The user whose password was set (a WP_User).
	 */
	public static function on_password_set( $user ): void {
		if ( ! ( $user instanceof \WP_User ) || $user->ID < 1 ) {
			return;
		}
		$email = self::normalise( $user->user_email );
		if ( '' === $email ) {
			return;
		}
		update_user_meta( $user->ID, self::META_KEY, $email );
	}

	/**
	 * The account's e-mail address changed: what was proved was the old address, so nothing is proved now.
	 * (The check in `is_verified()` would catch it anyway; this removes the stale record.)
	 *
	 * @param int   $user_id       The user.
	 * @param mixed $old_user_data The user as they were before the update (a WP_User).
	 */
	public static function on_profile_update( $user_id, $old_user_data = null ): void {
		if ( ! ( $old_user_data instanceof \WP_User ) ) {
			return;
		}
		$user = get_userdata( (int) $user_id );
		if ( ! ( $user instanceof \WP_User ) ) {
			return;
		}
		if ( self::normalise( $old_user_data->user_email ) !== self::normalise( $user->user_email ) ) {
			delete_user_meta( (int) $user_id, self::META_KEY );
		}
	}

	/**
	 * Whether the shop can prove this customer reads the mailbox of the address they are signed in with.
	 *
	 * True only when the proof on record is for the account's current address, or when a shop that proves
	 * addresses another way says so through the filter. The answer must be exactly `true`: anything else
	 * the filter returns is not a proof.
	 *
	 * @param \WP_User $user The signed-in customer.
	 */
	public static function is_verified( \WP_User $user ): bool {
		$email  = self::normalise( $user->user_email );
		$stored = self::normalise( get_user_meta( $user->ID, self::META_KEY, true ) );
		$proved = '' !== $email && '' !== $stored && hash_equals( $email, $stored );

		/**
		 * Lets a shop assert that a customer's e-mail address is verified some other way.
		 *
		 * Return exactly `true` to say so (the portal then skips its quick check for this customer), or `false`
		 * to withhold a proof the plugin recorded. Only a strict boolean counts.
		 *
		 * @param bool     $proved Whether the plugin recorded a proof for the current address.
		 * @param \WP_User $user   The signed-in customer.
		 * @param string   $email  The customer's current address, trimmed and in lower case.
		 */
		return true === apply_filters( 'welldosu_portal_email_verified', $proved, $user, $email );
	}
}
