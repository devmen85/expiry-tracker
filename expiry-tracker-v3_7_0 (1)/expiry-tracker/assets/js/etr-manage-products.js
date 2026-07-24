(function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var msgEl = document.getElementById( 'etr-manage-msg' );
		var searchInput = document.getElementById( 'etr-products-search' );
		var searchBtn = document.getElementById( 'etr-products-search-btn' );
		var listEl = document.getElementById( 'etr-products-list' );
		var paginationEl = document.getElementById( 'etr-products-pagination' );

		if ( ! listEl ) {
			return;
		}

		var currentPage = 1;
		var currentSearch = '';
		var perPage = 20;
		var searchDebounce = null;
		var rowCounter = 0;
		var allCategories = [];

		/**
		 * Load the shared category list once (used to populate the edit
		 * modal's category select); cached in allCategories for reuse.
		 */
		function loadCategories( callback ) {
			fetch( etrData.restUrl + '/categories', {
				headers: { 'X-WP-Nonce': etrData.nonce }
			} )
				.then( function ( res ) {
					return res.json().then( function ( data ) {
						return { ok: res.ok, data: data };
					} );
				} )
				.then( function ( result ) {
					if ( result.ok && result.data.categories ) {
						allCategories = result.data.categories;
					}
					if ( typeof callback === 'function' ) {
						callback();
					}
				} )
				.catch( function () {
					if ( typeof callback === 'function' ) {
						callback();
					}
				} );
		}

		function div( a, b ) {
			return ~~( a / b );
		}

		function gregorianToJalali( gy, gm, gd ) {
			var g_d_m = [ 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 ];
			var gy2 = ( gm > 2 ) ? ( gy + 1 ) : gy;
			var days = 355666 + ( 365 * gy ) + div( ( gy2 + 3 ), 4 ) - div( ( gy2 + 99 ), 100 ) +
				div( ( gy2 + 399 ), 400 ) + gd + g_d_m[ gm - 1 ];
			var jy = -1595 + ( 33 * div( days, 12053 ) );
			days %= 12053;
			jy += 4 * div( days, 1461 );
			days %= 1461;
			if ( days > 365 ) {
				jy += div( ( days - 1 ), 365 );
				days = ( days - 1 ) % 365;
			}
			var jm, jd;
			if ( days < 186 ) {
				jm = 1 + div( days, 31 );
				jd = 1 + ( days % 31 );
			} else {
				jm = 7 + div( ( days - 186 ), 30 );
				jd = 1 + ( ( days - 186 ) % 30 );
			}
			return [ jy, jm, jd ];
		}

		function jalaliToGregorian( jy, jm, jd ) {
			jy += 1595;
			var days = -355668 + ( 365 * jy ) + ( div( jy, 33 ) * 8 ) + div( ( jy % 33 + 3 ), 4 ) +
				jd + ( ( jm < 7 ) ? ( jm - 1 ) * 31 : ( ( jm - 7 ) * 30 ) + 186 );
			var gy = 400 * div( days, 146097 );
			days %= 146097;
			if ( days > 36524 ) {
				gy += 100 * div( --days, 36524 );
				days %= 36524;
				if ( days >= 365 ) {
					days++;
				}
			}
			gy += 4 * div( days, 1461 );
			days %= 1461;
			if ( days > 365 ) {
				gy += div( ( days - 1 ), 365 );
				days = ( days - 1 ) % 365;
			}
			var gd = days + 1;
			var sal_a = [ 0, 31, ( ( gy % 4 === 0 && gy % 100 !== 0 ) || ( gy % 400 === 0 ) ) ? 29 : 28,
				31, 30, 31, 30, 31, 31, 30, 31, 30, 31 ];
			var gm;
			for ( gm = 0; gm < 13; gm++ ) {
				var v = sal_a[ gm ];
				if ( gd <= v ) {
					break;
				}
				gd -= v;
			}
			return [ gy, gm, gd ];
		}

		function toPersianDigits( str ) {
			var fa = [ '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ];
			return String( str ).replace( /[0-9]/g, function ( d ) {
				return fa[ d ];
			} );
		}

		function pad2( n ) {
			return ( n < 10 ? '0' : '' ) + n;
		}

		function formatJalaliDisplay( jy, jm, jd ) {
			return '\u200E' + toPersianDigits( jd ) + '/' + toPersianDigits( jm ) + '/' + toPersianDigits( jy );
		}

		function isJalaliLeap( jy ) {
			var g = jalaliToGregorian( jy, 12, 30 );
			var back = gregorianToJalali( g[ 0 ], g[ 1 ], g[ 2 ] );
			return back[ 1 ] === 12 && back[ 2 ] === 30;
		}

		function daysInJalaliMonth( jy, jm ) {
			if ( jm <= 6 ) { return 31; }
			if ( jm <= 11 ) { return 30; }
			return isJalaliLeap( jy ) ? 30 : 29;
		}

		function showMsg( text, type ) {
			msgEl.textContent = text;
			msgEl.className = 'etr-msg etr-msg-' + type;
		}

		function clearMsg() {
			msgEl.textContent = '';
			msgEl.className = 'etr-msg';
		}

		function fetchProducts( page, search ) {
			listEl.innerHTML = '<p class="etr-existing-list">در حال بارگذاری...</p>';

			var url = etrData.restUrl + '/products?page=' + page + '&per_page=' + perPage +
				'&search=' + encodeURIComponent( search );

			fetch( url, {
				headers: { 'X-WP-Nonce': etrData.nonce }
			} )
				.then( function ( res ) {
					return res.json().then( function ( data ) {
						return { ok: res.ok, data: data };
					} );
				} )
				.then( function ( result ) {
					if ( result.ok ) {
						renderProducts( result.data );
					} else {
						listEl.innerHTML = '';
						showMsg( result.data.message || 'خطا در دریافت لیست محصولات.', 'error' );
					}
				} )
				.catch( function () {
					listEl.innerHTML = '';
					showMsg( 'خطا در ارتباط با سرور.', 'error' );
				} );
		}

		function renderProducts( data ) {
			listEl.innerHTML = '';

			if ( ! data.products || ! data.products.length ) {
				listEl.innerHTML = '<p class="etr-existing-list">محصولی یافت نشد.</p>';
				paginationEl.innerHTML = '';
				return;
			}

			var wrap = document.createElement( 'div' );
			wrap.className = 'etr-product-cards';

			data.products.forEach( function ( product ) {
				var card = document.createElement( 'div' );
				card.className = 'etr-product-card';

				var info = document.createElement( 'div' );
				info.className = 'etr-product-card-info';
				info.innerHTML =
					'<strong>' + escapeHtml( product.name ) + '</strong>' +
					'<span dir="ltr">بارکد: ' + escapeHtml( product.barcode ) + '</span>' +
					( product.article ? '<span dir="ltr">کد ارتیکل: ' + escapeHtml( product.article ) + '</span>' : '' ) +
					'<span>دسته‌بندی: ' + escapeHtml( product.category_name || 'بدون دسته‌بندی' ) + '</span>';

				var actions = document.createElement( 'div' );
				actions.className = 'etr-product-card-actions';

				var expiryBtn = document.createElement( 'button' );
				expiryBtn.type = 'button';
				expiryBtn.className = 'etr-existing-expiry';
				expiryBtn.textContent = 'تاریخ انقضاها';
				expiryBtn.addEventListener( 'click', function () {
					openExpiryModal( product );
				} );

				var editBtn = document.createElement( 'button' );
				editBtn.type = 'button';
				editBtn.className = 'etr-existing-edit';
				editBtn.textContent = 'ویرایش';
				editBtn.addEventListener( 'click', function () {
					openEditModal( product );
				} );

				var delBtn = document.createElement( 'button' );
				delBtn.type = 'button';
				delBtn.className = 'etr-existing-delete';
				delBtn.textContent = 'حذف';
				delBtn.addEventListener( 'click', function () {
					openDeleteModal( product, delBtn );
				} );

				actions.appendChild( expiryBtn );
				actions.appendChild( editBtn );
				actions.appendChild( delBtn );

				card.appendChild( info );
				card.appendChild( actions );
				wrap.appendChild( card );
			} );

			listEl.appendChild( wrap );
			renderPagination( data.total, data.page, data.per_page );
		}

		function renderPagination( total, page, per_page ) {
			paginationEl.innerHTML = '';
			var totalPages = Math.ceil( total / per_page );
			if ( totalPages <= 1 ) {
				return;
			}

			var prevBtn = document.createElement( 'button' );
			prevBtn.type = 'button';
			prevBtn.className = 'etr-btn etr-btn-secondary etr-page-btn';
			prevBtn.textContent = 'صفحه قبل';
			prevBtn.disabled = page <= 1;
			prevBtn.addEventListener( 'click', function () {
				currentPage = page - 1;
				fetchProducts( currentPage, currentSearch );
			} );

			var info = document.createElement( 'span' );
			info.className = 'etr-page-info';
			info.textContent = 'صفحه ' + page + ' از ' + totalPages;

			var nextBtn = document.createElement( 'button' );
			nextBtn.type = 'button';
			nextBtn.className = 'etr-btn etr-btn-secondary etr-page-btn';
			nextBtn.textContent = 'صفحه بعد';
			nextBtn.disabled = page >= totalPages;
			nextBtn.addEventListener( 'click', function () {
				currentPage = page + 1;
				fetchProducts( currentPage, currentSearch );
			} );

			paginationEl.appendChild( prevBtn );
			paginationEl.appendChild( info );
			paginationEl.appendChild( nextBtn );
		}

		function escapeHtml( str ) {
			var div = document.createElement( 'div' );
			div.textContent = str || '';
			return div.innerHTML;
		}

		/**
		 * Build and show a generic modal (backdrop + centered box). Returns the
		 * modal box element so the caller can fill it in, plus a close() helper.
		 */
		function openModal( innerHtml ) {
			var backdrop = document.createElement( 'div' );
			backdrop.className = 'etr-modal-backdrop';

			var modal = document.createElement( 'div' );
			modal.className = 'etr-modal';
			modal.innerHTML = innerHtml;

			function close() {
				if ( backdrop.parentNode ) {
					backdrop.parentNode.removeChild( backdrop );
				}
				if ( modal.parentNode ) {
					modal.parentNode.removeChild( modal );
				}
				document.removeEventListener( 'keydown', onKeydown );
			}

			function onKeydown( e ) {
				if ( e.key === 'Escape' ) {
					close();
				}
			}

			backdrop.addEventListener( 'click', close );
			document.addEventListener( 'keydown', onKeydown );

			document.body.appendChild( backdrop );
			document.body.appendChild( modal );

			return { modal: modal, close: close };
		}

		/**
		 * Confirmation popup shown before deleting a product.
		 */
		function openDeleteModal( product, triggerBtn ) {
			var m = openModal(
				'<h3>حذف محصول</h3>' +
				'<div class="etr-msg" data-role="modal-msg"></div>' +
				'<p>آیا مطمئنید می‌خواهید «' + escapeHtml( product.name ) + '» و همه‌ی تاریخ انقضاهای ثبت‌شده برای آن حذف شود؟ این عملیات قابل بازگشت نیست.</p>' +
				'<div class="etr-modal-actions">' +
					'<button type="button" class="etr-btn etr-btn-secondary" data-role="cancel">انصراف</button>' +
					'<button type="button" class="etr-btn etr-modal-btn-danger" data-role="confirm">بله، حذف شود</button>' +
				'</div>'
			);

			var modalMsg = m.modal.querySelector( '[data-role="modal-msg"]' );
			var confirmBtn = m.modal.querySelector( '[data-role="confirm"]' );
			var cancelBtn = m.modal.querySelector( '[data-role="cancel"]' );

			cancelBtn.addEventListener( 'click', m.close );

			confirmBtn.addEventListener( 'click', function () {
				confirmBtn.disabled = true;
				cancelBtn.disabled = true;

				fetch( etrData.restUrl + '/products/' + product.id, {
					method: 'DELETE',
					headers: { 'X-WP-Nonce': etrData.nonce }
				} )
					.then( function ( res ) {
						return res.json().then( function ( data2 ) {
							return { ok: res.ok, data: data2 };
						} );
					} )
					.then( function ( result ) {
						if ( result.ok ) {
							m.close();
							clearMsg();
							fetchProducts( currentPage, currentSearch );
						} else {
							confirmBtn.disabled = false;
							cancelBtn.disabled = false;
							modalMsg.textContent = result.data.message || 'خطا در حذف محصول.';
							modalMsg.className = 'etr-msg etr-msg-error';
						}
					} )
					.catch( function () {
						confirmBtn.disabled = false;
						cancelBtn.disabled = false;
						modalMsg.textContent = 'خطا در ارتباط با سرور.';
						modalMsg.className = 'etr-msg etr-msg-error';
					} );
			} );
		}

		// Simple day/month/year selects — same picker used on the scan-and-register
		// screen, kept here too so adding a date doesn't need a calendar popup.
		function addDateRow( container ) {
			rowCounter++;
			var today = new Date();
			var todayJ = gregorianToJalali( today.getFullYear(), today.getMonth() + 1, today.getDate() );
			var baseYear = todayJ[ 0 ];

			var row = document.createElement( 'div' );
			row.className = 'etr-date-row';
			row.innerHTML =
				'<div class="etr-date-picker-input">' +
					'<select class="etr-date-day"><option value="">روز</option></select>' +
					'<select class="etr-date-month"><option value="">ماه</option></select>' +
					'<select class="etr-date-year"><option value="">سال</option></select>' +
					'<button type="button" class="etr-remove-row" aria-label="حذف">×</button>' +
				'</div>';

			var wrap = row.querySelector( '.etr-date-picker-input' );
			var daySelect = wrap.querySelector( '.etr-date-day' );
			var monthSelect = wrap.querySelector( '.etr-date-month' );
			var yearSelect = wrap.querySelector( '.etr-date-year' );

			for ( var mm = 1; mm <= 12; mm++ ) {
				var opt = document.createElement( 'option' );
				opt.value = mm;
				opt.textContent = toPersianDigits( mm );
				monthSelect.appendChild( opt );
			}

			for ( var yy = baseYear - 1; yy <= baseYear + 10; yy++ ) {
				var yOpt = document.createElement( 'option' );
				yOpt.value = yy;
				yOpt.textContent = toPersianDigits( yy );
				yearSelect.appendChild( yOpt );
			}

			yearSelect.value = baseYear;

			function refreshDayOptions() {
				var jm = parseInt( monthSelect.value, 10 );
				var jy = parseInt( yearSelect.value, 10 ) || baseYear;
				var maxDay = jm ? daysInJalaliMonth( jy, jm ) : 31;
				var prevVal = daySelect.value;

				daySelect.innerHTML = '<option value="">روز</option>';
				for ( var d = 1; d <= maxDay; d++ ) {
					var dOpt = document.createElement( 'option' );
					dOpt.value = d;
					dOpt.textContent = toPersianDigits( d );
					daySelect.appendChild( dOpt );
				}

				if ( prevVal && parseInt( prevVal, 10 ) <= maxDay ) {
					daySelect.value = prevVal;
				}
			}

			function syncDataset() {
				wrap.dataset.jd = daySelect.value;
				wrap.dataset.jm = monthSelect.value;
				wrap.dataset.jy = yearSelect.value;
				wrap.classList.toggle( 'etr-date-picker-filled', !! ( daySelect.value && monthSelect.value && yearSelect.value ) );
			}

			refreshDayOptions();
			syncDataset();

			monthSelect.addEventListener( 'change', function () {
				refreshDayOptions();
				syncDataset();
			} );
			yearSelect.addEventListener( 'change', function () {
				refreshDayOptions();
				syncDataset();
			} );
			daySelect.addEventListener( 'change', syncDataset );

			row.querySelector( '.etr-remove-row' ).addEventListener( 'click', function () {
				row.remove();
			} );

			container.appendChild( row );
		}

		function renderExistingExpiries( container, expiries, onDeleted ) {
			container.innerHTML = '';

			if ( ! expiries || ! expiries.length ) {
				container.innerHTML = '<p class="etr-existing-list">هنوز تاریخ انقضایی برای این محصول ثبت نشده است.</p>';
				return;
			}

			var wrap = document.createElement( 'div' );
			wrap.className = 'etr-existing-list';

			var title = document.createElement( 'strong' );
			title.textContent = 'تاریخ‌های ثبت‌شده:';
			wrap.appendChild( title );

			var ul = document.createElement( 'ul' );
			ul.className = 'etr-existing-ul';

			expiries.forEach( function ( item ) {
				var parts = item.expiry_date.split( '-' );
				var j = gregorianToJalali( parseInt( parts[ 0 ], 10 ), parseInt( parts[ 1 ], 10 ), parseInt( parts[ 2 ], 10 ) );
				var jDisplay = formatJalaliDisplay( j[ 0 ], j[ 1 ], j[ 2 ] );

				var li = document.createElement( 'li' );

				var span = document.createElement( 'span' );
				span.textContent = jDisplay + ( item.quantity ? ' — تعداد: ' + item.quantity : '' );
				li.appendChild( span );

				var itemDelBtn = document.createElement( 'button' );
				itemDelBtn.type = 'button';
				itemDelBtn.className = 'etr-existing-delete';
				itemDelBtn.textContent = 'حذف';
				itemDelBtn.addEventListener( 'click', function () {
					if ( ! window.confirm( 'این تاریخ انقضا حذف شود؟' ) ) {
						return;
					}
					itemDelBtn.disabled = true;
					fetch( etrData.restUrl + '/expiries/' + item.id, {
						method: 'DELETE',
						headers: { 'X-WP-Nonce': etrData.nonce }
					} )
						.then( function ( res ) {
							return res.json().then( function ( data ) {
								return { ok: res.ok, data: data };
							} );
						} )
						.then( function ( result ) {
							if ( result.ok ) {
								li.remove();
								if ( ! ul.querySelector( 'li' ) ) {
									renderExistingExpiries( container, [], onDeleted );
								}
								if ( onDeleted ) {
									onDeleted();
								}
							} else {
								itemDelBtn.disabled = false;
							}
						} )
						.catch( function () {
							itemDelBtn.disabled = false;
						} );
				} );
				li.appendChild( itemDelBtn );

				ul.appendChild( li );
			} );

			wrap.appendChild( ul );
			container.appendChild( wrap );
		}

		/**
		 * "تاریخ انقضاها" popup for a product already in the list: shows every
		 * expiry date registered so far (each deletable) and a form to add more,
		 * without leaving the manage-products screen.
		 */
		function openExpiryModal( product ) {
			var m = openModal(
				'<h3>تاریخ انقضاها</h3>' +
				'<div class="etr-msg" data-role="modal-msg"></div>' +
				'<p class="etr-modal-info-line"><strong>نام محصول:</strong> ' + escapeHtml( product.name ) + '</p>' +
				'<p class="etr-modal-info-line"><strong>بارکد:</strong> <span dir="ltr">' + escapeHtml( product.barcode ) + '</span></p>' +
				'<div data-role="existing-dates"><p class="etr-existing-list">در حال بارگذاری...</p></div>' +
				'<h3 class="etr-modal-subheading">افزودن تاریخ انقضا</h3>' +
				'<div data-role="dates-list"></div>' +
				'<button type="button" class="etr-btn etr-btn-secondary" data-role="add-row">+ افزودن یک تاریخ دیگر</button>' +
				'<div class="etr-modal-actions">' +
					'<button type="button" class="etr-btn etr-btn-secondary" data-role="cancel">انصراف</button>' +
					'<button type="button" class="etr-btn etr-btn-primary" data-role="save">ذخیره تاریخ انقضاها</button>' +
				'</div>'
			);

			var modalMsg = m.modal.querySelector( '[data-role="modal-msg"]' );
			var existingWrap = m.modal.querySelector( '[data-role="existing-dates"]' );
			var datesList = m.modal.querySelector( '[data-role="dates-list"]' );
			var addRowBtn = m.modal.querySelector( '[data-role="add-row"]' );
			var cancelBtn = m.modal.querySelector( '[data-role="cancel"]' );
			var saveBtn = m.modal.querySelector( '[data-role="save"]' );

			cancelBtn.addEventListener( 'click', m.close );

			function loadExpiries() {
				fetch( etrData.restUrl + '/products/' + product.id + '/expiries', {
					headers: { 'X-WP-Nonce': etrData.nonce }
				} )
					.then( function ( res ) {
						return res.json().then( function ( data ) {
							return { ok: res.ok, data: data };
						} );
					} )
					.then( function ( result ) {
						if ( result.ok ) {
							renderExistingExpiries( existingWrap, result.data.expiries || [] );
						} else {
							existingWrap.innerHTML = '';
							modalMsg.textContent = result.data.message || 'خطا در دریافت تاریخ انقضاها.';
							modalMsg.className = 'etr-msg etr-msg-error';
						}
					} )
					.catch( function () {
						existingWrap.innerHTML = '';
						modalMsg.textContent = 'خطا در ارتباط با سرور.';
						modalMsg.className = 'etr-msg etr-msg-error';
					} );
			}

			loadExpiries();

			datesList.innerHTML = '';
			addDateRow( datesList );

			addRowBtn.addEventListener( 'click', function () {
				addDateRow( datesList );
			} );

			var saveBtnOriginalText = saveBtn.textContent;

			saveBtn.addEventListener( 'click', function () {
				var rows = datesList.querySelectorAll( '.etr-date-row' );
				var dates = [];

				rows.forEach( function ( row ) {
					var dateInput = row.querySelector( '.etr-date-picker-input' );
					var jd = parseInt( dateInput.dataset.jd, 10 );
					var jm = parseInt( dateInput.dataset.jm, 10 );
					var jy = parseInt( dateInput.dataset.jy, 10 );

					if ( jd && jm && jy ) {
						var g = jalaliToGregorian( jy, jm, jd );
						var dateVal = g[ 0 ] + '-' + pad2( g[ 1 ] ) + '-' + pad2( g[ 2 ] );
						dates.push( { date: dateVal, quantity: '' } );
					}
				} );

				if ( ! dates.length ) {
					modalMsg.textContent = 'حداقل یک تاریخ انقضا وارد کنید.';
					modalMsg.className = 'etr-msg etr-msg-error';
					return;
				}

				saveBtn.disabled = true;
				cancelBtn.disabled = true;
				saveBtn.textContent = 'در حال ذخیره...';
				modalMsg.textContent = '';
				modalMsg.className = 'etr-msg';

				fetch( etrData.restUrl + '/expiries', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': etrData.nonce
					},
					body: JSON.stringify( { barcode: product.barcode, dates: dates } )
				} )
					.then( function ( res ) {
						return res.json().then( function ( data ) {
							return { ok: res.ok, data: data };
						} );
					} )
					.then( function ( result ) {
						saveBtn.disabled = false;
						cancelBtn.disabled = false;
						saveBtn.textContent = saveBtnOriginalText;

						if ( result.ok ) {
							var data = result.data || {};
							var savedCount = data.saved || 0;
							var dupCount = data.duplicate_count || 0;

							if ( dupCount > 0 && savedCount === 0 ) {
								modalMsg.textContent = 'همه‌ی این تاریخ‌ها قبلاً برای این محصول ثبت شده‌اند.';
								modalMsg.className = 'etr-msg etr-msg-info';
							} else {
								modalMsg.textContent = savedCount + ' تاریخ انقضا با موفقیت ثبت شد' + ( dupCount > 0 ? ' (' + dupCount + ' مورد تکراری نادیده گرفته شد).' : '.' );
								modalMsg.className = 'etr-msg etr-msg-success';
							}

							datesList.innerHTML = '';
							addDateRow( datesList );
							loadExpiries();
						} else {
							modalMsg.textContent = result.data.message || 'خطا در ذخیره‌سازی.';
							modalMsg.className = 'etr-msg etr-msg-error';
						}
					} )
					.catch( function () {
						saveBtn.disabled = false;
						cancelBtn.disabled = false;
						saveBtn.textContent = saveBtnOriginalText;
						modalMsg.textContent = 'خطا در ارتباط با سرور.';
						modalMsg.className = 'etr-msg etr-msg-error';
					} );
			} );
		}

		/**
		 * Edit form popup for updating a product's barcode/name/article.
		 */
		function openEditModal( product ) {
			var m = openModal(
				'<h3>ویرایش محصول</h3>' +
				'<div class="etr-msg" data-role="modal-msg"></div>' +
				'<form data-role="edit-form" class="etr-form">' +
					'<label>بارکد' +
						'<input type="text" dir="ltr" data-role="barcode" required />' +
					'</label>' +
					'<label>نام محصول' +
						'<input type="text" data-role="name" required />' +
					'</label>' +
					'<label>کد ارتیکل' +
						'<input type="text" dir="ltr" data-role="article" />' +
					'</label>' +
					'<label>دسته‌بندی' +
						'<select data-role="category"><option value="">بدون دسته‌بندی</option></select>' +
					'</label>' +
					'<div class="etr-modal-actions">' +
						'<button type="button" class="etr-btn etr-btn-secondary" data-role="cancel">انصراف</button>' +
						'<button type="submit" class="etr-btn etr-btn-primary" data-role="save">ذخیره تغییرات</button>' +
					'</div>' +
				'</form>'
			);

			var modalMsg = m.modal.querySelector( '[data-role="modal-msg"]' );
			var form = m.modal.querySelector( '[data-role="edit-form"]' );
			var barcodeInput = m.modal.querySelector( '[data-role="barcode"]' );
			var nameInput = m.modal.querySelector( '[data-role="name"]' );
			var articleInput = m.modal.querySelector( '[data-role="article"]' );
			var categorySelect = m.modal.querySelector( '[data-role="category"]' );
			var cancelBtn = m.modal.querySelector( '[data-role="cancel"]' );
			var saveBtn = m.modal.querySelector( '[data-role="save"]' );

			barcodeInput.value = product.barcode || '';
			nameInput.value = product.name || '';
			articleInput.value = product.article || '';

			function fillCategoryOptions() {
				allCategories.forEach( function ( category ) {
					var opt = document.createElement( 'option' );
					opt.value = category.id;
					opt.textContent = category.name;
					categorySelect.appendChild( opt );
				} );
				categorySelect.value = product.category_id || '';
			}

			if ( allCategories.length ) {
				fillCategoryOptions();
			} else {
				loadCategories( fillCategoryOptions );
			}

			cancelBtn.addEventListener( 'click', m.close );

			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();

				var barcode = barcodeInput.value.trim();
				var name = nameInput.value.trim();
				var article = articleInput.value.trim();
				var categoryId = categorySelect.value;

				if ( ! barcode || ! name ) {
					modalMsg.textContent = 'بارکد و نام محصول الزامی است.';
					modalMsg.className = 'etr-msg etr-msg-error';
					return;
				}

				saveBtn.disabled = true;
				cancelBtn.disabled = true;

				fetch( etrData.restUrl + '/products/' + product.id, {
					method: 'PUT',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': etrData.nonce
					},
					body: JSON.stringify( {
						barcode: barcode,
						name: name,
						article: article,
						category_id: categoryId
					} )
				} )
					.then( function ( res ) {
						return res.json().then( function ( data2 ) {
							return { ok: res.ok, data: data2 };
						} );
					} )
					.then( function ( result ) {
						if ( result.ok ) {
							m.close();
							showMsg( 'محصول با موفقیت ویرایش شد.', 'success' );
							fetchProducts( currentPage, currentSearch );
						} else {
							saveBtn.disabled = false;
							cancelBtn.disabled = false;
							modalMsg.textContent = result.data.message || 'خطا در ویرایش محصول.';
							modalMsg.className = 'etr-msg etr-msg-error';
						}
					} )
					.catch( function () {
						saveBtn.disabled = false;
						cancelBtn.disabled = false;
						modalMsg.textContent = 'خطا در ارتباط با سرور.';
						modalMsg.className = 'etr-msg etr-msg-error';
					} );
			} );
		}

		function doSearch() {
			currentPage = 1;
			currentSearch = searchInput.value.trim();
			fetchProducts( currentPage, currentSearch );
		}

		searchBtn.addEventListener( 'click', doSearch );

		searchInput.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				doSearch();
			}
		} );

		// Live search while typing, debounced.
		searchInput.addEventListener( 'input', function () {
			clearTimeout( searchDebounce );
			searchDebounce = setTimeout( doSearch, 400 );
		} );

		loadCategories();
		fetchProducts( currentPage, currentSearch );
	} );
})();
