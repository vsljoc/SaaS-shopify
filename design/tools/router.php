<?php
// Serves only the design preview paths of the repo (never .env or app code).
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$allowed = ['/design/', '/resources/css/', '/resources/js/', '/public/images/', '/public/fonts/'];
foreach ($allowed as $prefix) { if (str_starts_with($path, $prefix)) { return false; } }
if ($path === '/' ) { header('Location: /design/index.html'); exit; }
http_response_code(404); echo 'Not served';
