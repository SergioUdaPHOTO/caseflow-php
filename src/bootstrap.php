<?php
declare(strict_types=1);
require __DIR__ . '/Rules.php';
require __DIR__ . '/Catalog.php';
require __DIR__ . '/Tbo.php';
require __DIR__ . '/Db.php';
require __DIR__ . '/Flow.php';

$configFile = dirname(__DIR__) . '/config.php';
$config = is_file($configFile) ? require $configFile : ['driver' => 'sqlite', 'sqlite' => dirname(__DIR__) . '/storage/caseflow.sqlite'];
$db = new Db($config);
$token = $_COOKIE['cf'] ?? '';

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
