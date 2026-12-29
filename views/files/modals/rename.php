<div id="rename-modal" class="modal modal-sm hidden" role="dialog" aria-modal="true" aria-labelledby="rename-modal-title" data-toggle-target data-overlay>
    <header class="modal-header">
        <h2 id="rename-modal-title" class="modal-title">Rename file</h2>
        <button class="modal-close dismiss" type="button" data-target="rename-modal" aria-label="Close"><?= icon('x-lg') ?></button>
    </header>
    <form class="contents" action="<?= e(url('files/rename')) ?>" method="post">
        <div class="modal-body">
            <?php require __DIR__ . '/../../partials/csrf.php'; ?>
            <input type="hidden" name="key" data-fill-value="key">
            <div class="form-group">
                <label class="form-label" for="rename-name">New name</label>
                <input class="form-control" id="rename-name" name="name" type="text" pattern="[^\/]+" title="A name without slashes" autocomplete="off" required data-autofocus data-fill-value="name" aria-describedby="rename-hint">
                <p class="form-hint" id="rename-hint">Links to the old name stop working. Large files can take a while.</p>
            </div>
        </div>
        <footer class="modal-footer">
            <button class="btn btn-neutral dismiss" type="button" data-target="rename-modal">Cancel</button>
            <button class="btn btn-primary" type="submit">Rename</button>
        </footer>
    </form>
</div>
