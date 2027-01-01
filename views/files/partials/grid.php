<?php /** Files as cards with image previews. Data: see ../index.php. */ ?>
<?php if ($isEmpty): ?>
<p class="rounded-lg border py-10 text-center text-sm text-muted"><?= $query !== '' ? 'No names in this folder start with “' . e($query) . '”.' : 'This folder is empty.' ?></p>
<?php else: ?>
<ul class="media-grid" aria-label="Folders and files in <?= e($title) ?>">
    <?php foreach ($folders as $folder): ?>
    <li class="media-item">
        <a class="media-link" href="<?= e(url('', ['path' => $folder['path']])) ?>" title="<?= e($folder['name']) ?>">
            <span class="media-thumb"><?= icon('folder', 'text-link') ?></span>
            <span class="media-caption"><?= e($folder['name']) ?></span>
        </a>
        <p class="media-meta">Folder</p>
        <div class="media-actions">
            <button class="btn btn-danger btn-ghost btn-sm btn-square toggle-button" type="button" data-target="delete-folder-modal" data-fill="<?= json_attr($folder) ?>" aria-expanded="false" aria-controls="delete-folder-modal" aria-label="Delete folder <?= e($folder['name']) ?>"><?= icon('trash') ?></button>
        </div>
    </li>
    <?php endforeach; ?>

    <?php foreach ($files as $file): ?>
    <li class="media-item">
        <a class="media-link" href="<?= e(url('files/show', ['key' => $file['key']])) ?>" title="<?= e($file['name']) ?>">
            <span class="media-thumb">
                <?php if ($file['preview'] !== null): ?>
                <img src="<?= e($file['preview']) ?>" alt="" loading="lazy" decoding="async" data-preview>
                <?php endif; ?>
                <?= icon(file_icon($file['name'])) ?>
            </span>
            <span class="media-caption"><?= e($file['name']) ?></span>
        </a>
        <p class="media-meta"><?= e(format_bytes($file['size'])) ?></p>
        <div class="media-actions">
            <?php require __DIR__ . '/file-actions.php'; ?>
        </div>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
