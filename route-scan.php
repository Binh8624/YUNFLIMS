<?php

$root = __DIR__;
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

$dirs = [$root . '/resources/views', $root . '/app', $root . '/routes'];
$routeNames = [];
$gateNames = [];

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/resources/views'));
$files = [];
foreach ($iterator as $file) {
    if ($file->isFile()) {
        $files[] = $file->getPathname();
    }
}
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app'));
foreach ($iterator as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $files[] = $file->getPathname();
    }
}

foreach ($files as $file) {
    $content = file_get_contents($file);
    preg_match_all("/route\(\s*'([^']+)'/", $content, $m);
    foreach ($m[1] as $name) {
        $routeNames[$name][] = str_replace($root . DIRECTORY_SEPARATOR, '', $file);
    }
    preg_match_all("/@can(?:not)?\(\s*'([^']+)'/", $content, $m);
    foreach ($m[1] as $name) {
        $gateNames[$name][] = str_replace($root . DIRECTORY_SEPARATOR, '', $file);
    }
    preg_match_all("/Gate::authorize\(\s*'([^']+)'/", $content, $m);
    foreach ($m[1] as $name) {
        $gateNames[$name][] = str_replace($root . DIRECTORY_SEPARATOR, '', $file);
    }
    preg_match_all("/middleware\(\s*'can:([^']+)'/", $content, $m);
    foreach ($m[1] as $name) {
        $gateNames[$name][] = str_replace($root . DIRECTORY_SEPARATOR, '', $file);
    }
}

echo "===== ROUTE ĐƯỢC THAM CHIẾU NHƯNG CHƯA KHAI BÁO =====\n";
$missingRoutes = 0;
foreach ($routeNames as $name => $sources) {
    if (! Route::has($name)) {
        $missingRoutes++;
        echo "- $name  (" . implode(', ', array_unique($sources)) . ")\n";
    }
}
echo "Tổng: $missingRoutes\n";

echo "\n===== GATE ĐƯỢC THAM CHIẾU NHƯNG CHƯA ĐỊNH NGHĨA =====\n";
$missingGates = 0;
foreach ($gateNames as $name => $sources) {
    if (! Gate::has($name)) {
        $missingGates++;
        echo "- $name  (" . implode(', ', array_unique($sources)) . ")\n";
    }
}
echo "Tổng: $missingGates\n";

echo "\n===== DANH SÁCH ROUTE ADMIN =====\n";
foreach (Route::getRoutes() as $route) {
    if (str_starts_with($route->uri(), 'admin')) {
        echo str_pad(implode('|', $route->methods()), 12) . ' ' . $route->uri() . '  -> ' . ($route->getName() ?? '-') . "\n";
    }
}
