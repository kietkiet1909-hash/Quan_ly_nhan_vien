<?php
declare(strict_types=1);

namespace App\Models;

final class Dashboard
{
    public static function summary(): array
    {
        return [
            'employees' => (int) db()->query('SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL')->fetchColumn(),
            'working' => (int) db()->query("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND employment_status='working'")->fetchColumn(),
            'resigned' => (int) db()->query("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND employment_status='resigned'")->fetchColumn(),
            'departments' => (int) db()->query("SELECT COUNT(*) FROM departments WHERE status='active'")->fetchColumn(),
            'pending_leave' => (int) db()->query("SELECT COUNT(*) FROM leave_requests WHERE status='pending'")->fetchColumn(),
            'new_this_month' => (int) db()->query("SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND hire_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn(),
            'expiring_contracts' => (int) db()->query("SELECT COUNT(*) FROM contracts WHERE status='active' AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)")->fetchColumn(),
            'by_department' => db()->query(
                "SELECT COALESCE(d.name,'Chưa phân công') AS name, COUNT(e.id) AS total
                 FROM employees e LEFT JOIN departments d ON d.id=e.department_id
                 WHERE e.deleted_at IS NULL GROUP BY d.id,d.name ORDER BY total DESC LIMIT 8"
            )->fetchAll(),
        ];
    }
}
