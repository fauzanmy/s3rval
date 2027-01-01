<?php
/** Buttons of one file, in the list and the grid. Data: $file. */
$fill = json_attr(['key' => $file['key'], 'name' => $file['name']]);
?>
<button class="btn btn-neutral btn-ghost btn-sm btn-square" type="button" data-copy-url="<?= e(url('files/url', ['key' => $file['key']])) ?>" title="Copy URL" aria-label="Copy URL of <?= e($file['name']) ?>"><?= icon('link-45deg') ?></button>
<a class="btn btn-neutral btn-ghost btn-sm btn-square" href="<?= e(url('files/download', ['key' => $file['key']])) ?>" aria-label="Download <?= e($file['name']) ?>"><?= icon('download') ?></a>
<button class="btn btn-neutral btn-ghost btn-sm btn-square toggle-button" type="button" data-target="rename-modal" data-fill="<?= $fill ?>" aria-expanded="false" aria-controls="rename-modal" aria-label="Rename <?= e($file['name']) ?>"><?= icon('pencil') ?></button>
<button class="btn btn-danger btn-ghost btn-sm btn-square toggle-button" type="button" data-target="delete-modal" data-fill="<?= $fill ?>" aria-expanded="false" aria-controls="delete-modal" aria-label="Delete <?= e($file['name']) ?>"><?= icon('trash') ?></button>
