(function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var msgEl = document.getElementById( 'etr-users-msg' );
		var searchInput = document.getElementById( 'etr-users-search' );
		var searchBtn = document.getElementById( 'etr-users-search-btn' );
		var addUserBtn = document.getElementById( 'etr-add-user-btn' );
		var listEl = document.getElementById( 'etr-users-list' );
		var paginationEl = document.getElementById( 'etr-users-pagination' );

		if ( ! listEl ) {
			return;
		}

		var currentPage = 1;
		var currentSearch = '';
		var perPage = 20;
		var searchDebounce = null;
		var rolesCache = null;

		function showMsg( text, type ) {
			msgEl.textContent = text;
			msgEl.className = 'etr-msg etr-msg-' + type;
		}

		function clearMsg() {
			msgEl.textContent = '';
			msgEl.className = 'etr-msg';
		}

		function escapeHtml( str ) {
			var div = document.createElement( 'div' );
			div.textContent = str || '';
			return div.innerHTML;
		}

		function roleLabel( roleSlug ) {
			if ( rolesCache && rolesCache[ roleSlug ] ) {
				return rolesCache[ roleSlug ];
			}
			return roleSlug;
		}

		function fetchUsers( page, search ) {
			listEl.innerHTML = '<p class="etr-existing-list">در حال بارگذاری...</p>';

			var url = etrData.restUrl + '/users?page=' + page + '&per_page=' + perPage +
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
						rolesCache = result.data.roles || {};
						renderUsers( result.data );
					} else {
						listEl.innerHTML = '';
						showMsg( result.data.message || 'خطا در دریافت لیست کاربران.', 'error' );
					}
				} )
				.catch( function () {
					listEl.innerHTML = '';
					showMsg( 'خطا در ارتباط با سرور.', 'error' );
				} );
		}

		function renderUsers( data ) {
			listEl.innerHTML = '';

			if ( ! data.users || ! data.users.length ) {
				listEl.innerHTML = '<p class="etr-existing-list">کاربری یافت نشد.</p>';
				paginationEl.innerHTML = '';
				return;
			}

			var wrap = document.createElement( 'div' );
			wrap.className = 'etr-user-cards';

			data.users.forEach( function ( user ) {
				var card = document.createElement( 'div' );
				card.className = 'etr-user-card';

				var roles = ( user.roles || [] ).map( roleLabel ).join( '، ' ) || '—';

				var info = document.createElement( 'div' );
				info.className = 'etr-user-card-info';
				info.innerHTML =
					'<strong>' + escapeHtml( user.display_name ) + '</strong>' +
					'<span dir="ltr">' + escapeHtml( user.user_email ) + '</span>' +
					'<span class="etr-role-badge">' + escapeHtml( roles ) + '</span>' +
					'<span>' + user.products_count + ' محصول ثبت‌شده، ' + user.expiries_count + ' تاریخ انقضای ثبت‌شده</span>';

				var actions = document.createElement( 'div' );
				actions.className = 'etr-user-card-actions';

				var activityBtn = document.createElement( 'button' );
				activityBtn.type = 'button';
				activityBtn.className = 'etr-existing-expiry';
				activityBtn.textContent = 'موارد ثبت‌شده';
				activityBtn.addEventListener( 'click', function () {
					openActivityModal( user );
				} );

				var editBtn = document.createElement( 'button' );
				editBtn.type = 'button';
				editBtn.className = 'etr-existing-edit';
				editBtn.textContent = 'ویرایش';
				editBtn.addEventListener( 'click', function () {
					openEditUserModal( user );
				} );

				actions.appendChild( activityBtn );
				actions.appendChild( editBtn );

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
				fetchUsers( currentPage, currentSearch );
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
				fetchUsers( currentPage, currentSearch );
			} );

			paginationEl.appendChild( prevBtn );
			paginationEl.appendChild( info );
			paginationEl.appendChild( nextBtn );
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

		function buildRoleOptions( selectedRole ) {
			var html = '';
			var roles = rolesCache || {};
			Object.keys( roles ).forEach( function ( slug ) {
				html += '<option value="' + escapeHtml( slug ) + '"' +
					( slug === selectedRole ? ' selected' : '' ) + '>' +
					escapeHtml( roles[ slug ] ) + '</option>';
			} );
			return html;
		}

		/**
		 * Read-only view of what a user has registered: their products and
		 * their expiry-date entries.
		 */
		function openActivityModal( user ) {
			var m = openModal(
				'<h3>موارد ثبت‌شده توسط ' + escapeHtml( user.display_name ) + '</h3>' +
				'<div class="etr-msg" data-role="modal-msg"></div>' +
				'<div data-role="activity-body"><p class="etr-existing-list">در حال بارگذاری...</p></div>' +
				'<div class="etr-modal-actions">' +
					'<button type="button" class="etr-btn etr-btn-secondary" data-role="cancel">بستن</button>' +
				'</div>'
			);

			var modalMsg = m.modal.querySelector( '[data-role="modal-msg"]' );
			var body = m.modal.querySelector( '[data-role="activity-body"]' );
			var cancelBtn = m.modal.querySelector( '[data-role="cancel"]' );

			cancelBtn.addEventListener( 'click', m.close );

			fetch( etrData.restUrl + '/users/' + user.id + '/activity', {
				headers: { 'X-WP-Nonce': etrData.nonce }
			} )
				.then( function ( res ) {
					return res.json().then( function ( data ) {
						return { ok: res.ok, data: data };
					} );
				} )
				.then( function ( result ) {
					if ( ! result.ok ) {
						body.innerHTML = '';
						modalMsg.textContent = result.data.message || 'خطا در دریافت اطلاعات.';
						modalMsg.className = 'etr-msg etr-msg-error';
						return;
					}

					var products = result.data.products || [];
					var expiries = result.data.expiries || [];
					var html = '';

					html += '<h3 class="etr-modal-subheading">محصولات ثبت‌شده (' + products.length + ')</h3>';
					if ( ! products.length ) {
						html += '<p class="etr-existing-list">محصولی ثبت نشده است.</p>';
					} else {
						html += '<div class="etr-existing-list">';
						products.forEach( function ( p ) {
							html += '<p class="etr-modal-info-line"><strong>' + escapeHtml( p.name ) + '</strong>' +
								' — <span dir="ltr">' + escapeHtml( p.barcode ) + '</span></p>';
						} );
						html += '</div>';
					}

					html += '<h3 class="etr-modal-subheading">تاریخ انقضاهای ثبت‌شده (' + expiries.length + ')</h3>';
					if ( ! expiries.length ) {
						html += '<p class="etr-existing-list">تاریخ انقضایی ثبت نشده است.</p>';
					} else {
						html += '<div class="etr-existing-list">';
						expiries.forEach( function ( e ) {
							html += '<p class="etr-modal-info-line"><strong>' + escapeHtml( e.product_name ) + '</strong>' +
								' — ' + escapeHtml( e.expiry_date ) + '</p>';
						} );
						html += '</div>';
					}

					body.innerHTML = html;
				} )
				.catch( function () {
					body.innerHTML = '';
					modalMsg.textContent = 'خطا در ارتباط با سرور.';
					modalMsg.className = 'etr-msg etr-msg-error';
				} );
		}

		/**
		 * Edit form popup for renaming a user or changing their role.
		 */
		function openEditUserModal( user ) {
			var m = openModal(
				'<h3>ویرایش کاربر</h3>' +
				'<div class="etr-msg" data-role="modal-msg"></div>' +
				'<form data-role="edit-form" class="etr-form">' +
					'<label>نام نمایشی' +
						'<input type="text" data-role="display-name" required />' +
					'</label>' +
					'<label>نقش' +
						'<select data-role="role">' + buildRoleOptions( user.roles && user.roles[ 0 ] ) + '</select>' +
					'</label>' +
					'<div class="etr-modal-actions">' +
						'<button type="button" class="etr-btn etr-btn-secondary" data-role="cancel">انصراف</button>' +
						'<button type="submit" class="etr-btn etr-btn-primary" data-role="save">ذخیره تغییرات</button>' +
					'</div>' +
				'</form>'
			);

			var modalMsg = m.modal.querySelector( '[data-role="modal-msg"]' );
			var form = m.modal.querySelector( '[data-role="edit-form"]' );
			var nameInput = m.modal.querySelector( '[data-role="display-name"]' );
			var roleSelect = m.modal.querySelector( '[data-role="role"]' );
			var cancelBtn = m.modal.querySelector( '[data-role="cancel"]' );
			var saveBtn = m.modal.querySelector( '[data-role="save"]' );

			nameInput.value = user.display_name || '';

			cancelBtn.addEventListener( 'click', m.close );

			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();

				var displayName = nameInput.value.trim();
				var role = roleSelect.value;

				if ( ! displayName || ! role ) {
					modalMsg.textContent = 'نام و نقش الزامی است.';
					modalMsg.className = 'etr-msg etr-msg-error';
					return;
				}

				saveBtn.disabled = true;
				cancelBtn.disabled = true;

				fetch( etrData.restUrl + '/users/' + user.id, {
					method: 'PUT',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': etrData.nonce
					},
					body: JSON.stringify( {
						display_name: displayName,
						role: role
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
							showMsg( 'کاربر با موفقیت ویرایش شد.', 'success' );
							fetchUsers( currentPage, currentSearch );
						} else {
							saveBtn.disabled = false;
							cancelBtn.disabled = false;
							modalMsg.textContent = result.data.message || 'خطا در ویرایش کاربر.';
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

		/**
		 * Add-new-user popup. Password is optional -- leaving it blank makes
		 * WordPress email the new user a "set your password" link.
		 */
		function openAddUserModal() {
			var m = openModal(
				'<h3>افزودن کاربر جدید</h3>' +
				'<div class="etr-msg" data-role="modal-msg"></div>' +
				'<form data-role="add-form" class="etr-form">' +
					'<label>نام کاربری' +
						'<input type="text" dir="ltr" data-role="username" required />' +
					'</label>' +
					'<label>ایمیل' +
						'<input type="email" dir="ltr" data-role="email" required />' +
					'</label>' +
					'<label>نام نمایشی' +
						'<input type="text" data-role="display-name" />' +
					'</label>' +
					'<label>رمز عبور (اختیاری)' +
						'<input type="text" dir="ltr" data-role="password" placeholder="خالی بگذارید تا لینک ساخت رمز برای کاربر ایمیل شود" />' +
					'</label>' +
					'<label>نقش' +
						'<select data-role="role">' + buildRoleOptions( '' ) + '</select>' +
					'</label>' +
					'<div class="etr-modal-actions">' +
						'<button type="button" class="etr-btn etr-btn-secondary" data-role="cancel">انصراف</button>' +
						'<button type="submit" class="etr-btn etr-btn-primary" data-role="save">افزودن کاربر</button>' +
					'</div>' +
				'</form>'
			);

			var modalMsg = m.modal.querySelector( '[data-role="modal-msg"]' );
			var form = m.modal.querySelector( '[data-role="add-form"]' );
			var usernameInput = m.modal.querySelector( '[data-role="username"]' );
			var emailInput = m.modal.querySelector( '[data-role="email"]' );
			var nameInput = m.modal.querySelector( '[data-role="display-name"]' );
			var passwordInput = m.modal.querySelector( '[data-role="password"]' );
			var roleSelect = m.modal.querySelector( '[data-role="role"]' );
			var cancelBtn = m.modal.querySelector( '[data-role="cancel"]' );
			var saveBtn = m.modal.querySelector( '[data-role="save"]' );

			cancelBtn.addEventListener( 'click', m.close );

			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();

				var username = usernameInput.value.trim();
				var email = emailInput.value.trim();
				var displayName = nameInput.value.trim();
				var password = passwordInput.value;
				var role = roleSelect.value;

				if ( ! username || ! email || ! role ) {
					modalMsg.textContent = 'نام کاربری، ایمیل و نقش الزامی است.';
					modalMsg.className = 'etr-msg etr-msg-error';
					return;
				}

				saveBtn.disabled = true;
				cancelBtn.disabled = true;

				fetch( etrData.restUrl + '/users', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': etrData.nonce
					},
					body: JSON.stringify( {
						username: username,
						email: email,
						display_name: displayName,
						password: password,
						role: role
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
							showMsg( 'کاربر جدید با موفقیت اضافه شد.', 'success' );
							fetchUsers( currentPage, currentSearch );
						} else {
							saveBtn.disabled = false;
							cancelBtn.disabled = false;
							modalMsg.textContent = result.data.message || 'خطا در افزودن کاربر.';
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
			fetchUsers( currentPage, currentSearch );
		}

		searchBtn.addEventListener( 'click', doSearch );

		searchInput.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				doSearch();
			}
		} );

		searchInput.addEventListener( 'input', function () {
			clearTimeout( searchDebounce );
			searchDebounce = setTimeout( doSearch, 400 );
		} );

		addUserBtn.addEventListener( 'click', function () {
			if ( ! rolesCache ) {
				showMsg( 'در حال بارگذاری نقش‌ها، چند لحظه صبر کنید...', 'info' );
				return;
			}
			clearMsg();
			openAddUserModal();
		} );

		fetchUsers( currentPage, currentSearch );
	} );
})();
