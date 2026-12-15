<?php
declare(strict_types=1);

ini_set('display_errors', '0');
require __DIR__ . '/internal/challenge.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");

// PHP's local server can route missing files back to index.php.
$requestPath = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');
$scriptPath = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
$basePath = rtrim(str_replace('\\', '/', dirname($scriptPath)), '/') . '/';
if (!in_array($requestPath, [$basePath, $scriptPath], true)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not found.');
}

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Strict',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'use_strict_mode' => true,
]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(24));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
            respond(403, ['status' => 'error', 'message' => 'Your session expired. Refresh the page and try again.']);
        }
        handle_upload();
    } catch (Throwable $error) {
        error_log('Dropzone: ' . $error->getMessage());
        respond(500, ['status' => 'error', 'message' => 'The upload service is unavailable. Ask the challenge host to check the server log.']);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
    <meta name="description" content="A file upload security challenge. One filter stands between you and the flag.">
    <title>Dropzone — Upload Challenge</title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="assets/style.css">
    <script src="assets/app.js" defer></script>
</head>
<body>
    <div class="page-shell">
        <header class="site-header">
            <a class="brand" href="./" aria-label="Dropzone home"><span class="brand-icon" aria-hidden="true">↳</span> dropzone<span class="brand-dot">.</span></a>
            <span class="lab-status"><span></span> INTERACTIVE SECURITY LAB</span>
        </header>

        <main>
            <section class="intro" aria-labelledby="challenge-title">
                <div class="eyebrow"><span>CHALLENGE 001</span><span class="pill">BEGINNER</span></div>
                <h1 id="challenge-title">One upload.<br>One small <em>loophole.</em></h1>
                <p class="intro-copy">This upload service accepts every file type. Well, almost.<br class="desktop-break"> PHP files are blocked. Your job is to get one through.</p>
                <div class="objective"><span class="objective-icon" aria-hidden="true">⚑</span><div><strong>Your objective</strong><p>Upload a PHP file that passes the filter to reveal the hidden flag.</p></div></div>
                <div class="challenge-facts"><span>01 / FILE UPLOAD</span><span>BURP SUITE FRIENDLY</span><span>NO TIME LIMIT</span></div>
            </section>

            <section class="upload-panel" aria-labelledby="upload-title">
                <div class="panel-top"><div><span class="section-kicker">THE GATEWAY</span><h2 id="upload-title">Submit your file</h2></div><span class="panel-number">01</span></div>
                <form id="upload-form" action="./" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
                    <label class="drop-area" id="drop-area" for="file-input">
                        <input id="file-input" type="file" name="file" required aria-describedby="file-help">
                        <span class="upload-icon" aria-hidden="true">↑</span>
                        <strong id="file-label">Drop a file here</strong>
                        <span id="file-detail">or <span class="browse-link">browse your files</span></span>
                        <span class="file-help" id="file-help">Any file type, except PHP · up to 10 MB*</span>
                    </label>
                    <div class="file-policy"><span class="policy-dot"></span><span>Server-side validation enabled</span><span class="policy-lock" aria-hidden="true">⌁</span></div>
                    <button class="submit-button" id="submit-button" type="submit"><span>Upload file</span><span aria-hidden="true">↗</span></button>
                </form>
                <div class="result" id="result" role="status" aria-live="polite" hidden>
                    <div class="result-heading"><span id="result-indicator" aria-hidden="true"></span><strong id="result-title"></strong></div>
                    <p id="result-message"></p>
                    <div class="flag-box" id="flag-box" hidden><span>CAPTURED FLAG</span><code id="flag-value"></code><button type="button" id="copy-flag">Copy flag</button></div>
                </div>
                <p class="upload-footnote">* Your server's PHP upload limit may be lower.</p>
            </section>
        </main>

        <section class="how-it-works" aria-label="How to play">
            <div class="step"><span>01</span><div><h3>Explore the filter</h3><p>Try an upload. Observe what the server accepts and rejects.</p></div></div>
            <div class="step"><span>02</span><div><h3>Inspect the request</h3><p>Use your browser or Burp Suite to examine the upload.</p></div></div>
            <div class="step"><span>03</span><div><h3>Capture the flag</h3><p>Find a way through. A successful bypass unlocks the flag.</p></div></div>
        </section>

        <footer><span>DROPZONE / A HANDS-ON SECURITY CHALLENGE</span><span>Learn by trying<span class="footer-dot">.</span></span></footer>
    </div>
</body>
</html>
