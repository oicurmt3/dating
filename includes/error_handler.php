<?php
declare(strict_types=1);

function app_log_dir(): string
{
    if (defined('LOG_DIR') && LOG_DIR !== '') {
        return rtrim((string) LOG_DIR, '/\\');
    }

    return dirname(__DIR__) . '/logs';
}

function app_log_path(): string
{
    return app_log_dir() . '/app.log';
}

function app_log_error(string $message, array $context = []): void
{
    $dir = app_log_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $htaccess = $dir . '/.htaccess';
    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, "Require all denied\n");
    }

    $entry = [
        'time' => date('c'),
        'message' => $message,
        'context' => $context,
    ];

    if (php_sapi_name() !== 'cli') {
        $entry['uri'] = $_SERVER['REQUEST_URI'] ?? '';
        $entry['method'] = $_SERVER['REQUEST_METHOD'] ?? '';
    }

    @file_put_contents(
        app_log_path(),
        json_encode($entry, JSON_UNESCAPED_UNICODE) . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );
}

function app_wants_json_response(): bool
{
    if (php_sapi_name() === 'cli') {
        return false;
    }

    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    if (str_contains($accept, 'application/json')) {
        return true;
    }

    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    return in_array($script, ['nearest_suburb.php', 'reveal_username.php', 'member_profile_expand.php', 'profile_match_summary.php'], true)
        || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/');
}

function app_error_page_html(int $code = 500): string
{
    $home = defined('APP_PATH') ? (string) APP_PATH : '';
    $homeEsc = htmlspecialchars($home . '/', ENT_QUOTES, 'UTF-8');
    $css = $home . '/assets/style.css';
    if (defined('ASSET_VERSION')) {
        $css .= '?v=' . rawurlencode((string) ASSET_VERSION);
    }
    $cssEsc = htmlspecialchars($css, ENT_QUOTES, 'UTF-8');
    $title = $code >= 500 ? 'Something went wrong' : 'Request error';
    $message = $code >= 500
        ? 'We could not complete your request. Please try again in a moment.'
        : 'We could not complete your request.';

    return '<!DOCTYPE html>'
        . '<html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . $title . ' — Sandgroper Date</title>'
        . '<link rel="stylesheet" href="' . $cssEsc . '">'
        . '</head><body><main class="container main-content"><div class="card">'
        . '<h1>' . $title . '</h1>'
        . '<p class="muted">' . $message . '</p>'
        . '<p><a href="' . $homeEsc . '">Return to Sandgroper Date</a></p>'
        . '</div></main></body></html>';
}

function app_render_error_page(int $code = 500): void
{
    if (app_wants_json_response()) {
        if (!headers_sent()) {
            http_response_code($code);
            header('Content-Type: application/json');
        }
        echo json_encode(['error' => 'server_error', 'message' => 'Something went wrong. Please try again later.']);
        return;
    }

    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: text/html; charset=UTF-8');
    }

    echo app_error_page_html($code);
}

function app_handle_exception(Throwable $e): void
{
    app_log_error($e->getMessage(), [
        'type' => $e::class,
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString(),
    ]);
    app_render_error_page(500);
    exit(1);
}

function app_handle_error(int $severity, string $message, string $file, int $line): bool
{
    if (!(error_reporting() & $severity)) {
        return false;
    }

    $fatalish = E_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR | E_USER_ERROR;
    if ($severity & $fatalish) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }

    app_log_error($message, [
        'type' => 'php',
        'severity' => $severity,
        'file' => $file,
        'line' => $line,
    ]);

    return true;
}

function app_handle_shutdown(): void
{
    $err = error_get_last();
    if ($err === null) {
        return;
    }

    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
    if (!in_array($err['type'], $fatalTypes, true)) {
        return;
    }

    app_log_error('Fatal shutdown: ' . $err['message'], [
        'type' => $err['type'],
        'file' => $err['file'],
        'line' => $err['line'],
    ]);

    if (app_wants_json_response()) {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json');
        }
        echo json_encode(['error' => 'server_error', 'message' => 'Something went wrong. Please try again later.']);
        return;
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }

    echo app_error_page_html(500);
}

function app_register_error_handlers(): void
{
    set_exception_handler('app_handle_exception');
    set_error_handler('app_handle_error');
    register_shutdown_function('app_handle_shutdown');
}
