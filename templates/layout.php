<?php declare(strict_types=1); $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); ?>
<!doctype html>
<html lang="cs">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $e($title.' · '.$config['app']['name']) ?></title>
<link rel="stylesheet" href="<?= \App\Core\Application::assetUrl('summernote-lite.css') ?>">
<link rel="stylesheet" href="<?= \App\Core\Application::assetUrl('sweetalert2.css') ?>">
<link rel="stylesheet" href="<?= \App\Core\Application::assetUrl('app.css') ?>">
<script src="<?= \App\Core\Application::assetUrl('app.js') ?>" defer></script>
<script src="<?= \App\Core\Application::assetUrl('note-editor.js') ?>" defer></script>
<script src="<?= \App\Core\Application::assetUrl('sweetalert2.js') ?>" defer></script>
<script src="<?= \App\Core\Application::assetUrl('notes.js') ?>" defer></script>
<?php require __DIR__.'/branding-head.php'; ?>
</head>
<body data-page="<?= $e($path) ?>">
<a class="skip-link" href="#content">Přeskočit na obsah</a>
<aside class="sidebar" id="sidebar">
<a href="/dashboard" class="brand"><?php require __DIR__.'/brand.php'; ?></a>
<div class="profile sidebar-profile"><span class="avatar" aria-hidden="true"><?= $e(mb_substr($user['full_name'],0,1)) ?></span><div><strong><?= $e($user['full_name']) ?></strong><small>Osobní účet</small></div></div>
<button class="search-trigger" type="button" disabled><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#search"></use></svg> <del>Hledat cokoliv</del><kbd>Ctrl K</kbd></button>
<span class="nav-label">PRACOVNÍ PROSTOR</span>
<nav aria-label="Hlavní navigace">
<?php foreach($pages as$key=>$label):if($key==='settings')continue; ?>
<a href="/<?= $key ?>" class="nav-item <?= $path==='/'.$key?'active':'' ?>" <?= $path==='/'.$key?'aria-current="page"':'' ?>>
<span class="nav-icon" aria-hidden="true"><svg class="icon"><use href="/assets/icons.svg#<?= $key ?>"></use></svg></span>
<?php if(in_array($key,\App\Core\Application::ACTIVE_PAGES,true)): ?><?= $e($label) ?><?php else: ?><del><?= $e($label) ?></del><?php endif ?>
<?php if($path==='/'.$key): ?><span class="nav-dot"></span><?php endif ?>
</a>
<?php endforeach ?>
</nav>
<div class="sidebar-bottom">
<a class="capture-button" data-note-open href="/notes/new?quick=1"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#notes"></use></svg><span>Rychlá myšlenka</span><kbd>Q</kbd></a>
<a href="/settings" class="nav-item <?= $path==='/settings'?'active':'' ?>" <?= $path==='/settings'?'aria-current="page"':'' ?>><span class="nav-icon" aria-hidden="true"><svg class="icon"><use href="/assets/icons.svg#settings"></use></svg></span><del>Nastavení</del></a>

</div>
</aside>
<div class="app-main">
<header class="topbar"><div class="breadcrumb"><button class="icon-button mobile-menu" data-action="menu" aria-label="Otevřít navigaci" aria-controls="sidebar" aria-expanded="false">☰</button><span>Osobní prostor</span><span class="separator">/</span><strong><?= $e($title) ?></strong></div><div class="topbar-actions"><span class="today-label" id="today-label"></span><button class="icon-button" data-action="theme" aria-label="Změnit vzhled">◐</button><form action="/logout" method="post"><input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf']) ?>"><button class="button logout-button" type="submit">Odhlásit se</button></form></div></header>
<main id="content" class="content" tabindex="-1" aria-label="<?= $e($title) ?>"><?php
if (($view ?? null) === 'vehicle-plates') {
    require __DIR__.'/vehicle-plates.php';
} elseif (isset($view)) {
    require __DIR__.'/notes.php';
}
?></main>
<footer class="app-footer"><span>jeX by DjDevs.eu</span><span class="muted">v<?= \App\Core\Application::version() ?></span></footer>
</div>
<dialog class="note-dialog" aria-label="Editor poznámky">
    <button class="button note-close" type="button">Zavřít</button>
    <div class="note-dialog-content"></div>
</dialog>
</body>
</html>
