<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ETR_REST {

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Only logged-in users may use these endpoints.
	 * Change this if you want to restrict to a specific role/capability.
	 */
	public function permission_check() {
		return is_user_logged_in();
	}

	/**
	 * User-management endpoints (list/create/edit WordPress users, change roles)
	 * are restricted to admins -- unlike the rest of the plugin's endpoints,
	 * which any logged-in user may call.
	 */
	public function permission_check_admin() {
		return ETR_Roles::can_manage_users();
	}

	public function register_routes() {
		register_rest_route(
			'etr/v1',
			'/products',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save_product' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/products',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_products' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/products/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_product' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/products/(?P<id>\d+)',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'update_product' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/products/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'search_product' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/products/(?P<id>\d+)/expiries',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_product_expiries' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/expiries',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save_expiries' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/expiries/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_expiry' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/expiries/by-date',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_expiries_by_date' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/waste',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_waste_items' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/waste',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save_waste_item' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/waste/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_waste_item' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/waste/clear',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'clear_waste_items' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/categories',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_categories' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/categories',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_category' ),
				'permission_callback' => array( $this, 'permission_check_admin' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/categories/(?P<id>\d+)',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'update_category' ),
				'permission_callback' => array( $this, 'permission_check_admin' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/categories/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_category' ),
				'permission_callback' => array( $this, 'permission_check_admin' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/users',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_users' ),
				'permission_callback' => array( $this, 'permission_check_admin' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/users',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_user' ),
				'permission_callback' => array( $this, 'permission_check_admin' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/users/(?P<id>\d+)',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'update_user' ),
				'permission_callback' => array( $this, 'permission_check_admin' ),
			)
		);

		register_rest_route(
			'etr/v1',
			'/users/(?P<id>\d+)/activity',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_user_activity' ),
				'permission_callback' => array( $this, 'permission_check_admin' ),
			)
		);
	}

	/**
	 * Save a new product (barcode + name + article).
	 */
	public function save_product( WP_REST_Request $request ) {
		$barcode     = sanitize_text_field( $request->get_param( 'barcode' ) );
		$name        = sanitize_text_field( $request->get_param( 'name' ) );
		$article     = sanitize_text_field( $request->get_param( 'article' ) );
		$category_id = (int) $request->get_param( 'category_id' );

		if ( empty( $barcode ) || empty( $name ) ) {
			return new WP_Error( 'etr_missing_fields', 'بارکد و نام محصول الزامی است.', array( 'status' => 400 ) );
		}

		if ( $category_id > 0 && ! ETR_DB::find_category_by_id( $category_id ) ) {
			$category_id = 0;
		}

		$existing = ETR_DB::find_product_by_barcode( $barcode );
		if ( $existing ) {
			return new WP_Error( 'etr_duplicate', 'این بارکد قبلاً برای محصول «' . $existing['name'] . '» ثبت شده است.', array( 'status' => 409 ) );
		}

		$current_user_id = get_current_user_id();
		$product_id      = ETR_DB::upsert_product( $barcode, $name, $article, $current_user_id, $category_id > 0 ? $category_id : null );

		$user = wp_get_current_user();
		$message  = "🆕 <b>محصول جدید ثبت شد</b>\n";
		$message .= 'نام: ' . $name . "\n";
		$message .= 'بارکد: <code>' . $barcode . "</code>\n";
		if ( ! empty( $article ) ) {
			$message .= 'کد ارتیکل: ' . $article . "\n";
		}
		if ( $user && $user->exists() ) {
			$message .= 'ثبت‌کننده: ' . $user->display_name;
		}
		ETR_Notify::send_message( $message );

		return rest_ensure_response(
			array(
				'success'    => true,
				'product_id' => $product_id,
			)
		);
	}

	/**
	 * Search a product by barcode.
	 */
	public function search_product( WP_REST_Request $request ) {
		$barcode = sanitize_text_field( $request->get_param( 'barcode' ) );

		if ( empty( $barcode ) ) {
			return new WP_Error( 'etr_missing_barcode', 'بارکد ارسال نشده است.', array( 'status' => 400 ) );
		}

		$product = ETR_DB::find_product_by_barcode( $barcode );

		if ( ! $product ) {
			return new WP_Error( 'etr_not_found', 'محصولی با این بارکد در سیستم ثبت نشده است. ابتدا آن را در صفحه‌ی «ثبت محصول جدید» ثبت کنید.', array( 'status' => 404 ) );
		}

		$expiries = ETR_DB::get_expiries_for_product( $product['id'] );

		return rest_ensure_response(
			array(
				'success'  => true,
				'product'  => $product,
				'expiries' => $expiries,
			)
		);
	}

	/**
	 * Save one or more expiry dates for a product identified by barcode.
	 * Expects: barcode, dates: [ {date: 'YYYY-MM-DD', quantity: ''}, ... ]
	 */
	public function save_expiries( WP_REST_Request $request ) {
		$barcode = sanitize_text_field( $request->get_param( 'barcode' ) );
		$dates   = $request->get_param( 'dates' );

		if ( empty( $barcode ) || empty( $dates ) || ! is_array( $dates ) ) {
			return new WP_Error( 'etr_missing_fields', 'اطلاعات ناقص است.', array( 'status' => 400 ) );
		}

		$product = ETR_DB::find_product_by_barcode( $barcode );
		if ( ! $product ) {
			return new WP_Error( 'etr_not_found', 'محصولی با این بارکد یافت نشد.', array( 'status' => 404 ) );
		}

		$saved      = array();
		$duplicates = array();

		foreach ( $dates as $entry ) {
			$date = isset( $entry['date'] ) ? sanitize_text_field( $entry['date'] ) : '';
			$qty  = isset( $entry['quantity'] ) ? sanitize_text_field( $entry['quantity'] ) : '';

			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				continue;
			}

			$result = ETR_DB::add_expiry( $product['id'], $date, $qty, get_current_user_id() );

			if ( $result['duplicate'] ) {
				$duplicates[] = $date;
				continue;
			}

			$saved[] = $result['id'];

			// No alert is sent here. Every expiry date, no matter when it's
			// registered, is only ever alerted by the nightly cron check
			// (ETR_Cron::run_check(), ~9 PM) once its date is within the
			// configured notify window. This keeps "when was it saved" and
			// "when does the alert go out" fully independent.
		}

		$duplicate_labels = array_map( array( 'ETR_Jalali', 'format_display' ), $duplicates );

		return rest_ensure_response(
			array(
				'success'          => true,
				'saved'            => count( $saved ),
				'duplicate_count'  => count( $duplicates ),
				'duplicate_dates'  => $duplicate_labels,
			)
		);
	}

	/**
	 * List/search products with pagination. Query params: search, page, per_page.
	 */
	public function list_products( WP_REST_Request $request ) {
		$search      = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$page        = max( 1, (int) $request->get_param( 'page' ) ?: 1 );
		$per_page    = min( 50, max( 1, (int) $request->get_param( 'per_page' ) ?: 20 ) );
		$offset      = ( $page - 1 ) * $per_page;
		$category_id = (int) $request->get_param( 'category_id' );

		$products = ETR_DB::search_products( $search, $per_page, $offset, $category_id );
		$total    = ETR_DB::count_products( $search, $category_id );

		return rest_ensure_response(
			array(
				'success'  => true,
				'products' => $products,
				'total'    => $total,
				'page'     => $page,
				'per_page' => $per_page,
			)
		);
	}

	/**
	 * Get a product (by id) along with its registered expiry entries.
	 * Used by the "manage products" screen to show/add expiry dates
	 * without leaving the product edit view.
	 */
	public function get_product_expiries( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );

		if ( empty( $id ) ) {
			return new WP_Error( 'etr_missing_id', 'شناسه نامعتبر است.', array( 'status' => 400 ) );
		}

		$product = ETR_DB::find_product_by_id( $id );
		if ( ! $product ) {
			return new WP_Error( 'etr_not_found', 'این محصول یافت نشد.', array( 'status' => 404 ) );
		}

		$expiries = ETR_DB::get_expiries_for_product( $id );

		return rest_ensure_response(
			array(
				'success'  => true,
				'product'  => $product,
				'expiries' => $expiries,
			)
		);
	}

	/**
	 * Update an existing product's barcode/name/article by ID.
	 */
	public function update_product( WP_REST_Request $request ) {
		$id          = (int) $request->get_param( 'id' );
		$barcode     = sanitize_text_field( $request->get_param( 'barcode' ) );
		$name        = sanitize_text_field( $request->get_param( 'name' ) );
		$article     = sanitize_text_field( $request->get_param( 'article' ) );
		$category_id = (int) $request->get_param( 'category_id' );

		if ( empty( $id ) ) {
			return new WP_Error( 'etr_missing_id', 'شناسه نامعتبر است.', array( 'status' => 400 ) );
		}

		if ( empty( $barcode ) || empty( $name ) ) {
			return new WP_Error( 'etr_missing_fields', 'بارکد و نام محصول الزامی است.', array( 'status' => 400 ) );
		}

		if ( $category_id > 0 && ! ETR_DB::find_category_by_id( $category_id ) ) {
			$category_id = 0;
		}

		$product = ETR_DB::find_product_by_id( $id );
		if ( ! $product ) {
			return new WP_Error( 'etr_not_found', 'این محصول یافت نشد.', array( 'status' => 404 ) );
		}

		$existing = ETR_DB::find_product_by_barcode( $barcode );
		if ( $existing && (int) $existing['id'] !== $id ) {
			return new WP_Error( 'etr_duplicate', 'این بارکد قبلاً برای محصول «' . $existing['name'] . '» ثبت شده است.', array( 'status' => 409 ) );
		}

		ETR_DB::update_product( $id, $barcode, $name, $article, $category_id > 0 ? $category_id : null );

		return rest_ensure_response(
			array(
				'success' => true,
			)
		);
	}

	/**
	 * Delete a product (and its expiry entries) by ID.
	 */
	public function delete_product( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );

		if ( empty( $id ) ) {
			return new WP_Error( 'etr_missing_id', 'شناسه نامعتبر است.', array( 'status' => 400 ) );
		}

		$deleted = ETR_DB::delete_product( $id );

		if ( ! $deleted ) {
			return new WP_Error( 'etr_not_found', 'این محصول یافت نشد.', array( 'status' => 404 ) );
		}

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * Get every expiry entry (from all products) whose expiry_date matches the given date.
	 * Used by the daily expiry report (admin page + frontend shortcode).
	 * Query param: date=YYYY-MM-DD
	 */
	public function get_expiries_by_date( WP_REST_Request $request ) {
		$date        = sanitize_text_field( (string) $request->get_param( 'date' ) );
		$category_id = (int) $request->get_param( 'category_id' );

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return new WP_Error( 'etr_invalid_date', 'تاریخ نامعتبر است.', array( 'status' => 400 ) );
		}

		$expiries = ETR_DB::get_expiries_by_date( $date, $category_id );

		return rest_ensure_response(
			array(
				'success'  => true,
				'date'     => $date,
				'expiries' => $expiries,
			)
		);
	}

	/**
	 * Delete a single expiry entry by its ID.
	 */
	public function delete_expiry( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );

		if ( empty( $id ) ) {
			return new WP_Error( 'etr_missing_id', 'شناسه نامعتبر است.', array( 'status' => 400 ) );
		}

		$deleted = ETR_DB::delete_expiry( $id );

		if ( ! $deleted ) {
			return new WP_Error( 'etr_not_found', 'این تاریخ انقضا یافت نشد.', array( 'status' => 404 ) );
		}

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * List every item currently on the shared "waste file" staging list.
	 */
	public function list_waste_items( WP_REST_Request $request ) {
		$category_id = (int) $request->get_param( 'category_id' );

		return rest_ensure_response(
			array(
				'success' => true,
				'items'   => ETR_DB::get_waste_items( $category_id ),
			)
		);
	}

	/**
	 * Add a product (found by barcode) with a quantity to the waste staging
	 * list. If the product is already on the list, its quantity is combined
	 * with the new one rather than creating a duplicate row.
	 */
	public function save_waste_item( WP_REST_Request $request ) {
		$barcode  = sanitize_text_field( $request->get_param( 'barcode' ) );
		$quantity = sanitize_text_field( $request->get_param( 'quantity' ) );

		if ( empty( $barcode ) || '' === $quantity ) {
			return new WP_Error( 'etr_missing_fields', 'بارکد و تعداد الزامی است.', array( 'status' => 400 ) );
		}

		if ( ! is_numeric( $quantity ) ) {
			return new WP_Error( 'etr_invalid_quantity', 'تعداد باید عدد باشد.', array( 'status' => 400 ) );
		}

		$product = ETR_DB::find_product_by_barcode( $barcode );
		if ( ! $product ) {
			return new WP_Error( 'etr_not_found', 'محصولی با این بارکد یافت نشد.', array( 'status' => 404 ) );
		}

		ETR_DB::add_waste_item( $product['id'], $quantity );

		return rest_ensure_response(
			array(
				'success' => true,
				'items'   => ETR_DB::get_waste_items(),
			)
		);
	}

	/**
	 * Remove a single item from the waste staging list by its ID.
	 */
	public function delete_waste_item( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );

		if ( empty( $id ) ) {
			return new WP_Error( 'etr_missing_id', 'شناسه نامعتبر است.', array( 'status' => 400 ) );
		}

		$deleted = ETR_DB::delete_waste_item( $id );

		if ( ! $deleted ) {
			return new WP_Error( 'etr_not_found', 'این مورد یافت نشد.', array( 'status' => 404 ) );
		}

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * Empty the whole waste staging list. Called by the frontend right after
	 * the Excel file has been generated and downloaded, so the next round
	 * starts from an empty list.
	 */
	public function clear_waste_items( WP_REST_Request $request ) {
		ETR_DB::clear_waste_items();
		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * List all product categories (e.g. لبنیات، نوشیدنی), each with a count
	 * of how many products are currently assigned to it. Any logged-in user
	 * may read this list (needed to populate the category dropdowns on the
	 * registration/edit forms and the report/waste filters).
	 */
	public function list_categories( WP_REST_Request $request ) {
		return rest_ensure_response(
			array(
				'success'    => true,
				'categories' => ETR_DB::get_categories(),
			)
		);
	}

	/**
	 * Create a new category. Restricted to admins/store managers so the
	 * category list stays a small, deliberate set instead of growing a
	 * near-duplicate entry every time someone mistypes it.
	 */
	public function create_category( WP_REST_Request $request ) {
		$name = sanitize_text_field( (string) $request->get_param( 'name' ) );

		if ( empty( $name ) ) {
			return new WP_Error( 'etr_missing_fields', 'نام دسته‌بندی الزامی است.', array( 'status' => 400 ) );
		}

		$category_id = ETR_DB::create_category( $name );

		return rest_ensure_response(
			array(
				'success'     => true,
				'category_id' => $category_id,
			)
		);
	}

	/**
	 * Rename an existing category.
	 */
	public function update_category( WP_REST_Request $request ) {
		$id   = (int) $request->get_param( 'id' );
		$name = sanitize_text_field( (string) $request->get_param( 'name' ) );

		if ( empty( $id ) ) {
			return new WP_Error( 'etr_missing_id', 'شناسه نامعتبر است.', array( 'status' => 400 ) );
		}

		if ( empty( $name ) ) {
			return new WP_Error( 'etr_missing_fields', 'نام دسته‌بندی الزامی است.', array( 'status' => 400 ) );
		}

		if ( ! ETR_DB::find_category_by_id( $id ) ) {
			return new WP_Error( 'etr_not_found', 'این دسته‌بندی یافت نشد.', array( 'status' => 404 ) );
		}

		ETR_DB::update_category( $id, $name );

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * Delete a category. Products assigned to it fall back to "بدون
	 * دسته‌بندی" rather than being deleted themselves.
	 */
	public function delete_category( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );

		if ( empty( $id ) ) {
			return new WP_Error( 'etr_missing_id', 'شناسه نامعتبر است.', array( 'status' => 400 ) );
		}

		if ( ! ETR_DB::find_category_by_id( $id ) ) {
			return new WP_Error( 'etr_not_found', 'این دسته‌بندی یافت نشد.', array( 'status' => 404 ) );
		}

		ETR_DB::delete_category( $id );

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * List/search WordPress users, with each user's role and how many
	 * products/expiry dates they've registered in this plugin.
	 * Query params: search, page, per_page.
	 */
	public function list_users( WP_REST_Request $request ) {
		$search   = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$page     = max( 1, (int) $request->get_param( 'page' ) ?: 1 );
		$per_page = min( 50, max( 1, (int) $request->get_param( 'per_page' ) ?: 20 ) );

		$args = array(
			'number' => $per_page,
			'offset' => ( $page - 1 ) * $per_page,
			'orderby' => 'display_name',
			'order'   => 'ASC',
		);

		$managed_roles = ETR_Roles::managed_role_slugs();
		if ( ! empty( $managed_roles ) ) {
			$args['role__in'] = $managed_roles;
		}

		// A store manager (not a full site Administrator) never sees their
		// own account in this list.
		if ( ! current_user_can( 'manage_options' ) ) {
			$args['exclude'] = array( get_current_user_id() );
		}

		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}

		$query = new WP_User_Query( $args );
		$users = array();

		foreach ( $query->get_results() as $wp_user ) {
			$users[] = array(
				'id'            => $wp_user->ID,
				'display_name'  => $wp_user->display_name,
				'user_email'    => $wp_user->user_email,
				'roles'         => $wp_user->roles,
				'products_count'  => ETR_DB::count_products_by_user( $wp_user->ID ),
				'expiries_count'  => ETR_DB::count_expiries_by_user( $wp_user->ID ),
			);
		}

		return rest_ensure_response(
			array(
				'success'  => true,
				'users'    => $users,
				'total'    => (int) $query->get_total(),
				'page'     => $page,
				'per_page' => $per_page,
				'roles'    => array_intersect_key(
					wp_roles()->get_names(),
					array_flip( ETR_Roles::assignable_role_slugs_for_current_user() )
				),
			)
		);
	}

	/**
	 * Create a new WordPress user with a given role. If no password is
	 * supplied, a strong one is generated automatically and the standard
	 * WordPress "set your password" email is sent to the new user.
	 */
	public function create_user( WP_REST_Request $request ) {
		$username     = sanitize_user( (string) $request->get_param( 'username' ) );
		$email        = sanitize_email( (string) $request->get_param( 'email' ) );
		$display_name = sanitize_text_field( (string) $request->get_param( 'display_name' ) );
		$password     = (string) $request->get_param( 'password' );
		$role         = sanitize_key( (string) $request->get_param( 'role' ) );

		if ( empty( $username ) || empty( $email ) || empty( $role ) ) {
			return new WP_Error( 'etr_missing_fields', 'نام کاربری، ایمیل و نقش الزامی است.', array( 'status' => 400 ) );
		}

		if ( ! is_email( $email ) ) {
			return new WP_Error( 'etr_invalid_email', 'ایمیل نامعتبر است.', array( 'status' => 400 ) );
		}

		if ( ! in_array( $role, ETR_Roles::assignable_role_slugs_for_current_user(), true ) ) {
			return new WP_Error( 'etr_invalid_role', 'شما اجازه‌ی افزودن کاربر با این نقش را ندارید.', array( 'status' => 403 ) );
		}

		if ( username_exists( $username ) ) {
			return new WP_Error( 'etr_duplicate_user', 'این نام کاربری قبلاً استفاده شده است.', array( 'status' => 409 ) );
		}

		if ( email_exists( $email ) ) {
			return new WP_Error( 'etr_duplicate_email', 'این ایمیل قبلاً برای کاربر دیگری ثبت شده است.', array( 'status' => 409 ) );
		}

		$generated_password = empty( $password );
		if ( $generated_password ) {
			$password = wp_generate_password( 16 );
		}

		$user_id = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_email'   => $email,
				'user_pass'    => $password,
				'display_name' => ! empty( $display_name ) ? $display_name : $username,
				'role'         => $role,
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return new WP_Error( 'etr_user_create_failed', $user_id->get_error_message(), array( 'status' => 400 ) );
		}

		if ( $generated_password ) {
			wp_new_user_notification( $user_id, null, 'both' );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'user_id' => $user_id,
			)
		);
	}

	/**
	 * Update an existing user's display name and/or role.
	 */
	public function update_user( WP_REST_Request $request ) {
		$id           = (int) $request->get_param( 'id' );
		$display_name = sanitize_text_field( (string) $request->get_param( 'display_name' ) );
		$role         = sanitize_key( (string) $request->get_param( 'role' ) );

		if ( empty( $id ) ) {
			return new WP_Error( 'etr_missing_id', 'شناسه نامعتبر است.', array( 'status' => 400 ) );
		}

		$wp_user = get_userdata( $id );
		if ( ! $wp_user ) {
			return new WP_Error( 'etr_not_found', 'این کاربر یافت نشد.', array( 'status' => 404 ) );
		}

		if ( empty( $display_name ) || empty( $role ) ) {
			return new WP_Error( 'etr_missing_fields', 'نام و نقش الزامی است.', array( 'status' => 400 ) );
		}

		if ( ! ETR_Roles::current_user_may_target( $wp_user ) ) {
			return new WP_Error( 'etr_forbidden', 'شما اجازه‌ی ویرایش این کاربر را ندارید.', array( 'status' => 403 ) );
		}

		if ( ! in_array( $role, ETR_Roles::assignable_role_slugs_for_current_user(), true ) ) {
			return new WP_Error( 'etr_invalid_role', 'شما اجازه‌ی تنظیم این نقش را ندارید.', array( 'status' => 403 ) );
		}

		if ( $id === get_current_user_id() && ! in_array( $role, $wp_user->roles, true ) ) {
			return new WP_Error( 'etr_self_role_change', 'برای جلوگیری از قفل‌شدن دسترسی، نمی‌توانید نقش خودتان را تغییر دهید.', array( 'status' => 400 ) );
		}

		wp_update_user(
			array(
				'ID'           => $id,
				'display_name' => $display_name,
			)
		);

		$wp_user->set_role( $role );

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * What has a specific user registered: their products and their expiry
	 * date entries (each capped at 200 rows, newest first).
	 */
	public function get_user_activity( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );

		if ( empty( $id ) ) {
			return new WP_Error( 'etr_missing_id', 'شناسه نامعتبر است.', array( 'status' => 400 ) );
		}

		$wp_user = get_userdata( $id );
		if ( ! $wp_user ) {
			return new WP_Error( 'etr_not_found', 'این کاربر یافت نشد.', array( 'status' => 404 ) );
		}

		if ( ! ETR_Roles::current_user_may_target( $wp_user ) ) {
			return new WP_Error( 'etr_forbidden', 'شما اجازه‌ی مشاهده‌ی این کاربر را ندارید.', array( 'status' => 403 ) );
		}

		return rest_ensure_response(
			array(
				'success'  => true,
				'user'     => array(
					'id'           => $wp_user->ID,
					'display_name' => $wp_user->display_name,
					'user_email'   => $wp_user->user_email,
					'roles'        => $wp_user->roles,
				),
				'products' => ETR_DB::get_products_by_user( $id ),
				'expiries' => ETR_DB::get_expiries_by_user( $id ),
			)
		);
	}
}
