<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central place for the "who can manage users, and which roles" rules used
 * by the [etr_manage_users] page and its REST endpoints.
 *
 * The three roles involved (پرسنل / دستیار / مسئول) are created
 * outside this plugin (e.g. by a role-editor plugin), so we don't know their
 * slugs in advance -- we look them up at runtime by their Persian display
 * name, which is what the site owner actually knows and typed.
 */
class ETR_Roles {

	const LABEL_STAFF     = 'پرسنل';
	const LABEL_ASSISTANT = 'دستیار';
	const LABEL_MANAGER   = 'مسئول';

	/**
	 * Find a role's slug by its display name (label). Returns null if no
	 * role with that exact label exists on this site.
	 */
	public static function slug_for_label( $label ) {
		$names = wp_roles()->get_names();
		$slug  = array_search( $label, $names, true );
		return $slug ? $slug : null;
	}

	/**
	 * The 3 roles the manage-users page is scoped to (whatever subset of
	 * them actually exists on this site).
	 */
	public static function managed_role_slugs() {
		return array_values(
			array_filter(
				array(
					self::slug_for_label( self::LABEL_STAFF ),
					self::slug_for_label( self::LABEL_ASSISTANT ),
					self::slug_for_label( self::LABEL_MANAGER ),
				)
			)
		);
	}

	/**
	 * Roles the CURRENT user is allowed to see in the role dropdown / assign
	 * to another user: a site Administrator can assign all 3; a "مسئول
	 * فروشگاه" (store manager) can only assign پرسنل/دستیار, never another
	 * مسئول.
	 */
	public static function assignable_role_slugs_for_current_user() {
		if ( current_user_can( 'manage_options' ) ) {
			return self::managed_role_slugs();
		}

		return array_values(
			array_filter(
				array(
					self::slug_for_label( self::LABEL_STAFF ),
					self::slug_for_label( self::LABEL_ASSISTANT ),
				)
			)
		);
	}

	/**
	 * Whether the given (or current) WP user holds the "مسئول" role.
	 */
	public static function is_store_manager( $wp_user = null ) {
		$wp_user = $wp_user ? $wp_user : wp_get_current_user();
		$slug    = self::slug_for_label( self::LABEL_MANAGER );
		return $slug && in_array( $slug, (array) $wp_user->roles, true );
	}

	/**
	 * Who may open/use the [etr_manage_users] page at all: real site
	 * Administrators, plus users with the "مسئول" role.
	 */
	public static function can_manage_users() {
		return current_user_can( 'manage_options' ) || self::is_store_manager();
	}

	/**
	 * Whether the current (non-Administrator) viewer is allowed to view/edit
	 * a given target user at all -- a store manager may only act on
	 * پرسنل/دستیار/مسئول accounts, never an Administrator or any
	 * other role outside this plugin's scope.
	 */
	public static function current_user_may_target( $target_wp_user ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		$managed = self::managed_role_slugs();
		return (bool) array_intersect( (array) $target_wp_user->roles, $managed );
	}
}
