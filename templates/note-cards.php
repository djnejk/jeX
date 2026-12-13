<?php declare(strict_types=1); ?>
<?php if($entries===[]): ?>
<p class="muted"><?= $view==='thoughts'?'Žádné myšlenky k vyřízení.':'Zatím žádné poznámky.' ?></p>
<?php else: ?>
<div class="notes-grid">
    <?php foreach($entries as$entry): ?>
    <a class="note-tile<?= $entry['kind']==='thought'?' note-thought':'' ?>" data-note-open href="/notes/<?= (int)$entry['id'] ?>">
        <?php if($entry['kind']==='thought'): ?><span class="note-kind">Rychlá myšlenka</span><?php endif ?>
        <h2><?= $e($entry['title']!==''?$entry['title']:'Bez názvu') ?></h2>
        <?php if($entry['body_html']!==null): ?>
            <div class="note-preview"><?= $entry['body_html'] ?></div>
        <?php elseif($entry['body']!==''): ?><p><?= $e(mb_strimwidth($entry['body'],0,480,'…')) ?></p><?php endif ?>
    </a>
    <?php endforeach ?>
</div>
<?php endif ?>
