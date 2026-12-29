<!doctype html>
<html lang="en">
<head>
<?php require __DIR__ . '/../partials/head.php'; ?>
</head>
<body class="bg-bg text-primary">
    <div id="app" class="layout">
        <?php require __DIR__ . '/../partials/sidebar.php'; ?>

        <div class="app-content">
            <?php require __DIR__ . '/../partials/header.php'; ?>

            <main class="app-main">
                <?php require __DIR__ . '/../partials/flash.php'; ?>
                <?= $content ?>
            </main>

            <?php require __DIR__ . '/../partials/footer.php'; ?>
        </div>
    </div>

    <?php // Shared backdrop for modals and the mobile sidebar (resources/js/utils/overlay.js) ?>
    <div id="overlay" class="overlay hidden" aria-hidden="true"></div>
    <?php // Short messages (resources/js/components/toast.js) ?>
    <div id="toast" class="fixed right-4 bottom-4 z-50 w-[calc(100%-2rem)] max-w-sm" role="status"></div>
</body>
</html>
