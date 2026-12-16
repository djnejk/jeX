<?php declare(strict_types=1); ?>
<section class="vehicle-plates" aria-labelledby="vehicle-plates-title">
    <header class="plate-heading">
        <h1 id="vehicle-plates-title">Registrační značky</h1>
        <button type="button" class="button primary" id="plate-add" aria-haspopup="dialog">Přidat registrační značku</button>
    </header>
    <dialog id="plate-dialog" aria-labelledby="plate-dialog-title" <?= $plateError !== null ? 'open' : '' ?>>
        <header class="dialog-header">
            <h2 id="plate-dialog-title">Přidat registrační značku</h2>
        </header>
        <form action="/vehicle-plates" method="post" enctype="multipart/form-data">
            <div class="plate-form-fields">
                <input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf']) ?>">
                <?php if ($plateError !== null): ?>
                    <p class="alert" role="alert"><?= $e($plateError) ?></p>
                <?php endif ?>
                <label>Název
                    <input name="label" maxlength="100" placeholder="Moje auto" required autofocus
                        value="<?= $e(is_string($_POST['label'] ?? null) ? $_POST['label'] : '') ?>">
                </label>
                <label>Registrační značka
                    <input name="registration" maxlength="24" placeholder="2H2 5842" required
                        autocapitalize="characters" spellcheck="false"
                        value="<?= $e(is_string($_POST['registration'] ?? null) ? $_POST['registration'] : '') ?>">
                </label>
                <label>Fotka (volitelná)
                    <input type="file" class="plate-file" name="photo" accept="image/jpeg,image/png,image/webp" aria-describedby="plate-photo-hint">
                </label>
                <small class="muted" id="plate-photo-hint">JPEG, PNG nebo WebP, nejvýše 10 MB.</small>
            </div>
            <footer class="dialog-footer">
                <button type="button" class="button" data-plate-close>Zavřít</button>
                <button type="submit" class="button primary">Uložit značku</button>
            </footer>
        </form>
    </dialog>
    <?php if ($plates === []): ?>
        <p class="muted">Zatím nemáte uloženou žádnou registrační značku.</p>
    <?php else: ?>
        <ul class="plate-list">
            <?php foreach ($plates as $plate): ?>
                <li class="plate-card">
                    <div class="plate-card-label">
                        <h2><?= $e($plate['label']) ?></h2>
                        <strong class="plate-number"><?= $e($plate['registration']) ?></strong>
                    </div>
                    <?php if ($plate['photo_file_id'] !== null): ?>
                        <img class="plate-thumbnail" src="/vehicle-plates/<?= (int) $plate['id'] ?>/photo"
                            alt="Fotka vozidla <?= $e($plate['label']) ?>" width="144" height="96" loading="lazy">
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>
