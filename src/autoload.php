<?php
declare(strict_types=1);

// Минимальный PSR-4: App\Foo -> src/app/Foo.php. Composer не нужен, внешних пакетов нет.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = __DIR__ . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
