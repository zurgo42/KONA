<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <meta name="description" content="MinD-Referentenliste - Vortragsthemen und Referenten">
    <title><?= Security::escape($pageTitle ?? 'MinD-Referentenliste') ?></title>
    <link rel="icon" href="<?= Security::escape(REF_LOGO) ?>">
    <script>
        // Dark Mode früh setzen (verhindert Aufblitzen)
        (function () {
            try {
                var v = localStorage.getItem('refDarkMode');
                if (v === null) { v = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? '1' : '0'; }
                if (v === '1') { document.documentElement.classList.add('dark-mode'); }
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="css/referenten.css">
</head>
<body>
    <div class="container">
        <header class="header">
            <div class="header-content">
                <div class="header-title">
                    <?php if (REF_LOGO !== ''): ?>
                        <img src="<?= Security::escape(REF_LOGO) ?>" alt="" class="header-logo">
                    <?php endif; ?>
                    <div>
                        <h1>MinD-Referentenliste</h1>
                        <p class="header-subtitle">Vortragsthemen und Referenten</p>
                    </div>
                </div>
                <div class="header-tools">
                    <?php if (!empty($mNr)): ?>
                        <span class="user-badge">MNr <?= Security::escape($mNr) ?></span>
                    <?php endif; ?>
                    <button type="button" class="theme-toggle" id="themeToggle" title="Dunkelmodus umschalten" aria-label="Dunkelmodus umschalten">🌓</button>
                </div>
            </div>
        </header>

        <?php
        $navAktiv = $navAktiv ?? '';
        ?>
        <nav class="ref-nav">
            <a href="referenten.php" class="<?= $navAktiv === 'eingabe' ? 'active' : '' ?>">Meine Angebote</a>
            <a href="referenten.php?steuer=4" class="<?= $navAktiv === 'liste' ? 'active' : '' ?>">Referentenliste</a>
            <?php if (!empty($istAdmin)): ?>
                <a href="referenten.php?steuer=30" class="<?= $navAktiv === 'mail' ? 'active' : '' ?>">Rundmail (Admin)</a>
                <a href="referenten.php?steuer=40" class="<?= $navAktiv === 'abgleich' ? 'active' : '' ?>">Mitgliederabgleich (Admin)</a>
            <?php endif; ?>
        </nav>

        <main class="main-content">
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <?php foreach ($errors as $error): ?>
                        <p><?= Security::escape($error) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($messages)): ?>
                <div class="alert alert-success">
                    <?php foreach ($messages as $message): ?>
                        <p><?= Security::escape($message) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
