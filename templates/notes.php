<?php declare(strict_types=1); ?>
<?php if($view==='note-editor'): ?>
<section class="notes-space" data-note-panel aria-labelledby="note-editor-title">
    <a class="notes-back" href="<?= $values['folder_id'] ? '/notes?folder='.(int)$values['folder_id'] : '/notes' ?>">← Poznámky</a>
    <h1 id="note-editor-title"><?= match ($mode) {'quick'=>'Rychlá myšlenka','assign'=>'Zařadit myšlenku',default=>$existing ? 'Upravit poznámku' : 'Nová poznámka'} ?></h1>
    <form class="note-editor<?= ($existing['kind']??'')==='thought'||$mode==='quick' ? ' note-thought' : '' ?>" action="<?= $e($action) ?>" method="post">
        <input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf']) ?>">
        <p class="alert" role="alert" data-note-error <?= $errorMessage===null?'hidden':'' ?>><?= $e($errorMessage) ?></p>
        <label>Název<input name="title" value="<?= $e($values['title']) ?>" maxlength="190"></label>
        <label data-note-fallback>Poznámka<textarea name="body" rows="8" maxlength="10000"><?= $e($values['body']) ?></textarea></label>
        <input type="hidden" name="body_html">
        <fieldset class="note-format" hidden>
            <legend>Poznámka</legend>
            <div class="note-toolbar" role="group" aria-label="Formátování poznámky">
                <button type="button" class="button" data-format="bold" aria-label="Tučně" aria-pressed="false"><strong>B</strong></button>
                <button type="button" class="button" data-format="italic" aria-label="Kurzíva" aria-pressed="false"><em>I</em></button>
                <button type="button" class="button" data-format="underline" aria-label="Podtržení" aria-pressed="false"><u>U</u></button>
                <button type="button" class="button" data-format="formatBlock" data-value="h2" aria-label="Nadpis 1">H1</button>
                <button type="button" class="button" data-format="formatBlock" data-value="h3" aria-label="Nadpis 2">H2</button>
                <button type="button" class="button" data-format="formatBlock" data-value="p" aria-label="Běžný text">Text</button>
                <button type="button" class="button" data-format="insertUnorderedList" aria-label="Odrážky">• Seznam</button>
            </div>
            <div class="note-rich" contenteditable="true" role="textbox" aria-label="Poznámka" aria-multiline="true"><?= $values['body_html'] ?? $e($values['body']) ?></div>
        </fieldset>
        <?php if($mode==='assign'||($mode!=='quick'&&($existing['kind']??'')!=='thought')): ?>
        <label>Složka<select name="folder">
            <option value="">Nezařazené</option>
            <?php foreach($folders as$item): ?>
            <option value="<?= (int)$item['id'] ?>" <?= (int)$values['folder_id']===(int)$item['id']?'selected':'' ?>><?= $e($item['name']) ?></option>
            <?php endforeach ?>
        </select></label>
        <?php endif ?>
        <div class="notes-actions">
            <button type="submit" class="button primary"><?= $mode==='assign'?'Uložit a zařadit':'Uložit' ?></button>
            <?php if(($existing['kind']??'')==='thought'&&$mode!=='assign'): ?>
                <a class="button" data-note-open href="/notes/<?= (int)$existing['id'] ?>?assign=1">Zařadit</a>
            <?php endif ?>
        </div>
    </form>
</section>
<?php elseif($view==='notes'): ?>
<section class="notes-space">
    <div class="notes-heading">
        <h1><?= $folder===null?'Poznámky':$e($folder['name']) ?></h1>
        <a class="button primary" data-note-open href="/notes/new<?= $folder===null?'':'?folder='.(int)$folder['id'] ?>">Nová poznámka</a>
    </div>
    <nav class="notes-folders" aria-label="Složky poznámek">
        <a class="button" href="/notes" <?= $folder===null?'aria-current="page"':'' ?>>Nezařazené</a>
        <?php foreach($folders as$item): ?>
        <a class="button" href="/notes?folder=<?= (int)$item['id'] ?>" <?= (int)($folder['id']??0)===(int)$item['id']?'aria-current="page"':'' ?>><?= $e($item['name']) ?></a>
        <?php endforeach ?>
    </nav>
    <details class="notes-add-folder" <?= $folderError!==null?'open':'' ?>>
        <summary>Nová složka</summary>
        <form action="/notes/folders" method="post">
            <input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf']) ?>">
            <?php if($folderError!==null): ?><p class="alert" role="alert"><?= $e($folderError) ?></p><?php endif ?>
            <label>Název složky<input name="name" required maxlength="120"></label>
            <button type="submit" class="button">Vytvořit složku</button>
        </form>
    </details>
    <?php require __DIR__.'/note-cards.php'; ?>
</section>
<?php elseif($view==='thoughts'): ?>
<section class="notes-space">
    <div class="notes-heading">
        <h1>Myšlenky čekající k vyřízení</h1>
        <a class="button primary" data-note-open href="/notes/new?quick=1">Rychlá myšlenka</a>
    </div>
    <?php $entries=$thoughts;require __DIR__.'/note-cards.php'; ?>
</section>
<?php endif ?>
