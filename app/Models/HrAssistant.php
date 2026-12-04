<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class HrAssistant
{
    public static function answer(string $question): array
    {
        $normalized = self::normalize($question);
        $period = self::period($normalized);

        if (preg_match('/\bkpi\b|hieu suat|hoan thanh muc tieu|vuot 100|chua dat muc tieu/', $normalized)) {
            return self::result(
                'Chưa thể phân tích KPI: cơ sở dữ liệu hiện tại chưa có bảng hoặc dữ liệu KPI. Tiền thưởng không được xem là KPI.',
                'Dữ liệu KPI chưa sẵn có',
                $period
            );
        }

        if (str_contains($normalized, 'luong') || str_contains($normalized, 'thu nhap')) {
            if (!can('salary.view') && !can('expenses.payroll_view')) {
                return self::result(
                    'Bạn không có quyền xem dữ liệu lương. Trợ lý không truy vấn hay hiển thị thông tin lương.',
                    'Không đủ quyền xem lương',
                    $period
                );
            }
            return self::salaryAnswer($normalized, $period);
        }

        $scope = self::employeeScope();
        if ($scope === null) {
            return self::result(
                'Tài khoản hiện tại chưa được liên kết với hồ sơ nhân viên hoặc không có quyền xem dữ liệu nhân sự.',
                'Không có phạm vi dữ liệu',
                $period
            );
        }

        if (str_contains($normalized, 'nghi le') || str_contains($normalized, 'ngay le')) {
            return self::result(
                'Hệ thống hiện chưa có lịch nghỉ lễ của công ty nên không thể thống kê ngày lễ. Dữ liệu nghỉ phép được ghi nhận riêng trong đơn nghỉ và chấm công.',
                'Chưa có dữ liệu lịch nghỉ lễ',
                $period
            );
        }

        $employmentDeparture = str_contains($normalized, 'nghi viec') || str_contains($normalized, 'da nghi viec');
        if (!$employmentDeparture && preg_match('/nghi|vang mat|vang khong phep|di lam/', $normalized)) {
            return self::leaveAnswer($normalized, $period, $scope);
        }

        if (str_contains($normalized, 'hop dong') || str_contains($normalized, 'thoi han')) {
            return self::contractAnswer($period, $scope);
        }

        if (str_contains($normalized, 'bien dong')
            || str_contains($normalized, 'tuyen dung')
            || str_contains($normalized, 'nhan vien moi theo thang')
        ) {
            return self::employeeMovementAnswer($period, $scope);
        }

        if (preg_match('/nhan vien|nhan su|phong ban|thong ke|bao nhieu|tong so|dang lam|nghi viec|tham nien|moi nhat/', $normalized)) {
            return self::employeeAnswer($normalized, $period, $scope);
        }

        return self::result(
            'Tôi chưa xác định được loại thống kê cần truy vấn. Hãy hỏi về số lượng nhân viên, phòng ban, nghỉ phép, hợp đồng hoặc lương. KPI chưa được lưu trong hệ thống.',
            'Cần làm rõ câu hỏi',
            $period
        );
    }

    public static function isSensitiveQuestion(string $question): bool
    {
        $normalized = self::normalize($question);
        return str_contains($normalized, 'luong') || str_contains($normalized, 'thu nhap');
    }

    public static function withContext(string $question, ?string $previousQuestion): string
    {
        $normalized = self::normalize($question);
        if ($previousQuestion !== null
            && preg_match('/^(con|the con|vay con|thang truoc|ky truoc|so sanh thang truoc|thang truoc thi sao)\b/', $normalized)
        ) {
            return $previousQuestion . ' ' . $question;
        }
        return $question;
    }

    private static function salaryAnswer(string $question, array $period): array
    {
        $scope = self::employeeScope();
        if ($scope === null) {
            return self::result('Không thể xác định phạm vi hồ sơ nhân viên được phép xem.', 'Không có phạm vi dữ liệu', $period);
        }
        $where = $scope['sql'];
        $params = $scope['params'];
        $salaryPeriod = $period['explicit'] ? ' AND s.period_month=? AND s.period_year=?' : '';
        if ($period['explicit']) {
            $params[] = $period['month'];
            $params[] = $period['year'];
        }
        $latestJoin = $period['explicit']
            ? ''
            : ' AND (s.period_year * 12 + s.period_month) = (
                   SELECT MAX(s2.period_year * 12 + s2.period_month)
                   FROM salary_records s2 WHERE s2.employee_id=e.id
               )';
        $from = " FROM salary_records s
            JOIN employees e ON e.id=s.employee_id
            LEFT JOIN departments d ON d.id=e.department_id
            LEFT JOIN positions p ON p.id=e.position_id
            WHERE e.deleted_at IS NULL $where $salaryPeriod $latestJoin";
        $rows = self::query(
            "SELECT e.id,e.employee_code,e.full_name,d.name AS department_name,p.name AS position_name,
                    s.period_month,s.period_year,s.base_salary,s.allowance,s.bonus,s.deduction
             $from ORDER BY s.base_salary DESC,e.full_name",
            $params
        );
        if (!$rows) {
            return self::result('Chưa có bản ghi lương phù hợp với kỳ và phạm vi dữ liệu được phép xem.', 'Chưa có dữ liệu lương', $period);
        }

        $isDepartment = str_contains($question, 'phong ban') || str_contains($question, 'so sanh');
        $isChanges = str_contains($question, 'thay doi') || str_contains($question, 'tang nhieu') || str_contains($question, 'bien dong');
        $isAverage = str_contains($question, 'trung binh') || str_contains($question, 'binh quan');
        $isTotal = str_contains($question, 'tong') || str_contains($question, 'quy luong');
        $isLowest = str_contains($question, 'thap nhat') || str_contains($question, 'it nhat');
        $isTop = str_contains($question, 'top') || str_contains($question, '10 nguoi') || str_contains($question, 'danh sach');

        if ($isChanges) {
            $changeRows = self::salaryChanges($scope);
            if (!$changeRows) {
                return self::result('Cần có ít nhất hai kỳ lương của cùng nhân viên để so sánh mức thay đổi.', 'Chưa đủ dữ liệu so sánh', $period);
            }
            $top = array_slice($changeRows, 0, 10);
            return self::result(
                'So sánh hai kỳ lương gần nhất có dữ liệu; mức thay đổi được tính theo lương cơ bản.',
                'Nhân viên có thay đổi lương',
                $period,
                [],
                self::employeeTable($top, ['previous_salary' => 'Lương kỳ trước', 'base_salary' => 'Lương kỳ mới nhất', 'change_amount' => 'Chênh lệch']),
                self::barChart($top, 'full_name', 'change_amount', 'Chênh lệch lương cơ bản')
            );
        }

        if ($isDepartment || str_contains($question, 'cao nhat') && str_contains($question, 'phong')) {
            $departmentRows = self::query(
                "SELECT COALESCE(d.name,'Chưa phân phòng ban') AS department_name,
                        COUNT(DISTINCT e.id) AS employee_count,
                        SUM(s.base_salary) AS base_salary,
                        SUM(s.allowance) AS allowance,
                        SUM(s.bonus) AS bonus,
                        SUM(s.base_salary+s.allowance+s.bonus-s.deduction) AS total_payroll
                 $from GROUP BY d.id,d.name ORDER BY base_salary DESC",
                $params
            );
            if (!$departmentRows) {
                return self::result('Không có dữ liệu lương theo phòng ban trong kỳ này.', 'Chưa có dữ liệu lương', $period);
            }
            return self::result(
                'Quỹ lương cơ bản được tổng hợp từ kỳ lương gần nhất của mỗi nhân viên' . ($period['explicit'] ? ' trong kỳ đã chọn.' : '.'),
                'So sánh quỹ lương phòng ban',
                $period,
                [],
                self::table(['department_name' => 'Phòng ban', 'employee_count' => 'Nhân viên', 'base_salary' => 'Lương cơ bản', 'total_payroll' => 'Tổng chi lương'], $departmentRows),
                self::barChart($departmentRows, 'department_name', 'base_salary', 'Quỹ lương cơ bản')
            );
        }

        if ($isAverage || $isTotal) {
            $sum = array_sum(array_map(static fn(array $row): float => (float) $row['base_salary'], $rows));
            $average = $sum / count($rows);
            $label = $isAverage ? 'Lương cơ bản trung bình' : 'Tổng quỹ lương cơ bản';
            $value = $isAverage ? $average : $sum;
            return self::result(
                $label . ': ' . money_vnd($value) . ' (' . count($rows) . ' nhân viên có bản ghi lương).',
                $label,
                $period,
                [['label' => $label, 'value' => money_vnd($value)], ['label' => 'Nhân viên', 'value' => (string) count($rows)]],
                null,
                null
            );
        }

        if ($isLowest) {
            $rows = array_reverse($rows);
            $selected = [$rows[0]];
            $message = 'Nhân viên có mức lương cơ bản thấp nhất trong dữ liệu kỳ này.';
        } elseif ($isTop) {
            $selected = array_slice($rows, 0, 10);
            $message = 'Danh sách tối đa 10 nhân viên, sắp xếp theo lương cơ bản giảm dần.';
        } else {
            $selected = [$rows[0]];
            $message = 'Nhân viên có mức lương cơ bản cao nhất trong dữ liệu kỳ này.';
        }
        return self::result(
            $message,
            $isLowest ? 'Lương thấp nhất' : ($isTop ? 'Top nhân viên theo lương' : 'Lương cao nhất'),
            $period,
            [],
            self::employeeTable($selected, ['base_salary' => 'Lương cơ bản']),
            count($selected) > 1 ? self::barChart($selected, 'full_name', 'base_salary', 'Lương cơ bản') : null
        );
    }

    private static function salaryChanges(array $scope): array
    {
        return self::query(
            "SELECT e.employee_code,e.full_name,d.name AS department_name,
                    s_current.base_salary,s_previous.base_salary AS previous_salary,
                    s_current.base_salary-s_previous.base_salary AS change_amount
             FROM employees e
             JOIN salary_records s_current ON s_current.employee_id=e.id
             JOIN salary_records s_previous ON s_previous.employee_id=e.id
               AND (s_previous.period_year*12+s_previous.period_month) < (s_current.period_year*12+s_current.period_month)
             LEFT JOIN departments d ON d.id=e.department_id
             WHERE e.deleted_at IS NULL {$scope['sql']}
               AND NOT EXISTS (
                   SELECT 1 FROM salary_records newer
                   WHERE newer.employee_id=e.id
                     AND (newer.period_year*12+newer.period_month) > (s_current.period_year*12+s_current.period_month)
               )
               AND NOT EXISTS (
                   SELECT 1 FROM salary_records closer
                   WHERE closer.employee_id=e.id
                     AND (closer.period_year*12+closer.period_month) > (s_previous.period_year*12+s_previous.period_month)
                     AND (closer.period_year*12+closer.period_month) < (s_current.period_year*12+s_current.period_month)
               )
             ORDER BY ABS(s_current.base_salary-s_previous.base_salary) DESC LIMIT 10",
            $scope['params']
        );
    }

    private static function leaveAnswer(string $question, array $period, array $scope): array
    {
        $rows = self::leaveRows($period, $scope);
        if (!$rows) {
            return self::result('Không có đơn nghỉ đã duyệt hoặc lượt vắng không phép trong khoảng thời gian này.', 'Chưa có dữ liệu nghỉ', $period);
        }

        $byEmployee = [];
        $byDepartment = [];
        $byDepartmentAffected = [];
        $absenceOnly = str_contains($question, 'khong phep') || str_contains($question, 'vang mat');
        $unpaidOnly = str_contains($question, 'khong luong');
        $sickOnly = str_contains($question, 'nghi om');
        $paidOnly = str_contains($question, 'co luong') && !$sickOnly;
        foreach ($rows as $row) {
            $isUnexcused = $row['leave_type'] === 'Vắng không phép';
            $isUnpaid = $row['is_paid'] !== null && !(bool) $row['is_paid'];
            $isSick = str_contains(self::normalize((string) $row['leave_type']), 'om');
            $isPaidLeave = $row['is_paid'] !== null && (bool) $row['is_paid'] && !$isUnexcused;
            $isUnknown = $row['is_paid'] === null;
            if (($absenceOnly && !$isUnexcused)
                || ($unpaidOnly && !$isUnpaid)
                || ($sickOnly && !$isSick)
                || ($paidOnly && !$isPaidLeave)
            ) {
                continue;
            }
            $employeeId = (int) $row['employee_id'];
            $days = (float) $row['days'];
            if (!isset($byEmployee[$employeeId])) {
                $byEmployee[$employeeId] = [
                    'employee_id' => $employeeId,
                    'employee_code' => $row['employee_code'],
                    'full_name' => $row['full_name'],
                    'department_name' => $row['department_name'] ?: 'Chưa phân phòng ban',
                    'days' => 0.0,
                    'unexcused_days' => 0.0,
                    'unpaid_days' => 0.0,
                    'paid_days' => 0.0,
                    'sick_days' => 0.0,
                    'unknown_days' => 0.0,
                ];
            }
            $byEmployee[$employeeId]['days'] += $days;
            if ($isUnexcused) {
                $byEmployee[$employeeId]['unexcused_days'] += $days;
            }
            if ($isUnpaid) {
                $byEmployee[$employeeId]['unpaid_days'] += $days;
            }
            if ($isPaidLeave) {
                $byEmployee[$employeeId]['paid_days'] += $days;
            }
            if ($isSick) {
                $byEmployee[$employeeId]['sick_days'] += $days;
            }
            if ($isUnknown) {
                $byEmployee[$employeeId]['unknown_days'] += $days;
            }
            $department = $row['department_name'] ?: 'Chưa phân phòng ban';
            $byDepartment[$department] = ($byDepartment[$department] ?? 0.0) + $days;
            $byDepartmentAffected[$department][$employeeId] = true;
        }
        $people = array_values($byEmployee);
        usort($people, static fn(array $a, array $b): int => $b['days'] <=> $a['days']);
        if (!$people) {
            return self::result('Không có bản ghi phù hợp với loại nghỉ được hỏi trong kỳ này.', 'Chưa có dữ liệu nghỉ', $period);
        }
        $totalDays = array_sum(array_column($people, 'days'));
        $departments = [];
        foreach ($byDepartment as $name => $days) {
            $departments[] = ['department_name' => $name, 'days' => $days];
        }
        usort($departments, static fn(array $a, array $b): int => $b['days'] <=> $a['days']);

        $byDepartmentQuestion = str_contains($question, 'phong ban') || str_contains($question, 'ty le');
        $topQuestion = str_contains($question, 'top') || str_contains($question, 'danh sach') || str_contains($question, 'thong ke');
        $maxQuestion = str_contains($question, 'nhieu nhat') || str_contains($question, 'cao nhat');
        $totalQuestion = str_contains($question, 'tong');
        if ($byDepartmentQuestion) {
            $headcounts = self::query(
                "SELECT COALESCE(d.name,'Chưa phân phòng ban') AS department_name,COUNT(*) AS employee_count
                 FROM employees e LEFT JOIN departments d ON d.id=e.department_id
                 WHERE e.deleted_at IS NULL AND e.hire_date<=? {$scope['sql']}
                 GROUP BY d.id,d.name",
                [$period['to'], ...$scope['params']]
            );
            $headcountByDepartment = [];
            foreach ($headcounts as $headcount) {
                $headcountByDepartment[$headcount['department_name']] = (int) $headcount['employee_count'];
            }
            foreach ($departments as &$departmentRow) {
                $name = $departmentRow['department_name'];
                $departmentRow['affected_employees'] = count($byDepartmentAffected[$name] ?? []);
                $departmentRow['employee_count'] = $headcountByDepartment[$name] ?? 0;
                $departmentRow['rate'] = $departmentRow['employee_count'] > 0
                    ? round($departmentRow['affected_employees'] / $departmentRow['employee_count'] * 100, 1)
                    : 0;
            }
            unset($departmentRow);
            usort($departments, static fn(array $a, array $b): int => $b['rate'] <=> $a['rate']);
            $selected = array_slice($departments, 0, 10);
            return self::result(
                'Tỷ lệ là phần trăm nhân viên có ít nhất một ngày nghỉ ghi nhận trong kỳ trên số nhân viên hiện thuộc phòng ban và đã vào làm trước khi kỳ kết thúc. Hệ thống chưa có lịch công chuẩn để tính tỷ lệ theo công ngày.',
                'Ngày nghỉ theo phòng ban',
                $period,
                [['label' => 'Tổng ngày nghỉ', 'value' => self::formatDays($totalDays)]],
                self::table([
                    'department_name' => 'Phòng ban',
                    'affected_employees' => 'Có nghỉ',
                    'employee_count' => 'Nhân viên',
                    'rate' => 'Tỷ lệ (%)',
                    'days' => 'Ngày nghỉ',
                ], $selected),
                self::barChart($selected, 'department_name', 'rate', 'Tỷ lệ nhân viên có nghỉ (%)')
            );
        }

        if ($totalQuestion) {
            return self::result(
                'Tổng số ngày nghỉ phù hợp với bộ lọc là ' . self::formatDays($totalDays) . ' ngày.',
                'Tổng ngày nghỉ',
                $period,
                [['label' => 'Tổng ngày nghỉ', 'value' => self::formatDays($totalDays)]],
                self::table(['leave_type' => 'Nhóm nghỉ', 'days' => 'Ngày ghi nhận'], self::leaveTypeTotals($rows, $question))
            );
        }

        $selected = $topQuestion ? array_slice($people, 0, 10) : array_slice($people, 0, 1);
        $answer = $maxQuestion
            ? 'Nhân viên đứng đầu theo ngày nghỉ ghi nhận trong phạm vi và kỳ đã chọn.'
            : ($absenceOnly ? 'Thống kê vắng không phép ghi nhận từ chấm công.'
                : ($unpaidOnly ? 'Thống kê nghỉ không lương từ các đơn đã duyệt.'
                    : ($sickOnly ? 'Thống kê nghỉ ốm từ các đơn đã duyệt.'
                        : ($paidOnly ? 'Thống kê nghỉ có lương từ các đơn đã duyệt.'
                            : 'Thống kê ngày nghỉ từ đơn đã duyệt và ngày vắng không phép.'))));
        $tableRows = array_map(static fn(array $person): array => [
            'employee_code' => $person['employee_code'],
            'full_name' => $person['full_name'],
            'department_name' => $person['department_name'],
            'days' => self::formatDays($person['days']),
            'unpaid_days' => self::formatDays($person['unpaid_days']),
            'unexcused_days' => self::formatDays($person['unexcused_days']),
            'paid_days' => self::formatDays($person['paid_days']),
            'sick_days' => self::formatDays($person['sick_days']),
            'unknown_days' => self::formatDays($person['unknown_days']),
        ], $selected);
        $columns = [
            'employee_code' => 'Mã NV',
            'full_name' => 'Nhân viên',
            'department_name' => 'Phòng ban',
            'days' => 'Ngày nghỉ',
        ];
        if (!$absenceOnly && !$unpaidOnly) {
            $columns['unpaid_days'] = 'Không lương';
            $columns['unexcused_days'] = 'Vắng không phép';
            $columns['paid_days'] = 'Có lương';
            $columns['sick_days'] = 'Nghỉ ốm';
            $columns['unknown_days'] = 'Chưa phân loại';
        }
        return self::result(
            $answer . ' Số ngày của đơn nghỉ được tính theo ngày lịch bao gồm cả ngày bắt đầu và kết thúc; hệ thống chưa có lịch loại trừ cuối tuần/ngày lễ.',
            $topQuestion ? 'Top nhân viên theo ngày nghỉ' : 'Ngày nghỉ nhiều nhất',
            $period,
            [['label' => 'Tổng ngày phù hợp', 'value' => self::formatDays($totalDays)]],
            self::table($columns, $tableRows),
            count($selected) > 1 ? self::barChart($selected, 'full_name', 'days', 'Ngày nghỉ ghi nhận') : null
        );
    }

    private static function leaveRows(array $period, array $scope): array
    {
        $condition = $scope['sql'];
        $start = $period['from'];
        $end = $period['to'];
        $approved = self::query(
            "SELECT e.id AS employee_id,e.employee_code,e.full_name,d.name AS department_name,
                    lt.name AS leave_type,lt.is_paid,
                    DATEDIFF(LEAST(lr.end_date,?),GREATEST(lr.start_date,?))+1 AS days
             FROM leave_requests lr
             JOIN leave_types lt ON lt.id=lr.leave_type_id
             JOIN employees e ON e.id=lr.employee_id
             LEFT JOIN departments d ON d.id=e.department_id
             WHERE lr.status='approved' AND lr.start_date<=? AND lr.end_date>=?
               AND e.deleted_at IS NULL $condition",
            [$end, $start, $end, $start, ...$scope['params']]
        );
        $absent = self::query(
            "SELECT e.id AS employee_id,e.employee_code,e.full_name,d.name AS department_name,
                    'Vắng không phép' AS leave_type,0 AS is_paid,COUNT(*) AS days
             FROM attendance a
             JOIN employees e ON e.id=a.employee_id
             LEFT JOIN departments d ON d.id=e.department_id
             WHERE a.status='absent' AND a.work_date BETWEEN ? AND ?
               AND e.deleted_at IS NULL $condition
             GROUP BY e.id,e.employee_code,e.full_name,d.name",
            [$start, $end, ...$scope['params']]
        );
        $attendanceLeave = self::query(
            "SELECT e.id AS employee_id,e.employee_code,e.full_name,d.name AS department_name,
                    'Nghỉ chưa phân loại (chấm công)' AS leave_type,NULL AS is_paid,COUNT(*) AS days
             FROM attendance a
             JOIN employees e ON e.id=a.employee_id
             LEFT JOIN departments d ON d.id=e.department_id
             WHERE a.status='leave' AND a.work_date BETWEEN ? AND ?
               AND e.deleted_at IS NULL $condition
               AND NOT EXISTS (
                   SELECT 1 FROM leave_requests lr
                   WHERE lr.employee_id=e.id AND lr.status='approved'
                     AND lr.start_date<=a.work_date AND lr.end_date>=a.work_date
               )
             GROUP BY e.id,e.employee_code,e.full_name,d.name",
            [$start, $end, ...$scope['params']]
        );
        return array_merge($approved, $absent, $attendanceLeave);
    }

    private static function employeeAnswer(string $question, array $period, array $scope): array
    {
        $where = $scope['sql'];
        $params = $scope['params'];
        $scopeParams = $params;
        $working = str_contains($question, 'dang lam viec') || str_contains($question, 'dang lam');
        $resigned = str_contains($question, 'nghi viec') || str_contains($question, 'da nghi');
        $department = str_contains($question, 'phong ban') || str_contains($question, 'nhieu nhat');
        $latest = str_contains($question, 'moi nhat') || str_contains($question, 'moi vao');
        $tenure = str_contains($question, 'tham nien') || str_contains($question, 'lau nhat');

        if ($department) {
            $rows = self::query(
                "SELECT COALESCE(d.name,'Chưa phân phòng ban') AS department_name,COUNT(*) AS employee_count
                 FROM employees e LEFT JOIN departments d ON d.id=e.department_id
                 WHERE e.deleted_at IS NULL $where
                 GROUP BY d.id,d.name ORDER BY employee_count DESC LIMIT 10",
                $params
            );
            if (!$rows) {
                return self::result('Chưa có hồ sơ nhân viên trong phạm vi bạn được phép xem.', 'Chưa có dữ liệu nhân sự', $period);
            }

            return self::result(
                'Số nhân viên hiện có theo phòng ban trong phạm vi dữ liệu của bạn.',
                'Quy mô phòng ban',
                $period,
                [],
                self::table(['department_name' => 'Phòng ban', 'employee_count' => 'Nhân viên'], $rows),
                self::barChart($rows, 'department_name', 'employee_count', 'Số nhân viên')
            );
        }

        $status = $working ? ' AND e.employment_status=?' : ($resigned ? ' AND e.employment_status=?' : '');
        if ($status !== '') {
            $params[] = $working ? 'working' : 'resigned';
        }
        if ($latest || $tenure) {
            $direction = $tenure ? 'ASC' : 'DESC';
            $row = self::query(
                "SELECT e.employee_code,e.full_name,e.hire_date,d.name AS department_name,p.name AS position_name
                 FROM employees e LEFT JOIN departments d ON d.id=e.department_id
                 LEFT JOIN positions p ON p.id=e.position_id
                 WHERE e.deleted_at IS NULL $where $status ORDER BY e.hire_date $direction LIMIT 1",
                $params
            );
            if (!$row) {
                return self::result('Chưa có hồ sơ phù hợp trong phạm vi bạn được phép xem.', 'Chưa có dữ liệu nhân sự', $period);
            }
            return self::result(
                $tenure ? 'Nhân viên có thâm niên cao nhất theo ngày vào làm.' : 'Nhân viên mới nhất theo ngày vào làm.',
                $tenure ? 'Thâm niên cao nhất' : 'Nhân viên mới nhất',
                $period,
                [],
                self::table([
                    'employee_code' => 'Mã NV',
                    'full_name' => 'Nhân viên',
                    'department_name' => 'Phòng ban',
                    'position_name' => 'Chức vụ',
                    'hire_date' => 'Ngày vào làm',
                ], $row)
            );
        }

        $counts = self::query(
            "SELECT COUNT(*) AS total,
                    SUM(e.employment_status='working') AS working,
                    SUM(e.employment_status='resigned') AS resigned,
                    SUM(e.employment_status='on_leave') AS on_leave
             FROM employees e WHERE e.deleted_at IS NULL $where",
            $scopeParams
        )[0] ?? ['total' => 0, 'working' => 0, 'resigned' => 0, 'on_leave' => 0];
        if ((int) $counts['total'] === 0) {
            return self::result('Chưa có hồ sơ nhân viên trong phạm vi bạn được phép xem.', 'Chưa có dữ liệu nhân sự', $period);
        }
        return self::result(
            'Số liệu hiện tại được truy vấn từ hồ sơ nhân viên, theo phạm vi quyền của bạn.',
            'Tổng quan nhân sự',
            $period,
            [
                ['label' => 'Tổng nhân viên', 'value' => (string) $counts['total']],
                ['label' => 'Đang làm việc', 'value' => (string) $counts['working']],
                ['label' => 'Đang nghỉ', 'value' => (string) $counts['on_leave']],
                ['label' => 'Đã nghỉ việc', 'value' => (string) $counts['resigned']],
            ]
        );
    }

    private static function employeeMovementAnswer(array $period, array $scope): array
    {
        $from = (new \DateTimeImmutable('first day of this month'))->modify('-11 months')->format('Y-m-01');
        $to = date('Y-m-d');
        $rows = self::query(
            "SELECT DATE_FORMAT(e.hire_date,'%Y-%m') AS period,COUNT(*) AS hires
             FROM employees e
             WHERE e.deleted_at IS NULL AND e.hire_date BETWEEN ? AND ? {$scope['sql']}
             GROUP BY DATE_FORMAT(e.hire_date,'%Y-%m') ORDER BY period",
            [$from, $to, ...$scope['params']]
        );
        if (!$rows) {
            return self::result('Chưa có dữ liệu tuyển mới trong 12 tháng gần nhất ở phạm vi này.', 'Biến động nhân sự', $period);
        }
        return self::result(
            'Biểu đồ thể hiện số nhân viên mới theo tháng. Cơ sở dữ liệu chưa lưu ngày nghỉ việc nên không thể tính biến động ròng.',
            'Nhân viên mới theo tháng',
            $period,
            [],
            self::table(['period' => 'Tháng', 'hires' => 'Nhân viên mới'], $rows),
            self::barChart($rows, 'period', 'hires', 'Nhân viên mới theo tháng')
        );
    }

    private static function leaveTypeTotals(array $rows, string $question): array
    {
        $totals = [];
        foreach ($rows as $row) {
            $type = (string) $row['leave_type'];
            $isSick = str_contains(self::normalize($type), 'om');
            $isUnexcused = $type === 'Vắng không phép';
            $isPaid = (bool) $row['is_paid'] && !$isUnexcused;
            if ((str_contains($question, 'khong luong') && (bool) $row['is_paid'])
                || (str_contains($question, 'nghi om') && !$isSick)
                || (str_contains($question, 'co luong') && !$isPaid)
            ) {
                continue;
            }
            $totals[$type] = ($totals[$type] ?? 0.0) + (float) $row['days'];
        }
        $result = [];
        foreach ($totals as $type => $days) {
            $result[] = ['leave_type' => $type, 'days' => self::formatDays($days)];
        }
        return $result;
    }

    private static function contractAnswer(array $period, array $scope): array
    {
        $from = date('Y-m-d');
        $to = date('Y-m-d', strtotime('+30 days'));
        $rows = self::query(
            "SELECT e.employee_code,e.full_name,d.name AS department_name,c.contract_type,c.end_date
             FROM contracts c JOIN employees e ON e.id=c.employee_id
             LEFT JOIN departments d ON d.id=e.department_id
             WHERE e.deleted_at IS NULL AND c.status='active'
               AND c.end_date BETWEEN ? AND ? {$scope['sql']}
             ORDER BY c.end_date LIMIT 50",
            [$from, $to, ...$scope['params']]
        );
        if (!$rows) {
            return self::result('Không có hợp đồng đang hoạt động sắp hết hạn trong 30 ngày tới ở phạm vi dữ liệu này.', 'Hợp đồng sắp hết hạn', $period);
        }
        return self::result(
            'Các hợp đồng dưới đây sẽ hết hạn trong 30 ngày tới.',
            'Hợp đồng sắp hết hạn',
            $period,
            [],
            self::table([
                'employee_code' => 'Mã NV',
                'full_name' => 'Nhân viên',
                'department_name' => 'Phòng ban',
                'contract_type' => 'Loại hợp đồng',
                'end_date' => 'Ngày hết hạn',
            ], $rows)
        );
    }

    private static function employeeScope(): ?array
    {
        if (can('employees.view')) {
            return ['sql' => '', 'params' => [], 'type' => 'all'];
        }
        $employee = self::query('SELECT id,department_id FROM employees WHERE user_id=? AND deleted_at IS NULL LIMIT 1', [(int) current_user()['id']]);
        if (!$employee) {
            return null;
        }
        $employeeId = (int) $employee[0]['id'];
        if (can('expenses.view_department')) {
            $departments = self::query('SELECT id FROM departments WHERE manager_employee_id=?', [$employeeId]);
            $departmentIds = array_map(static fn(array $row): int => (int) $row['id'], $departments);
            if (!$departmentIds && $employee[0]['department_id'] !== null) {
                $departmentIds[] = (int) $employee[0]['department_id'];
            }
            $conditions = ['e.manager_employee_id=?', 'e.id=?'];
            $params = [$employeeId, $employeeId];
            if ($departmentIds) {
                $conditions[] = 'e.department_id IN (' . implode(',', array_fill(0, count($departmentIds), '?')) . ')';
                array_push($params, ...$departmentIds);
            }
            return ['sql' => ' AND (' . implode(' OR ', $conditions) . ')', 'params' => $params, 'type' => 'department'];
        }
        return ['sql' => ' AND e.id=?', 'params' => [$employeeId], 'type' => 'self'];
    }

    private static function period(string $question): array
    {
        $today = new \DateTimeImmutable('today');
        $start = $today->modify('first day of this month');
        $end = $today->modify('last day of this month');
        $explicit = false;
        if (str_contains($question, 'thang truoc')) {
            $start = $today->modify('first day of last month');
            $end = $today->modify('last day of last month');
            $explicit = true;
        } elseif (str_contains($question, 'nam nay')) {
            $start = $today->setDate((int) $today->format('Y'), 1, 1);
            $end = $today;
            $explicit = true;
        } elseif (str_contains($question, 'thang nay')) {
            $explicit = true;
        } elseif (preg_match('/thang\s+(\d{1,2})(?:\s*(?:nam\s*)?(\d{4}))?/', $question, $match)) {
            $month = (int) $match[1];
            $year = isset($match[2]) ? (int) $match[2] : (int) $today->format('Y');
            if ($month >= 1 && $month <= 12 && $year >= 2000 && $year <= 2100) {
                $start = $today->setDate($year, $month, 1);
                $end = $start->modify('last day of this month');
                $explicit = true;
            }
        } elseif (preg_match('/tu\s+(\d{4})\s+(\d{2})\s+(\d{2})\s+den\s+(\d{4})\s+(\d{2})\s+(\d{2})/', $question, $match)) {
            $from = \DateTimeImmutable::createFromFormat('!Y-m-d', "$match[1]-$match[2]-$match[3]");
            $to = \DateTimeImmutable::createFromFormat('!Y-m-d', "$match[4]-$match[5]-$match[6]");
            if ($from && $to && $from <= $to) {
                $start = $from;
                $end = $to;
                $explicit = true;
            }
        }
        return [
            'from' => $start->format('Y-m-d'),
            'to' => $end->format('Y-m-d'),
            'month' => (int) $start->format('n'),
            'year' => (int) $start->format('Y'),
            'label' => $start->format('d/m/Y') === $end->format('d/m/Y')
                ? $start->format('d/m/Y')
                : $start->format('d/m/Y') . ' - ' . $end->format('d/m/Y'),
            'explicit' => $explicit,
        ];
    }

    private static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $groups = [
            'a' => 'àáảãạăằắẳẵặâầấẩẫậ',
            'e' => 'èéẻẽẹêềếểễệ',
            'i' => 'ìíỉĩị',
            'o' => 'òóỏõọôồốổỗộơờớởỡợ',
            'u' => 'ùúủũụưừứửữự',
            'y' => 'ỳýỷỹỵ',
            'd' => 'đ',
        ];
        $characters = [];
        foreach ($groups as $ascii => $group) {
            foreach (mb_str_split($group, 1, 'UTF-8') as $character) {
                $characters[$character] = $ascii;
            }
        }
        $value = strtr($value, $characters);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '');
    }

    private static function query(string $sql, array $params = []): array
    {
        $statement = db()->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function result(
        string $answer,
        string $title,
        array $period,
        array $metrics = [],
        ?array $table = null,
        ?array $chart = null
    ): array {
        return [
            'answer' => $answer,
            'title' => $title,
            'period' => $period['label'],
            'metrics' => $metrics,
            'table' => $table,
            'chart' => $chart,
            'suggestions' => array_values(array_filter([
                'Tổng số nhân viên hiện tại?',
                'Nhân viên nào nghỉ nhiều nhất tháng này?',
                can('salary.view') || can('expenses.payroll_view') ? 'Top 10 nhân viên có lương cao nhất?' : null,
            ])),
        ];
    }

    private static function table(array $columns, array $rows): array
    {
        return ['columns' => $columns, 'rows' => $rows];
    }

    private static function employeeTable(array $rows, array $extraColumns = []): array
    {
        $columns = [
            'employee_code' => 'Mã NV',
            'full_name' => 'Nhân viên',
            'department_name' => 'Phòng ban',
            'position_name' => 'Chức vụ',
        ] + $extraColumns;
        return self::table($columns, $rows);
    }

    private static function barChart(array $rows, string $labelKey, string $valueKey, string $label): array
    {
        return [
            'type' => 'bar',
            'label' => $label,
            'labels' => array_map(static fn(array $row): string => (string) $row[$labelKey], $rows),
            'values' => array_map(static fn(array $row): float => (float) $row[$valueKey], $rows),
        ];
    }

    private static function formatDays(float $days): string
    {
        return rtrim(rtrim(number_format($days, 2, ',', '.'), '0'), ',');
    }
}
