<div id="delete-folder-modal" class="modal modal-sm hidden" role="dialog" aria-modal="true" aria-labelledby="delete-folder-title" aria-describedby="delete-folder-text" data-toggle-target data-overlay>
    <header class="modal-header">
        <h2 id="delete-folder-title" class="modal-title">Delete folder?</h2>
        <button class="modal-close dismiss" type="button" data-target="delete-folder-modal" aria-label="Close"><?= icon('x-lg') ?></button>
    </header>
    <form class="contents" action="<?= e(url('folders/delete')) ?>" method="post" data-delete-folder>
        <div class="modal-body">
            <?php require __DIR__ . '/../../partials/csrf.php'; ?>
            <input type="hidden" name="path" data-fill-value="path">
            <p id="delete-folder-text"><strong class="break-all text-primary" data-fill-text="name"></strong> and <strong class="text-primary">everything inside it</strong> will be deleted from storage. s3rval cannot restore it.</p>
            <p role="status" data-delete-status></p>
        </div>
        <footer class="modal-footer">
            <button class="btn btn-neutral dismiss" type="button" data-target="delete-folder-modal" data-autofocus>Cancel</button>
            <button class="btn btn-danger" type="submit">Delete folder</button>
        </footer>
    </form>
</div>
