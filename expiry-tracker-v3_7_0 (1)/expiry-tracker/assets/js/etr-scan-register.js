(function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var startBtn = document.getElementById( 'etr-start-scan' );
		var stopBtn = document.getElementById( 'etr-stop-scan' );
		var readerEl = document.getElementById( 'etr-reader' );
		var barcodeInput = document.getElementById( 'etr-barcode' );
		var msgEl = document.getElementById( 'etr-register-msg' );
		var form = document.getElementById( 'etr-register-form' );

		function showMsg( text, type ) {
			msgEl.textContent = text;
			msgEl.className = 'etr-msg etr-msg-' + type;
		}

		var lastCheckedBarcode = '';
		var categorySelect = document.getElementById( 'etr-category' );

		/**
		 * Populate the category dropdown from the shared category list, so a
		 * newly registered product can be filed under it right away (leave
		 * it as "بدون دسته‌بندی" if none fits yet).
		 */
		function loadCategories() {
			if ( ! categorySelect ) {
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
							categorySelect.appendChild( opt );
						} );
					}
				} )
				.catch( function () {} );
		}
		loadCategories();

		/**
		 * As soon as a barcode is available (camera scan, PDA scan, or manual
		 * entry) — and before the person types a name or article — check
		 * whether it's already registered, so they know right away instead
		 * of filling the form only to hit a duplicate error on submit.
		 */
		function checkBarcodeStatus( barcode ) {
			if ( ! barcode || barcode === lastCheckedBarcode ) {
				return;
			}
			lastCheckedBarcode = barcode;

			showMsg( 'در حال بررسی بارکد...', 'info' );

			fetch( etrData.restUrl + '/products/search?barcode=' + encodeURIComponent( barcode ), {
				headers: { 'X-WP-Nonce': etrData.nonce }
			} )
				.then( function ( res ) {
					return res.json().then( function ( data ) {
						return { ok: res.ok, data: data };
					} );
				} )
				.then( function ( result ) {
					if ( barcode !== barcodeInput.value.trim() ) {
						return; // barcode changed while the request was in flight
					}
					if ( result.ok ) {
						showMsg( 'این بارکد قبلاً برای «' + result.data.product.name + '» ثبت شده است.', 'error' );
						// Clear it right away so the next barcode can be
						// scanned immediately instead of the duplicate
						// value sitting in the field.
						barcodeInput.value = '';
						lastCheckedBarcode = '';
						barcodeInput.focus();
					} else if ( result.data && 'etr_not_found' === result.data.code ) {
						showMsg( 'این بارکد ثبت نشده است؛ نام محصول را وارد کنید.', 'success' );
					} else {
						showMsg( result.data.message || 'خطا در بررسی بارکد.', 'error' );
					}
				} )
				.catch( function () {
					showMsg( 'خطا در ارتباط با سرور.', 'error' );
				} );
		}

		// PDA (keyboard-emulating) scanners send Enter after the code; move to the next field.
		barcodeInput.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				checkBarcodeStatus( barcodeInput.value.trim() );
				document.getElementById( 'etr-name' ).focus();
			}
		} );

		// Manual typing/paste followed by leaving the field also triggers the check.
		barcodeInput.addEventListener( 'blur', function () {
			checkBarcodeStatus( barcodeInput.value.trim() );
		} );

		if ( form ) {
			var submitBtn = form.querySelector( 'button[type="submit"]' );
			var submitBtnOriginalText = submitBtn ? submitBtn.textContent : '';

			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();

				var barcode = barcodeInput.value.trim();
				var name = document.getElementById( 'etr-name' ).value.trim();
				var article = document.getElementById( 'etr-article' ).value.trim();
				var categoryId = categorySelect ? categorySelect.value : '';

				if ( ! barcode ) {
					showMsg( 'بارکد را اسکن کنید یا دستی وارد کنید.', 'error' );
					return;
				}

				if ( ! name ) {
					showMsg( 'وارد کردن نام محصول الزامی است.', 'error' );
					return;
				}

				if ( submitBtn ) {
					submitBtn.disabled = true;
					submitBtn.textContent = 'در حال ثبت...';
				}
				showMsg( 'در حال ثبت محصول...', 'info' );

				fetch( etrData.restUrl + '/products', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': etrData.nonce
					},
					body: JSON.stringify( { barcode: barcode, name: name, article: article, category_id: categoryId } )
				} )
					.then( function ( res ) {
						return res.json().then( function ( data ) {
							return { ok: res.ok, data: data };
						} );
					} )
					.then( function ( result ) {
						if ( submitBtn ) {
							submitBtn.disabled = false;
							submitBtn.textContent = submitBtnOriginalText;
						}

						if ( result.ok ) {
							showMsg( '«' + name + '» با موفقیت ثبت شد.', 'success' );
							form.reset();
							barcodeInput.value = '';
							lastCheckedBarcode = '';
							if ( categorySelect ) {
								categorySelect.value = '';
							}
							barcodeInput.focus();
						} else {
							showMsg( result.data.message || 'خطا در ذخیره‌سازی محصول.', 'error' );
						}
					} )
					.catch( function () {
						if ( submitBtn ) {
							submitBtn.disabled = false;
							submitBtn.textContent = submitBtnOriginalText;
						}
						showMsg( 'خطا در ارتباط با سرور.', 'error' );
					} );
			} );
		}

		if ( ! startBtn || typeof Html5Qrcode === 'undefined' ) {
			return;
		}

		var html5QrCode = new Html5Qrcode( 'etr-reader', {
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

		var torchBtn = document.getElementById( 'etr-torch' );
		var torchOn = false;
		var zoomWrap = document.getElementById( 'etr-zoom-wrap' );
		var zoomSlider = document.getElementById( 'etr-zoom' );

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

		function onScanSuccess( decodedText ) {
			barcodeInput.value = decodedText;
			stopScanner();
			checkBarcodeStatus( decodedText );
			document.getElementById( 'etr-name' ).focus();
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
				.catch( function ( err ) {
					showMsg( 'دسترسی به دوربین ممکن نشد. مطمئن شوید سایت با HTTPS باز است و اجازه دوربین داده‌اید.', 'error' );
				} );
		} );

		stopBtn.addEventListener( 'click', stopScanner );
	} );
})();
