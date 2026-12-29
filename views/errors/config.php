<div class="auth-simple-card space-y-4">
    <h1 class="page-title">Setup needed</h1>
    <p class="text-sm text-secondary">Fix these settings on the server, then reload this page.</p>
    <ul class="list-disc space-y-2 pl-5 text-sm break-words text-secondary">
        <?php foreach ($errors as $error): ?>
        <li><?= e($error) ?></li>
        <?php endforeach; ?>
    </ul>
</div>
