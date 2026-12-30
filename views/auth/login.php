<div class="flex flex-col items-center gap-3 text-center">
    <?php $logoSize = 'h-16'; ?>
    <?php require __DIR__ . '/../partials/logo.php'; ?>
    <div>
        <h1 class="auth-title"><?= e($site['name']) ?></h1>
        <?php if ($site['tagline'] !== ''): ?>
        <p class="auth-subtitle"><?= e($site['tagline']) ?></p>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../partials/flash.php'; ?>

<form class="auth-simple-card form-stack" action="<?= e(url('login')) ?>" method="post">
    <?php require __DIR__ . '/../partials/csrf.php'; ?>

    <div class="form-group">
        <label class="form-label" for="username">Username</label>
        <input class="form-control" id="username" name="username" type="text" value="<?= e($username ?? '') ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
    </div>

    <div class="form-group">
        <label class="form-label" for="password">Password</label>
        <div class="input-group">
            <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required>
            <button class="input-addon cursor-pointer font-medium text-secondary hover:text-primary focus-visible:z-10 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus-ring" type="button" data-password-toggle="#password" aria-controls="password"><span data-password-label>Show</span><span class="sr-only"> password</span></button>
        </div>
    </div>

    <button class="btn btn-primary btn-lg w-full" type="submit">Sign in</button>
</form>
