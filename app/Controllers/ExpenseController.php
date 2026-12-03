<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Expense;
use PDOException;

final class ExpenseController
{
    public static function index(): void
    {
        require_permission(self::viewPermission());
        $period = self::period($_GET['period'] ?? date('Y-m'));
        $dashboard = Expense::dashboard($period);
        $filters = [
            'period' => $period,
            'q' => trim((string) ($_GET['q'] ?? '')),
            'department' => trim((string) ($_GET['department'] ?? '')),
            'category' => trim((string) ($_GET['category'] ?? '')),
            'status' => trim((string) ($_GET['status'] ?? '')),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $listing = Expense::listing($filters, $page);
        $budgets = Expense::budgetRows((int) substr($period, 0, 4), (int) substr($period, 5, 2));
        view('expenses/index', [
            'title' => 'Chi phí nhân sự',
            'active' => 'expenses',
            'dashboard' => $dashboard,
            'filters' => $filters,
            'listing' => $listing,
            'categories' => Expense::categories(),
            'departments' => Expense::departments(),
            'budgets' => $budgets,
            'page' => $page,
            'canCreate' => can('expenses.create') || can('expenses.create_self'),
        ]);
    }

    public static function form(): void
    {
        require_permission(self::createPermission());
        $expense = null;
        if (isset($_GET['id'])) {
            $expense = Expense::find((int) $_GET['id']);
            if (!$expense || $expense['status'] !== 'pending_manager'
                || ((int) $expense['proposed_by'] !== (int) current_user()['id'] && !can('expenses.create'))) {
                http_response_code(404);
                view('errors/404', ['title' => 'Không tìm thấy đề xuất']);
                return;
            }
        }
        view('expenses/form', [
            'title' => $expense ? 'Sửa đề xuất chi phí' : 'Tạo đề xuất chi phí',
            'active' => 'expenses',
            'expense' => $expense ?? [],
            'categories' => Expense::categories(),
            'employees' => Expense::employees(),
        ]);
    }

    public static function save(): void
    {
        verify_csrf();
        require_permission(self::createPermission());
        $id = (int) ($_POST['id'] ?? 0) ?: null;
        $input = [
            'employee_id' => trim((string) ($_POST['employee_id'] ?? '')),
            'category_id' => trim((string) ($_POST['category_id'] ?? '')),
            'expense_date' => trim((string) ($_POST['expense_date'] ?? '')),
            'amount' => trim((string) ($_POST['amount'] ?? '')),
            'description' => trim((string) ($_POST['description'] ?? '')),
            'vendor' => trim((string) ($_POST['vendor'] ?? '')),
        ];
        $errors = [];
        if (!ctype_digit($input['employee_id']) || !ctype_digit($input['category_id'])) {
            $errors[] = 'Vui lòng chọn nhân viên và loại chi phí hợp lệ.';
        }
        $amount = filter_var($input['amount'], FILTER_VALIDATE_FLOAT);
        if ($amount === false || $amount <= 0 || $amount > 999999999999.99) {
            $errors[] = 'Số tiền phải lớn hơn 0 và hợp lệ.';
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $input['expense_date']);
        if (!$date || $date->format('Y-m-d') !== $input['expense_date']) {
            $errors[] = 'Ngày phát sinh không hợp lệ.';
        }
        if ($input['description'] === '' || mb_strlen($input['description']) > 500) {
            $errors[] = 'Nội dung chi phí là bắt buộc và tối đa 500 ký tự.';
        }
        if (mb_strlen($input['vendor']) > 190) {
            $errors[] = 'Tên nhà cung cấp tối đa 190 ký tự.';
        }
        $employeeRows = Expense::employees();
        $employeeIds = array_map(static fn(array $employee): int => (int) $employee['id'], $employeeRows);
        if (ctype_digit($input['employee_id']) && !in_array((int) $input['employee_id'], $employeeIds, true)) {
            $errors[] = 'Bạn không có quyền tạo đề xuất cho nhân viên đã chọn.';
        }
        $categoryIds = array_map(static fn(array $category): int => (int) $category['id'], Expense::categories());
        if (ctype_digit($input['category_id']) && !in_array((int) $input['category_id'], $categoryIds, true)) {
            $errors[] = 'Loại chi phí không hợp lệ.';
        }
        $existing = null;
        if ($id !== null) {
            $existing = Expense::find($id);
            if (!$existing || $existing['status'] !== 'pending_manager'
                || ((int) $existing['proposed_by'] !== (int) current_user()['id'] && !can('expenses.create'))) {
                http_response_code(403);
                view('errors/403', ['title' => 'Không thể sửa đề xuất']);
                return;
            }
        }
        if ($errors) {
            $_SESSION['_old'] = $input;
            flash('error', implode(' ', $errors));
            redirect('expenses/form' . ($id ? '?id=' . $id : ''));
        }

        $employee = $employeeRows[array_search((int) $input['employee_id'], $employeeIds, true)];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($id === null) {
                $code = 'EXP-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                $stmt = $pdo->prepare(
                    "INSERT INTO employee_expenses
                        (transaction_code,employee_id,department_id,category_id,expense_date,amount,description,vendor,proposed_by,status)
                     VALUES (?,?,?,?,?,?,?,?,?,'pending_manager')"
                );
                $stmt->execute([
                    $code, (int) $employee['id'], $employee['department_id'], (int) $input['category_id'],
                    $input['expense_date'], $amount, $input['description'], $input['vendor'] ?: null,
                    current_user()['id'],
                ]);
                $id = (int) $pdo->lastInsertId();
                self::log($id, 'submission', 'submitted', null, 'pending_manager', 'Gửi đề xuất chi phí.');
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE employee_expenses SET employee_id=?,department_id=?,category_id=?,expense_date=?,
                     amount=?,description=?,vendor=? WHERE id=? AND status=\'pending_manager\''
                );
                $stmt->execute([
                    (int) $employee['id'], $employee['department_id'], (int) $input['category_id'],
                    $input['expense_date'], $amount, $input['description'], $input['vendor'] ?: null, $id,
                ]);
                self::log($id, 'submission', 'updated', 'pending_manager', 'pending_manager', 'Cập nhật đề xuất.');
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof PDOException && (string) $exception->getCode() === '23000') {
                flash('error', 'Không thể lưu do dữ liệu nhân viên hoặc danh mục đã thay đổi.');
                redirect('expenses/form' . ($id ? '?id=' . $id : ''));
            }
            throw $exception;
        }
        audit($existing ? 'expense.updated' : 'expense.submitted', 'employee_expense', $id);
        flash('success', $existing ? 'Đã cập nhật đề xuất chi phí.' : 'Đã gửi đề xuất, đang chờ trưởng phòng duyệt.');
        redirect('expenses');
    }

    public static function remove(): void
    {
        verify_csrf();
        require_permission(self::createPermission());
        $id = (int) ($_POST['id'] ?? 0);
        $expense = Expense::find($id);
        if (!$expense || $expense['status'] !== 'pending_manager'
            || ((int) $expense['proposed_by'] !== (int) current_user()['id'] && !can('expenses.create'))) {
            http_response_code(403);
            view('errors/403', ['title' => 'Không thể thu hồi đề xuất']);
            return;
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE employee_expenses SET status='rejected' WHERE id=?")->execute([$id]);
            self::log($id, 'submission', 'deleted', 'pending_manager', 'rejected', 'Người đề xuất thu hồi hồ sơ chờ duyệt.');
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        audit('expense.withdrawn', 'employee_expense', $id);
        flash('success', 'Đã thu hồi đề xuất; lịch sử được lưu để đối soát.');
        redirect('expenses');
    }

    public static function approvals(): void
    {
        require_auth();
        $permissions = ['expenses.approve_manager','expenses.approve_accounting','expenses.approve_executive'];
        $allowed = false;
        foreach ($permissions as $permission) {
            $allowed = $allowed || can($permission);
        }
        if (!$allowed) {
            require_permission('expenses.view');
        }
        $filters = ['period' => '', 'q' => '', 'department' => '', 'category' => '', 'status' => ''];
        $listing = Expense::listing($filters, max(1, (int) ($_GET['page'] ?? 1)), 20, true);
        view('expenses/approvals', [
            'title' => 'Phê duyệt chi phí',
            'active' => 'approvals',
            'listing' => $listing,
            'page' => max(1, (int) ($_GET['page'] ?? 1)),
        ]);
    }

    public static function decide(): void
    {
        verify_csrf();
        require_auth();
        $id = (int) ($_POST['id'] ?? 0);
        $decision = (string) ($_POST['decision'] ?? '');
        $comment = trim((string) ($_POST['comment'] ?? ''));
        if (mb_strlen($comment) > 500 || !in_array($decision, ['approve','reject'], true)) {
            flash('error', 'Thao tác hoặc ghi chú không hợp lệ.');
            redirect('approvals');
        }
        if ($decision === 'reject' && $comment === '') {
            flash('error', 'Cần nhập lý do từ chối.');
            redirect('approvals');
        }
        $expense = Expense::find($id);
        if (!$expense) {
            http_response_code(404);
            view('errors/404', ['title' => 'Không tìm thấy giao dịch']);
            return;
        }
        if ((int) $expense['proposed_by'] === (int) current_user()['id']) {
            http_response_code(403);
            view('errors/403', ['title' => 'Không thể tự duyệt đề xuất']);
            return;
        }
        $stage = match ($expense['status']) {
            'pending_manager' => 'manager',
            'pending_accounting' => 'accounting',
            'pending_executive' => 'executive',
            default => null,
        };
        $permission = match ($stage) {
            'manager' => 'expenses.approve_manager',
            'accounting' => 'expenses.approve_accounting',
            'executive' => 'expenses.approve_executive',
            default => null,
        };
        if ($permission === null || !can($permission)) {
            http_response_code(403);
            view('errors/403', ['title' => 'Không có quyền phê duyệt bước này']);
            return;
        }
        if ($stage === 'manager' && !in_array('expenses.view', self::effectiveGlobalPermissions(), true)) {
            $managed = Expense::managedDepartmentIds((int) current_user()['id']);
            if (!in_array((int) $expense['department_id'], $managed, true)) {
                http_response_code(403);
                view('errors/403', ['title' => 'Đề xuất không thuộc phòng ban của bạn']);
                return;
            }
        }
        $newStatus = 'rejected';
        if ($decision === 'approve') {
            $newStatus = match ($stage) {
                'manager' => 'pending_accounting',
                'accounting' => ((float) $expense['amount'] >= self::executiveThreshold())
                    ? 'pending_executive' : 'approved',
                'executive' => 'approved',
            };
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'UPDATE employee_expenses SET status=?,reviewed_by=? WHERE id=? AND status=?'
            );
            $stmt->execute([$newStatus, current_user()['id'], $id, $expense['status']]);
            if ($stmt->rowCount() !== 1) {
                throw new \RuntimeException('Giao dịch đã được cập nhật bởi người khác. Hãy tải lại danh sách.');
            }
            self::log(
                $id,
                $stage,
                $decision === 'approve' ? 'approved' : 'rejected',
                $expense['status'],
                $newStatus,
                $comment ?: null
            );
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        audit('expense.' . $stage . '.' . $decision, 'employee_expense', $id, ['status' => $newStatus]);
        flash('success', $decision === 'approve' ? 'Đã duyệt bước này.' : 'Đã từ chối đề xuất.');
        redirect('approvals');
    }

    public static function markPaid(): void
    {
        verify_csrf();
        require_permission('expenses.pay');
        $id = (int) ($_POST['id'] ?? 0);
        $reference = trim((string) ($_POST['payment_reference'] ?? ''));
        if (mb_strlen($reference) > 120) {
            flash('error', 'Mã tham chiếu thanh toán tối đa 120 ký tự.');
            redirect('expenses');
        }
        $expense = Expense::find($id);
        if (!$expense || $expense['status'] !== 'approved') {
            flash('error', 'Chỉ giao dịch đã duyệt mới có thể xác nhận thanh toán.');
            redirect('expenses');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "UPDATE employee_expenses SET status='paid',paid_by=?,paid_at=NOW(),payment_reference=?
                 WHERE id=? AND status='approved'"
            );
            $stmt->execute([current_user()['id'], $reference ?: null, $id]);
            if ($stmt->rowCount() !== 1) {
                throw new \RuntimeException('Trạng thái giao dịch đã thay đổi. Hãy tải lại trang.');
            }
            self::log($id, 'payment', 'paid', 'approved', 'paid', $reference ?: 'Đã xác nhận thanh toán.');
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        audit('expense.paid', 'employee_expense', $id);
        flash('success', 'Đã ghi nhận thanh toán.');
        redirect('expenses');
    }

    public static function budgets(): void
    {
        require_permission('expenses.budgets_view');
        $yearInput = $_GET['year'] ?? date('Y');
        $monthInput = $_GET['month'] ?? date('n');
        if (is_string($monthInput) && preg_match('/^(\d{4})-(\d{2})$/', $monthInput, $matched)) {
            $yearInput = $yearInput ?? $matched[1];
            $monthInput = $matched[2];
        }
        $year = self::year($yearInput);
        $month = self::monthNumber($monthInput);
        view('expenses/budgets', [
            'title' => 'Ngân sách nhân sự',
            'active' => 'budgets',
            'year' => $year,
            'month' => $month,
            'rows' => Expense::budgetRows($year, $month),
            'departments' => Expense::departments(),
            'canManage' => can('expenses.budgets_manage'),
        ]);
    }

    public static function saveBudget(): void
    {
        verify_csrf();
        require_permission('expenses.budgets_manage');
        $periodType = (string) ($_POST['period_type'] ?? 'monthly');
        $month = (string) ($_POST['period_month'] ?? date('n'));
        $department = trim((string) ($_POST['department_id'] ?? ''));
        $amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $year = filter_var($_POST['period_year'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($periodType, ['monthly','annual'], true)
            || ($periodType === 'monthly' && (!ctype_digit($month) || (int) $month < 1 || (int) $month > 12))
            || !is_int($year) || $year < 2020 || $year > 2100
            || $amount === false || $amount <= 0
            || ($department !== '' && !ctype_digit($department))) {
            flash('error', 'Thông tin ngân sách không hợp lệ.');
            redirect('budgets');
        }
        $deptId = $department === '' ? null : (int) $department;
        if ($deptId !== null) {
            $stmt = db()->prepare("SELECT 1 FROM departments WHERE id=? AND status='active'");
            $stmt->execute([$deptId]);
            if (!$stmt->fetchColumn()) {
                flash('error', 'Phòng ban không hợp lệ.');
                redirect('budgets');
            }
        }
        Expense::setBudget([
            'department_id' => $deptId,
            'period_type' => $periodType,
            'period_month' => $periodType === 'monthly' ? (int) $month : 0,
            'period_year' => $year,
            'amount' => $amount,
            'notes' => trim((string) ($_POST['notes'] ?? '')) ?: null,
        ]);
        audit('expense.budget.updated', 'expense_budget', null, ['year' => $year, 'period' => $periodType]);
        flash('success', 'Đã lưu ngân sách.');
        redirect('budgets?' . http_build_query(['year' => $year, 'month' => $month]));
    }

    public static function history(): void
    {
        require_permission(self::viewPermission());
        $id = (int) ($_GET['id'] ?? 0);
        $expense = Expense::find($id);
        if (!$expense) {
            http_response_code(404);
            view('errors/404', ['title' => 'Không tìm thấy giao dịch']);
            return;
        }
        view('expenses/history', [
            'title' => 'Lịch sử giao dịch',
            'active' => 'expenses',
            'expense' => $expense,
            'history' => Expense::history($id),
        ]);
    }

    public static function export(): void
    {
        require_permission('expenses.export');
        $period = self::period($_GET['period'] ?? date('Y-m'));
        $filters = [
            'period' => $period,
            'q' => trim((string) ($_GET['q'] ?? '')),
            'department' => trim((string) ($_GET['department'] ?? '')),
            'category' => trim((string) ($_GET['category'] ?? '')),
            'status' => trim((string) ($_GET['status'] ?? '')),
        ];
        $listing = Expense::listing($filters, 1, 100000);
        audit('expense.report.exported', 'employee_expense', null, ['period' => $period]);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="peopledesk-expenses-' . $period . '.csv"');
        $output = fopen('php://output', 'wb');
        if ($output === false) {
            throw new \RuntimeException('Không thể tạo báo cáo CSV.');
        }
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Mã giao dịch','Ngày','Mã nhân viên','Nhân viên','Phòng ban','Loại chi phí','Số tiền (VND)','Người đề xuất','Trạng thái'], ',', '"', '\\');
        foreach ($listing['rows'] as $row) {
            $values = [
                $row['transaction_code'], $row['expense_date'], $row['employee_code'], $row['full_name'],
                $row['department_name'], $row['category_name'], $row['amount'], $row['proposer_name'],
                self::statusLabel($row['status']),
            ];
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

    public static function statusLabel(string $status): string
    {
        return [
            'pending_manager' => 'Chờ trưởng phòng',
            'pending_accounting' => 'Chờ kế toán',
            'pending_executive' => 'Chờ ban giám đốc',
            'approved' => 'Đã duyệt',
            'paid' => 'Đã thanh toán',
            'rejected' => 'Từ chối / đã thu hồi',
        ][$status] ?? $status;
    }

    private static function log(
        int $expenseId,
        string $stage,
        string $action,
        ?string $previous,
        ?string $next,
        ?string $comment
    ): void {
        $stmt = db()->prepare(
            'INSERT INTO expense_approval_logs
                (expense_id,actor_user_id,stage,action,previous_status,new_status,comment)
             VALUES (?,?,?,?,?,?,?)'
        );
        $stmt->execute([$expenseId, current_user()['id'], $stage, $action, $previous, $next, $comment]);
    }

    private static function executiveThreshold(): float
    {
        $stmt = db()->prepare("SELECT setting_value FROM expense_settings WHERE setting_key='executive_approval_threshold'");
        $stmt->execute();
        return (float) ($stmt->fetchColumn() ?: 50000000);
    }

    private static function viewPermission(): string
    {
        if (can('expenses.view') || can('expenses.view_department') || can('expenses.view_self')) {
            return can('expenses.view') ? 'expenses.view'
                : (can('expenses.view_department') ? 'expenses.view_department' : 'expenses.view_self');
        }
        return 'expenses.view';
    }

    private static function createPermission(): string
    {
        return can('expenses.create') ? 'expenses.create' : 'expenses.create_self';
    }

    private static function effectiveGlobalPermissions(): array
    {
        return can('expenses.view') ? ['expenses.view'] : [];
    }

    private static function period(mixed $value): string
    {
        $period = is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)
            ? $value : date('Y-m');
        return $period;
    }

    private static function year(mixed $value): int
    {
        $year = filter_var($value, FILTER_VALIDATE_INT);
        return is_int($year) && $year >= 2020 && $year <= 2100 ? $year : (int) date('Y');
    }

    private static function monthNumber(mixed $value): int
    {
        $month = filter_var($value, FILTER_VALIDATE_INT);
        return is_int($month) && $month >= 1 && $month <= 12 ? $month : (int) date('n');
    }
}
