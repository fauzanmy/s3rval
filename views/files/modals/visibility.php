<?php $makePublic = $visibility === 'private'; ?>
<div id="visibility-modal" class="modal modal-sm hidden" role="dialog" aria-modal="true" aria-labelledby="visibility-title" aria-describedby="visibility-text" data-toggle-target data-overlay>
    <header class="modal-header">
        <h2 id="visibility-title" class="modal-title"><?= $makePublic ? 'Make file public?' : 'Make file private?' ?></h2>
        <button class="modal-close dismiss" type="button" data-target="visibility-modal" aria-label="Close"><?= icon('x-lg') ?></button>
    </header>
    <form class="contents" action="<?= e(url('files/visibility')) ?>" method="post">
        <div class="modal-body">
            <?php require __DIR__ . '/../../partials/csrf.php'; ?>
            <input type="hidden" name="key" value="<?= e($file['key']) ?>">
            <input type="hidden" name="visibility" value="<?= $makePublic ? 'public' : 'private' ?>">
            <p id="visibility-text"><strong class="break-all text-primary"><?= e($file['name']) ?></strong> <?= $makePublic
                ? 'can be opened by anyone who has the link.'
                : 'gets a private ACL. A bucket policy can still allow public access.' ?><?= $visibility === 'custom' ? ' Its custom access rules are replaced.' : '' ?></p>
        </div>
        <footer class="modal-footer">
            <button class="btn btn-neutral dismiss" type="button" data-target="visibility-modal" data-autofocus>Cancel</button>
            <button class="btn btn-primary" type="submit"><?= $makePublic ? 'Make public' : 'Make private' ?></button>
        </footer>
    </form>
</div>
