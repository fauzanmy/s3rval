<?php /** Files as a table. Data: see ../index.php. */ ?>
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
                        <?php require __DIR__ . '/file-actions.php'; ?>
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
