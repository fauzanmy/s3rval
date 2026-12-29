<div id="delete-modal" class="modal modal-sm hidden" role="dialog" aria-modal="true" aria-labelledby="delete-modal-title" aria-describedby="delete-modal-text" data-toggle-target data-overlay>
    <header class="modal-header">
        <h2 id="delete-modal-title" class="modal-title">Delete file?</h2>
        <button class="modal-close dismiss" type="button" data-target="delete-modal" aria-label="Close"><?= icon('x-lg') ?></button>
    </header>
    <form class="contents" action="<?= e(url('files/delete')) ?>" method="post">
        <div class="modal-body">
            <?php require __DIR__ . '/../../partials/csrf.php'; ?>
            <input type="hidden" name="key" data-fill-value="key">
            <p id="delete-modal-text"><strong class="break-all text-primary" data-fill-text="name"></strong> will be deleted from storage. s3rval cannot restore it.</p>
        </div>
        <footer class="modal-footer">
            <button class="btn btn-neutral dismiss" type="button" data-target="delete-modal" data-autofocus>Cancel</button>
            <button class="btn btn-danger" type="submit">Delete file</button>
        </footer>
    </form>
</div>
