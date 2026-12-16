<?php declare(strict_types=1); ?>
<section class="vehicle-plates" aria-labelledby="vehicle-plates-title">
    <h1 id="vehicle-plates-title">Registrační značky</h1>
    <details class="plate-add" <?= $plateError !== null ? 'open' : '' ?>>
        <summary>Přidat registrační značku</summary>
        <form action="/vehicle-plates" method="post" enctype="multipart/form-data">
            <input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf']) ?>">
            <?php if ($plateError !== null): ?>
                <p class="alert" role="alert"><?= $e($plateError) ?></p>
            <?php endif ?>
            <label>Název
                <input name="label" maxlength="100" placeholder="Moje auto" required
                    value="<?= $e(is_string($_POST['label'] ?? null) ? $_POST['label'] : '') ?>">
            </label>
            <label>Registrační značka
                <input name="registration" maxlength="24" placeholder="2H2 5842" required
                    autocapitalize="characters" spellcheck="false"
                    value="<?= $e(is_string($_POST['registration'] ?? null) ? $_POST['registration'] : '') ?>">
            </label>
            <fieldset class="plate-photos">
                <legend>Fotka (volitelná)</legend>
                <label>Vybrat soubor
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                </label>
                <label>Pořídit fotku
                    <input type="file" name="camera" accept="image/jpeg,image/png,image/webp" capture="environment">
                </label>
            </fieldset>
            <button type="submit" class="button primary">Uložit značku</button>
        </form>
    </details>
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
