<div id="folder-modal" class="modal modal-sm hidden" role="dialog" aria-modal="true" aria-labelledby="folder-modal-title" data-toggle-target data-overlay>
    <header class="modal-header">
        <h2 id="folder-modal-title" class="modal-title">New folder</h2>
        <button class="modal-close dismiss" type="button" data-target="folder-modal" aria-label="Close"><?= icon('x-lg') ?></button>
    </header>
    <form class="contents" action="<?= e(url('folders/create')) ?>" method="post">
        <div class="modal-body">
            <?php require __DIR__ . '/../../partials/csrf.php'; ?>
            <input type="hidden" name="path" value="<?= e($path) ?>">
            <div class="form-group">
                <label class="form-label" for="folder-name">Folder name</label>
                <input class="form-control" id="folder-name" name="name" type="text" pattern="[^\/]+" title="A name without slashes" autocomplete="off" required data-autofocus>
            </div>
        </div>
        <footer class="modal-footer">
            <button class="btn btn-neutral dismiss" type="button" data-target="folder-modal">Cancel</button>
            <button class="btn btn-primary" type="submit">Create folder</button>
        </footer>
    </form>
</div>
