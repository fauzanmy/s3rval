<?php $footerNote = implode(' · ', array_filter([$site['footer_text'], $site['footer_credit']])); ?>
<?php if ($site['copyright'] !== '' || $footerNote !== ''): ?>
<footer class="app-footer flex-wrap gap-x-4 gap-y-1">
    <p><?= e($site['copyright']) ?></p>
    <p><?= e($footerNote) ?></p>
</footer>
<?php endif; ?>
