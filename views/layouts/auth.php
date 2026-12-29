<!doctype html>
<html lang="en">
<head>
<?php require __DIR__ . '/../partials/head.php'; ?>
</head>
<body class="bg-bg text-primary">
    <main class="auth-simple">
        <div class="absolute right-4 top-4"><?php require __DIR__ . '/../partials/theme-toggle.php'; ?></div>
        <div class="auth-simple-body"><?= $content ?></div>
    </main>
</body>
</html>
