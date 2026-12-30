<?php $nav ??= 'files'; ?>
<aside class="sidebar">
    <div class="sidebar-inner">
        <div class="grow">
            <div class="sidebar-header">
                <?php require __DIR__ . '/logo.php'; ?>
                <p class="sidebar-brand"><a href="<?= e(url()) ?>"><?= e($site['name']) ?></a></p>
                <?php require __DIR__ . '/theme-toggle.php'; ?>
            </div>

            <nav class="sidebar-nav" aria-label="Main">
                <div class="nav-section">
                    <h2 id="nav-storage" class="nav-title">Storage</h2>
                    <ul class="nav" aria-labelledby="nav-storage">
                        <li><a class="nav-link" href="<?= e(url()) ?>"<?= $nav === 'files' ? ' aria-current="page"' : '' ?>><?= icon('folder') ?><span>All files</span></a></li>
                        <li><a class="nav-link" href="<?= e(url('connection')) ?>"<?= $nav === 'connection' ? ' aria-current="page"' : '' ?>><?= icon('link-45deg') ?><span>Connection</span></a></li>
                    </ul>
                </div>
            </nav>
        </div>

        <dl class="sidebar-footer space-y-2 text-xs">
            <div><dt>Bucket</dt><dd class="truncate font-medium text-secondary"><?= e($storage['bucket']) ?></dd></div>
            <div><dt>Prefix</dt><dd class="truncate font-mono text-secondary"><?= $storage['prefix'] === '' ? 'None (whole bucket)' : e($storage['prefix']) . '/' ?></dd></div>
        </dl>
    </div>
</aside>
