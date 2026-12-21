<?php
declare(strict_types=1);

const ESTADOS_TURNO = ['pendiente', 'llamado', 'en_atencion', 'atendido', 'cancelado'];

const ESTADO_LABELS = [
    'pendiente'   => 'Pendiente',
    'llamado'     => 'Llamado',
    'en_atencion' => 'En atención',
    'atendido'    => 'Atendido',
    'cancelado'   => 'Cancelado',
];

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function ensure_post_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? null;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($sent)
        || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('Solicitud no autorizada. Regresa e inténtalo de nuevo.');
    }
}

function redirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

function set_flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function pull_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    if (is_array($flash) && isset($flash['message'])) {
        return $flash;
    }
    return null;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function hora(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return '';
    }
    $ts = strtotime($datetime);
    return $ts === false ? '' : date('H:i', $ts);
}

function truncate_utf8(string $value, int $maxLen): string
{
    return mb_substr($value, 0, $maxLen, 'UTF-8');
}

function input_string(array $source, string $key, int $maxLen = 255): string
{
    $val = isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : '';
    return truncate_utf8($val, $maxLen);
}

function input_id(array $source, string $key = 'id'): int
{
    $id = filter_var($source[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? 0 : $id;
}

function is_https_request(): bool
{
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && $_SERVER['HTTPS'] !== '') {
        return true;
    }
    $proto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    return $proto === 'https';
}

function client_ip(): string
{
    $forwarded = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    if ($forwarded !== '') {
        $first = trim(explode(',', $forwarded)[0]);
        if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
            return $first;
        }
    }
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : '0.0.0.0';
}

/**
 * @return array<string, string>
 */
function security_headers_list(bool $isHttps): array
{
    $headers = [
        'X-Frame-Options' => 'DENY',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        // Tailwind Play CDN & Google Fonts remain allowlisted until Phase 3 compiles assets locally.
        'Content-Security-Policy' => "default-src 'self'; script-src 'self' https://cdn.jsdelivr.net 'unsafe-eval'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
    ];

    if ($isHttps) {
        $headers['Strict-Transport-Security'] = 'max-age=63072000; includeSubDomains';
    }

    return $headers;
}

function check_rate_limit(string $bucket, int $maxHits, int $windowSeconds): bool
{
    $pdo = db();
    $stmt = $pdo->prepare(
        "INSERT INTO rate_limits (bucket, hits, window_end)
         VALUES (:bucket, 1, NOW() + make_interval(secs => :window))
         ON CONFLICT (bucket) DO UPDATE
         SET hits = CASE WHEN rate_limits.window_end <= NOW() THEN 1 ELSE rate_limits.hits + 1 END,
             window_end = CASE WHEN rate_limits.window_end <= NOW() THEN NOW() + make_interval(secs => :window2) ELSE rate_limits.window_end END
         RETURNING hits"
    );
    $stmt->bindValue(':bucket', $bucket, PDO::PARAM_STR);
    $stmt->bindValue(':window', $windowSeconds, PDO::PARAM_INT);
    $stmt->bindValue(':window2', $windowSeconds, PDO::PARAM_INT);
    $stmt->execute();
    $hits = (int) $stmt->fetchColumn();

    return $hits <= $maxHits;
}

final class ReglaNegocioException extends RuntimeException
{
}
