<div id="upload-modal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="upload-modal-title" data-toggle-target data-overlay data-static>
    <header class="modal-header">
        <div class="min-w-0">
            <h2 id="upload-modal-title" class="modal-title">Upload files</h2>
            <p class="modal-description break-all">To: /<?= e($path) ?></p>
        </div>
        <button class="modal-close dismiss" type="button" data-target="upload-modal" aria-label="Close"><?= icon('x-lg') ?></button>
    </header>
    <form class="contents" action="<?= e(url('files/upload')) ?>" method="post" enctype="multipart/form-data" data-upload data-part-size="<?= (int) $uploadPartSize ?>">
        <div class="modal-body space-y-4">
            <?php require __DIR__ . '/../../partials/csrf.php'; ?>
            <input type="hidden" name="path" value="<?= e($path) ?>">
            <div class="dropzone" data-dropzone data-max-size="<?= (int) $uploadLimit ?>">
                <?= icon('upload') ?>
                <p class="dropzone-title">Drop files here or click to choose</p>
                <p id="upload-hint">Up to <?= e(format_bytes($uploadLimit)) ?> per file. New files are private, and existing files are not replaced.</p>
                <input type="file" name="file" multiple required aria-label="Choose files" aria-describedby="upload-hint">
            </div>
            <ul class="file-list hidden" data-dropzone-list></ul>
            <p class="text-sm text-secondary" role="status" data-upload-status></p>
        </div>
        <footer class="modal-footer">
            <button class="btn btn-neutral dismiss" type="button" data-target="upload-modal">Close</button>
            <button class="btn btn-primary" type="submit">Upload</button>
        </footer>
    </form>
</div>
