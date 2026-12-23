<?php
// Роутер для локального запуска: php -S localhost:8080 -t src/public tests/router.php
$file = __DIR__ . '/../src/public' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_file($file) && !str_ends_with($file, '.php')) {
    return false;
}
require __DIR__ . '/../src/public/index.php';
