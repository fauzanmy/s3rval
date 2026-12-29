<?php
/**
 * Data: $file [name, key, size, modified, type], $breadcrumbs, $aclEnabled, $csrfToken,
 * $visibility ('public', 'private', 'custom', 'unknown'), $publicUrl (only for public objects, otherwise null).
 */
$badges = [
    'public' => ['warning', 'Public'],
    'private' => ['success', 'Private'],
    'custom' => ['info', 'Custom'],
    'unknown' => ['neutral', 'Unknown'],
];
[$badge, $badgeLabel] = $badges[$visibility] ?? $badges['unknown'];
$fill = json_attr(['key' => $file['key'], 'name' => $file['name']]);
?>
<div class="space-y-6">
    <header class="page-header">
        <div class="min-w-0 space-y-1">
            <h1 class="page-title break-all"><?= e($file['name']) ?></h1>
            <?php require __DIR__ . '/../partials/breadcrumb.php'; ?>
        </div>
        <div class="page-actions">
            <button class="btn btn-danger btn-outline toggle-button" type="button" data-target="delete-modal" data-fill="<?= $fill ?>" aria-expanded="false" aria-controls="delete-modal"><?= icon('trash') ?> Delete</button>
            <button class="btn btn-neutral toggle-button" type="button" data-target="rename-modal" data-fill="<?= $fill ?>" aria-expanded="false" aria-controls="rename-modal"><?= icon('pencil') ?> Rename</button>
            <button class="btn btn-neutral" type="button" data-copy-url="<?= e(url('files/url', ['key' => $file['key']])) ?>"><?= icon('link-45deg') ?> Copy URL</button>
            <a class="btn btn-primary" href="<?= e(url('files/download', ['key' => $file['key']])) ?>"><?= icon('download') ?> Download</a>
        </div>
    </header>

    <div class="content-split">
        <section class="space-y-4" aria-labelledby="details-heading">
            <h2 id="details-heading" class="section-heading">Details</h2>
            <dl class="detail-list">
                <div><dt>Size</dt><dd><?= e(format_bytes($file['size'])) ?> (<?= e(number_format($file['size'])) ?> bytes)</dd></div>
                <div><dt>Type</dt><dd><?= e($file['type']) ?></dd></div>
                <div><dt>Modified</dt><dd><time datetime="<?= e($file['modified']->format(DATE_ATOM)) ?>"><?= e($file['modified']->format('d M Y, H:i T')) ?></time></dd></div>
                <div><dt>Path</dt><dd class="break-all font-mono"><?= e($file['key']) ?></dd></div>
            </dl>
        </section>

        <aside class="content-aside" aria-labelledby="access-heading">
            <div class="space-y-4 rounded-xl border p-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="access-heading" class="section-heading">Access</h2>
                    <span class="badge badge-<?= $badge ?>"><?= icon($visibility === 'public' ? 'eye' : 'shield-lock', 'size-3') ?> <?= $badgeLabel ?></span>
                </div>

                <?php if ($publicUrl !== null): ?>
                <div class="form-group">
                    <label class="form-label" for="public-url">Public URL</label>
                    <input class="form-control" id="public-url" type="text" value="<?= e($publicUrl) ?>" readonly>
                </div>
                <?php endif; ?>

                <?php if ($aclEnabled): ?>
                <p class="text-sm text-muted">This is the file's ACL. A bucket policy can also affect access.</p>
                <button class="btn btn-neutral w-full toggle-button" type="button" data-target="visibility-modal" aria-expanded="false" aria-controls="visibility-modal"><?= $visibility === 'private' ? 'Make public' : 'Make private' ?></button>
                <?php else: ?>
                <p class="text-sm text-muted">Access is managed by the storage provider because S3_USE_ACL is off.</p>
                <?php endif; ?>
            </div>
        </aside>
    </div>
</div>

<?php require __DIR__ . '/modals/rename.php'; ?>
<?php require __DIR__ . '/modals/delete.php'; ?>
<?php if ($aclEnabled): ?>
<?php require __DIR__ . '/modals/visibility.php'; ?>
<?php endif; ?>
