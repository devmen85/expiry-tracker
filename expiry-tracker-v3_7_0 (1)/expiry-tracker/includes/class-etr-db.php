<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ETR_DB {

	public static function products_table() {
		global $wpdb;
		return $wpdb->prefix . 'etr_products';
	}

	public static function expiries_table() {
		global $wpdb;
		return $wpdb->prefix . 'etr_expiries';
	}

	public static function waste_table() {
		global $wpdb;
		return $wpdb->prefix . 'etr_waste_items';
	}

	public static function activity_table() {
		global $wpdb;
		return $wpdb->prefix . 'etr_activity_log';
	}

	public static function categories_table() {
		global $wpdb;
		return $wpdb->prefix . 'etr_categories';
	}

	/**
	 * Create custom tables on activation.
	 */
	public static function create_tables() {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		$products_table   = self::products_table();
		$expiries_table   = self::expiries_table();
		$waste_table      = self::waste_table();
		$activity_table   = self::activity_table();
		$categories_table = self::categories_table();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql1 = "CREATE TABLE {$products_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			barcode VARCHAR(100) NOT NULL,
			name VARCHAR(255) NOT NULL,
			article VARCHAR(100) DEFAULT '',
			category_id BIGINT UNSIGNED DEFAULT NULL,
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY barcode (barcode),
			KEY created_by (created_by),
			KEY category_id (category_id)
		) {$charset_collate};";

		$sql5 = "CREATE TABLE {$categories_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(150) NOT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY name (name)
		) {$charset_collate};";

		$sql2 = "CREATE TABLE {$expiries_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			product_id BIGINT UNSIGNED NOT NULL,
			expiry_date DATE NOT NULL,
			quantity VARCHAR(50) DEFAULT '',
			notified TINYINT(1) NOT NULL DEFAULT 0,
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY product_id (product_id),
			KEY expiry_date (expiry_date),
			KEY created_by (created_by)
		) {$charset_collate};";

		$sql3 = "CREATE TABLE {$waste_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			product_id BIGINT UNSIGNED NOT NULL,
			quantity VARCHAR(50) NOT NULL DEFAULT '0',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY product_id (product_id)
		) {$charset_collate};";

		$sql4 = "CREATE TABLE {$activity_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			type VARCHAR(20) NOT NULL,
			product_id BIGINT UNSIGNED NOT NULL,
			expiry_date DATE DEFAULT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY product_id (product_id)
		) {$charset_collate};";

		dbDelta( $sql1 );
		dbDelta( $sql2 );
		dbDelta( $sql3 );
		dbDelta( $sql4 );
		dbDelta( $sql5 );
	}

	/**
	 * Create a new category, or return the ID of an existing one with the
	 * same name (case-sensitive match on the DB's collation) -- so re-adding
	 * "لبنیات" twice never creates a duplicate row.
	 */
	public static function create_category( $name ) {
		global $wpdb;
		$table = self::categories_table();

		$existing_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE name = %s", $name ) );
		if ( $existing_id ) {
			return (int) $existing_id;
		}

		$wpdb->insert(
			$table,
			array(
				'name'       => $name,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Rename an existing category.
	 */
	public static function update_category( $category_id, $name ) {
		global $wpdb;
		$table = self::categories_table();

		return $wpdb->update(
			$table,
			array( 'name' => $name ),
			array( 'id' => $category_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Delete a category. Products that were assigned to it fall back to
	 * "بدون دسته‌بندی" (category_id = NULL) rather than being deleted.
	 */
	public static function delete_category( $category_id ) {
		global $wpdb;
		$table          = self::categories_table();
		$products_table = self::products_table();

		$wpdb->update(
			$products_table,
			array( 'category_id' => null ),
			array( 'category_id' => $category_id ),
			array( '%d' ),
			array( '%d' )
		);

		return $wpdb->delete( $table, array( 'id' => $category_id ), array( '%d' ) );
	}

	/**
	 * All categories, alphabetically, each with a count of how many products
	 * are currently assigned to it (used to show/hide the "delete" action
	 * and to give the admin a sense of how each category is used).
	 */
	public static function get_categories() {
		global $wpdb;
		$table          = self::categories_table();
		$products_table = self::products_table();

		$sql = "SELECT c.*,
					( SELECT COUNT(*) FROM {$products_table} p WHERE p.category_id = c.id ) AS product_count
				FROM {$table} c
				ORDER BY c.name ASC";

		return $wpdb->get_results( $sql, ARRAY_A );
	}

	/**
	 * Single category by ID.
	 */
	public static function find_category_by_id( $category_id ) {
		global $wpdb;
		$table = self::categories_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $category_id ), ARRAY_A );
	}

	/**
	 * Log that a user submitted something (a product registration or an
	 * expiry-date entry) -- recorded every time this happens, even if the
	 * product/date already existed and nothing new was inserted into
	 * etr_products/etr_expiries. This is what the "manage users" activity
	 * view is built from, so that re-scanning something someone else
	 * already registered still shows up under the person who scanned it,
	 * instead of only ever crediting whoever touched it first.
	 */
	public static function log_activity( $user_id, $type, $product_id, $expiry_date = null ) {
		global $wpdb;
		$table = self::activity_table();

		$wpdb->insert(
			$table,
			array(
				'user_id'     => $user_id,
				'type'        => $type,
				'product_id'  => $product_id,
				'expiry_date' => $expiry_date,
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * Insert a new product or update name/article if barcode already exists.
	 * $created_by is only stored on first insert (who originally registered the
	 * product); it is left untouched when updating an existing barcode.
	 */
	public static function upsert_product( $barcode, $name, $article, $created_by = 0, $category_id = null ) {
		global $wpdb;
		$table = self::products_table();

		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE barcode = %s", $barcode ) );

		if ( $existing ) {
			$wpdb->update(
				$table,
				array(
					'name'        => $name,
					'article'     => $article,
					'category_id' => $category_id,
				),
				array( 'id' => $existing->id ),
				array( '%s', '%s', '%d' ),
				array( '%d' )
			);
			return $existing->id;
		}

		$wpdb->insert(
			$table,
			array(
				'barcode'     => $barcode,
				'name'        => $name,
				'article'     => $article,
				'category_id' => $category_id,
				'created_by'  => $created_by,
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%d', '%d', '%s' )
		);

		return $wpdb->insert_id;
	}

	/**
	 * Find a product by barcode.
	 */
	public static function find_product_by_barcode( $barcode ) {
		global $wpdb;
		$table            = self::products_table();
		$categories_table = self::categories_table();

		$sql = "SELECT p.*, c.name AS category_name
				FROM {$table} p
				LEFT JOIN {$categories_table} c ON c.id = p.category_id
				WHERE p.barcode = %s";

		return $wpdb->get_row( $wpdb->prepare( $sql, $barcode ), ARRAY_A );
	}

	/**
	 * Find a product by ID.
	 */
	public static function find_product_by_id( $product_id ) {
		global $wpdb;
		$table            = self::products_table();
		$categories_table = self::categories_table();

		$sql = "SELECT p.*, c.name AS category_name
				FROM {$table} p
				LEFT JOIN {$categories_table} c ON c.id = p.category_id
				WHERE p.id = %d";

		return $wpdb->get_row( $wpdb->prepare( $sql, $product_id ), ARRAY_A );
	}

	/**
	 * Update an existing product's barcode/name/article/category by ID.
	 */
	public static function update_product( $product_id, $barcode, $name, $article, $category_id = null ) {
		global $wpdb;
		$table = self::products_table();

		return $wpdb->update(
			$table,
			array(
				'barcode'     => $barcode,
				'name'        => $name,
				'article'     => $article,
				'category_id' => $category_id,
			),
			array( 'id' => $product_id ),
			array( '%s', '%s', '%s', '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Add an expiry date entry for a product — unless that exact date is
	 * already registered for this product, in which case the existing row
	 * is returned untouched. A product can only have one entry per calendar
	 * date; re-scanning the same barcode with a date already on file must
	 * not create a second row for it.
	 *
	 * @return array{id:int,duplicate:bool}
	 */
	public static function add_expiry( $product_id, $expiry_date, $quantity = '', $created_by = 0 ) {
		global $wpdb;
		$table = self::expiries_table();

		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE product_id = %d AND expiry_date = %s",
				$product_id,
				$expiry_date
			)
		);

		if ( $existing_id ) {
			return array(
				'id'        => (int) $existing_id,
				'duplicate' => true,
			);
		}

		$wpdb->insert(
			$table,
			array(
				'product_id'  => $product_id,
				'expiry_date' => $expiry_date,
				'quantity'    => $quantity,
				'notified'    => 0,
				'created_by'  => $created_by,
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%d', '%s' )
		);

		return array(
			'id'        => (int) $wpdb->insert_id,
			'duplicate' => false,
		);
	}

	/**
	 * Get all expiry entries for a given product.
	 */
	public static function get_expiries_for_product( $product_id ) {
		global $wpdb;
		$table = self::expiries_table();
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE product_id = %d ORDER BY expiry_date ASC", $product_id ),
			ARRAY_A
		);
	}

	/**
	 * Get expiry entries whose expiry_date is on or before
	 * the given target date. Using "<= target_date" instead of an exact
	 * match means an entry that was registered too late to be caught by a
	 * previous day's cron run (e.g. added after that day's 9 PM check
	 * already fired) still gets picked up and alerted on a later run,
	 * instead of being silently skipped forever once its one matching day
	 * has passed.
	 *
	 * Note: this intentionally does NOT filter by `notified`, so an entry
	 * keeps being returned (and re-alerted) on every run until it is
	 * removed -- alerts are allowed to repeat rather than firing only once.
	 */
	public static function get_due_expiries( $target_date ) {
		global $wpdb;
		$expiries_table = self::expiries_table();
		$products_table = self::products_table();

		$sql = "SELECT e.*, p.name AS product_name, p.article AS product_article, p.barcode AS product_barcode
				FROM {$expiries_table} e
				INNER JOIN {$products_table} p ON p.id = e.product_id
				WHERE e.expiry_date <= %s";

		return $wpdb->get_results( $wpdb->prepare( $sql, $target_date ), ARRAY_A );
	}

	/**
	 * Get all expiry entries (any notified status) whose expiry_date equals a given date,
	 * joined with product info, ordered by product name — used by the daily expiry report.
	 */
	public static function get_expiries_by_date( $target_date, $category_id = 0 ) {
		global $wpdb;
		$expiries_table   = self::expiries_table();
		$products_table   = self::products_table();
		$categories_table = self::categories_table();

		$sql = "SELECT e.*, p.name AS product_name, p.article AS product_article, p.barcode AS product_barcode,
					p.category_id AS product_category_id, c.name AS product_category_name
				FROM {$expiries_table} e
				INNER JOIN {$products_table} p ON p.id = e.product_id
				LEFT JOIN {$categories_table} c ON c.id = p.category_id
				WHERE e.expiry_date = %s";

		$params = array( $target_date );

		if ( $category_id > 0 ) {
			$sql     .= ' AND p.category_id = %d';
			$params[] = $category_id;
		}

		$sql .= ' ORDER BY p.name ASC, e.id ASC';

		return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
	}

	/**
	 * Mark an expiry entry as notified. Kept for reporting/history only —
	 * get_due_expiries() does not filter on this flag, so setting it does
	 * NOT stop a due entry from being alerted again on the next run; alerts
	 * are intentionally allowed to repeat instead of firing only once.
	 */
	public static function mark_notified( $expiry_id ) {
		global $wpdb;
		$table = self::expiries_table();
		$wpdb->update( $table, array( 'notified' => 1 ), array( 'id' => $expiry_id ), array( '%d' ), array( '%d' ) );
	}

	/**
	 * Delete a single expiry entry by ID. Returns number of rows deleted.
	 */
	public static function delete_expiry( $expiry_id ) {
		global $wpdb;
		$table = self::expiries_table();
		return $wpdb->delete( $table, array( 'id' => $expiry_id ), array( '%d' ) );
	}

	/**
	 * Auto-cleanup: delete expiry entries that were forgotten — i.e. their
	 * expiry_date is older than $days_after days ago. Used by the daily cron
	 * so an expiry date that nobody removed doesn't linger forever.
	 * Returns the number of rows deleted.
	 */
	public static function delete_stale_expiries( $days_after ) {
		global $wpdb;
		$table = self::expiries_table();

		$cutoff_date = date( 'Y-m-d', strtotime( "-{$days_after} day", current_time( 'timestamp' ) ) );

		return $wpdb->query(
			$wpdb->prepare( "DELETE FROM {$table} WHERE expiry_date < %s", $cutoff_date )
		);
	}

	/**
	 * Search products by barcode, name, or article. Empty search returns all, newest first.
	 */
	public static function search_products( $search = '', $per_page = 20, $offset = 0, $category_id = 0 ) {
		global $wpdb;
		$table            = self::products_table();
		$categories_table = self::categories_table();

		$where  = array();
		$params = array();

		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(p.barcode LIKE %s OR p.name LIKE %s OR p.article LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		if ( $category_id > 0 ) {
			$where[]  = 'p.category_id = %d';
			$params[] = $category_id;
		}

		$where_sql = $where ? ( 'WHERE ' . implode( ' AND ', $where ) ) : '';

		$params[] = $per_page;
		$params[] = $offset;

		$sql = "SELECT p.*, c.name AS category_name
				FROM {$table} p
				LEFT JOIN {$categories_table} c ON c.id = p.category_id
				{$where_sql}
				ORDER BY p.id DESC LIMIT %d OFFSET %d";

		return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
	}

	/**
	 * Count products matching an optional search term and/or category (for pagination).
	 */
	public static function count_products( $search = '', $category_id = 0 ) {
		global $wpdb;
		$table = self::products_table();

		$where  = array();
		$params = array();

		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(barcode LIKE %s OR name LIKE %s OR article LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		if ( $category_id > 0 ) {
			$where[]  = 'category_id = %d';
			$params[] = $category_id;
		}

		$where_sql = $where ? ( 'WHERE ' . implode( ' AND ', $where ) ) : '';

		if ( ! $params ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		}

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} {$where_sql}", $params ) );
	}

	/**
	 * Get products registered (created_by) by a specific user, newest first
	 * -- credit goes only to whoever was first to register that barcode.
	 * Used by the "manage users" screen to show what a user has registered.
	 */
	public static function get_products_by_user( $user_id, $limit = 200 ) {
		global $wpdb;
		$table = self::products_table();
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE created_by = %d ORDER BY id DESC LIMIT %d", $user_id, $limit ),
			ARRAY_A
		);
	}

	/**
	 * Get expiry entries registered (created_by) by a specific user, joined
	 * with product info, newest first -- credit goes only to whoever was
	 * first to add that exact date for that product. Used by the "manage
	 * users" screen.
	 */
	public static function get_expiries_by_user( $user_id, $limit = 200 ) {
		global $wpdb;
		$expiries_table = self::expiries_table();
		$products_table = self::products_table();

		$sql = "SELECT e.*, p.name AS product_name, p.article AS product_article, p.barcode AS product_barcode
				FROM {$expiries_table} e
				INNER JOIN {$products_table} p ON p.id = e.product_id
				WHERE e.created_by = %d
				ORDER BY e.id DESC
				LIMIT %d";

		return $wpdb->get_results( $wpdb->prepare( $sql, $user_id, $limit ), ARRAY_A );
	}

	/**
	 * Count of products registered by a specific user (first-registrant only).
	 */
	public static function count_products_by_user( $user_id ) {
		global $wpdb;
		$table = self::products_table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_by = %d", $user_id ) );
	}

	/**
	 * Count of expiry entries registered by a specific user (first-registrant only).
	 */
	public static function count_expiries_by_user( $user_id ) {
		global $wpdb;
		$table = self::expiries_table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_by = %d", $user_id ) );
	}

	/**
	 * Delete a product and all of its expiry entries.
	 */
	public static function delete_product( $product_id ) {
		global $wpdb;
		$products_table = self::products_table();
		$expiries_table = self::expiries_table();

		$wpdb->delete( $expiries_table, array( 'product_id' => $product_id ), array( '%d' ) );
		return $wpdb->delete( $products_table, array( 'id' => $product_id ), array( '%d' ) );
	}

	/**
	 * Add a product to the shared "waste file" staging list used by
	 * [etr_build_waste_file]. If the product is already on the list, its
	 * quantity is increased (numerically, where possible) instead of adding
	 * a second row -- so re-scanning the same barcode later just adds to the
	 * running count for that product.
	 */
	public static function add_waste_item( $product_id, $quantity ) {
		global $wpdb;
		$table = self::waste_table();

		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE product_id = %d", $product_id ) );

		if ( $existing ) {
			$combined = (float) $existing->quantity + (float) $quantity;
			$new_qty  = ( floor( $combined ) == $combined ) ? (string) (int) $combined : (string) $combined;

			$wpdb->update(
				$table,
				array( 'quantity' => $new_qty ),
				array( 'id' => $existing->id ),
				array( '%s' ),
				array( '%d' )
			);

			return (int) $existing->id;
		}

		$wpdb->insert(
			$table,
			array(
				'product_id' => $product_id,
				'quantity'   => $quantity,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Get every item currently on the shared waste-file staging list,
	 * joined with product info, oldest first (the order items were added).
	 */
	public static function get_waste_items( $category_id = 0 ) {
		global $wpdb;
		$waste_table      = self::waste_table();
		$products_table   = self::products_table();
		$categories_table = self::categories_table();

		$sql = "SELECT w.*, p.name AS product_name, p.article AS product_article, p.barcode AS product_barcode,
					p.category_id AS product_category_id, c.name AS product_category_name
				FROM {$waste_table} w
				INNER JOIN {$products_table} p ON p.id = w.product_id
				LEFT JOIN {$categories_table} c ON c.id = p.category_id";

		if ( $category_id > 0 ) {
			$sql .= $wpdb->prepare( ' WHERE p.category_id = %d', $category_id );
		}

		$sql .= ' ORDER BY w.id ASC';

		return $wpdb->get_results( $sql, ARRAY_A );
	}

	/**
	 * Remove a single item from the waste staging list.
	 */
	public static function delete_waste_item( $id ) {
		global $wpdb;
		$table = self::waste_table();
		return $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Empty the whole waste staging list -- used right after a file has
	 * been built, so the next round starts fresh.
	 */
	public static function clear_waste_items() {
		global $wpdb;
		$table = self::waste_table();
		return $wpdb->query( "TRUNCATE TABLE {$table}" );
	}

	/**
	 * Count of items currently on the waste staging list.
	 */
	public static function count_waste_items() {
		global $wpdb;
		$table = self::waste_table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}
}
