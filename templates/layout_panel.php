<?php
/** A page inside a side panel (iframe): the site's styles and scripts, messages, the content; no header, menu or footer. */
use Sam\Core\Lang;
use Sam\Core\Session;

$flashes = Session::takeFlashes();
?>
<!doctype html>
<html lang="<?= e(Lang::locale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? '') ?></title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Inter:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="is-panel">
<main class="main">
    <?php foreach ($flashes as $f): ?>
        <div class="alert alert--<?= e(in_array($f['type'], ['success', 'error'], true) ? $f['type'] : 'warn') ?>" role="status" data-panel-flash="<?= e($f['type']) ?>"><span><?= e($f['message']) ?></span></div>
    <?php endforeach; ?>
    <?= $content ?>
</main>
</body>
</html>