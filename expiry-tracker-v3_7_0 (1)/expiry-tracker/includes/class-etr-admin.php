<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ETR_Admin {

	/**
	 * Hook suffixes of this plugin's admin pages, set by add_menu() and used by
	 * enqueue_assets() to load etr-style.css consistently on all of them (and the
	 * report script only on the report page).
	 */
	private $settings_page_hook   = '';
	private $products_page_hook   = '';
	private $report_page_hook     = '';
	private $categories_page_hook = '';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_etr_send_test_bale', array( $this, 'handle_test_message_bale' ) );
		add_action( 'admin_post_etr_run_check_now', array( $this, 'handle_run_check_now' ) );
		add_action( 'admin_post_etr_delete_product', array( $this, 'handle_delete_product' ) );
		add_action( 'admin_post_etr_add_category', array( $this, 'handle_add_category' ) );
		add_action( 'admin_post_etr_rename_category', array( $this, 'handle_rename_category' ) );
		add_action( 'admin_post_etr_delete_category', array( $this, 'handle_delete_category' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function add_menu() {
		$this->settings_page_hook = add_options_page(
			'تنظیمات تاریخ انقضا',
			'تاریخ انقضا',
			'manage_options',
			'etr-settings',
			array( $this, 'render_page' )
		);

		$this->products_page_hook = add_options_page(
			'مدیریت محصولات',
			'محصولات (حذف/سرچ)',
			'manage_options',
			'etr-products',
			array( $this, 'render_products_page' )
		);

		$this->report_page_hook = add_options_page(
			'گزارش تاریخ انقضاها',
			'گزارش تاریخ انقضاها',
			'manage_options',
			'etr-expiry-report',
			array( $this, 'render_expiry_report_page' )
		);

		$this->categories_page_hook = add_options_page(
			'دسته‌بندی محصولات',
			'دسته‌بندی محصولات',
			'manage_options',
			'etr-categories',
			array( $this, 'render_categories_page' )
		);
	}

	/**
	 * Load etr-style.css on all three plugin admin pages (so the back button and
	 * overall look stay identical to the frontend), and the report script + localized
	 * REST data only on the report page.
	 */
	public function enqueue_assets( $hook ) {
		$plugin_hooks = array( $this->settings_page_hook, $this->products_page_hook, $this->report_page_hook, $this->categories_page_hook );

		if ( ! in_array( $hook, $plugin_hooks, true ) ) {
			return;
		}

		wp_enqueue_style( 'etr-style', ETR_URL . 'assets/css/etr-style.css', array(), ETR_VERSION );

		if ( $hook !== $this->report_page_hook ) {
			return;
		}

		wp_enqueue_script( 'etr-expiry-report', ETR_URL . 'assets/js/etr-expiry-report.js', array(), ETR_VERSION, true );

		wp_localize_script(
			'etr-expiry-report',
			'etrData',
			array(
				'restUrl'    => esc_url_raw( rest_url( 'etr/v1' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'isLoggedIn' => is_user_logged_in(),
			)
		);
	}

	public function render_expiry_report_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1>گزارش تاریخ انقضاها</h1>
			<p>یک تاریخ را انتخاب کنید تا تمام محصولاتی که تاریخ انقضایشان در آن روز است نمایش داده شود. هر ردیف را می‌توانید پس از جمع‌آوری از سطح فروش حذف کنید.</p>
			<?php echo ETR_Shortcodes::render_expiry_report_markup( admin_url( 'options-general.php?page=etr-settings' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
		<?php
	}

	public function register_settings() {
		register_setting( 'etr_settings_group', 'etr_bale_token' );
		register_setting( 'etr_settings_group', 'etr_bale_chat_id' );
		register_setting(
			'etr_settings_group',
			'etr_notify_levels',
			array( 'sanitize_callback' => array( $this, 'sanitize_notify_levels' ) )
		);
		register_setting( 'etr_settings_group', 'etr_auto_delete_days_after' );
	}

	/**
	 * Turn the settings page's repeated etr_level_days[] / etr_level_color[]
	 * / etr_level_hour[] fields into the
	 * ['days' => int, 'color' => string, 'hour' => int 0-23][] shape
	 * ETR_Cron expects, dropping any row the admin left blank/zero (that's
	 * how a level is "removed" from the UI without needing a JS add/remove
	 * control). If every row ends up empty, returns an empty array so
	 * ETR_Cron::get_levels() falls back to its built-in default levels
	 * instead of the check silently running with zero levels.
	 */
	public function sanitize_notify_levels( $input ) {
		$days_list  = isset( $_POST['etr_level_days'] ) ? (array) $_POST['etr_level_days'] : array();
		$color_list = isset( $_POST['etr_level_color'] ) ? (array) $_POST['etr_level_color'] : array();
		$hour_list  = isset( $_POST['etr_level_hour'] ) ? (array) $_POST['etr_level_hour'] : array();

		$allowed_colors = array( 'yellow', 'orange', 'red', 'blue', 'green' );
		$levels         = array();

		foreach ( $days_list as $index => $raw_days ) {
			$days = (int) $raw_days;
			if ( $days <= 0 ) {
				continue; // Blank/zero row = this level slot is unused.
			}
			$color = isset( $color_list[ $index ] ) ? sanitize_key( $color_list[ $index ] ) : 'red';
			if ( ! in_array( $color, $allowed_colors, true ) ) {
				$color = 'red';
			}
			$hour = isset( $hour_list[ $index ] ) ? (int) $hour_list[ $index ] : 21;
			if ( $hour < 0 || $hour > 23 ) {
				$hour = 21;
			}
			$levels[] = array(
				'days'  => $days,
				'color' => $color,
				'hour'  => $hour,
			);
		}

		return $levels;
	}

	public function handle_test_message_bale() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		check_admin_referer( 'etr_send_test_bale' );

		$sent = ETR_Bale::send_test_message();

		$redirect = add_query_arg(
			array(
				'page'         => 'etr-settings',
				'etr_test_bale' => $sent ? 'success' : 'fail',
			),
			admin_url( 'options-general.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Manually run the exact same check the daily cron runs, right now, and
	 * report the result back — lets the admin verify the automatic report
	 * actually finds and sends today's/tomorrow's expiring products, instead
	 * of just waiting and hoping WP-Cron fires on schedule.
	 */
	public function handle_run_check_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		check_admin_referer( 'etr_run_check_now' );

		$result = ETR_Cron::run_check( true );

		$redirect = add_query_arg(
			array(
				'page'                 => 'etr-settings',
				'etr_run_now'          => '1',
				'etr_run_found'        => (int) $result['found'],
				'etr_run_sent'         => (int) $result['notified'],
				'etr_run_deleted'      => (int) $result['deleted'],
				'etr_run_date'         => $result['target_date'],
				'etr_run_failed'       => (int) $result['failed'],
				'etr_run_empty_notif'  => $result['empty_notified'] ? '1' : '0',
				// urlencode() because add_query_arg() doesn't escape values
				// itself; this is later read back with json_decode(), never
				// rendered raw, so no further sanitizing is needed here.
				'etr_run_levels'       => rawurlencode( wp_json_encode( $result['level_counts'] ) ),
			),
			admin_url( 'options-general.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	public function handle_delete_product() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		check_admin_referer( 'etr_delete_product' );

		$product_id  = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
		$search      = isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( $_POST['s'] ) ) : '';
		$category_id = isset( $_POST['category_id'] ) ? (int) $_POST['category_id'] : 0;

		if ( $product_id ) {
			ETR_DB::delete_product( $product_id );
		}

		$redirect = add_query_arg(
			array(
				'page'          => 'etr-products',
				's'             => rawurlencode( $search ),
				'category_id'   => $category_id,
				'etr_deleted'   => '1',
			),
			admin_url( 'options-general.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	public function handle_add_category() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		check_admin_referer( 'etr_add_category' );

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';

		if ( '' !== $name ) {
			ETR_DB::create_category( $name );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => 'etr-categories', 'etr_cat_added' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public function handle_rename_category() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		check_admin_referer( 'etr_rename_category' );

		$category_id = isset( $_POST['category_id'] ) ? (int) $_POST['category_id'] : 0;
		$name        = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';

		if ( $category_id && '' !== $name ) {
			ETR_DB::update_category( $category_id, $name );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => 'etr-categories', 'etr_cat_renamed' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public function handle_delete_category() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		check_admin_referer( 'etr_delete_category' );

		$category_id = isset( $_POST['category_id'] ) ? (int) $_POST['category_id'] : 0;

		if ( $category_id ) {
			ETR_DB::delete_category( $category_id );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => 'etr-categories', 'etr_cat_deleted' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/**
	 * Simple "add / rename / delete" screen for product categories (e.g.
	 * لبنیات، نوشیدنی). Deleting a category doesn't touch the products
	 * assigned to it -- they just fall back to "بدون دسته‌بندی".
	 */
	public function render_categories_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$categories = ETR_DB::get_categories();
		?>
		<div class="wrap">
			<h1>دسته‌بندی محصولات</h1>
			<?php echo ETR_Shortcodes::back_bar_html( admin_url( 'options-general.php?page=etr-settings' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<p>محصولات را می‌توان بر اساس دسته‌بندی (مثلاً لبنیات، نوشیدنی، ...) گروه‌بندی کرد تا در «گزارش تاریخ انقضاها» و «ساخت فایل ضایعات» بتوان بر اساس دسته فیلتر کرد. دسته‌بندی هر محصول از صفحه‌ی ثبت محصول جدید یا از ویرایش محصول در «مدیریت محصولات» انتخاب می‌شود.</p>

			<?php if ( isset( $_GET['etr_cat_added'] ) ) : ?>
				<div class="notice notice-success"><p>دسته‌بندی با موفقیت اضافه شد.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['etr_cat_renamed'] ) ) : ?>
				<div class="notice notice-success"><p>دسته‌بندی با موفقیت ویرایش شد.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['etr_cat_deleted'] ) ) : ?>
				<div class="notice notice-success"><p>دسته‌بندی حذف شد. محصولات آن به «بدون دسته‌بندی» منتقل شدند.</p></div>
			<?php endif; ?>

			<table class="wp-list-table widefat fixed striped" style="max-width:700px;">
				<thead>
					<tr>
						<th>نام دسته‌بندی</th>
						<th>تعداد محصولات</th>
						<th>عملیات</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $categories ) ) : ?>
						<tr><td colspan="3">هنوز دسته‌بندی‌ای ثبت نشده است.</td></tr>
					<?php else : ?>
						<?php foreach ( $categories as $category ) : ?>
							<tr>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex; gap:6px; align-items:center;">
										<input type="hidden" name="action" value="etr_rename_category" />
										<input type="hidden" name="category_id" value="<?php echo esc_attr( $category['id'] ); ?>" />
										<?php wp_nonce_field( 'etr_rename_category' ); ?>
										<input type="text" name="name" value="<?php echo esc_attr( $category['name'] ); ?>" required />
										<?php submit_button( 'ذخیره', 'secondary', '', false ); ?>
									</form>
								</td>
								<td><?php echo esc_html( (int) $category['product_count'] ); ?></td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('این دسته‌بندی حذف شود؟ محصولات آن «بدون دسته‌بندی» می‌شوند.');">
										<input type="hidden" name="action" value="etr_delete_category" />
										<input type="hidden" name="category_id" value="<?php echo esc_attr( $category['id'] ); ?>" />
										<?php wp_nonce_field( 'etr_delete_category' ); ?>
										<button type="submit" class="button button-small" style="color:#a00;">حذف</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<h2 style="margin-top:24px;">افزودن دسته‌بندی جدید</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex; gap:8px; align-items:center; max-width:500px;">
				<input type="hidden" name="action" value="etr_add_category" />
				<?php wp_nonce_field( 'etr_add_category' ); ?>
				<input type="text" name="name" placeholder="مثلاً لبنیات" required style="flex:1;" />
				<?php submit_button( 'افزودن', 'primary', '', false ); ?>
			</form>
		</div>
		<?php
	}

	public function render_products_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$search      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$category_id = isset( $_GET['category_id'] ) ? (int) $_GET['category_id'] : 0;
		$per_page    = 20;
		$paged       = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$offset      = ( $paged - 1 ) * $per_page;
		$products    = ETR_DB::search_products( $search, $per_page, $offset, $category_id );
		$total       = ETR_DB::count_products( $search, $category_id );
		$total_pages = (int) ceil( $total / $per_page );
		$categories  = ETR_DB::get_categories();
		?>
		<div class="wrap">
			<h1>مدیریت محصولات</h1>
			<?php echo ETR_Shortcodes::back_bar_html( admin_url( 'options-general.php?page=etr-settings' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<?php if ( isset( $_GET['etr_deleted'] ) ) : ?>
				<div class="notice notice-success"><p>محصول با موفقیت حذف شد.</p></div>
			<?php endif; ?>

			<form method="get" style="margin: 16px 0;">
				<input type="hidden" name="page" value="etr-products" />
				<p class="search-box" style="display:flex; gap:8px; flex-wrap:wrap;">
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="جستجو بر اساس نام، بارکد یا کد ارتیکل..." style="min-width:320px;" />
					<select name="category_id">
						<option value="">همه‌ی دسته‌بندی‌ها</option>
						<?php foreach ( $categories as $category ) : ?>
							<option value="<?php echo esc_attr( $category['id'] ); ?>" <?php selected( $category_id, (int) $category['id'] ); ?>>
								<?php echo esc_html( $category['name'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<?php submit_button( 'جستجو', 'secondary', '', false ); ?>
					<?php if ( '' !== $search || $category_id ) : ?>
						<a href="<?php echo esc_url( admin_url( 'options-general.php?page=etr-products' ) ); ?>" class="button">پاک کردن</a>
					<?php endif; ?>
				</p>
			</form>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th>نام محصول</th>
						<th>بارکد</th>
						<th>کد ارتیکل</th>
						<th>دسته‌بندی</th>
						<th>تاریخ ثبت</th>
						<th>عملیات</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $products ) ) : ?>
						<tr><td colspan="6">محصولی یافت نشد.</td></tr>
					<?php else : ?>
						<?php foreach ( $products as $product ) : ?>
							<tr>
								<td><?php echo esc_html( $product['name'] ); ?></td>
								<td dir="ltr"><?php echo esc_html( $product['barcode'] ); ?></td>
								<td dir="ltr"><?php echo esc_html( $product['article'] ); ?></td>
								<td><?php echo esc_html( $product['category_name'] ? $product['category_name'] : '—' ); ?></td>
								<td><?php echo esc_html( $product['created_at'] ); ?></td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('این محصول و همه‌ی تاریخ انقضاهای ثبت‌شده برای آن حذف شود؟');">
										<input type="hidden" name="action" value="etr_delete_product" />
										<input type="hidden" name="product_id" value="<?php echo esc_attr( $product['id'] ); ?>" />
										<input type="hidden" name="s" value="<?php echo esc_attr( $search ); ?>" />
										<input type="hidden" name="category_id" value="<?php echo esc_attr( $category_id ); ?>" />
										<?php wp_nonce_field( 'etr_delete_product' ); ?>
										<button type="submit" class="button button-small" style="color:#a00;">حذف</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav" style="margin-top: 12px;">
					<div class="tablenav-pages">
						<?php
						echo paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%' ),
								'format'    => '',
								'current'   => $paged,
								'total'     => $total_pages,
								'add_args'  => array( 's' => $search, 'category_id' => $category_id ),
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1>تنظیمات ثبت تاریخ انقضا</h1>
			<?php echo ETR_Shortcodes::back_bar_html( admin_url(), 'بازگشت به پیشخوان وردپرس' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<?php if ( isset( $_GET['etr_run_now'] ) ) : ?>
				<div class="notice notice-info">
					<p>
						<strong>نتیجه‌ی اجرای دستی بررسی روزانه (تا تاریخ <?php echo esc_html( isset( $_GET['etr_run_date'] ) ? $_GET['etr_run_date'] : '' ); ?>):</strong><br />
						<?php
						$found   = isset( $_GET['etr_run_found'] ) ? (int) $_GET['etr_run_found'] : 0;
						$sent    = isset( $_GET['etr_run_sent'] ) ? (int) $_GET['etr_run_sent'] : 0;
						$deleted = isset( $_GET['etr_run_deleted'] ) ? (int) $_GET['etr_run_deleted'] : 0;
						$failed  = isset( $_GET['etr_run_failed'] ) ? (int) $_GET['etr_run_failed'] : 0;
						$empty_notif = isset( $_GET['etr_run_empty_notif'] ) && '1' === $_GET['etr_run_empty_notif'];
						if ( $found > 0 ) {
							echo esc_html( $found ) . ' محصول در سطوح هشدار پیدا شد؛ ' . esc_html( $sent ) . ' پیام با موفقیت ارسال شد.';
						} elseif ( $empty_notif ) {
							echo 'هیچ محصولی در هیچ‌کدام از سطوح هشدار پیدا نشد؛ پیام «هیچ محصولی نیست» با موفقیت به بله ارسال شد.';
						} else {
							echo 'هیچ محصولی در هیچ‌کدام از سطوح هشدار پیدا نشد، و تلاش برای ارسال پیام «هیچ محصولی نیست» به بله ناموفق بود.';
						}
						?>
						<?php
						$level_labels = array(
							'yellow' => 'زرد',
							'orange' => 'نارنجی',
							'red'    => 'قرمز',
							'blue'   => 'آبی',
							'green'  => 'سبز',
						);
						$level_counts = array();
						if ( isset( $_GET['etr_run_levels'] ) ) {
							$decoded = json_decode( wp_unslash( $_GET['etr_run_levels'] ), true );
							if ( is_array( $decoded ) ) {
								$level_counts = $decoded;
							}
						}
						?>
						<?php if ( $found > 0 && ! empty( $level_counts ) ) : ?>
							<br />به تفکیک سطح:
							<?php
							$parts = array();
							foreach ( $level_counts as $color => $count ) {
								$label   = isset( $level_labels[ $color ] ) ? $level_labels[ $color ] : $color;
								$parts[] = esc_html( $label ) . ': ' . esc_html( (int) $count );
							}
							echo esc_html( implode( ' | ', $parts ) );
							?>
						<?php endif; ?>
						<?php if ( 0 === $found && ! $empty_notif ) : ?>
							<?php $last_error_bale_empty = get_option( 'etr_bale_last_error', '' ); ?>
							<?php if ( $last_error_bale_empty ) : ?>
								<br /><strong>آخرین خطای بله:</strong> <?php echo esc_html( $last_error_bale_empty ); ?>
							<?php endif; ?>
						<?php endif; ?>
						<?php if ( $failed > 0 ) : ?>
							<br /><span style="color:#a00;"><?php echo esc_html( $failed ); ?> مورد تلاش برای ارسال پیام انجام شد اما ناموفق بود (خطای اتصال به بله).</span>
							<?php $last_error_bale = get_option( 'etr_bale_last_error', '' ); ?>
							<?php if ( $last_error_bale ) : ?>
								<br /><strong>آخرین خطای بله:</strong> <?php echo esc_html( $last_error_bale ); ?>
							<?php endif; ?>
							<br />این مورد به‌خودی‌خود دفعه‌ی بعد هم دوباره تلاش می‌شود (پیام گم نمی‌شود)؛ اما تا وقتی توکن/Chat ID بله در تنظیمات زیر درست نشود، ارسال موفق نخواهد شد.
						<?php endif; ?>
						<?php if ( $deleted > 0 ) : ?>
							<br /><?php echo esc_html( $deleted ); ?> تاریخ انقضای فراموش‌شده هم به‌صورت خودکار حذف شد.
						<?php endif; ?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['etr_test_bale'] ) ) : ?>
				<?php if ( 'success' === $_GET['etr_test_bale'] ) : ?>
					<div class="notice notice-success"><p>پیام تست با موفقیت به بله ارسال شد.</p></div>
				<?php else : ?>
					<div class="notice notice-error">
						<p>ارسال پیام تست به بله ناموفق بود.</p>
						<?php $last_error_bale = get_option( 'etr_bale_last_error', '' ); ?>
						<?php if ( $last_error_bale ) : ?>
							<p><strong>دلیل:</strong> <?php echo esc_html( $last_error_bale ); ?></p>
						<?php endif; ?>
						<p>
							علت‌های رایج: توکن اشتباه یا باطل‌شده، Chat ID اشتباه، یا اینکه هنوز یک‌بار برای بازو
							پیام /start نفرستاده‌اید.
						</p>
					</div>
				<?php endif; ?>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'etr_settings_group' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="etr_bale_token">توکن ربات بله</label></th>
						<td><input type="text" id="etr_bale_token" name="etr_bale_token" class="regular-text" dir="ltr" value="<?php echo esc_attr( get_option( 'etr_bale_token', '' ) ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="etr_bale_chat_id">Chat ID بله</label></th>
						<td><input type="text" id="etr_bale_chat_id" name="etr_bale_chat_id" class="regular-text" dir="ltr" value="<?php echo esc_attr( get_option( 'etr_bale_chat_id', '' ) ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row">سطوح هشدار تاریخ انقضا</th>
						<td>
							<?php
							$saved_levels = ETR_Cron::get_levels();
							// Show at least 5 rows in the UI (padded with empty
							// rows) so the admin can add more levels without
							// needing a JS add/remove button; a row left at 0
							// days is simply ignored on save.
							$level_colors = array(
								'yellow' => 'زرد',
								'orange' => 'نارنجی',
								'red'    => 'قرمز',
								'blue'   => 'آبی',
								'green'  => 'سبز',
							);
							$row_count = max( 5, count( $saved_levels ) );
							for ( $i = 0; $i < $row_count; $i++ ) :
								$row_days  = isset( $saved_levels[ $i ]['days'] ) ? $saved_levels[ $i ]['days'] : '';
								$row_color = isset( $saved_levels[ $i ]['color'] ) ? $saved_levels[ $i ]['color'] : 'red';
								$row_hour  = isset( $saved_levels[ $i ]['hour'] ) ? (int) $saved_levels[ $i ]['hour'] : 21;
								?>
								<p style="margin:4px 0;">
									<input
										type="number" min="0" style="width:80px;"
										name="etr_level_days[]"
										placeholder="روز"
										value="<?php echo esc_attr( $row_days ); ?>"
									/>
									روز قبل از انقضا &nbsp;→&nbsp;
									<select name="etr_level_color[]">
										<?php foreach ( $level_colors as $color_key => $color_label ) : ?>
											<option value="<?php echo esc_attr( $color_key ); ?>" <?php selected( $row_color, $color_key ); ?>>
												<?php echo esc_html( $color_label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									&nbsp;→&nbsp; ساعت ارسال (وقت تهران):
									<select name="etr_level_hour[]" dir="ltr">
										<?php for ( $h = 0; $h <= 23; $h++ ) : ?>
											<option value="<?php echo esc_attr( $h ); ?>" <?php selected( $row_hour, $h ); ?>>
												<?php echo esc_html( sprintf( '%02d:00', $h ) ); ?>
											</option>
										<?php endfor; ?>
									</select>
								</p>
							<?php endfor; ?>
							<p class="description">
								برای هر سطح، تعداد روزهای مانده به انقضا، رنگ هشدار، و ساعتی که پیام آن سطح ارسال شود (به وقت
								تهران، مستقل از تنظیم منطقه‌زمانی سایت) را مشخص کنید — مثلاً «۲۰ روز قبل ← زرد ← ساعت
								۱۰:۰۰» و «۱ روز قبل ← قرمز ← ساعت ۱۸:۰۰». هر سطح فقط در همان ساعتِ خودش بررسی و ارسال
								می‌شود (بررسی خودکار هر ساعت یک‌بار اجرا می‌شود تا این زمان‌بندی‌های جداگانه را تشخیص دهد).
								هر محصول فقط در نزدیک‌ترین سطحی که به آن رسیده هشدار داده می‌شود؛ یعنی وقتی فقط ۱ روز مانده،
								پیام قرمز ارسال می‌شود نه زرد (و در ساعت همان سطح قرمز). برای غیرفعال کردن یک ردیف، عدد روز
								آن را خالی یا صفر بگذارید.
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="etr_auto_delete_days_after">حذف خودکار تاریخ‌های فراموش‌شده (روز)</label></th>
						<td>
							<input type="number" min="0" id="etr_auto_delete_days_after" name="etr_auto_delete_days_after" value="<?php echo esc_attr( get_option( 'etr_auto_delete_days_after', 30 ) ); ?>" />
							<p class="description">
								اگر یک تاریخ انقضا بعد از رسیدن به آن روز از سیستم حذف نشود (یادمان برود)، این تعداد روز
								پس از تاریخ انقضا به‌صورت خودکار حذف می‌شود. مقدار پیش‌فرض ۳۰ روز (یک ماه) است. برای
								غیرفعال کردن این قابلیت، عدد ۰ را وارد کنید.
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button( 'ذخیره تنظیمات' ); ?>
			</form>

			<hr />
			<h2>بررسی و ارسال گزارش روزانه هم‌اکنون</h2>
			<p>
				<?php
				$next_run = wp_next_scheduled( ETR_Cron::HOOK );
				if ( $next_run ) {
					echo 'زمان‌بندی خودکار فعال است و هر ساعت یک‌بار اجرا می‌شود (اجرای بعدی حدود <strong>' . esc_html( date_i18n( 'Y-m-d H:i', $next_run + ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ) ) . '</strong>). در هر اجرا، فقط سطح یا سطح‌هایی که ساعتِ ارسالِ تنظیم‌شده‌شان (به وقت تهران) با همان ساعت برابر باشد، بررسی و در صورت لزوم پیام ارسال می‌کنند؛ ساعت هر سطح را در جدول «سطوح هشدار تاریخ انقضا» بالا مشخص کرده‌اید.';
				} else {
					echo '<span style="color:#a00;">زمان‌بندی خودکار در حال حاضر ثبت نشده؛ به‌محض بازدید بعدی از سایت خودش دوباره ثبت می‌شود.</span>';
				}
				?>
			</p>
			<p>برای اطمینان از اینکه همین الان درست کار می‌کند (بدون منتظر ماندن تا ساعتِ تنظیم‌شده‌ی هر سطح)، دکمه‌ی زیر را بزنید؛ همه‌ی سطح‌ها بدون توجه به ساعتشان همین حالا بررسی می‌شوند و نتیجه نمایش داده می‌شود.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="etr_run_check_now" />
				<?php wp_nonce_field( 'etr_run_check_now' ); ?>
				<?php submit_button( 'اجرای بررسی روزانه هم‌اکنون', 'secondary' ); ?>
			</form>

			<hr />
			<h2>تست اتصال بله</h2>
			<p>
				پس از وارد کردن و ذخیره‌ی توکن و chat id بله، با دکمه‌ی زیر یک پیام آزمایشی ارسال کنید. برای ساخت
				ربات بله، در اپلیکیشن بله به بازوی <code dir="ltr">BotFather@</code> پیام دهید و توکن دریافت کنید؛
				برای گرفتن Chat ID، ابتدا یک‌بار به ربات خودتان پیام <code dir="ltr">/start</code> بدهید.
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="etr_send_test_bale" />
				<?php wp_nonce_field( 'etr_send_test_bale' ); ?>
				<?php submit_button( 'ارسال پیام تست به بله', 'secondary' ); ?>
			</form>

			<hr />
			<h2>مدیریت محصولات</h2>
			<p>برای مشاهده، جستجو (و فیلتر بر اساس دسته‌بندی) و حذف محصولات ثبت‌شده به صفحه‌ی <a href="<?php echo esc_url( admin_url( 'options-general.php?page=etr-products' ) ); ?>">مدیریت محصولات</a> بروید.</p>

			<hr />
			<h2>دسته‌بندی محصولات</h2>
			<p>برای افزودن، ویرایش یا حذف دسته‌بندی‌های محصول (مثلاً لبنیات، نوشیدنی، ...) به صفحه‌ی <a href="<?php echo esc_url( admin_url( 'options-general.php?page=etr-categories' ) ); ?>">دسته‌بندی محصولات</a> بروید. دسته‌بندی هر محصول از صفحه‌ی ثبت محصول جدید یا ویرایش محصول انتخاب می‌شود، و در «گزارش تاریخ انقضاها» و «ساخت فایل ضایعات» می‌توان بر اساس همان دسته فیلتر کرد.</p>

			<hr />
			<h2>گزارش تاریخ انقضاها</h2>
			<p>برای دیدن همه‌ی محصولاتی که تاریخ انقضای آن‌ها در یک روز خاص است (با امکان فیلتر بر اساس دسته‌بندی، و حذف هرکدام پس از جمع‌آوری) به صفحه‌ی <a href="<?php echo esc_url( admin_url( 'options-general.php?page=etr-expiry-report' ) ); ?>">گزارش تاریخ انقضاها</a> بروید. همین امکان با شورت‌کد در سایت هم قابل استفاده است.</p>

			<hr />
			<h2>راهنمای استفاده از شورت‌کدها</h2>
			<p>در ادیتور المنتور، یک ویجت «Shortcode» به صفحه‌ی موردنظر اضافه کنید و یکی از این کدها را وارد کنید:</p>
			<ul style="list-style: disc; padding-right: 20px;">
				<li><code>[etr_register_product]</code> — صفحه‌ی ثبت محصول جدید (اسکن بارکد + نام، ارتیکل و دسته‌بندی)</li>
				<li><code>[etr_set_expiry]</code> — صفحه‌ی ثبت تاریخ انقضا (اسکن بارکد + افزودن یک یا چند تاریخ)</li>
				<li><code>[etr_manage_products]</code> — صفحه‌ی مدیریت محصولات (جستجو + ویرایش دسته‌بندی + حذف محصول) داخل خود وب‌اپ</li>
				<li><code>[etr_expiry_report]</code> — گزارش تاریخ انقضاها: یک تاریخ انتخاب می‌شود و همه‌ی محصولات با انقضای همان روز نمایش داده می‌شود، با امکان فیلتر بر اساس دسته‌بندی و حذف هرکدام پس از جمع‌آوری از سطح فروش</li>
				<li><code>[etr_build_waste_file]</code> — ساخت فایل ضایعات: محصول اسکن می‌شود، تعداد وارد و ذخیره می‌شود (لیست تا ساخت فایل نهایی نگه داشته می‌شود)؛ لیست را می‌توان بر اساس دسته‌بندی فیلتر کرد، و فایل اکسل خروجی شامل ارتیکل، بارکد، نام محصول، دسته‌بندی و تعداد است</li>
				<li><code>[etr_manage_users]</code> — مدیریت کاربران (فقط مدیر سایت): دیدن محصولات/تاریخ‌های انقضای ثبت‌شده توسط هر کاربر، تغییر نام یا نقش کاربر، و افزودن کاربر جدید با نقش دلخواه</li>
			</ul>
		</div>
		<?php
	}
}
