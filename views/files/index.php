<?php
/**
 * Data: $path, $breadcrumbs, $folders [name, path], $files [name, key, size, modified (DateTimeInterface)],
 * $skipped (number of items with an unsupported name), $query, $pageSize, $previousUrl, $nextUrl,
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
        </form>

        <div class="table-wrap table-hover">
            <table>
                <caption class="sr-only">Folders and files in <?= e($title) ?></caption>
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col" class="hidden text-right sm:table-cell">Size</th>
                        <th scope="col" class="hidden md:table-cell">Modified</th>
                        <th scope="col" class="w-0"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($folders as $folder): ?>
                    <tr>
                        <td>
                            <a class="flex items-center gap-3 font-medium hover:text-link hover:underline" href="<?= e(url('', ['path' => $folder['path']])) ?>">
                                <?= icon('folder', 'size-5 text-link') ?>
                                <span class="break-all"><?= e($folder['name']) ?></span>
                            </a>
                        </td>
                        <td class="cell-muted hidden text-right sm:table-cell">–</td>
                        <td class="cell-muted hidden md:table-cell">–</td>
                        <td>
                            <div class="flex justify-end">
                                <button class="btn btn-danger btn-ghost btn-sm btn-square toggle-button" type="button" data-target="delete-folder-modal" data-fill="<?= json_attr($folder) ?>" aria-expanded="false" aria-controls="delete-folder-modal" aria-label="Delete folder <?= e($folder['name']) ?>"><?= icon('trash') ?></button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                    <?php foreach ($files as $file): ?>
                    <?php $fill = json_attr(['key' => $file['key'], 'name' => $file['name']]); ?>
                    <tr>
                        <td>
                            <a class="flex items-center gap-3 font-medium hover:text-link hover:underline" href="<?= e(url('files/show', ['key' => $file['key']])) ?>">
                                <?= icon(file_icon($file['name']), 'size-5 text-muted') ?>
                                <span class="break-all"><?= e($file['name']) ?></span>
                            </a>
                            <p class="mt-1 pl-8 text-xs text-muted sm:hidden"><?= e(format_bytes($file['size'])) ?></p>
                        </td>
                        <td class="cell-muted hidden whitespace-nowrap text-right tabular-nums sm:table-cell"><?= e(format_bytes($file['size'])) ?></td>
                        <td class="cell-muted hidden whitespace-nowrap md:table-cell"><time datetime="<?= e($file['modified']->format(DATE_ATOM)) ?>"><?= e($file['modified']->format('d M Y, H:i')) ?></time></td>
                        <td>
                            <div class="flex justify-end gap-1">
                                <button class="btn btn-neutral btn-ghost btn-sm btn-square" type="button" data-copy-url="<?= e(url('files/url', ['key' => $file['key']])) ?>" title="Copy URL" aria-label="Copy URL of <?= e($file['name']) ?>"><?= icon('link-45deg') ?></button>
                                <a class="btn btn-neutral btn-ghost btn-sm btn-square" href="<?= e(url('files/download', ['key' => $file['key']])) ?>" aria-label="Download <?= e($file['name']) ?>"><?= icon('download') ?></a>
                                <button class="btn btn-neutral btn-ghost btn-sm btn-square toggle-button" type="button" data-target="rename-modal" data-fill="<?= $fill ?>" aria-expanded="false" aria-controls="rename-modal" aria-label="Rename <?= e($file['name']) ?>"><?= icon('pencil') ?></button>
                                <button class="btn btn-danger btn-ghost btn-sm btn-square toggle-button" type="button" data-target="delete-modal" data-fill="<?= $fill ?>" aria-expanded="false" aria-controls="delete-modal" aria-label="Delete <?= e($file['name']) ?>"><?= icon('trash') ?></button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                    <?php if ($isEmpty): ?>
                    <tr><td class="table-empty" colspan="4"><?= $query !== '' ? 'No names in this folder start with “' . e($query) . '”.' : 'This folder is empty.' ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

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
