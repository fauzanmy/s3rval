<?php // Data: $error (string or null), $settings [label => value] ?>
<div class="content-narrow space-y-6">
    <header class="page-header">
        <div>
            <h1 class="page-title">Connection</h1>
            <p class="page-description">Tests whether s3rval can read this bucket and prefix.</p>
        </div>
        <div class="page-actions">
            <a class="btn btn-neutral" href="<?= e(url('connection')) ?>">Test again</a>
        </div>
    </header>

    <?php if ($error === null): ?>
    <div class="alert alert-success" role="status">
        <?= icon('check-circle', 'alert-icon') ?>
        <div class="alert-body">
            <p class="alert-title">Connected</p>
            <p>Listing files works. Upload, delete and ACL permissions are not tested here.</p>
        </div>
    </div>
    <?php else: ?>
    <div class="alert alert-danger" role="alert">
        <?= icon('x-circle', 'alert-icon') ?>
        <div class="alert-body">
            <p class="alert-title">Not connected</p>
            <p><?= e($error) ?></p>
        </div>
    </div>
    <?php endif; ?>

    <dl class="detail-list">
        <?php foreach ($settings as $label => $value): ?>
        <div><dt><?= e($label) ?></dt><dd class="break-all"><?= e($value) ?></dd></div>
        <?php endforeach; ?>
    </dl>
</div>
