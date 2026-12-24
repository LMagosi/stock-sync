<?php

declare(strict_types=1);

use StockSync\App;
use StockSync\Database;
use StockSync\Request;
use StockSync\Response;

require __DIR__ . '/../vendor/autoload.php';

try {
    $request = Request::fromGlobals();
    $usesSession = $request->path !== '/health' && !str_starts_with($request->path, '/api/');
    if ($usesSession) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off',
            'use_strict_mode' => true,
        ]);
    }

    $session = $_SESSION ?? [];
    $userBefore = $session['user_id'] ?? null;
    $response = (new App(Database::connect()))->handle($request, $session);

    if ($usesSession) {
        // A new session id at login and logout, so an old stolen id is useless.
        if (($session['user_id'] ?? null) !== $userBefore) {
            session_regenerate_id(true);
        }
        $_SESSION = $session;
    }
} catch (Throwable $error) {
    // Details go to the log only. Visitors must not see them.
    error_log((string) $error);
    $response = Response::json(['error' => 'Something went wrong. Try again later.'], 500);
}

$response->send();
