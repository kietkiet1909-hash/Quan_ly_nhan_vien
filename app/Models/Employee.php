<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Employee
{
    public static function search(string $search, string $department, int $page): array
    {
        $limit = (int) app_config('page_size');
        $where = ['e.deleted_at IS NULL'];
        $params = [];
        if ($search !== '') {
            $where[] = '(e.full_name LIKE ? OR e.employee_code LIKE ? OR e.email LIKE ?)';
            array_push($params, "%$search%", "%$search%", "%$search%");
        }
        if ($department !== '') {
            $where[] = 'e.department_id = ?';
            $params[] = $department;
        }
        $condition = implode(' AND ', $where);
        $count = db()->prepare("SELECT COUNT(*) FROM employees e WHERE $condition");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $offset = max(0, $page - 1) * $limit;
        $stmt = db()->prepare(
            "SELECT e.*, d.name AS department_name, p.name AS position_name
             FROM employees e LEFT JOIN departments d ON d.id=e.department_id
             LEFT JOIN positions p ON p.id=e.position_id
             WHERE $condition ORDER BY e.id DESC LIMIT $limit OFFSET $offset"
        );
        $stmt->execute($params);
        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => max(1, (int) ceil($total / $limit))];
    }

    public static function find(int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM employees WHERE id=? AND deleted_at IS NULL');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function departments(): array
    {
        return db()->query("SELECT id,name FROM departments WHERE status='active' ORDER BY name")->fetchAll();
    }

    public static function positions(): array
    {
        return db()->query("SELECT id,name FROM positions WHERE status='active' ORDER BY name")->fetchAll();
    }

    public static function save(array $input, ?int $id = null): int
    {
        $fields = [
            'employee_code','full_name','birth_date','gender','phone','email','address','identity_number',
            'department_id','position_id','hire_date','contract_type','employment_status',
            'manager_employee_id','emergency_contact_name','emergency_contact_phone','notes',
        ];
        $values = [];
        foreach ($fields as $field) {
            $value = trim((string) ($input[$field] ?? ''));
            $values[] = $value === '' ? null : $value;
        }
        if ($id === null) {
            $columns = implode(',', $fields);
            $placeholders = implode(',', array_fill(0, count($fields), '?'));
            $stmt = db()->prepare("INSERT INTO employees ($columns) VALUES ($placeholders)");
            $stmt->execute($values);
            return (int) db()->lastInsertId();
        }
        $assignments = implode(',', array_map(static fn(string $field): string => "$field=?", $fields));
        $values[] = $id;
        $stmt = db()->prepare("UPDATE employees SET $assignments WHERE id=? AND deleted_at IS NULL");
        $stmt->execute($values);
        return $id;
    }

    public static function archive(int $id): void
    {
        $stmt = db()->prepare("UPDATE employees SET deleted_at=NOW() WHERE id=? AND deleted_at IS NULL");
        $stmt->execute([$id]);
    }
}
