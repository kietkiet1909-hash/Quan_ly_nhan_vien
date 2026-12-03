<?php
declare(strict_types=1);

namespace App\Controllers;

use PDOException;

final class CatalogController
{
    public static function index(string $type): void
    {
        self::authorize($type);
        $table = self::table($type);
        $stmt = db()->query(
            "SELECT c.*, " . ($type === 'departments'
                ? '(SELECT COUNT(*) FROM employees e WHERE e.department_id=c.id AND e.deleted_at IS NULL)'
                : '(SELECT COUNT(*) FROM employees e WHERE e.position_id=c.id AND e.deleted_at IS NULL)') . " AS employee_count
             FROM $table c ORDER BY c.name"
        );
        view('catalog/index', [
            'title' => $type === 'departments' ? 'Phòng ban' : 'Chức vụ',
            'active' => $type,
            'type' => $type,
            'rows' => $stmt->fetchAll(),
        ]);
    }

    public static function form(string $type): void
    {
        self::authorize($type);
        $row = null;
        if (isset($_GET['id'])) {
            $stmt = db()->prepare('SELECT * FROM ' . self::table($type) . ' WHERE id=?');
            $stmt->execute([(int) $_GET['id']]);
            $row = $stmt->fetch();
            if (!$row) {
                http_response_code(404);
                view('errors/404', ['title' => 'Không tìm thấy dữ liệu']);
                return;
            }
        }
        view('catalog/form', [
            'title' => $row ? 'Cập nhật' : 'Thêm mới',
            'active' => $type,
            'type' => $type,
            'row' => $row ?: [],
        ]);
    }

    public static function save(string $type): void
    {
        verify_csrf();
        self::authorize($type);
        $table = self::table($type);
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            flash('error', 'Tên không được để trống.');
            redirect("$type/form" . ($id ? '?id=' . $id : ''));
        }
        $description = trim((string) ($_POST['description'] ?? ''));
        $status = in_array($_POST['status'] ?? '', ['active','inactive'], true) ? $_POST['status'] : 'active';
        try {
            if ($id) {
                $stmt = db()->prepare("UPDATE $table SET name=?,description=?,status=? WHERE id=?");
                $stmt->execute([$name, $description ?: null, $status, $id]);
            } else {
                $stmt = db()->prepare("INSERT INTO $table (name,description,status) VALUES (?,?,?)");
                $stmt->execute([$name, $description ?: null, $status]);
                $id = (int) db()->lastInsertId();
            }
            audit($type . ($id ? '.saved' : '.created'), $type, $id);
            flash('success', 'Đã lưu dữ liệu.');
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                flash('error', 'Tên này đã tồn tại.');
                redirect("$type/form" . ($id ? '?id=' . $id : ''));
            }
            throw $exception;
        }
        redirect($type);
    }

    private static function authorize(string $type): void
    {
        if (!in_array($type, ['departments','positions'], true)) {
            throw new \InvalidArgumentException('Catalog không hợp lệ.');
        }
        require_permission($type === 'departments' ? 'departments.manage' : 'positions.manage');
    }

    private static function table(string $type): string
    {
        self::authorizeType($type);
        return $type;
    }

    private static function authorizeType(string $type): void
    {
        if (!in_array($type, ['departments','positions'], true)) {
            throw new \InvalidArgumentException('Catalog không hợp lệ.');
        }
    }
}
