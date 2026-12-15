<?php

require __DIR__.'/../vendor/autoload.php';

use App\Services\SiteAccess;

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
try {
    $gate = SiteAccess::load((string) getenv('APP_KEY'));
    $method = $_SERVER['SITE_METHOD'] ?? $_SERVER['REQUEST_METHOD'] ?? '';
    $uri = $_SERVER['SITE_URI'] ?? $_SERVER['REQUEST_URI'] ?? '';
    if (($_SERVER['SITE_ACTION'] ?? '') === 'unlock') {
        if ($gate->unlocks($method, $uri)) {
            setcookie(SiteAccess::COOKIE, $gate->cookie(time() + 604800), ['expires' => time() + 604800, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
            header('Location: /', true, 303);
        } else {
            http_response_code(403);
        }
    } else {
        http_response_code($gate->allows($method, $uri, $_COOKIE) ? 204 : 403);
    }
} catch (Throwable) {
    http_response_code(403);
}
