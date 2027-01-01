<?php
/**
 * Data: $path, $breadcrumbs, $folders [name, path], $files [name, key, size, modified (DateTimeInterface)],
 * $skipped (number of items with an unsupported name), $query, $pageSize, $previousUrl, $nextUrl,
 * $viewMode ('list' or 'grid'), $viewUrls [list, grid]; in the grid, files also have preview (image URL or null),
 * $uploadLimit and $uploadPartSize (bytes), $csrfToken.
 * All paths and keys are relative to S3_PREFIX.
 */
$isEmpty = $folders === [] && $files === [];
?>
<div class="space-y-6">
    <header class="page-header">
        <div class="min-w-0 space-y-1">
            <h1 class="page-title break-all"><?= e($title) ?></h1>
            <?php require __DIR__ . '/../partials/breadcrumb.php'; ?>
        </div>
        <div class="page-actions">
            <button class="btn btn-neutral toggle-button" type="button" data-target="folder-modal" aria-expanded="false" aria-controls="folder-modal"><?= icon('plus-lg') ?> New folder</button>
            <button class="btn btn-primary toggle-button" type="button" data-target="upload-modal" aria-expanded="false" aria-controls="upload-modal"><?= icon('upload') ?> Upload</button>
        </div>
    </header>

    <div class="data-table">
        <form class="data-table-toolbar" action="<?= e(url()) ?>" method="get" role="search">
            <input type="hidden" name="path" value="<?= e($path) ?>">
            <div class="data-table-search">
                <label class="sr-only" for="search">Search names in this folder that start with</label>
                <div class="input-icon">
                    <?= icon('search') ?>
                    <input class="form-control" id="search" name="q" type="search" value="<?= e($query) ?>" placeholder="Name starts with…">
                </div>
            </div>
            <div>
                <label class="sr-only" for="page-size">Items per page</label>
                <select class="form-control" id="page-size" name="size" data-auto-submit>
                    <?php foreach ([25, 50, 100] as $size): ?>
                    <option value="<?= $size ?>"<?= $size === $pageSize ? ' selected' : '' ?>><?= $size ?> per page</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-neutral h-10" type="submit">Apply</button>
            <?php if ($query !== ''): ?>
            <a class="btn btn-neutral btn-ghost h-10" href="<?= e(url('', ['path' => $path, 'size' => $pageSize])) ?>">Clear search</a>
            <?php endif; ?>
            <div class="ml-auto flex gap-1" role="group" aria-label="View">
                <?php foreach (['list' => ['List', 'list'], 'grid' => ['Grid', 'grid']] as $mode => [$label, $symbol]): ?>
                <a class="btn <?= $mode === $viewMode ? 'btn-primary btn-subtle' : 'btn-neutral btn-ghost' ?> btn-square h-10" href="<?= e($viewUrls[$mode]) ?>"<?= $mode === $viewMode ? ' aria-current="true"' : '' ?> title="<?= $label ?> view" aria-label="<?= $label ?> view"><?= icon($symbol) ?></a>
                <?php endforeach; ?>
            </div>
        </form>

        <?php require __DIR__ . '/partials/' . ($viewMode === 'grid' ? 'grid' : 'list') . '.php'; ?>

        <?php if ($skipped > 0): ?>
        <div class="alert alert-warning" role="status">
            <?= icon('exclamation-triangle', 'alert-icon') ?>
            <div class="alert-body"><p><?= $skipped ?> <?= $skipped === 1 ? 'item is' : 'items are' ?> hidden on this page because s3rval does not support the name, e.g. names with empty parts such as “a//b”.</p></div>
        </div>
        <?php endif; ?>

        <div class="data-table-footer">
            <?php $count = count($folders) + count($files); ?>
            <p><?= $count ?> <?= $count === 1 ? 'item' : 'items' ?> on this page</p>
            <nav class="pagination" aria-label="Pages">
                <?php foreach (['Previous' => $previousUrl, 'Next' => $nextUrl] as $label => $pageUrl): ?>
                <?php if ($pageUrl !== null): ?>
                <a class="page-link" href="<?= e($pageUrl) ?>"><?= $label ?></a>
                <?php else: ?>
                <span class="page-link" aria-disabled="true"><?= $label ?></span>
                <?php endif; ?>
                <?php endforeach; ?>
            </nav>
        </div>
    </div>
</div>

<?php require __DIR__ . '/modals/upload.php'; ?>
<?php require __DIR__ . '/modals/folder.php'; ?>
<?php require __DIR__ . '/modals/rename.php'; ?>
<?php require __DIR__ . '/modals/delete.php'; ?>
<?php require __DIR__ . '/modals/delete-folder.php'; ?>
