<?php if ($site['logo'] !== ''): ?>
<img class="h-8 w-auto" src="<?= e(url($site['logo'])) ?>" alt="">
<?php else: ?>
<span class="sidebar-logo"><?= icon('archive', 'm-1') ?></span>
<?php endif; ?>
