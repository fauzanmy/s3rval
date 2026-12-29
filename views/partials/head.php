<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<?php if ($site['description'] !== ''): ?>
<meta name="description" content="<?= e($site['description']) ?>">
<?php endif; ?>
<title><?= e(isset($title) ? $title . ' | ' . $site['name'] : $site['name']) ?></title>
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<?php if ($site['favicon'] !== ''): ?>
<link rel="icon" href="<?= e(url($site['favicon'])) ?>">
<?php endif; ?>
<link rel="preload" href="<?= e(asset('fonts/roboto/roboto-latin-wght.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
