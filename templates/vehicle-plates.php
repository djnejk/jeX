<?php
declare(strict_types=1);
use App\Vehicles\VehiclePlates;

$fieldValue = static fn(string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
$formAction = '/vehicle-plates' . ($plateEditId === null ? '' : '/' . $plateEditId);
$dialogTitle = $plateEditId === null ? 'Přidat registrační značku' : 'Upravit vozidlo';
$decimal = static fn(mixed $value): string => str_replace('.', ',', (string) (float) $value);
?>
<section class="vehicle-plates" aria-labelledby="vehicle-plates-title">
    <header class="plate-heading">
        <h1 id="vehicle-plates-title">Registrační značky</h1>
        <button type="button" class="button primary" id="plate-add" aria-haspopup="dialog">Přidat registrační značku</button>
    </header>
    <dialog id="plate-dialog" aria-labelledby="plate-dialog-title" data-kw-to-hp="<?= VehiclePlates::KW_TO_HP ?>" <?= $plateError !== null ? 'open' : '' ?>>
        <header class="dialog-header">
            <h2 id="plate-dialog-title"><?= $dialogTitle ?></h2>
        </header>
        <form action="<?= $formAction ?>" method="post" enctype="multipart/form-data">
            <div class="plate-form-fields">
                <input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf']) ?>">
                <?php if ($plateError !== null): ?>
                    <p class="alert" role="alert"><?= $e($plateError) ?></p>
                <?php endif ?>
                <label>Název
                    <input name="label" maxlength="100" placeholder="Moje auto" required autofocus
                        value="<?= $e($fieldValue('label')) ?>">
                </label>
                <label>Registrační značka
                    <input name="registration" maxlength="24" placeholder="2H2 5842" required
                        autocapitalize="characters" spellcheck="false"
                        value="<?= $e(mb_strtoupper($fieldValue('registration'))) ?>">
                </label>
                <fieldset class="plate-details">
                    <legend>Údaje o vozidle</legend>
                    <label class="plate-detail-wide">VIN
                        <input name="vin" maxlength="17" autocapitalize="characters" spellcheck="false" value="<?= $e($fieldValue('vin')) ?>">
                    </label>
                    <label>Značka
                        <input name="make" maxlength="80" value="<?= $e($fieldValue('make')) ?>">
                    </label>
                    <label>Model
                        <input name="model" maxlength="80" value="<?= $e($fieldValue('model')) ?>">
                    </label>
                    <label>Ročník
                        <input name="model_year" maxlength="4" inputmode="numeric" value="<?= $e($fieldValue('model_year')) ?>">
                    </label>
                    <label><span id="plate-fuel-label">Druh paliva</span>
                        <select name="fuel" aria-labelledby="plate-fuel-label">
                            <option value="">Nevybráno</option>
                            <?php foreach (VehiclePlates::FUELS as $fuel => $fuelLabel): ?>
                                <option value="<?= $fuel ?>" <?= $fieldValue('fuel') === $fuel ? 'selected' : '' ?>><?= $fuelLabel ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <label>Objem motoru (l)
                        <input name="engine_liters" inputmode="decimal" maxlength="12" placeholder="1,2" value="<?= $e($fieldValue('engine_liters')) ?>">
                    </label>
                    <div class="plate-power">
                        <label>Výkon (kW)
                            <input name="power_kw" inputmode="decimal" maxlength="12" aria-describedby="plate-horsepower" value="<?= $e($fieldValue('power_kw')) ?>">
                        </label>
                        <output id="plate-horsepower" class="muted" aria-live="polite"></output>
                    </div>
                </fieldset>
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
                <?php
                $formValues = array_intersect_key($plate, array_flip(VehiclePlates::FORM_FIELDS));
                $details = [
                    'Značka a model' => implode(' ', array_filter([$plate['make'], $plate['model']], static fn($value) => $value !== null)),
                    'Ročník' => $plate['model_year'],
                    'Palivo' => VehiclePlates::FUELS[$plate['fuel'] ?? ''] ?? null,
                    'Objem' => $plate['engine_liters'] === null ? null : $decimal($plate['engine_liters']) . ' l',
                    'Výkon' => $plate['power_kw'] === null ? null : $decimal($plate['power_kw']) . ' kW · '
                        . (int) round((float) $plate['power_kw'] * VehiclePlates::KW_TO_HP) . ' koní',
                    'VIN' => $plate['vin'],
                ];
                $details = array_filter($details, static fn($value) => $value !== null && $value !== '');
                ?>
                <li class="plate-card">
                    <div class="plate-card-label">
                        <h2><?= $e($plate['label']) ?></h2>
                        <strong class="plate-number"><?= $e($plate['registration']) ?></strong>
                        <?php if ($details !== []): ?>
                            <dl class="plate-card-details">
                                <?php foreach ($details as $term => $value): ?>
                                    <div><dt><?= $term ?></dt><dd><?= $e($value) ?></dd></div>
                                <?php endforeach ?>
                            </dl>
                        <?php endif ?>
                    </div>
                    <div class="plate-card-side">
                        <button class="icon-button" type="button" aria-haspopup="dialog" aria-label="Upravit vozidlo <?= $e($plate['label']) ?>"
                            data-plate-edit="/vehicle-plates/<?= (int) $plate['id'] ?>"
                            data-plate-values="<?= $e(json_encode($formValues, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
                            <svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#edit"></use></svg>
                        </button>
                        <?php if ($plate['photo_file_id'] !== null): ?>
                            <img class="plate-thumbnail" src="/vehicle-plates/<?= (int) $plate['id'] ?>/photo"
                                alt="Fotka vozidla <?= $e($plate['label']) ?>" width="144" height="96" loading="lazy">
                        <?php endif ?>
                    </div>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>
