<?php
declare(strict_types=1);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f7f5f0">
    <meta name="description" content="A simple loyalty club for the products you love.">
    <title>Box Club — Little rewards, packed in</title>
    <link rel="stylesheet" href="assets/styles.css">
    <script src="assets/app.js" defer></script>
</head>
<body>
    <div class="page-shell">
        <header class="topbar">
            <a class="brand" href="./" aria-label="Box Club home">
                <span class="brand-mark" aria-hidden="true">B</span>
                <span>box<span class="brand-light">club</span></span>
            </a>
            <div class="topbar-right">
                <span class="status-dot" aria-hidden="true"></span>
                <span id="session-label">Your little loyalty club</span>
                <button class="button button-quiet button-small hidden" id="logout-button" type="button">Sign out</button>
            </div>
        </header>
        <main id="app" class="main-content" aria-live="polite">
            <div class="loading-card"><span class="loader" aria-hidden="true"></span> Opening the club…</div>
        </main>
        <footer class="site-footer">
            <span>Made for the things you bring home.</span>
            <span>Box Club <span id="year"></span></span>
        </footer>
    </div>
    <div id="toast" class="toast" role="status" aria-live="polite"></div>
</body>
</html>
