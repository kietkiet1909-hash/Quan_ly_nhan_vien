<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Employee;
use PDOException;

final class EmployeeController
{
    public static function index(): void
    {
        require_permission('employees.view');
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = Employee::search(trim((string) ($_GET['q'] ?? '')), trim((string) ($_GET['department'] ?? '')), $page);
        view('employees/index', [
            'title' => 'Nhân viên',
            'active' => 'employees',
            'result' => $result,
            'departments' => Employee::departments(),
            'query' => trim((string) ($_GET['q'] ?? '')),
            'selectedDepartment' => trim((string) ($_GET['department'] ?? '')),
        ]);
    }

    public static function form(): void
    {
        require_permission(isset($_GET['id']) ? 'employees.update' : 'employees.create');
        $employee = isset($_GET['id']) ? Employee::find((int) $_GET['id']) : null;
        if (isset($_GET['id']) && !$employee) {
            http_response_code(404);
            view('errors/404', ['title' => 'Không tìm thấy nhân viên']);
            return;
        }
        view('employees/form', [
            'title' => $employee ? 'Cập nhật nhân viên' : 'Thêm nhân viên',
            'active' => 'employees',
            'employee' => $employee ?? [],
            'departments' => Employee::departments(),
            'positions' => Employee::positions(),
        ]);
    }

    public static function save(): void
    {
        verify_csrf();
        $id = (int) ($_POST['id'] ?? 0) ?: null;
        require_permission($id ? 'employees.update' : 'employees.create');
        $input = $_POST;
        $errors = [];
        foreach (['employee_code' => 'Mã nhân viên', 'full_name' => 'Họ và tên', 'email' => 'Email', 'hire_date' => 'Ngày vào làm'] as $field => $label) {
            if (trim((string) ($input[$field] ?? '')) === '') {
                $errors[] = "$label là bắt buộc.";
            }
        }
        if (!filter_var($input['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email không hợp lệ.';
        }
        foreach (['hire_date' => 'Ngày vào làm', 'birth_date' => 'Ngày sinh'] as $field => $label) {
            $date = trim((string) ($input[$field] ?? ''));
            if ($date !== '') {
                $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                    $errors[] = "$label không hợp lệ.";
                }
            }
        }
        if (!empty($input['birth_date']) && $input['birth_date'] > date('Y-m-d')) {
            $errors[] = 'Ngày sinh không thể ở tương lai.';
        }
        if (!in_array($input['employment_status'] ?? 'working', ['working','on_leave','resigned'], true)) {
            $errors[] = 'Trạng thái làm việc không hợp lệ.';
        }
        foreach (['department_id' => 'departments', 'position_id' => 'positions'] as $field => $table) {
            $value = trim((string) ($input[$field] ?? ''));
            if ($value !== '') {
                if (!ctype_digit($value)) {
                    $errors[] = 'Phòng ban hoặc chức vụ không hợp lệ.';
                    continue;
                }
                $exists = db()->prepare("SELECT 1 FROM $table WHERE id=? AND status='active'");
                $exists->execute([(int) $value]);
                if (!$exists->fetchColumn()) {
                    $errors[] = 'Phòng ban hoặc chức vụ không còn hoạt động.';
                }
            }
        }
        if ($errors) {
            $_SESSION['_old'] = $input;
            flash('error', implode(' ', $errors));
            redirect('employees/form' . ($id ? '?id=' . $id : ''));
        }
        try {
            $savedId = Employee::save($input, $id);
            audit($id ? 'employee.updated' : 'employee.created', 'employee', $savedId);
            flash('success', $id ? 'Đã cập nhật hồ sơ nhân viên.' : 'Đã thêm nhân viên mới.');
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                $_SESSION['_old'] = $input;
                flash('error', 'Mã nhân viên hoặc email đã được sử dụng.');
                redirect('employees/form' . ($id ? '?id=' . $id : ''));
            }
            throw $exception;
        }
        redirect('employees');
    }

    public static function archive(): void
    {
        verify_csrf();
        require_permission('employees.delete');
        $id = (int) ($_POST['id'] ?? 0);
        if (!Employee::find($id)) {
            http_response_code(404);
            redirect('employees');
        }
        Employee::archive($id);
        audit('employee.archived', 'employee', $id);
        flash('success', 'Đã lưu trữ hồ sơ nhân viên.');
        redirect('employees');
    }

    public static function export(): void
    {
        require_permission('reports.export');
        $where = ['e.deleted_at IS NULL'];
        $params = [];
        $search = trim((string) ($_GET['q'] ?? ''));
        $department = trim((string) ($_GET['department'] ?? ''));
        if ($search !== '') {
            $where[] = '(e.full_name LIKE ? OR e.employee_code LIKE ? OR e.email LIKE ?)';
            array_push($params, "%$search%", "%$search%", "%$search%");
        }
        if ($department !== '' && ctype_digit($department)) {
            $where[] = 'e.department_id=?';
            $params[] = (int) $department;
        }
        $stmt = db()->prepare(
            'SELECT e.employee_code,e.full_name,e.email,e.phone,d.name AS department,p.name AS position,
                    e.hire_date,e.employment_status
             FROM employees e LEFT JOIN departments d ON d.id=e.department_id
             LEFT JOIN positions p ON p.id=e.position_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY e.full_name'
        );
        $stmt->execute($params);
        audit('employees.exported', 'employee');
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="peopledesk-employees-' . date('Ymd') . '.csv"');
        $output = fopen('php://output', 'wb');
        if ($output === false) {
            throw new \RuntimeException('Không thể tạo tệp CSV.');
        }
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Mã nhân viên','Họ và tên','Email','Điện thoại','Phòng ban','Chức vụ','Ngày vào làm','Trạng thái'], ',', '"', '\\');
        while ($row = $stmt->fetch()) {
            $values = array_values($row);
            foreach ($values as &$value) {
                $value = (string) ($value ?? '');
                if (preg_match('/^[\s]*[=+\-@]/u', $value)) {
                    $value = "'" . $value;
                }
            }
            unset($value);
            fputcsv($output, $values, ',', '"', '\\');
        }
        fclose($output);
    }
}
