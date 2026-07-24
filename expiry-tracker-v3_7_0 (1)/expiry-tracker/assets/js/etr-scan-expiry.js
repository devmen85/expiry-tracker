(function () {
	'use strict';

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

	document.addEventListener( 'DOMContentLoaded', function () {
		var startBtn = document.getElementById( 'etr-start-scan-2' );
		var stopBtn = document.getElementById( 'etr-stop-scan-2' );
		var readerEl = document.getElementById( 'etr-reader-2' );
		var msgEl = document.getElementById( 'etr-expiry-msg' );
		var manualInput = document.getElementById( 'etr-manual-barcode' );
		var manualSearchBtn = document.getElementById( 'etr-manual-search' );

		function showMsg( text, type ) {
			msgEl.textContent = text;
			msgEl.className = 'etr-msg etr-msg-' + type;
		}

		var currentBarcode = '';

		// Manual entry / PDA (HID keyboard-emulating) scanner support — works even without camera access.
		if ( manualSearchBtn && manualInput ) {
			manualSearchBtn.addEventListener( 'click', function () {
				var code = manualInput.value.trim();
				if ( ! code ) {
					showMsg( 'بارکد را وارد یا اسکن کنید.', 'error' );
					return;
				}
				searchProduct( code );
			} );

			// Most PDA/handheld scanners emulate a keyboard and send Enter after the code.
			manualInput.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' ) {
					e.preventDefault();
					manualSearchBtn.click();
				}
			} );
		}

		if ( ! startBtn || typeof Html5Qrcode === 'undefined' ) {
			return;
		}

		var html5QrCode = new Html5Qrcode( 'etr-reader-2', {
			formatsToSupport: [
				Html5QrcodeSupportedFormats.EAN_13,
				Html5QrcodeSupportedFormats.EAN_8,
				Html5QrcodeSupportedFormats.CODE_128,
				Html5QrcodeSupportedFormats.CODE_39,
				Html5QrcodeSupportedFormats.UPC_A,
				Html5QrcodeSupportedFormats.UPC_E,
				Html5QrcodeSupportedFormats.QR_CODE
			],
			// Use the phone's own native barcode engine when available (much faster/more accurate
			// than the pure-JS decoder), and silence noisy per-frame console logging.
			experimentalFeatures: {
				useBarCodeDetectorIfSupported: true
			},
			verbose: false
		} );
		var scanning = false;

		// Real barcodes are wide and short. A slim, centered strip (instead of a big square/box)
		// does two things at once: it forces the decoder to only look at the barcode area (fewer
		// false reads from other text/graphics on the label), and it visually teaches the person
		// exactly what to line up — which for small barcodes means moving the phone closer until
		// the barcode fills that strip.
		function scanBoxSize( viewfinderWidth, viewfinderHeight ) {
			var width = Math.floor( Math.min( viewfinderWidth * 0.85, 380 ) );
			var height = Math.floor( Math.min( viewfinderHeight * 0.28, width * 0.35 ) );
			return { width: width, height: Math.max( height, 80 ) };
		}

		var torchBtn = document.getElementById( 'etr-torch-2' );
		var torchOn = false;
		var zoomWrap = document.getElementById( 'etr-zoom-wrap-2' );
		var zoomSlider = document.getElementById( 'etr-zoom-2' );

		function stopScanner() {
			if ( scanning ) {
				html5QrCode.stop().then( function () {
					scanning = false;
					startBtn.style.display = 'inline-block';
					stopBtn.style.display = 'none';
					if ( torchBtn ) {
						torchBtn.style.display = 'none';
						torchOn = false;
					}
					if ( zoomWrap ) {
						zoomWrap.style.display = 'none';
					}
				} ).catch( function () {} );
			}
		}

		function setupTorchButton() {
			if ( ! torchBtn ) {
				return;
			}
			var caps = {};
			try {
				caps = html5QrCode.getRunningTrackCapabilities() || {};
			} catch ( e ) {}

			if ( ! caps.torch ) {
				torchBtn.style.display = 'none';
				return;
			}

			torchOn = false;
			torchBtn.textContent = 'روشن کردن فلاش';
			torchBtn.style.display = 'inline-block';
			torchBtn.onclick = function () {
				torchOn = ! torchOn;
				html5QrCode.applyVideoConstraints( { advanced: [ { torch: torchOn } ] } ).then( function () {
					torchBtn.textContent = torchOn ? 'خاموش کردن فلاش' : 'روشن کردن فلاش';
				} ).catch( function () {
					torchOn = ! torchOn;
				} );
			};
		}

		// Small or far-away barcodes are usually a pixel-density problem: the barcode only
		// occupies a handful of pixels on the sensor. Zoom (where supported) is the actual fix —
		// it makes each bar wider on-screen without asking the person to hold the phone
		// uncomfortably close.
		function setupZoomControl() {
			if ( ! zoomWrap || ! zoomSlider ) {
				return;
			}
			var caps = {};
			try {
				caps = html5QrCode.getRunningTrackCapabilities() || {};
			} catch ( e ) {}

			if ( ! caps.zoom || ! caps.zoom.max || caps.zoom.max <= caps.zoom.min ) {
				zoomWrap.style.display = 'none';
				return;
			}

			zoomSlider.min = caps.zoom.min;
			zoomSlider.max = caps.zoom.max;
			zoomSlider.step = caps.zoom.step || 0.1;
			zoomSlider.value = caps.zoom.min;
			zoomWrap.style.display = 'block';

			zoomSlider.oninput = function () {
				html5QrCode.applyVideoConstraints( {
					advanced: [ { zoom: parseFloat( zoomSlider.value ) } ]
				} ).catch( function () {} );
			};
		}

		var rowCounter = 0;

		function isJalaliLeap( jy ) {
			var g = jalaliToGregorian( jy, 12, 30 );
			// month 12 has 30 days only in leap years; verify via round-trip
			var back = gregorianToJalali( g[ 0 ], g[ 1 ], g[ 2 ] );
			return back[ 1 ] === 12 && back[ 2 ] === 30;
		}

		function daysInJalaliMonth( jy, jm ) {
			if ( jm <= 6 ) { return 31; }
			if ( jm <= 11 ) { return 30; }
			return isJalaliLeap( jy ) ? 30 : 29;
		}

		// Simple day/month/year selects — much faster to use than a calendar grid
		// when picking an expiry date, and needs no popup, backdrop, or navigation.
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

			// Default the year to 1405 for now, so the admin doesn't have to
			// pick it on every row. Update this once the current Jalali year
			// rolls past 1405.
			yearSelect.value = 1405;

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

		function renderExistingDates( container, expiries ) {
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

				var delBtn = document.createElement( 'button' );
				delBtn.type = 'button';
				delBtn.className = 'etr-existing-delete';
				delBtn.textContent = 'حذف';
				delBtn.addEventListener( 'click', function () {
					if ( ! window.confirm( 'این تاریخ انقضا حذف شود؟' ) ) {
						return;
					}
					delBtn.disabled = true;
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
									renderExistingDates( container, [] );
								}
							} else {
								delBtn.disabled = false;
								showMsg( result.data.message || 'خطا در حذف تاریخ.', 'error' );
							}
						} )
						.catch( function () {
							delBtn.disabled = false;
							showMsg( 'خطا در ارتباط با سرور.', 'error' );
						} );
				} );
				li.appendChild( delBtn );

				ul.appendChild( li );
			} );

			wrap.appendChild( ul );
			container.appendChild( wrap );
		}

		function escapeHtml( str ) {
			var div = document.createElement( 'div' );
			div.textContent = str || '';
			return div.innerHTML;
		}

		/**
		 * Build and show a generic modal (backdrop + centered box). Returns the
		 * modal box element so the caller can fill it in, plus a close() helper.
		 * onClose (optional) fires on every close path — the explicit close()
		 * call, a backdrop click, or Escape — so callers can rely on it to reset
		 * state (e.g. getting ready to scan the next barcode) no matter how the
		 * person dismissed the modal.
		 */
		function openModal( innerHtml, onClose ) {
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
				if ( typeof onClose === 'function' ) {
					onClose();
				}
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
		 * Shown when a scanned/typed barcode has no matching product yet.
		 * Lets the person add it to the database on the spot (same fields as
		 * the "ثبت محصول جدید" page) instead of having to leave this page.
		 */
		function openProductNotFoundModal( barcode ) {
			var m = openModal(
				'<h3>محصول یافت نشد</h3>' +
				'<div class="etr-msg" data-role="modal-msg"></div>' +
				'<p>محصولی با بارکد <span dir="ltr">' + escapeHtml( barcode ) + '</span> در سیستم ثبت نشده است.</p>' +
				'<div class="etr-modal-actions">' +
					'<button type="button" class="etr-btn etr-btn-secondary" data-role="cancel">انصراف</button>' +
					'<button type="button" class="etr-btn etr-btn-primary" data-role="add-product-btn">افزودن محصول به دیتابیس</button>' +
				'</div>',
				resetForNextScan
			);

			m.modal.querySelector( '[data-role="cancel"]' ).addEventListener( 'click', m.close );
			m.modal.querySelector( '[data-role="add-product-btn"]' ).addEventListener( 'click', function () {
				showAddProductForm( m, barcode );
			} );
		}

		/**
		 * Swaps the modal's content into the "add product" form, prefilled with
		 * the barcode that was just scanned. On successful save, closes the
		 * modal and re-runs the product search so the person lands right back
		 * in the "add expiry date" flow for the product they just created.
		 */
		function showAddProductForm( m, barcode ) {
			m.modal.innerHTML =
				'<h3>افزودن محصول جدید</h3>' +
				'<div class="etr-msg" data-role="modal-msg"></div>' +
				'<form data-role="add-form" class="etr-form">' +
					'<label>بارکد' +
						'<input type="text" dir="ltr" data-role="barcode" value="' + escapeHtml( barcode ) + '" readonly />' +
					'</label>' +
					'<label>نام محصول' +
						'<input type="text" data-role="name" required />' +
					'</label>' +
					'<label>کد ارتیکل' +
						'<input type="text" dir="ltr" data-role="article" />' +
					'</label>' +
					'<div class="etr-modal-actions">' +
						'<button type="button" class="etr-btn etr-btn-secondary" data-role="cancel">انصراف</button>' +
						'<button type="submit" class="etr-btn etr-btn-primary" data-role="save">ذخیره محصول</button>' +
					'</div>' +
				'</form>';

			var modalMsg = m.modal.querySelector( '[data-role="modal-msg"]' );
			var form = m.modal.querySelector( '[data-role="add-form"]' );
			var nameInput = m.modal.querySelector( '[data-role="name"]' );
			var articleInput = m.modal.querySelector( '[data-role="article"]' );
			var cancelBtn = m.modal.querySelector( '[data-role="cancel"]' );
			var saveBtn = m.modal.querySelector( '[data-role="save"]' );
			var saveBtnOriginalText = saveBtn.textContent;

			cancelBtn.addEventListener( 'click', m.close );
			nameInput.focus();

			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();

				var name = nameInput.value.trim();
				var article = articleInput.value.trim();

				if ( ! name ) {
					modalMsg.textContent = 'نام محصول الزامی است.';
					modalMsg.className = 'etr-msg etr-msg-error';
					return;
				}

				saveBtn.disabled = true;
				cancelBtn.disabled = true;
				saveBtn.textContent = 'در حال ثبت...';
				modalMsg.textContent = 'در حال ثبت محصول...';
				modalMsg.className = 'etr-msg etr-msg-info';

				fetch( etrData.restUrl + '/products', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': etrData.nonce
					},
					body: JSON.stringify( { barcode: barcode, name: name, article: article } )
				} )
					.then( function ( res ) {
						return res.json().then( function ( data2 ) {
							return { ok: res.ok, data: data2 };
						} );
					} )
					.then( function ( result ) {
						if ( result.ok ) {
							m.close();
							if ( manualInput ) {
								manualInput.value = barcode;
							}
							searchProduct( barcode );
						} else {
							saveBtn.disabled = false;
							cancelBtn.disabled = false;
							saveBtn.textContent = saveBtnOriginalText;
							modalMsg.textContent = result.data.message || 'خطا در ثبت محصول.';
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
		 * Resets the page to a ready-to-scan state: clears the tracked barcode
		 * and the manual-entry input, and refocuses it so the next scan (camera,
		 * PDA, or typed) can be entered immediately. Used as the onClose hook
		 * for the expiry modal, so no matter how it's dismissed — saved,
		 * cancelled, backdrop click, or Escape — the person lands back where
		 * they can scan the next item right away.
		 */
		function resetForNextScan() {
			currentBarcode = '';
			if ( manualInput ) {
				manualInput.value = '';
				manualInput.focus();
			}
		}

		/**
		 * The "ثبت تاریخ انقضا" popup: shows the found product's info, its
		 * already-registered expiry dates (each deletable), and a form to add
		 * new ones. Opens right after a successful barcode search so the
		 * person never has to scroll the page to reach it.
		 */
		function openExpiryModal( product, expiries ) {
			var m = openModal(
				'<h3>ثبت تاریخ انقضا</h3>' +
				'<div class="etr-msg" data-role="modal-msg"></div>' +
				'<p class="etr-modal-info-line"><strong>نام محصول:</strong> ' + escapeHtml( product.name ) + '</p>' +
				'<p class="etr-modal-info-line"><strong>کد ارتیکل:</strong> ' + escapeHtml( product.article || '—' ) + '</p>' +
				'<p class="etr-modal-info-line"><strong>بارکد:</strong> <span dir="ltr">' + escapeHtml( product.barcode ) + '</span></p>' +
				'<div data-role="existing-dates"></div>' +
				'<h3 class="etr-modal-subheading">افزودن تاریخ انقضا</h3>' +
				'<div data-role="dates-list"></div>' +
				'<button type="button" class="etr-btn etr-btn-secondary" data-role="add-row">+ افزودن یک تاریخ دیگر</button>' +
				'<div class="etr-modal-actions">' +
					'<button type="button" class="etr-btn etr-btn-secondary" data-role="cancel">انصراف</button>' +
					'<button type="button" class="etr-btn etr-btn-primary" data-role="save">ذخیره تاریخ انقضاها</button>' +
				'</div>',
				resetForNextScan
			);

			var modalMsg = m.modal.querySelector( '[data-role="modal-msg"]' );
			var existingWrap = m.modal.querySelector( '[data-role="existing-dates"]' );
			var datesList = m.modal.querySelector( '[data-role="dates-list"]' );
			var addRowBtn = m.modal.querySelector( '[data-role="add-row"]' );
			var cancelBtn = m.modal.querySelector( '[data-role="cancel"]' );
			var saveBtn = m.modal.querySelector( '[data-role="save"]' );

			cancelBtn.addEventListener( 'click', m.close );

			renderExistingDates( existingWrap, expiries );

			datesList.innerHTML = '';
			addDateRow( datesList );

			addRowBtn.addEventListener( 'click', function () {
				addDateRow( datesList );
			} );

			var saveBtnOriginalText = saveBtn.textContent;

			saveBtn.addEventListener( 'click', function () {
				var rows = datesList.querySelectorAll( '.etr-date-row' );
				var dates = [];
				var labels = [];

				rows.forEach( function ( row ) {
					var dateInput = row.querySelector( '.etr-date-picker-input' );
					var jd = parseInt( dateInput.dataset.jd, 10 );
					var jm = parseInt( dateInput.dataset.jm, 10 );
					var jy = parseInt( dateInput.dataset.jy, 10 );

					if ( jd && jm && jy ) {
						var g = jalaliToGregorian( jy, jm, jd );
						var dateVal = g[ 0 ] + '-' + pad2( g[ 1 ] ) + '-' + pad2( g[ 2 ] );
						dates.push( { date: dateVal, quantity: '' } );
						labels.push( formatJalaliDisplay( jy, jm, jd ) );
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
				modalMsg.textContent = 'در حال ذخیره‌ی تاریخ انقضاها...';
				modalMsg.className = 'etr-msg etr-msg-info';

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
						if ( result.ok ) {
							var data = result.data || {};
							var savedCount = data.saved || 0;
							var dupCount = data.duplicate_count || 0;
							var namePrefix = '«' + product.name + '» — ';
							var finalMsg, finalType;

							if ( dupCount > 0 && savedCount > 0 ) {
								finalMsg = namePrefix + 'تاریخ(های) ' + labels.join( '، ' ) + ' با موفقیت ثبت شد. ' + dupCount + ' تاریخ (' + data.duplicate_dates.join( '، ' ) + ') قبلاً برای این محصول ثبت شده بود و دوباره ثبت نشد.';
								finalType = 'success';
							} else if ( dupCount > 0 && savedCount === 0 ) {
								finalMsg = namePrefix + 'همه‌ی این تاریخ‌ها (' + data.duplicate_dates.join( '، ' ) + ') قبلاً برای این محصول ثبت شده‌اند.';
								finalType = 'info';
							} else {
								finalMsg = namePrefix + 'تاریخ(های) ' + labels.join( '، ' ) + ' با موفقیت ثبت شد.';
								finalType = 'success';
							}

							m.close();
							showMsg( finalMsg, finalType );
						} else {
							saveBtn.disabled = false;
							cancelBtn.disabled = false;
							saveBtn.textContent = saveBtnOriginalText;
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

		function searchProduct( barcode ) {
			showMsg( 'در حال جستجوی محصول...', 'info' );

			fetch( etrData.restUrl + '/products/search?barcode=' + encodeURIComponent( barcode ), {
				headers: { 'X-WP-Nonce': etrData.nonce }
			} )
				.then( function ( res ) {
					return res.json().then( function ( data ) {
						return { ok: res.ok, data: data };
					} );
				} )
				.then( function ( result ) {
					if ( result.ok ) {
						currentBarcode = barcode;
						showMsg( 'محصول پیدا شد. تاریخ انقضا را وارد کنید.', 'success' );
						openExpiryModal( result.data.product, result.data.expiries );
					} else {
						showMsg( result.data.message || 'محصول یافت نشد.', 'error' );

						if ( result.data && 'etr_not_found' === result.data.code ) {
							openProductNotFoundModal( barcode );
						} else if ( manualInput ) {
							manualInput.select();
						}
					}
				} )
				.catch( function () {
					showMsg( 'خطا در ارتباط با سرور.', 'error' );
				} );
		}

		function onScanSuccess( decodedText ) {
			stopScanner();
			if ( manualInput ) {
				manualInput.value = decodedText;
			}
			searchProduct( decodedText );
		}

		startBtn.addEventListener( 'click', function () {
			readerEl.innerHTML = '';
			html5QrCode
				.start(
					{ facingMode: 'environment' },
					{
						fps: 15,
						qrbox: scanBoxSize,
						aspectRatio: 1.7777778,
						disableFlip: false,
						videoConstraints: {
							facingMode: 'environment',
							width: { ideal: 3840 },
							height: { ideal: 2160 }
						}
					},
					onScanSuccess
				)
				.then( function () {
					scanning = true;
					startBtn.style.display = 'none';
					stopBtn.style.display = 'inline-block';
					setupTorchButton();
					setupZoomControl();
				} )
				.catch( function () {
					showMsg( 'دسترسی به دوربین ممکن نشد. مطمئن شوید سایت با HTTPS باز است و اجازه دوربین داده‌اید.', 'error' );
				} );
		} );

		stopBtn.addEventListener( 'click', stopScanner );
	} );
})();
