<header class="app-header">
    <div class="app-header-inner">
        <div class="app-header-start">
            <button class="sidebar-toggle icon-btn" type="button" data-target="app" aria-label="Toggle sidebar"><?= icon('list') ?></button>
            <p class="page-subtitle"><?= e($title ?? $site['name']) ?></p>
        </div>

        <div class="app-header-end">
            <div class="dropdown">
                <button class="toggle-button icon-btn" type="button" data-target="account-menu" aria-expanded="false" aria-controls="account-menu" aria-label="Account menu"><?= icon('person') ?></button>
                <div id="account-menu" class="dropdown-panel hidden w-56" data-toggle-target>
                    <div class="dropdown-box">
                        <div class="dropdown-header">
                            <p class="truncate font-semibold"><?= e($username) ?></p>
                            <p class="text-xs text-muted">Administrator</p>
                        </div>
                        <form class="dropdown-menu" action="<?= e(url('logout')) ?>" method="post">
                            <?php require __DIR__ . '/csrf.php'; ?>
                            <button class="dropdown-item" type="submit"><?= icon('box-arrow-right') ?> Sign out</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>
