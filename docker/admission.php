<?php

// Separate FPM pool: waiting visitors never boot Laravel or open a PostgreSQL session.
require __DIR__.'/../vendor/autoload.php';

use App\Services\Admission;
use App\Services\SiteAccess;

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
try {
    $config = require __DIR__.'/../config/admission.php';
    $gate = new Admission($config, (string) getenv('APP_KEY'));
    $action = $_SERVER['ADMISSION_ACTION'] ?? '';
    if ($action === 'authorize') {
        if (! SiteAccess::load((string) getenv('APP_KEY'))->allows($_SERVER['ADMISSION_METHOD'] ?? '', $_SERVER['SITE_URI'] ?? '', $_COOKIE)) {
            http_response_code(403);
            exit;
        }
        $resuming = ($_SERVER['ADMISSION_METHOD'] ?? '') === 'GET'
            && ($gate->hasHoldPass($_COOKIE[Admission::HOLD] ?? null) || $gate->legacyHoldCookie($_COOKIE['hakordia_active_form'] ?? null));
        http_response_code(! $config['enabled'] || $resuming || $gate->allowed($_COOKIE[Admission::VISITOR] ?? null) ? 204 : 401);
        exit;
    }
    if (! in_array($action, ['status', 'resume'], true) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
        || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
        http_response_code(403);
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    if (! $config['enabled']) {
        echo json_encode(['state' => 'admitted', 'position' => 0, 'retry_after' => 10]);
        exit;
    }
    $id = $gate->visitor($_COOKIE[Admission::VISITOR] ?? null);
    $hint = function (bool $waiting) use ($config) {
        // Traffic hint only; signed identity and Redis enforce access and cooldown.
        setcookie(Admission::OUTSIDE, $waiting ? '1' : '', ['expires' => $waiting ? time() + 86400 : time() - 3600, 'path' => '/', 'secure' => $config['secure_cookie'], 'httponly' => false, 'samesite' => 'Lax']);
    };
    if ($id === null && $action === 'resume') {
        $hint(false);
        echo json_encode(['state' => 'idle']);
        exit;
    }
    if ($id === null) {
        $id = bin2hex(random_bytes(32));
        setcookie(Admission::VISITOR, $gate->sign($id), ['expires' => time() + 86400, 'path' => '/', 'secure' => $config['secure_cookie'], 'httponly' => true, 'samesite' => 'Lax']);
    }
    $data = $gate->poll($id, $action === 'resume');
    if ($data['state'] === 'full') {
        $hint(true);
    } elseif (in_array($data['state'], ['idle', 'sold_out', 'closed', 'scheduled', 'unavailable'], true)) {
        $hint(false);
    }
    echo json_encode($data);
} catch (Throwable) {
    // Fail closed; never reveal Redis credentials or fall through into the form.
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Retry-After: 15');
    echo json_encode(['state' => 'unavailable', 'retry_after' => 15]);
}
