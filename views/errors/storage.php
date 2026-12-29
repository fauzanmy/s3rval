<div class="content-narrow space-y-6">
    <h1 class="page-title">Storage error</h1>
    <div class="alert alert-danger" role="alert">
        <?= icon('x-circle', 'alert-icon') ?>
        <div class="alert-body"><p><?= e($message) ?></p></div>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="<?= e(url('connection')) ?>">Test the connection</a>
        <a class="btn btn-neutral" href="<?= e(url()) ?>">All files</a>
    </div>
</div>
