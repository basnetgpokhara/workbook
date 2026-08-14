    </div><!-- /content-wrap -->
    <footer class="app-footer">
        &copy; <?php $nbF = ad_to_bs(date('Y-m-d')); echo $nbF ? $nbF['year'] : date('Y'); ?>
        <?= e(get_setting('school_name', APP_NAME)) ?> &mdash; Powered by <?= e(APP_SHORT_NAME) ?>
    </footer>
</main>

<script src="<?= url('/assets/mdb/js/mdb.min.js') ?>"></script>
<script>window.__NepaliCalendar = <?= function_exists('nepali_js_data') ? nepali_js_data() : 'null' ?>;</script>
<script src="<?= url('/assets/js/nepali-datepicker.js') ?>"></script>
<script src="<?= url('/assets/js/app.js') ?>"></script>
</body>
</html>
