    </div><!-- /content-wrap -->
    <footer class="text-center text-muted pb-3 small">
        &copy; <?php $nbF = ad_to_bs(date('Y-m-d')); echo $nbF ? $nbF['year'] : date('Y'); ?> <?= e(get_setting('school_name', APP_NAME)) ?> &mdash; Powered by <?= e(APP_SHORT_NAME) ?>
    </footer>
</main>

<script src="<?= url('/assets/mdb/js/mdb.min.js') ?>"></script>
<script>window.__NepaliCalendar = <?= function_exists('nepali_js_data') ? nepali_js_data() : 'null' ?>;</script>
<script src="<?= url('/assets/js/nepali-datepicker.js') ?>"></script>
<script>
    // Mobile sidebar toggle
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const toggle = document.getElementById('sidebarToggle');
    if (toggle) {
        toggle.addEventListener('click', () => {
            sidebar.classList.toggle('open');
            if (backdrop) backdrop.classList.toggle('show');
        });
    }
    if (backdrop) {
        backdrop.addEventListener('click', () => {
            sidebar.classList.remove('open');
            backdrop.classList.remove('show');
        });
    }

    // Confirmation helper for links/forms marked data-confirm
    document.addEventListener('click', (ev) => {
        const el = ev.target.closest('[data-confirm]');
        if (!el) return;
        if (!confirm(el.dataset.confirm || 'Are you sure?')) {
            ev.preventDefault();
        }
    });
    document.addEventListener('submit', (ev) => {
        const el = ev.target;
        if (el.hasAttribute('data-confirm') && !confirm(el.getAttribute('data-confirm') || 'Are you sure?')) {
            ev.preventDefault();
        }
    });

    // Auto-dismiss MDB alerts
    document.querySelectorAll('.alert').forEach(a => {
        setTimeout(() => { a.classList.add('show'); }, 50);
    });
</script>
</body>
</html>
