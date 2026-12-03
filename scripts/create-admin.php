<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Chỉ chạy công cụ này từ dòng lệnh.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

fwrite(STDOUT, "PeopleDesk - tạo tài khoản quản trị Super Admin\n");
fwrite(STDOUT, "Tên hiển thị: ");
$name = trim((string) fgets(STDIN));
fwrite(STDOUT, "Email: ");
$email = strtolower(trim((string) fgets(STDIN)));
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Tên hoặc email không hợp lệ.\n");
    exit(1);
}

fwrite(STDOUT, "Mật khẩu mới (tối thiểu 12 ký tự, gồm chữ và số): ");
if (PHP_OS_FAMILY === 'Windows') {
    $command = '$s=Read-Host -Prompt "Mật khẩu" -AsSecureString; $p=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($s); try {[Runtime.InteropServices.Marshal]::PtrToStringBSTR($p)} finally {[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($p)}';
    $process = proc_open(['powershell.exe', '-NoProfile', '-Command', $command], [
        0 => STDIN,
        1 => ['pipe', 'w'],
        2 => STDERR,
    ], $pipes);
    if (!is_resource($process)) {
        fwrite(STDERR, "Không thể mở dấu nhắc mật khẩu an toàn.\n");
        exit(1);
    }
    $password = trim((string) stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0) {
        fwrite(STDERR, "Không thể đọc mật khẩu.\n");
        exit(1);
    }
} else {
    $stty = shell_exec('stty -g 2>/dev/null');
    if (!is_string($stty) || trim($stty) === '') {
        fwrite(STDERR, "Không thể bật nhập mật khẩu ẩn trên terminal này.\n");
        exit(1);
    }
    shell_exec('stty -echo');
    $password = trim((string) fgets(STDIN));
    shell_exec('stty ' . escapeshellarg(trim($stty)));
    fwrite(STDOUT, PHP_EOL);
}
if (strlen($password) < 12 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
    fwrite(STDERR, "Mật khẩu chưa đạt yêu cầu.\n");
    exit(1);
}

$pdo = db();
$pdo->beginTransaction();
try {
    $check = $pdo->prepare('SELECT id FROM users WHERE email=?');
    $check->execute([$email]);
    if ($check->fetchColumn()) {
        throw new RuntimeException('Địa chỉ email đã tồn tại.');
    }
    $insert = $pdo->prepare('INSERT INTO users (name,email,password_hash,must_change_password) VALUES (?,?,?,1)');
    $insert->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();
    $role = $pdo->query("SELECT id FROM roles WHERE name='Super Admin'")->fetchColumn();
    if (!$role) {
        throw new RuntimeException('Không tìm thấy role Super Admin. Hãy import database/database.sql trước.');
    }
    $assign = $pdo->prepare('INSERT INTO user_roles (user_id,role_id) VALUES (?,?)');
    $assign->execute([$userId, $role]);
    $pdo->commit();
    fwrite(STDOUT, "Đã tạo tài khoản quản trị. Hãy đăng nhập và đổi mật khẩu ở lần đầu.\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Không thể tạo tài khoản: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
