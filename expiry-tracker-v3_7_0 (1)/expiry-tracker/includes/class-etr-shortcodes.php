<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ETR_Shortcodes {

	public function __construct() {
		add_shortcode( 'etr_register_product', array( $this, 'render_register_product' ) );
		add_shortcode( 'etr_set_expiry', array( $this, 'render_set_expiry' ) );
		add_shortcode( 'etr_manage_products', array( $this, 'render_manage_products' ) );
		add_shortcode( 'etr_expiry_report', array( $this, 'render_expiry_report' ) );
		add_shortcode( 'etr_build_waste_file', array( $this, 'render_build_waste_file' ) );
		add_shortcode( 'etr_manage_users', array( $this, 'render_manage_users' ) );
	}

	/**
	 * Enqueue the shared html5-qrcode library, our CSS, and localize REST info.
	 */
	private function enqueue_common_assets() {
		wp_enqueue_style( 'etr-style', ETR_URL . 'assets/css/etr-style.css', array(), ETR_VERSION );

		wp_enqueue_script( 'html5-qrcode', 'https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js', array(), '2.3.8', true );

		wp_localize_script(
			'html5-qrcode',
			'etrData',
			array(
				'restUrl'    => esc_url_raw( rest_url( 'etr/v1' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'isLoggedIn' => is_user_logged_in(),
			)
		);
	}

	public function render_register_product() {
		if ( ! is_user_logged_in() ) {
			return '<p>برای استفاده از این صفحه باید وارد حساب کاربری خود شوید.</p>';
		}

		$this->enqueue_common_assets();
		wp_enqueue_script( 'etr-register', ETR_URL . 'assets/js/etr-scan-register.js', array( 'html5-qrcode' ), ETR_VERSION, true );

		ob_start();
		?>
		<div class="etr-box" id="etr-register-box">
			<?php echo self::back_bar_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<h2>ثبت محصول جدید</h2>

			<div id="etr-reader" class="etr-reader"></div>
			<button type="button" id="etr-start-scan" class="etr-btn etr-btn-primary">شروع اسکن بارکد با دوربین</button>
			<button type="button" id="etr-stop-scan" class="etr-btn etr-btn-secondary" style="display:none;">توقف اسکن</button>
			<button type="button" id="etr-torch" class="etr-btn etr-btn-secondary" style="display:none;">روشن کردن فلاش</button>
			<div id="etr-zoom-wrap" class="etr-zoom-wrap" style="display:none;">
				<label for="etr-zoom">بزرگنمایی (برای بارکد کوچک یا دور بکشید)</label>
				<input type="range" id="etr-zoom" min="1" max="5" step="0.1" value="1" />
			</div>

			<div id="etr-register-msg" class="etr-msg"></div>

			<form id="etr-register-form" class="etr-form">
				<label>بارکد
					<input type="text" id="etr-barcode" name="barcode" dir="ltr" placeholder="اسکن کنید یا با PDA/دستی وارد کنید" autofocus autocomplete="off" />
				</label>
				<p class="etr-hint">نام محصول را دستی وارد کنید.</p>
				<label>نام محصول
					<input type="text" id="etr-name" name="name" required />
				</label>
				<label>کد ارتیکل
					<input type="text" id="etr-article" name="article" dir="ltr" />
				</label>
				<label>دسته‌بندی
					<select id="etr-category" name="category_id">
						<option value="">بدون دسته‌بندی</option>
					</select>
				</label>
				<button type="submit" class="etr-btn etr-btn-primary">ذخیره محصول</button>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	public function render_set_expiry() {
		if ( ! is_user_logged_in() ) {
			return '<p>برای استفاده از این صفحه باید وارد حساب کاربری خود شوید.</p>';
		}

		$this->enqueue_common_assets();
		wp_enqueue_script( 'etr-expiry', ETR_URL . 'assets/js/etr-scan-expiry.js', array( 'html5-qrcode' ), ETR_VERSION, true );

		ob_start();
		?>
		<div class="etr-box" id="etr-expiry-box">
			<?php echo self::back_bar_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<h2>ثبت تاریخ انقضا</h2>

			<div id="etr-reader-2" class="etr-reader"></div>
			<button type="button" id="etr-start-scan-2" class="etr-btn etr-btn-primary">شروع اسکن بارکد با دوربین</button>
			<button type="button" id="etr-stop-scan-2" class="etr-btn etr-btn-secondary" style="display:none;">توقف اسکن</button>
			<button type="button" id="etr-torch-2" class="etr-btn etr-btn-secondary" style="display:none;">روشن کردن فلاش</button>
			<div id="etr-zoom-wrap-2" class="etr-zoom-wrap" style="display:none;">
				<label for="etr-zoom-2">بزرگنمایی (برای بارکد کوچک یا دور بکشید)</label>
				<input type="range" id="etr-zoom-2" min="1" max="5" step="0.1" value="1" />
			</div>

			<div id="etr-expiry-msg" class="etr-msg"></div>

			<div class="etr-manual-barcode">
				<label>بارکد (اسکن، PDA یا دستی)
					<input type="text" id="etr-manual-barcode" dir="ltr" placeholder="بارکد را وارد یا اسکن کنید" autofocus autocomplete="off" />
				</label>
				<button type="button" id="etr-manual-search" class="etr-btn etr-btn-secondary">جستجوی محصول</button>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	public function render_manage_products() {
		if ( ! is_user_logged_in() ) {
			return '<p>برای استفاده از این صفحه باید وارد حساب کاربری خود شوید.</p>';
		}

		$this->enqueue_common_assets();
		wp_enqueue_script( 'etr-manage-products', ETR_URL . 'assets/js/etr-manage-products.js', array(), ETR_VERSION, true );

		ob_start();
		?>
		<div class="etr-box" id="etr-manage-products-box">
			<?php echo self::back_bar_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<h2>مدیریت محصولات</h2>

			<div id="etr-manage-msg" class="etr-msg"></div>

			<div class="etr-manual-barcode">
				<label>جستجو
					<input type="text" id="etr-products-search" placeholder="نام، بارکد یا کد ارتیکل را جستجو کنید" />
				</label>
				<button type="button" id="etr-products-search-btn" class="etr-btn etr-btn-secondary">جستجو</button>
			</div>

			<div id="etr-products-list"></div>
			<div id="etr-products-pagination" class="etr-pagination"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Admin-only page: list WordPress users, see what each one has registered
	 * (products / expiry dates), rename them, change their role, or add a
	 * new user with a chosen role.
	 */
	public function render_manage_users() {
		if ( ! is_user_logged_in() ) {
			return '<p>برای استفاده از این صفحه باید وارد حساب کاربری خود شوید.</p>';
		}

		if ( ! ETR_Roles::can_manage_users() ) {
			return '<p>شما دسترسی لازم برای مدیریت کاربران را ندارید.</p>';
		}

		$this->enqueue_common_assets();
		wp_enqueue_script( 'etr-manage-users', ETR_URL . 'assets/js/etr-manage-users.js', array(), ETR_VERSION, true );

		ob_start();
		?>
		<div class="etr-box etr-box-wide" id="etr-manage-users-box">
			<?php echo self::back_bar_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<h2>مدیریت کاربران</h2>

			<div id="etr-users-msg" class="etr-msg"></div>

			<div class="etr-manual-barcode">
				<label>جستجو
					<input type="text" id="etr-users-search" placeholder="نام، نام کاربری یا ایمیل را جستجو کنید" />
				</label>
				<button type="button" id="etr-users-search-btn" class="etr-btn etr-btn-secondary">جستجو</button>
			</div>

			<button type="button" id="etr-add-user-btn" class="etr-btn etr-btn-primary">+ افزودن کاربر جدید</button>

			<div id="etr-users-list"></div>
			<div id="etr-users-pagination" class="etr-pagination"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * "ساخت فایل ضایعات": scan a product, enter a quantity, save -- repeat
	 * for as many products as needed (the list is stored server-side, so it
	 * survives leaving/returning to the page) -- then build an Excel file
	 * (name chosen by the user) containing article code, barcode, product
	 * name, and quantity for everything on the list.
	 */
	public function render_build_waste_file() {
		if ( ! is_user_logged_in() ) {
			return '<p>برای استفاده از این صفحه باید وارد حساب کاربری خود شوید.</p>';
		}

		$this->enqueue_common_assets();
		wp_enqueue_script( 'etr-exceljs', 'https://cdn.jsdelivr.net/npm/exceljs@4.4.0/dist/exceljs.min.js', array(), '4.4.0', true );
		wp_enqueue_script( 'etr-waste', ETR_URL . 'assets/js/etr-waste.js', array( 'html5-qrcode', 'etr-exceljs' ), ETR_VERSION, true );

		ob_start();
		?>
		<div class="etr-box" id="etr-waste-box">
			<?php echo self::back_bar_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<h2>ساخت فایل ضایعات</h2>
			<p class="etr-hint">محصول را اسکن کنید، تعداد را وارد و ذخیره کنید؛ می‌توانید همین‌طور محصولات بعدی را هم اضافه کنید. در پایان، با دکمه‌ی «ساخت فایل اکسل» یک فایل با نام دلخواه شامل ارتیکل، بارکد، نام محصول و تعداد ساخته می‌شود.</p>

			<div id="etr-reader-3" class="etr-reader"></div>
			<button type="button" id="etr-start-scan-3" class="etr-btn etr-btn-primary">شروع اسکن بارکد با دوربین</button>
			<button type="button" id="etr-stop-scan-3" class="etr-btn etr-btn-secondary" style="display:none;">توقف اسکن</button>
			<button type="button" id="etr-torch-3" class="etr-btn etr-btn-secondary" style="display:none;">روشن کردن فلاش</button>
			<div id="etr-zoom-wrap-3" class="etr-zoom-wrap" style="display:none;">
				<label for="etr-zoom-3">بزرگنمایی (برای بارکد کوچک یا دور بکشید)</label>
				<input type="range" id="etr-zoom-3" min="1" max="5" step="0.1" value="1" />
			</div>

			<div id="etr-waste-msg" class="etr-msg"></div>

			<div class="etr-manual-barcode">
				<label>بارکد (اسکن، PDA یا دستی)
					<input type="text" id="etr-waste-manual-barcode" dir="ltr" placeholder="بارکد را وارد یا اسکن کنید" autofocus autocomplete="off" />
				</label>
				<button type="button" id="etr-waste-manual-search" class="etr-btn etr-btn-secondary">جستجوی محصول</button>
			</div>

			<h3 class="etr-modal-subheading">لیست فعلی ضایعات</h3>
			<label class="etr-waste-category-filter">فیلتر بر اساس دسته‌بندی
				<select id="etr-waste-category-filter">
					<option value="">همه‌ی دسته‌بندی‌ها</option>
				</select>
			</label>
			<div id="etr-waste-list"></div>

			<div class="etr-modal-actions" style="margin-top:16px;">
				<button type="button" id="etr-waste-build-btn" class="etr-btn etr-btn-primary">ساخت فایل اکسل</button>
			</div>
			<p class="etr-hint">اگر یک دسته‌بندی را فیلتر کنید، فایل اکسل فقط شامل همان دسته ساخته می‌شود؛ ستون «دسته‌بندی» هم در فایل درج می‌شود.</p>
		</div>
		<?php
		return ob_get_clean();
	}

	public function render_expiry_report() {
		if ( ! is_user_logged_in() ) {
			return '<p>برای استفاده از این صفحه باید وارد حساب کاربری خود شوید.</p>';
		}

		$this->enqueue_common_assets();
		wp_enqueue_script( 'etr-expiry-report', ETR_URL . 'assets/js/etr-expiry-report.js', array(), ETR_VERSION, true );

		return self::render_expiry_report_markup();
	}

	/**
	 * Shared markup for the "daily expiry report" tool — used by both the frontend
	 * shortcode ([etr_expiry_report]) and the wp-admin page, so both stay identical.
	 * Assumes etr-style.css and assets/js/etr-expiry-report.js (with etrData localized)
	 * have already been enqueued by the caller.
	 *
	 * @param string $back_url Optional. If given, the back button links here (used in
	 *                         wp-admin). If empty, it falls back to browser history (frontend).
	 */
	public static function render_expiry_report_markup( $back_url = '' ) {
		ob_start();
		?>
		<div class="etr-box etr-box-wide" id="etr-report-box">
			<?php echo self::back_bar_html( $back_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<h2>گزارش تاریخ انقضاها</h2>

			<div id="etr-report-msg" class="etr-msg"></div>

			<div class="etr-manual-barcode etr-report-controls">
				<label>انتخاب تاریخ
					<div id="etr-report-date-btn" class="etr-date-picker-input">
						<select class="etr-date-day"><option value="">روز</option></select>
						<select class="etr-date-month"><option value="">ماه</option></select>
						<select class="etr-date-year"><option value="">سال</option></select>
					</div>
				</label>
				<div class="etr-report-controls-btns">
					<button type="button" id="etr-report-yesterday-btn" class="etr-btn etr-btn-secondary">دیروز</button>
					<button type="button" id="etr-report-today-btn" class="etr-btn etr-btn-secondary">امروز</button>
					<button type="button" id="etr-report-tomorrow-btn" class="etr-btn etr-btn-secondary">فردا</button>
				</div>
				<label>فیلتر بر اساس دسته‌بندی
					<select id="etr-report-category-filter">
						<option value="">همه‌ی دسته‌بندی‌ها</option>
					</select>
				</label>
			</div>

			<div id="etr-report-summary" class="etr-report-summary" style="display:none;"></div>
			<div id="etr-report-list"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Shared "back" button markup. With a URL it's a normal link (wp-admin, where
	 * there's a clear parent page); without one it falls back to browser history
	 * (frontend shortcodes, embedded on arbitrary pages).
	 */
	public static function back_bar_html( $back_url = '', $label = 'بازگشت به صفحه قبل' ) {
		if ( ! empty( $back_url ) ) {
			$href    = esc_url( $back_url );
			$onclick = '';
		} else {
			$href    = '#';
			$onclick = ' onclick="window.history.back();return false;"';
		}

		return '<div class="etr-back-bar"><a href="' . $href . '" class="etr-back-btn"' . $onclick . '><span class="etr-back-arrow">→</span> ' . esc_html( $label ) . '</a></div>';
	}
}
