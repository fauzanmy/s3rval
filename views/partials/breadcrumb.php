<?php // $breadcrumbs: [['name' => string, 'path' => string], ...], without the root. ?>
<nav class="text-sm text-muted" aria-label="Breadcrumb">
    <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
        <li><a class="hover:text-primary hover:underline" href="<?= e(url()) ?>">All files</a></li>
        <?php foreach ($breadcrumbs as $crumb): ?>
        <li class="flex min-w-0 items-center gap-2">
            <?= icon('chevron-right', 'size-3') ?>
            <a class="break-all hover:text-primary hover:underline" href="<?= e(url('', ['path' => $crumb['path']])) ?>"><?= e($crumb['name']) ?></a>
        </li>
        <?php endforeach; ?>
    </ol>
</nav>
