<?php
declare(strict_types=1);

use App\Core\Database;

function app_config(string $key): mixed
{
    static $config;
    $config ??= require ROOT_PATH . '/config/app.php';
    return $config[$key] ?? null;
}

function db(): PDO
{
    return Database::connection();
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money_vnd(mixed $amount): string
{
    return number_format((float) $amount, 0, ',', '.') . ' ₫';
}

function url(string $path = ''): string
{
    $base = rtrim((string) app_config('url'), '/');
    return $base . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function view(string $name, array $data = []): void
{
    extract($data, EXTR_SKIP);
    $file = ROOT_PATH . '/resources/views/' . $name . '.php';
    if (!is_file($file)) {
        throw new RuntimeException('Không tìm thấy giao diện: ' . $name);
    }
    require $file;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Phiên biểu mẫu đã hết hạn. Vui lòng tải lại trang và thử lại.');
    }
}

function flash(string $key, ?string $value = null): ?string
{
    if ($value !== null) {
        $_SESSION['_flash'][$key] = $value;
        return null;
    }
    $message = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $message;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_auth(): void
{
    if (current_user() === null) {
        redirect('login');
    }
    $stmt = db()->prepare("SELECT status FROM users WHERE id=?");
    $stmt->execute([current_user()['id']]);
    if ($stmt->fetchColumn() !== 'active') {
        $_SESSION = [];
        session_destroy();
        redirect('login');
    }
    if (!empty(current_user()['must_change_password'])) {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if (!str_ends_with($path, '/password/change')) {
            redirect('password/change');
        }
    }
}

function can(string $permission): bool
{
    static $cache = [];
    if (!current_user()) {
        return false;
    }
    if (in_array(current_user()['role'] ?? '', ['Super Admin', 'Admin'], true)) {
        return true;
    }
    $cacheKey = (int) current_user()['id'] . ':' . $permission;
    if (!array_key_exists($cacheKey, $cache)) {
        $stmt = db()->prepare(
            'SELECT 1 FROM user_roles ur
             JOIN role_permissions rp ON rp.role_id=ur.role_id
             JOIN permissions p ON p.id=rp.permission_id
             WHERE ur.user_id=? AND p.permission_key=? LIMIT 1'
        );
        $stmt->execute([current_user()['id'], $permission]);
        $cache[$cacheKey] = (bool) $stmt->fetchColumn();
    }
    return $cache[$cacheKey];
}

function require_permission(string $permission): void
{
    require_auth();
    if (!can($permission)) {
        http_response_code(403);
        view('errors/403', ['title' => 'Không đủ quyền truy cập']);
        exit;
    }
}

function audit(string $action, ?string $entityType = null, ?int $entityId = null, array $details = []): void
{
    $stmt = db()->prepare(
        'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, ip_address, details)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        current_user()['id'] ?? null,
        $action,
        $entityType,
        $entityId,
        $_SERVER['REMOTE_ADDR'] ?? null,
        json_encode($details, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
    ]);
}
