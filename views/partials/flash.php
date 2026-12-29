<?php
// $flash: ['type' => 'success|warning|danger|info', 'message' => string]
if (! empty($flash)):
    $flashIcon = ['success' => 'check-circle', 'warning' => 'exclamation-triangle', 'danger' => 'x-circle'][$flash['type']] ?? 'info-circle';
?>
<div class="alert alert-<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'danger' ? 'alert' : 'status' ?>">
    <?= icon($flashIcon, 'alert-icon') ?>
    <div class="alert-body"><p><?= e($flash['message']) ?></p></div>
    <button class="alert-close" type="button" aria-label="Close"><?= icon('x-lg') ?></button>
</div>
<?php endif; ?>
