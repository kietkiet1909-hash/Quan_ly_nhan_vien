<?php
declare(strict_types=1);

namespace App\Controllers;

final class AuthController
{
    public static function form(): void
    {
        if (current_user()) {
            redirect('');
        }
        $title = 'Đăng nhập';
        ob_start();
        require ROOT_PATH . '/resources/views/auth/login.php';
        $content = ob_get_clean();
        require ROOT_PATH . '/resources/views/layouts/guest.php';
    }

    public static function login(): void
    {
        verify_csrf();
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $stmt = db()->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE) AND (identity_key=? OR ip_address=?)'
        );
        $stmt->execute([$email, $ip]);
        if ((int) $stmt->fetchColumn() >= 10) {
            flash('error', 'Bạn đã thử đăng nhập quá nhiều lần. Vui lòng chờ 15 phút.');
            redirect('login');
        }

        $stmt = db()->prepare(
            'SELECT u.id,u.name,u.email,u.password_hash,u.status,u.must_change_password,r.name AS role
             FROM users u JOIN user_roles ur ON ur.user_id=u.id
             JOIN roles r ON r.id=ur.role_id WHERE u.email=? ORDER BY r.id LIMIT 1'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || $user['status'] !== 'active' || !password_verify($password, $user['password_hash'])) {
            $attempt = db()->prepare('INSERT INTO login_attempts (identity_key,ip_address,attempted_at) VALUES (?,?,NOW())');
            $attempt->execute([$email, $ip]);
            flash('error', 'Email hoặc mật khẩu không chính xác, hoặc tài khoản đã bị khóa.');
            redirect('login');
        }

        db()->prepare('DELETE FROM login_attempts WHERE identity_key=? OR ip_address=?')->execute([$email, $ip]);
        session_regenerate_id(true);
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'must_change_password' => (bool) $user['must_change_password'],
        ];
        db()->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$user['id']]);
        audit('auth.login', 'user', (int) $user['id']);
        redirect($user['must_change_password'] ? 'password/change' : '');
    }

    public static function passwordForm(): void
    {
        require_auth();
        $title = 'Đổi mật khẩu';
        ob_start();
        require ROOT_PATH . '/resources/views/auth/password.php';
        $content = ob_get_clean();
        require ROOT_PATH . '/resources/views/layouts/guest.php';
    }

    public static function passwordUpdate(): void
    {
        verify_csrf();
        require_auth();
        $current = (string) ($_POST['current_password'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        if (strlen($password) < 12 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            flash('error', 'Mật khẩu mới cần ít nhất 12 ký tự, gồm chữ cái và chữ số.');
            redirect('password/change');
        }
        $stmt = db()->prepare('SELECT password_hash FROM users WHERE id=?');
        $stmt->execute([current_user()['id']]);
        $hash = $stmt->fetchColumn();
        if (!$hash || !password_verify($current, $hash)) {
            flash('error', 'Mật khẩu hiện tại không chính xác.');
            redirect('password/change');
        }
        db()->prepare('UPDATE users SET password_hash=?,must_change_password=0 WHERE id=?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), current_user()['id']]);
        $_SESSION['user']['must_change_password'] = false;
        audit('auth.password_changed', 'user', (int) current_user()['id']);
        flash('success', 'Mật khẩu đã được cập nhật.');
        redirect('');
    }

    public static function logout(): void
    {
        verify_csrf();
        if (current_user()) {
            audit('auth.logout', 'user', (int) current_user()['id']);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], $params['httponly']);
        }
        session_destroy();
        redirect('login');
    }
}
