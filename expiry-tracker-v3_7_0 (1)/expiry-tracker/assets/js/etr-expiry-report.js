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

	function isJalaliLeap( jy ) {
		var g = jalaliToGregorian( jy, 12, 30 );
		var back = gregorianToJalali( g[ 0 ], g[ 1 ], g[ 2 ] );
		return back[ 1 ] === 12 && back[ 2 ] === 30;
	}

	function escapeHtml( str ) {
		var d = document.createElement( 'div' );
		d.textContent = str || '';
		return d.innerHTML;
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var box = document.getElementById( 'etr-report-box' );
		if ( ! box ) {
			return;
		}

		var msgEl = document.getElementById( 'etr-report-msg' );
		var dateBtn = document.getElementById( 'etr-report-date-btn' );
		var yesterdayBtn = document.getElementById( 'etr-report-yesterday-btn' );
		var todayBtn = document.getElementById( 'etr-report-today-btn' );
		var tomorrowBtn = document.getElementById( 'etr-report-tomorrow-btn' );
		var summaryEl = document.getElementById( 'etr-report-summary' );
		var listEl = document.getElementById( 'etr-report-list' );
		var categoryFilter = document.getElementById( 'etr-report-category-filter' );

		var currentGregorianDate = '';
		var currentCategoryId = '';

		/**
		 * Populate the category filter from the shared category list. When a
		 * category is chosen, the report re-fetches for the currently
		 * selected date, filtered to just that category.
		 */
		function loadCategoryFilter() {
			if ( ! categoryFilter ) {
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
							categoryFilter.appendChild( opt );
						} );
					}
				} )
				.catch( function () {} );

			categoryFilter.addEventListener( 'change', function () {
				currentCategoryId = categoryFilter.value;
				if ( currentGregorianDate ) {
					fetchReport( currentGregorianDate );
				}
			} );
		}
		loadCategoryFilter();

		function showMsg( text, type ) {
			msgEl.textContent = text;
			msgEl.className = 'etr-msg etr-msg-' + type;
		}

		function clearMsg() {
			msgEl.textContent = '';
			msgEl.className = 'etr-msg';
		}

		function daysInJalaliMonth( jy, jm ) {
			if ( jm <= 6 ) { return 31; }
			if ( jm <= 11 ) { return 30; }
			return isJalaliLeap( jy ) ? 30 : 29;
		}

		var daySelect = dateBtn.querySelector( '.etr-date-day' );
		var monthSelect = dateBtn.querySelector( '.etr-date-month' );
		var yearSelect = dateBtn.querySelector( '.etr-date-year' );

		( function populateMonthAndYearOptions() {
			var today = new Date();
			var todayJ = gregorianToJalali( today.getFullYear(), today.getMonth() + 1, today.getDate() );
			var baseYear = todayJ[ 0 ];

			for ( var mm = 1; mm <= 12; mm++ ) {
				var opt = document.createElement( 'option' );
				opt.value = mm;
				opt.textContent = toPersianDigits( mm );
				monthSelect.appendChild( opt );
			}

			for ( var yy = baseYear - 5; yy <= baseYear + 10; yy++ ) {
				var yOpt = document.createElement( 'option' );
				yOpt.value = yy;
				yOpt.textContent = toPersianDigits( yy );
				yearSelect.appendChild( yOpt );
			}
		} )();

		function refreshDayOptions() {
			var jm = parseInt( monthSelect.value, 10 );
			var jy = parseInt( yearSelect.value, 10 );
			var maxDay = jm ? daysInJalaliMonth( jy || gregorianToJalali( new Date().getFullYear(), new Date().getMonth() + 1, new Date().getDate() )[ 0 ], jm ) : 31;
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

		function selectDate( jy, jm, jd ) {
			yearSelect.value = jy;
			monthSelect.value = jm;
			refreshDayOptions();
			daySelect.value = jd;

			dateBtn.classList.add( 'etr-date-picker-filled' );
			dateBtn.dataset.jy = jy;
			dateBtn.dataset.jm = jm;
			dateBtn.dataset.jd = jd;

			var g = jalaliToGregorian( jy, jm, jd );
			currentGregorianDate = g[ 0 ] + '-' + pad2( g[ 1 ] ) + '-' + pad2( g[ 2 ] );
			fetchReport( currentGregorianDate );
		}

		function onDateSelectChange() {
			refreshDayOptions();
			var jy = parseInt( yearSelect.value, 10 );
			var jm = parseInt( monthSelect.value, 10 );
			var jd = parseInt( daySelect.value, 10 );
			if ( jy && jm && jd ) {
				selectDate( jy, jm, jd );
			}
		}

		monthSelect.addEventListener( 'change', onDateSelectChange );
		yearSelect.addEventListener( 'change', onDateSelectChange );
		daySelect.addEventListener( 'change', onDateSelectChange );

		function goToOffsetDays( offsetDays ) {
			var t = new Date();
			t.setDate( t.getDate() + offsetDays );
			var tj = gregorianToJalali( t.getFullYear(), t.getMonth() + 1, t.getDate() );
			selectDate( tj[ 0 ], tj[ 1 ], tj[ 2 ] );
		}

		if ( yesterdayBtn ) {
			yesterdayBtn.addEventListener( 'click', function () {
				goToOffsetDays( -1 );
			} );
		}

		if ( todayBtn ) {
			todayBtn.addEventListener( 'click', function () {
				goToOffsetDays( 0 );
			} );
		}

		if ( tomorrowBtn ) {
			tomorrowBtn.addEventListener( 'click', function () {
				goToOffsetDays( 1 );
			} );
		}

		function renderSummary( count ) {
			if ( ! count ) {
				summaryEl.style.display = 'none';
				summaryEl.innerHTML = '';
				return;
			}
			summaryEl.style.display = 'block';
			summaryEl.textContent = toPersianDigits( count ) + ' قلم کالا با این تاریخ انقضا ثبت شده است.';
		}

		function renderReport( expiries ) {
			listEl.innerHTML = '';
			renderSummary( expiries.length );

			if ( ! expiries.length ) {
				listEl.innerHTML = '<p class="etr-existing-list">هیچ محصولی با این تاریخ انقضا ثبت نشده است.</p>';
				return;
			}

			var wrap = document.createElement( 'div' );
			wrap.className = 'etr-report-cards';

			expiries.forEach( function ( item ) {
				var card = document.createElement( 'div' );
				card.className = 'etr-report-card';

				var info = document.createElement( 'div' );
				info.className = 'etr-report-card-info';

				var nameEl = document.createElement( 'strong' );
				nameEl.textContent = item.product_name;
				info.appendChild( nameEl );

				var metaEl = document.createElement( 'span' );
				metaEl.setAttribute( 'dir', 'ltr' );
				var metaParts = [];
				if ( item.product_article ) {
					metaParts.push( 'ارتیکل: ' + item.product_article );
				}
				metaParts.push( 'بارکد: ' + item.product_barcode );
				metaEl.textContent = metaParts.join( '  |  ' );
				info.appendChild( metaEl );

				var categoryEl = document.createElement( 'span' );
				categoryEl.textContent = 'دسته‌بندی: ' + ( item.product_category_name || 'بدون دسته‌بندی' );
				info.appendChild( categoryEl );

				card.appendChild( info );

				if ( item.quantity ) {
					var qtyEl = document.createElement( 'span' );
					qtyEl.className = 'etr-report-qty';
					qtyEl.textContent = 'تعداد: ' + item.quantity;
					card.appendChild( qtyEl );
				}

				var delBtn = document.createElement( 'button' );
				delBtn.type = 'button';
				delBtn.className = 'etr-existing-delete';
				delBtn.textContent = 'حذف';
				delBtn.title = 'پس از جمع‌آوری از سطح فروش حذف کنید';
				delBtn.addEventListener( 'click', function () {
					if ( ! window.confirm( 'این قلم از گزارش امروز حذف شود؟ (یعنی از سطح فروش جمع‌آوری شده است)' ) ) {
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
								card.remove();
								clearMsg();
								var remaining = wrap.querySelectorAll( '.etr-report-card' ).length;
								renderSummary( remaining );
								if ( ! remaining ) {
									listEl.innerHTML = '<p class="etr-existing-list">هیچ محصولی با این تاریخ انقضا ثبت نشده است.</p>';
								}
							} else {
								delBtn.disabled = false;
								showMsg( result.data.message || 'خطا در حذف.', 'error' );
							}
						} )
						.catch( function () {
							delBtn.disabled = false;
							showMsg( 'خطا در ارتباط با سرور.', 'error' );
						} );
				} );

				card.appendChild( delBtn );
				wrap.appendChild( card );
			} );

			listEl.appendChild( wrap );
		}

		function fetchReport( date ) {
			clearMsg();
			listEl.innerHTML = '<p class="etr-existing-list">در حال بارگذاری...</p>';
			summaryEl.style.display = 'none';

			var url = etrData.restUrl + '/expiries/by-date?date=' + encodeURIComponent( date );
			if ( currentCategoryId ) {
				url += '&category_id=' + encodeURIComponent( currentCategoryId );
			}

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
						renderReport( result.data.expiries || [] );
					} else {
						listEl.innerHTML = '';
						showMsg( result.data.message || 'خطا در دریافت گزارش.', 'error' );
					}
				} )
				.catch( function () {
					listEl.innerHTML = '';
					showMsg( 'خطا در ارتباط با سرور.', 'error' );
				} );
		}

		// Default to today on load.
		goToOffsetDays( 0 );
	} );
})();
