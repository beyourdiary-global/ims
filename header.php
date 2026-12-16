<!-- Meta Tags -->
<?php include_once __DIR__ . "/include/page_head_meta.php"; ?>
<meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
<meta name="description" content="<?= htmlspecialchars((string) ($row['meta'] ?? 'BeYourDiary Content Management System'), ENT_QUOTES, 'UTF-8') ?>">
<meta name="robots" content="beyourdiary">

<!-- Fonts -->
<link href="<?= $SITEURL ?>/header/font/OpenSans.css" rel="stylesheet">

<!-- Icon -->
<link href="<?= $SITEURL ?>/header/fontawesome-free-6.0.0-web/css/all.min.css" rel="stylesheet">
<link href="<?= $SITEURL ?>/header/MaterialDesign-Webfont-master/css/materialdesignicons.css" rel="stylesheet">

<!-- jQuery -->
<script src="<?= $SITEURL ?>/header/js/jquery_1.11.1_jquery.min.js"></script>

<!-- DataTable -->
<script src="<?= $SITEURL ?>/header/DataTable/1.13.5_js_jquery.dataTables.min.js"></script>
<script src="<?= $SITEURL ?>/header/DataTable/1.13.5_js_dataTables.bootstrap5.min.js"></script>
<link href="<?= $SITEURL ?>/header/DataTable/twitter-bootstrap_5.3.0_css_bootstrap.min.css" rel="stylesheet" />
<link href="<?= $SITEURL ?>/header/DataTable/1.13.5_css_dataTables.bootstrap5.min.css" rel="stylesheet" />

<!-- Functions -->
<script src="<?= $SITEURL ?>/header/js/@popperjs_core@2.9.2_dist_umd_popper.min.js"></script>
<script src="<?= $SITEURL ?>/header/bootstrap-5.0.2-dist/js/bootstrap.min.js"></script>
<?php /* index.php, changePassword.php and forgotPassword.php include this file directly and
         may not have loaded common.php, so the stamp is optional rather than fatal. */ ?>
<script src="<?= $SITEURL ?>/js/common.fun.js<?= function_exists('commonAssetVersion') ? '?v=' . commonAssetVersion('/js/common.fun.js') : '' ?>"></script>

<!-- Shared CSRF token refresh / one-shot retry for stale tabs -->
<script>
window.CMSCsrfGuardConfig = {
    endpoint: <?= json_encode(rtrim((string) $SITEURL, '/') . '/csrf_token.php', JSON_UNESCAPED_SLASHES) ?>,
    userId: <?= (int) (isset($_SESSION['userid']) ? $_SESSION['userid'] : 0) ?>
};
</script>
<script src="<?= $SITEURL ?>/js/cms_csrf_guard.js<?= function_exists('commonAssetVersion') ? '?v=' . commonAssetVersion('/js/cms_csrf_guard.js') : '' ?>"></script>

<!-- Google Fonts -->
<link href="<?= $SITEURL ?>/header/font/Roboto.css" rel="stylesheet" />

<!-- MDB -->
<link href="<?= $SITEURL ?>/header/MDB/mdb-ui-kit_6.4.0_mdb.min.css" rel="stylesheet" />

<!-- Select2 -->
<link href="<?= $SITEURL ?>\header\js\select2-4.0.13\dist\css\select2.min.css" rel="stylesheet" />
<script src="<?= $SITEURL ?>\header\js\select2-4.0.13\dist\js\select2.min.js"></script>

<!-- Bootstrap Datepicker -->
<link href="<?= $SITEURL ?>\header\js\bootstrap-datepicker-master\dist\css\bootstrap-datepicker.min.css" rel="stylesheet" />
<script src="<?= $SITEURL ?>\header\js\bootstrap-datepicker-master\dist\js\bootstrap-datepicker.min.js"></script>

