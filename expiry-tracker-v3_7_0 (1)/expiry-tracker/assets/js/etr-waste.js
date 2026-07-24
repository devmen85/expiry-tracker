(function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var startBtn = document.getElementById( 'etr-start-scan-3' );
		var stopBtn = document.getElementById( 'etr-stop-scan-3' );
		var readerEl = document.getElementById( 'etr-reader-3' );
		var msgEl = document.getElementById( 'etr-waste-msg' );
		var manualInput = document.getElementById( 'etr-waste-manual-barcode' );
		var manualSearchBtn = document.getElementById( 'etr-waste-manual-search' );
		var listEl = document.getElementById( 'etr-waste-list' );
		var buildBtn = document.getElementById( 'etr-waste-build-btn' );

		if ( ! listEl ) {
			return;
		}

		var currentItems = [];
		var allWasteItems = [];
		var currentCategoryFilter = '';
		var categoryFilterEl = document.getElementById( 'etr-waste-category-filter' );

		/**
		 * Populate the category filter dropdown. Choosing a category filters
		 * the displayed staging list AND narrows what "ساخت فایل اکسل" exports,
		 * so a single category's waste can be built into its own file.
		 */
		function loadCategoryFilter() {
			if ( ! categoryFilterEl ) {
				return;
			}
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
						result.data.categories.forEach( function ( category ) {
							var opt = document.createElement( 'option' );
							opt.value = category.id;
							opt.textContent = category.name;
							categoryFilterEl.appendChild( opt );
						} );
					}
				} )
				.catch( function () {} );

			categoryFilterEl.addEventListener( 'change', function () {
				currentCategoryFilter = categoryFilterEl.value;
				applyCategoryFilter();
			} );
		}

		/**
		 * Re-derive currentItems (the list actually shown and exported) from
		 * allWasteItems, applying the category filter if one is selected.
		 */
		function applyCategoryFilter() {
			var filtered = allWasteItems;
			if ( currentCategoryFilter ) {
				filtered = allWasteItems.filter( function ( item ) {
					return String( item.product_category_id || '' ) === String( currentCategoryFilter );
				} );
			}
			renderFilteredList( filtered );
		}

		function showMsg( text, type ) {
			msgEl.textContent = text;
			msgEl.className = 'etr-msg etr-msg-' + type;
		}

		function escapeHtml( str ) {
			var div = document.createElement( 'div' );
			div.textContent = str || '';
			return div.innerHTML;
		}

		/**
		 * Build and show a generic modal (backdrop + centered box). Returns the
		 * modal box element so the caller can fill it in, plus a close() helper.
		 * onClose (optional) fires on every close path so callers can reset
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
		 * Resets the page to a ready-to-scan state after a modal closes.
		 */
		function resetForNextScan() {
			if ( manualInput ) {
				manualInput.value = '';
				manualInput.focus();
			}
		}

		function renderWasteList( items ) {
			allWasteItems = items || [];
			applyCategoryFilter();
		}

		function renderFilteredList( items ) {
			currentItems = items || [];
			listEl.innerHTML = '';

			if ( ! allWasteItems.length ) {
				listEl.innerHTML = '<p class="etr-existing-list">هنوز محصولی به لیست ضایعات اضافه نشده است.</p>';
				return;
			}

			if ( ! currentItems.length ) {
				listEl.innerHTML = '<p class="etr-existing-list">در این دسته‌بندی موردی در لیست ضایعات نیست.</p>';
				return;
			}

			var wrap = document.createElement( 'div' );
			wrap.className = 'etr-existing-list';

			var ul = document.createElement( 'ul' );
			ul.className = 'etr-existing-ul';

			currentItems.forEach( function ( item ) {
				var li = document.createElement( 'li' );

				var span = document.createElement( 'span' );
				span.innerHTML =
					'<strong>' + escapeHtml( item.product_name ) + '</strong>' +
					' — بارکد: <span dir="ltr">' + escapeHtml( item.product_barcode ) + '</span>' +
					( item.product_article ? ' — ارتیکل: <span dir="ltr">' + escapeHtml( item.product_article ) + '</span>' : '' ) +
					' — دسته‌بندی: ' + escapeHtml( item.product_category_name || 'بدون دسته‌بندی' ) +
					' — تعداد: ' + escapeHtml( item.quantity );
				li.appendChild( span );

				var delBtn = document.createElement( 'button' );
				delBtn.type = 'button';
				delBtn.className = 'etr-existing-delete';
				delBtn.textContent = 'حذف';
				delBtn.addEventListener( 'click', function () {
					if ( ! window.confirm( 'این مورد از لیست ضایعات حذف شود؟' ) ) {
						return;
					}
					delBtn.disabled = true;
					fetch( etrData.restUrl + '/waste/' + item.id, {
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
								loadWasteList();
							} else {
								delBtn.disabled = false;
								showMsg( result.data.message || 'خطا در حذف مورد.', 'error' );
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
			listEl.appendChild( wrap );
		}

		function loadWasteList() {
			fetch( etrData.restUrl + '/waste', {
				headers: { 'X-WP-Nonce': etrData.nonce }
			} )
				.then( function ( res ) {
					return res.json().then( function ( data ) {
						return { ok: res.ok, data: data };
					} );
				} )
				.then( function ( result ) {
					if ( result.ok ) {
						renderWasteList( result.data.items || [] );
					} else {
						showMsg( result.data.message || 'خطا در دریافت لیست ضایعات.', 'error' );
					}
				} )
				.catch( function () {
					showMsg( 'خطا در ارتباط با سرور.', 'error' );
				} );
		}

		/**
		 * Popup shown after a product is found: enter the quantity and save it
		 * to the shared waste list.
		 */
		function openQuantityModal( product ) {
			var m = openModal(
				'<h3>افزودن به لیست ضایعات</h3>' +
				'<div class="etr-msg" data-role="modal-msg"></div>' +
				'<p class="etr-modal-info-line"><strong>نام محصول:</strong> ' + escapeHtml( product.name ) + '</p>' +
				'<p class="etr-modal-info-line"><strong>کد ارتیکل:</strong> ' + escapeHtml( product.article || '—' ) + '</p>' +
				'<p class="etr-modal-info-line"><strong>بارکد:</strong> <span dir="ltr">' + escapeHtml( product.barcode ) + '</span></p>' +
				'<form data-role="qty-form" class="etr-form">' +
					'<label>تعداد' +
						'<input type="number" step="any" min="0" data-role="quantity" required autofocus />' +
					'</label>' +
					'<div class="etr-modal-actions">' +
						'<button type="button" class="etr-btn etr-btn-secondary" data-role="cancel">انصراف</button>' +
						'<button type="submit" class="etr-btn etr-btn-primary" data-role="save">ذخیره</button>' +
					'</div>' +
				'</form>',
				resetForNextScan
			);

			var modalMsg = m.modal.querySelector( '[data-role="modal-msg"]' );
			var form = m.modal.querySelector( '[data-role="qty-form"]' );
			var qtyInput = m.modal.querySelector( '[data-role="quantity"]' );
			var cancelBtn = m.modal.querySelector( '[data-role="cancel"]' );
			var saveBtn = m.modal.querySelector( '[data-role="save"]' );
			var saveBtnOriginalText = saveBtn.textContent;

			cancelBtn.addEventListener( 'click', m.close );

			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();

				var quantity = qtyInput.value.trim();

				if ( '' === quantity || isNaN( parseFloat( quantity ) ) ) {
					modalMsg.textContent = 'تعداد معتبر وارد کنید.';
					modalMsg.className = 'etr-msg etr-msg-error';
					return;
				}

				saveBtn.disabled = true;
				cancelBtn.disabled = true;
				saveBtn.textContent = 'در حال ذخیره...';
				modalMsg.textContent = '';
				modalMsg.className = 'etr-msg';

				fetch( etrData.restUrl + '/waste', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': etrData.nonce
					},
					body: JSON.stringify( { barcode: product.barcode, quantity: quantity } )
				} )
					.then( function ( res ) {
						return res.json().then( function ( data ) {
							return { ok: res.ok, data: data };
						} );
					} )
					.then( function ( result ) {
						if ( result.ok ) {
							m.close();
							showMsg( '«' + product.name + '» با تعداد ' + quantity + ' به لیست ضایعات اضافه شد.', 'success' );
							renderWasteList( result.data.items || [] );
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

		/**
		 * Shown when a scanned/typed barcode has no matching product yet.
		 * Lets the person add it to the database on the spot, then continues
		 * straight into the quantity modal.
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
						showMsg( 'محصول پیدا شد. تعداد را وارد کنید.', 'success' );
						openQuantityModal( result.data.product );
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

		// Manual entry / PDA (HID keyboard-emulating) scanner support.
		if ( manualSearchBtn && manualInput ) {
			manualSearchBtn.addEventListener( 'click', function () {
				var code = manualInput.value.trim();
				if ( ! code ) {
					showMsg( 'بارکد را وارد یا اسکن کنید.', 'error' );
					return;
				}
				searchProduct( code );
			} );

			manualInput.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' ) {
					e.preventDefault();
					manualSearchBtn.click();
				}
			} );
		}

		/**
		 * Builds the workbook via ExcelJS (which, unlike the free build of
		 * SheetJS, actually supports cell styling) with every cell centered,
		 * then triggers a browser download via a Blob link. Returns a promise.
		 */
		function buildWorkbookAndDownload( fileName ) {
			var wb = new ExcelJS.Workbook();
			var ws = wb.addWorksheet( 'ضایعات', { views: [ { rightToLeft: true } ] } );

			ws.columns = [
				{ header: 'کد ارتیکل', key: 'article', width: 18 },
				{ header: 'بارکد', key: 'barcode', width: 22 },
				{ header: 'نام محصول', key: 'name', width: 40 },
				{ header: 'دسته‌بندی', key: 'category', width: 20 },
				{ header: 'تعداد', key: 'quantity', width: 12 }
			];

			currentItems.forEach( function ( item ) {
				ws.addRow( {
					article: item.product_article || '',
					barcode: item.product_barcode || '',
					name: item.product_name || '',
					category: item.product_category_name || 'بدون دسته‌بندی',
					quantity: item.quantity || ''
				} );
			} );

			ws.eachRow( function ( row ) {
				row.eachCell( { includeEmpty: true }, function ( cell ) {
					cell.alignment = { vertical: 'middle', horizontal: 'center' };
				} );
			} );

			ws.getRow( 1 ).font = { bold: true };

			return wb.xlsx.writeBuffer().then( function ( buffer ) {
				var blob = new Blob( [ buffer ], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' } );
				var url = URL.createObjectURL( blob );
				var a = document.createElement( 'a' );
				a.href = url;
				a.download = fileName;
				document.body.appendChild( a );
				a.click();
				document.body.removeChild( a );
				setTimeout( function () {
					URL.revokeObjectURL( url );
				}, 1000 );
			} );
		}

		/**
		 * Popup (matching the plugin's other popups) asking for the file name
		 * before building it -- replaces window.prompt.
		 */
		function openFilenameModal() {
			var m = openModal(
				'<h3>ساخت فایل اکسل</h3>' +
				'<div class="etr-msg" data-role="modal-msg"></div>' +
				'<form data-role="filename-form" class="etr-form">' +
					'<label>نام فایل' +
						'<input type="text" data-role="filename" value="ضایعات" required autofocus />' +
					'</label>' +
					'<div class="etr-modal-actions">' +
						'<button type="button" class="etr-btn etr-btn-secondary" data-role="cancel">انصراف</button>' +
						'<button type="submit" class="etr-btn etr-btn-primary" data-role="save">ساخت و دانلود فایل</button>' +
					'</div>' +
				'</form>'
			);

			var modalMsg = m.modal.querySelector( '[data-role="modal-msg"]' );
			var form = m.modal.querySelector( '[data-role="filename-form"]' );
			var nameInput = m.modal.querySelector( '[data-role="filename"]' );
			var cancelBtn = m.modal.querySelector( '[data-role="cancel"]' );
			var saveBtn = m.modal.querySelector( '[data-role="save"]' );
			var saveBtnOriginalText = saveBtn.textContent;

			nameInput.select();
			cancelBtn.addEventListener( 'click', m.close );

			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();

				var fileName = nameInput.value.trim();

				if ( ! fileName ) {
					modalMsg.textContent = 'نام فایل را وارد کنید.';
					modalMsg.className = 'etr-msg etr-msg-error';
					return;
				}

				if ( ! /\.xlsx$/i.test( fileName ) ) {
					fileName += '.xlsx';
				}

				saveBtn.disabled = true;
				cancelBtn.disabled = true;
				saveBtn.textContent = 'در حال ساخت فایل...';
				modalMsg.textContent = '';
				modalMsg.className = 'etr-msg';

				buildWorkbookAndDownload( fileName )
					.then( function () {
						m.close();
						showMsg( 'فایل اکسل با موفقیت ساخته و دانلود شد.', 'success' );
						openClearConfirmModal();
					} )
					.catch( function () {
						saveBtn.disabled = false;
						cancelBtn.disabled = false;
						saveBtn.textContent = saveBtnOriginalText;
						modalMsg.textContent = 'خطا در ساخت فایل اکسل.';
						modalMsg.className = 'etr-msg etr-msg-error';
					} );
			} );
		}

		/**
		 * Popup (matching the plugin's other popups) shown right after the
		 * Excel file has been built and downloaded, asking whether to clear
		 * the current waste list -- replaces window.confirm.
		 */
		function openClearConfirmModal() {
			var m = openModal(
				'<h3>فایل ذخیره شد</h3>' +
				'<div class="etr-msg" data-role="modal-msg"></div>' +
				'<p>فایل اکسل با موفقیت ساخته و دانلود شد. لیست فعلی ضایعات پاک شود تا برای دسته‌ی بعدی از اول شروع شود؟</p>' +
				'<div class="etr-modal-actions">' +
					'<button type="button" class="etr-btn etr-btn-secondary" data-role="keep">نه، نگه‌دار</button>' +
					'<button type="button" class="etr-btn etr-btn-primary" data-role="clear">بله، پاک کن</button>' +
				'</div>'
			);

			var modalMsg = m.modal.querySelector( '[data-role="modal-msg"]' );
			var keepBtn = m.modal.querySelector( '[data-role="keep"]' );
			var clearBtn = m.modal.querySelector( '[data-role="clear"]' );
			var clearBtnOriginalText = clearBtn.textContent;

			keepBtn.addEventListener( 'click', m.close );

			clearBtn.addEventListener( 'click', function () {
				clearBtn.disabled = true;
				keepBtn.disabled = true;
				clearBtn.textContent = 'در حال پاک کردن...';

				fetch( etrData.restUrl + '/waste/clear', {
					method: 'POST',
					headers: { 'X-WP-Nonce': etrData.nonce }
				} )
					.then( function ( res ) {
						return res.json().then( function ( data ) {
							return { ok: res.ok, data: data };
						} );
					} )
					.then( function ( result ) {
						if ( result.ok ) {
							m.close();
							loadWasteList();
							showMsg( 'لیست ضایعات پاک شد.', 'success' );
						} else {
							clearBtn.disabled = false;
							keepBtn.disabled = false;
							clearBtn.textContent = clearBtnOriginalText;
							modalMsg.textContent = result.data.message || 'خطا در پاک کردن لیست.';
							modalMsg.className = 'etr-msg etr-msg-error';
						}
					} )
					.catch( function () {
						clearBtn.disabled = false;
						keepBtn.disabled = false;
						clearBtn.textContent = clearBtnOriginalText;
						modalMsg.textContent = 'خطا در ارتباط با سرور.';
						modalMsg.className = 'etr-msg etr-msg-error';
					} );
			} );
		}

		if ( buildBtn ) {
			buildBtn.addEventListener( 'click', function () {
				if ( ! currentItems.length ) {
					showMsg(
						currentCategoryFilter
							? 'در دسته‌بندی انتخاب‌شده موردی برای ساخت فایل وجود ندارد.'
							: 'لیست ضایعات خالی است؛ ابتدا حداقل یک محصول اضافه کنید.',
						'error'
					);
					return;
				}

				if ( typeof ExcelJS === 'undefined' ) {
					showMsg( 'کتابخانه‌ی ساخت فایل اکسل بارگذاری نشده است. اتصال اینترنت را بررسی کنید.', 'error' );
					return;
				}

				openFilenameModal();
			} );
		}

		if ( startBtn && typeof Html5Qrcode !== 'undefined' ) {
			var html5QrCode = new Html5Qrcode( 'etr-reader-3', {
				formatsToSupport: [
					Html5QrcodeSupportedFormats.EAN_13,
					Html5QrcodeSupportedFormats.EAN_8,
					Html5QrcodeSupportedFormats.CODE_128,
					Html5QrcodeSupportedFormats.CODE_39,
					Html5QrcodeSupportedFormats.UPC_A,
					Html5QrcodeSupportedFormats.UPC_E,
					Html5QrcodeSupportedFormats.QR_CODE
				],
				experimentalFeatures: {
					useBarCodeDetectorIfSupported: true
				},
				verbose: false
			} );
			var scanning = false;

			function scanBoxSize( viewfinderWidth, viewfinderHeight ) {
				var width = Math.floor( Math.min( viewfinderWidth * 0.85, 380 ) );
				var height = Math.floor( Math.min( viewfinderHeight * 0.28, width * 0.35 ) );
				return { width: width, height: Math.max( height, 80 ) };
			}

			var torchBtn = document.getElementById( 'etr-torch-3' );
			var torchOn = false;
			var zoomWrap = document.getElementById( 'etr-zoom-wrap-3' );
			var zoomSlider = document.getElementById( 'etr-zoom-3' );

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

			if ( stopBtn ) {
				stopBtn.addEventListener( 'click', stopScanner );
			}
		}

		loadCategoryFilter();
		loadWasteList();
	} );
})();
