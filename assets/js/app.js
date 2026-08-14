/* ==========================================================================
   Workbook & Worksheet Management — shell behaviour
   Sidebar (mobile drawer + desktop collapse), dark mode, confirmations,
   auto-dismissing alerts and table-row keyboard/click affordances.
   ========================================================================== */
(function () {
	'use strict';

	var root = document.documentElement;
	var body = document.body;

	/* ---------------------------------------------------------------
	   Sidebar: drawer under 992px, icon-rail collapse above it.
	   --------------------------------------------------------------- */
	var sidebar = document.getElementById('sidebar');
	var backdrop = document.getElementById('sidebarBackdrop');
	var toggle = document.getElementById('sidebarToggle');

	if (root.classList.contains('pre-collapsed')) {
		body.classList.add('sidebar-collapsed');
		root.classList.remove('pre-collapsed');
	}

	function isDesktop() {
		return window.matchMedia('(min-width: 992px)').matches;
	}

	function closeDrawer() {
		if (!sidebar) return;
		sidebar.classList.remove('open');
		if (backdrop) backdrop.classList.remove('show');
	}

	if (toggle) {
		toggle.addEventListener('click', function () {
			if (isDesktop()) {
				var collapsed = body.classList.toggle('sidebar-collapsed');
				try {
					localStorage.setItem('wb-sidebar', collapsed ? 'collapsed' : 'expanded');
				} catch (e) {}
			} else {
				sidebar.classList.toggle('open');
				if (backdrop) backdrop.classList.toggle('show');
			}
		});
	}
	if (backdrop) backdrop.addEventListener('click', closeDrawer);
	document.addEventListener('keydown', function (ev) {
		if (ev.key === 'Escape') closeDrawer();
	});
	window.addEventListener('resize', function () {
		if (isDesktop()) closeDrawer();
	});

	/* ---------------------------------------------------------------
	   Dark mode
	   --------------------------------------------------------------- */
	var themeBtn = document.getElementById('themeToggle');

	function paintThemeIcon() {
		var dark = root.getAttribute('data-theme') === 'dark';
		document.querySelectorAll('[data-theme-icon]').forEach(function (i) {
			i.className = dark ? 'fas fa-sun' : 'fas fa-moon';
		});
		if (themeBtn) themeBtn.setAttribute('title', dark ? 'Switch to light mode' : 'Switch to dark mode');
	}
	paintThemeIcon();

	if (themeBtn) {
		themeBtn.addEventListener('click', function () {
			var dark = root.getAttribute('data-theme') === 'dark';
			if (dark) {
				root.removeAttribute('data-theme');
			} else {
				root.setAttribute('data-theme', 'dark');
			}
			try {
				localStorage.setItem('wb-theme', dark ? 'light' : 'dark');
			} catch (e) {}
			paintThemeIcon();
		});
	}

	/* ---------------------------------------------------------------
	   Confirmation helper for links/forms marked data-confirm
	   --------------------------------------------------------------- */
	document.addEventListener('click', function (ev) {
		var el = ev.target.closest('[data-confirm]');
		if (!el || el.tagName === 'FORM') return;
		if (!window.confirm(el.dataset.confirm || 'Are you sure?')) ev.preventDefault();
	});
	document.addEventListener('submit', function (ev) {
		var el = ev.target;
		if (el.hasAttribute('data-confirm') && !window.confirm(el.getAttribute('data-confirm') || 'Are you sure?')) {
			ev.preventDefault();
		}
	});

	/* ---------------------------------------------------------------
	   Auto-dismiss flash alerts after a short read window
	   --------------------------------------------------------------- */
	document.querySelectorAll('.content-wrap > .alert').forEach(function (alert) {
		window.setTimeout(function () {
			alert.style.transition = 'opacity .4s ease, transform .4s ease';
			alert.style.opacity = '0';
			alert.style.transform = 'translateY(-6px)';
			window.setTimeout(function () { alert.remove(); }, 420);
		}, 6000);
	});

	/* ---------------------------------------------------------------
	   Submit-once guard so double clicks don't duplicate records
	   --------------------------------------------------------------- */
	document.querySelectorAll('form[data-submit-once]').forEach(function (form) {
		form.addEventListener('submit', function () {
			var btn = form.querySelector('button[type="submit"]');
			if (!btn) return;
			window.setTimeout(function () {
				btn.disabled = true;
				btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Working…';
			}, 0);
		});
	});
})();
