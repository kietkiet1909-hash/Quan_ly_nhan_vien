<?php
use App\Controllers\ExpenseController;
$dashboard = isset($dashboard) && is_array($dashboard) ? $dashboard : [];
$dashboard += [
    'period' => date('Y-m'),
    'budget_percent' => null,
    'total' => 0,
    'budget' => [],
    'change_percent' => null,
    'headcount' => 0,
    'payroll' => [],
    'costs' => [],
    'average' => 0,
    'trend' => [],
    'categories' => [],
    'departments' => [],
    'employees' => [],
];
$dashboard['budget'] = is_array($dashboard['budget']) ? $dashboard['budget'] : [];
$dashboard['budget'] += ['amount' => 0, 'company' => 0, 'departments' => 0, 'annual' => 0];
$dashboard['payroll'] = is_array($dashboard['payroll']) ? $dashboard['payroll'] : [];
$dashboard['payroll'] += ['base_salary' => 0, 'allowance' => 0, 'bonus' => 0, 'deduction' => 0];
$dashboard['costs'] = is_array($dashboard['costs']) ? $dashboard['costs'] : [];
foreach (['expense_total', 'allowances', 'bonuses', 'travel', 'other_cost'] as $costKey) {
    $dashboard['costs'] += [$costKey => 0];
}
foreach (['trend', 'categories', 'departments', 'employees'] as $rowsKey) {
    $dashboard[$rowsKey] = is_array($dashboard[$rowsKey]) ? $dashboard[$rowsKey] : [];
}
$filters = isset($filters) && is_array($filters) ? $filters : [];
$filters += ['period' => $dashboard['period'], 'q' => '', 'department' => '', 'category' => '', 'status' => ''];
$listing = isset($listing) && is_array($listing) ? $listing : [];
$listing += ['rows' => [], 'total' => 0, 'pages' => 1];
$listing['rows'] = is_array($listing['rows']) ? $listing['rows'] : [];
$categories = isset($categories) && is_array($categories) ? $categories : [];
$departments = isset($departments) && is_array($departments) ? $departments : [];
$page = isset($page) ? max(1, (int) $page) : 1;
$canCreate = isset($canCreate) && (bool) $canCreate;
$period = $dashboard['period'];
$previousPeriod = (new DateTimeImmutable($period . '-01'))->modify('-1 month')->format('Y-m');
$usedPercent = $dashboard['budget_percent'];
$canPayroll = can('expenses.payroll_view');
$threshold = $usedPercent === null ? null : ($usedPercent >= 100 ? 100 : ($usedPercent >= 90 ? 90 : ($usedPercent >= 80 ? 80 : null)));
ob_start();
?>
<div class="page-heading expense-heading">
    <div><div class="eyebrow">PEOPLEDESK · FINANCE</div><h1>Chi phí nhân sự</h1><p class="muted">Theo dõi quỹ lương, chi phí nhân viên và mức sử dụng ngân sách.</p></div>
    <div class="heading-actions">
        <?php if (can('expenses.export')): ?><a class="button button-outline" href="<?= e(url('expenses/export?' . http_build_query($filters))) ?>">↓ Xuất báo cáo</a><?php endif; ?>
        <?php if ($canCreate): ?><a class="button button-primary" href="<?= e(url('expenses/form')) ?>">＋ Tạo đề xuất</a><?php endif; ?>
    </div>
</div>
<form class="expense-period" method="get" action="<?= e(url('expenses')) ?>">
    <label for="expense-period">Kỳ báo cáo</label><input id="expense-period" type="month" name="period" value="<?= e($period) ?>">
    <?php foreach (['q','department','category','status'] as $key): if ($filters[$key] !== ''): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($filters[$key]) ?>"><?php endif; endforeach; ?>
    <button class="button button-outline" type="submit">Cập nhật</button>
    <span class="period-note">So với tháng trước <strong><?= e($previousPeriod) ?></strong></span>
</form>
<?php if ($usedPercent !== null && $threshold !== null): ?>
    <div class="budget-alert <?= $usedPercent >= 100 ? 'budget-alert-danger' : 'budget-alert-warning' ?>" role="status">
        <span><?= $usedPercent >= 100 ? '!' : '△' ?></span>
        <div><strong><?= $usedPercent >= 100 ? 'Ngân sách đã đạt hoặc vượt hạn mức' : 'Ngân sách đã sử dụng ' . (int) $threshold . '%' ?></strong><small>Đã sử dụng <?= e(money_vnd($dashboard['total'])) ?> trên <?= e(money_vnd($dashboard['budget']['amount'])) ?> trong kỳ này.</small></div>
        <?php if (can('expenses.budgets_view')): ?><a href="<?= e(url('budgets')) ?>">Xem ngân sách →</a><?php endif; ?>
    </div>
<?php elseif ((float) $dashboard['budget']['amount'] <= 0): ?>
    <div class="budget-alert budget-alert-neutral"><span>i</span><div><strong>Chưa thiết lập ngân sách cho kỳ này</strong><small>Thiết lập ngân sách để theo dõi mức sử dụng và cảnh báo chi phí.</small></div><?php if (can('expenses.budgets_manage')): ?><a href="<?= e(url('budgets')) ?>">Thiết lập →</a><?php endif; ?></div>
<?php endif; ?>
<section class="expense-kpis">
    <article class="expense-kpi kpi-primary"><div class="expense-kpi-label">TỔNG CHI PHÍ THÁNG <span class="kpi-symbol">↗</span></div><strong><?= e(money_vnd($dashboard['total'])) ?></strong><small><?= $dashboard['change_percent'] === null ? 'Chưa có kỳ trước để so sánh' : (($dashboard['change_percent'] >= 0 ? '↑ ' : '↓ ') . number_format(abs($dashboard['change_percent']), 1, ',', '.') . '% so với tháng trước') ?></small></article>
    <article class="expense-kpi"><div class="expense-kpi-label">NHÂN VIÊN <span class="kpi-icon kpi-blue">♙</span></div><strong><?= number_format($dashboard['headcount']) ?></strong><small>Đang làm việc trong phạm vi</small></article>
    <article class="expense-kpi"><div class="expense-kpi-label">TỔNG QUỸ LƯƠNG <span class="kpi-icon kpi-purple">▤</span></div><strong><?= $canPayroll ? e(money_vnd((float) $dashboard['payroll']['base_salary'] + (float) $dashboard['payroll']['allowance'] + (float) $dashboard['payroll']['bonus'] - (float) $dashboard['payroll']['deduction'])) : 'Hạn chế quyền' ?></strong><small><?= $canPayroll ? 'Lương sau khấu trừ, gồm phụ cấp và thưởng' : 'Dữ liệu lương được bảo vệ' ?></small></article>
    <article class="expense-kpi"><div class="expense-kpi-label">PHỤ CẤP <span class="kpi-icon kpi-cyan">✳</span></div><strong><?= e(money_vnd((float) ($canPayroll ? $dashboard['payroll']['allowance'] : 0) + (float) ($dashboard['costs']['allowances'] ?? 0))) ?></strong><small><?= $canPayroll ? 'Lương + phụ cấp phát sinh' : 'Phụ cấp giao dịch đã duyệt' ?></small></article>
    <article class="expense-kpi"><div class="expense-kpi-label">THƯỞNG & PHÚC LỢI <span class="kpi-icon kpi-orange">✦</span></div><strong><?= e(money_vnd((float) ($canPayroll ? $dashboard['payroll']['bonus'] : 0) + (float) ($dashboard['costs']['bonuses'] ?? 0))) ?></strong><small><?= $canPayroll ? 'Thưởng lương và chi phí liên quan' : 'Thưởng giao dịch đã duyệt' ?></small></article>
    <article class="expense-kpi"><div class="expense-kpi-label">CÔNG TÁC PHÍ <span class="kpi-icon kpi-green">⌖</span></div><strong><?= e(money_vnd($dashboard['costs']['travel'] ?? 0)) ?></strong><small>Đã duyệt hoặc thanh toán</small></article>
    <article class="expense-kpi"><div class="expense-kpi-label">CHI PHÍ / NHÂN VIÊN <span class="kpi-icon kpi-blue">↗</span></div><strong><?= e(money_vnd($dashboard['average'])) ?></strong><small>Bình quân trên nhân sự trong phạm vi</small></article>
    <article class="expense-kpi"><div class="expense-kpi-label">NGÂN SÁCH CÒN LẠI <span class="kpi-icon kpi-green">◉</span></div><strong><?= (float) $dashboard['budget']['amount'] > 0 ? e(money_vnd((float) $dashboard['budget']['amount'] - $dashboard['total'])) : '—' ?></strong><small><?= $usedPercent === null ? 'Chưa có ngân sách kỳ tháng' : 'Tỷ lệ sử dụng ' . number_format($usedPercent, 1, ',', '.') . '%' ?></small></article>
    <article class="expense-kpi"><div class="expense-kpi-label">CHI PHÍ PHÁT SINH <span class="kpi-icon kpi-orange">⌁</span></div><strong><?= e(money_vnd($dashboard['costs']['expense_total'] ?? 0)) ?></strong><small>Đã duyệt và đã thanh toán</small></article>
</section>
<div class="expense-chart-grid">
    <section class="panel expense-chart-panel"><div class="panel-heading"><div><h2>Xu hướng chi phí phát sinh</h2><p class="muted">6 tháng kết thúc tại kỳ đang chọn · VND</p></div><span class="chart-badge">6 THÁNG</span></div>
        <?php
        $maxTrend = max(array_merge([1], array_map(static fn(array $item): float => (float) $item['total'], $dashboard['trend'])));
        $trendPoints = [];
        foreach ($dashboard['trend'] as $index => $item) {
            $x = 40 + ($index * 104);
            $y = 140 - ((float) $item['total'] / $maxTrend * 112);
            $trendPoints[] = number_format($x, 1, '.', '') . ',' . number_format($y, 1, '.', '');
        }
        ?>
        <div class="expense-line-chart" role="img" aria-label="Biểu đồ đường xu hướng chi phí phát sinh 6 tháng">
            <svg viewBox="0 0 600 170" preserveAspectRatio="none" aria-hidden="true">
                <path class="line-grid" d="M30 30H590 M30 85H590 M30 140H590"></path>
                <polyline class="expense-line" points="<?= e(implode(' ', $trendPoints)) ?>"></polyline>
                <?php foreach ($dashboard['trend'] as $index => $item): ?><circle class="expense-line-point" cx="<?= 40 + $index * 104 ?>" cy="<?= number_format(140 - ((float) $item['total'] / $maxTrend * 112), 1, '.', '') ?>" r="4"><title><?= e($item['label'] . ': ' . money_vnd($item['total'])) ?></title></circle><?php endforeach; ?>
            </svg>
            <div class="expense-line-labels"><?php foreach ($dashboard['trend'] as $item): ?><span><?= e($item['label']) ?></span><?php endforeach; ?></div>
        </div>
    </section>
    <section class="panel expense-chart-panel"><div class="panel-heading"><div><h2>Cơ cấu khoản chi</h2><p class="muted">Tỷ trọng chi phí đã duyệt trong kỳ</p></div><span class="chart-badge">VND</span></div>
        <?php $categoryTotal = array_sum(array_map(static fn(array $row): float => (float) $row['total'], $dashboard['categories'])); ?>
        <?php if ($categoryTotal <= 0): ?><div class="expense-empty-chart"><span>◉</span><strong>Chưa có khoản chi được duyệt</strong><small>Dữ liệu biểu đồ được lấy từ giao dịch thực tế.</small></div><?php else: ?>
            <?php
            $pieRows = array_slice($dashboard['categories'], 0, 10);
            $otherTotal = array_sum(array_map(static fn(array $row): float => (float) $row['total'], array_slice($dashboard['categories'], 10)));
            if ($otherTotal > 0) {
                $pieRows[] = ['name' => 'Khoản chi khác', 'total' => $otherTotal];
            }
            $pieColors = ['#4e70df','#36a57d','#e3a34b','#8b68d3','#39a1b3','#e26b59','#7791aa','#be6eaa','#76964f','#9a7b51','#778095'];
            $angle = 0.0;
            $segments = [];
            foreach ($pieRows as $index => $row) {
                $end = $angle + ((float) $row['total'] / $categoryTotal * 360);
                $segments[] = $pieColors[$index] . ' ' . number_format($angle, 2, '.', '') . 'deg ' . number_format($end, 2, '.', '') . 'deg';
                $angle = $end;
            }
            ?>
            <div class="expense-donut-layout"><div class="expense-donut" style="background:conic-gradient(<?= e(implode(',', $segments)) ?>)" role="img" aria-label="Biểu đồ tròn tỷ trọng các khoản chi"><span><strong><?= e(money_vnd($categoryTotal)) ?></strong><small>TỔNG KHOẢN CHI</small></span></div><div class="expense-legend"><?php foreach($pieRows as $index=>$row): ?><div><i style="background:<?= e($pieColors[$index]) ?>"></i><span><?= e($row['name']) ?></span><strong><?= number_format((float)$row['total']/$categoryTotal*100,1,',','.') ?>%</strong></div><?php endforeach; ?></div></div>
        <?php endif; ?>
    </section>
    <section class="panel expense-chart-panel department-chart-panel"><div class="panel-heading"><div><h2>Chi phí theo phòng ban</h2><p class="muted">Lương, phụ cấp và khoản chi được duyệt</p></div><span class="chart-badge"><?= count($dashboard['departments']) ?> PHÒNG BAN</span></div>
        <?php $maxDept = max(array_merge([1], array_map(static fn(array $item): float => (float) $item['total'], $dashboard['departments']))); ?>
        <?php if (!$dashboard['departments']): ?><div class="expense-empty-chart"><span>▤</span><strong>Chưa có dữ liệu phòng ban</strong><small>Chỉ số hiện ra khi có dữ liệu chi phí thực tế.</small></div><?php else: ?><div class="department-cost-list"><?php foreach (array_slice($dashboard['departments'],0,10) as $item): ?><div class="department-cost-row"><div class="department-cost-label"><span><?= e($item['name']) ?></span><strong><?= e(money_vnd($item['total'])) ?></strong></div><div class="category-track"><i style="width:<?= (int) round(((float) $item['total'] / $maxDept) * 100) ?>%"></i></div><small><?= (int) $item['headcount'] ?> nhân viên · <?= e(money_vnd($item['average'])) ?>/người</small></div><?php endforeach; ?></div><?php endif; ?>
    </section>
    <section class="panel expense-chart-panel budget-chart-panel"><div class="panel-heading"><div><h2>Ngân sách và thực chi</h2><p class="muted">Tiến độ sử dụng ngân sách tháng</p></div><a class="text-link" href="<?= e(url('budgets')) ?>">Chi tiết →</a></div>
        <?php if ((float) $dashboard['budget']['amount'] <= 0): ?><div class="expense-empty-chart"><span>▤</span><strong>Chưa có ngân sách được thiết lập</strong><small>Thiết lập ngân sách tháng để bắt đầu theo dõi.</small></div><?php else: ?><div class="budget-meter"><div class="budget-meter-label"><span>Đã sử dụng</span><strong><?= number_format((float) $usedPercent, 1, ',', '.') ?>%</strong></div><div class="budget-meter-track"><i class="<?= $usedPercent >= 100 ? 'over' : ($usedPercent >= 80 ? 'warning' : '') ?>" style="width:<?= min(100, (float) $usedPercent) ?>%"></i></div><div class="budget-meter-values"><span>Đã chi <b><?= e(money_vnd($dashboard['total'])) ?></b></span><span>Ngân sách <b><?= e(money_vnd($dashboard['budget']['amount'])) ?></b></span></div></div><div class="budget-breakdown"><span>Ngân sách công ty<strong><?= e(money_vnd($dashboard['budget']['company'])) ?></strong></span><span>Phân bổ phòng ban<strong><?= e(money_vnd($dashboard['budget']['departments'])) ?></strong></span><span>Ngân sách năm<strong><?= e(money_vnd($dashboard['budget']['annual'])) ?></strong></span></div><?php endif; ?>
    </section>
</div>
<section class="panel expense-table-panel">
    <div class="panel-heading expense-table-heading"><div><h2>Chi phí theo nhân viên</h2><p class="muted"><?= $canPayroll ? 'Bảng lương và các khoản chi đã duyệt' : 'Các khoản chi đã duyệt' ?> · <?= e($period) ?></p></div><a class="text-link" href="<?= e(url('expenses/export?' . http_build_query($filters))) ?>">Xuất dữ liệu →</a></div>
    <div class="table-wrap"><table class="expense-table"><thead><tr><th>NHÂN VIÊN</th><th>PHÒNG BAN</th><?php if($canPayroll): ?><th>LƯƠNG CƠ BẢN</th><?php endif; ?><th>PHỤ CẤP</th><th>THƯỞNG</th><th>CÔNG TÁC PHÍ</th><th>CHI PHÍ KHÁC</th><th>TỔNG CHI PHÍ</th></tr></thead><tbody>
    <?php foreach ($dashboard['employees'] as $employee): ?><tr><td><div class="person-cell"><span class="avatar avatar-table"><?= e(mb_substr($employee['full_name'],0,1)) ?></span><span><strong><?= e($employee['full_name']) ?></strong><small><?= e($employee['employee_code']) ?> · <?= e($employee['position_name'] ?? '—') ?></small></span></div></td><td><?= e($employee['department_name'] ?? '—') ?></td><?php if($canPayroll): ?><td><?= e(money_vnd($employee['base_salary'])) ?></td><?php endif; ?><td><?= e(money_vnd((float) ($canPayroll ? $employee['salary_allowance'] : 0) + (float) $employee['allowances'])) ?></td><td><?= e(money_vnd((float) ($canPayroll ? $employee['salary_bonus'] : 0) + (float) $employee['bonuses'])) ?></td><td><?= e(money_vnd($employee['travel'])) ?></td><td><?= e(money_vnd($employee['other_cost'])) ?></td><td><strong class="expense-total"><?= e(money_vnd($employee['total_cost'])) ?></strong></td></tr><?php endforeach; ?>
    <?php if (!$dashboard['employees']): ?><tr><td colspan="<?= $canPayroll ? 8 : 7 ?>"><div class="empty-state"><span>◉</span><strong>Chưa có dữ liệu chi phí nhân viên trong kỳ này</strong><p>Thêm kỳ lương hoặc giao dịch đã duyệt để xem tổng hợp chi phí.</p></div></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<section class="panel expense-table-panel transaction-panel">
    <div class="panel-heading expense-table-heading"><div><h2>Giao dịch chi phí</h2><p class="muted"><?= number_format($listing['total']) ?> giao dịch phù hợp bộ lọc</p></div></div>
    <form class="filter-row expense-filter-row" method="get" action="<?= e(url('expenses')) ?>">
        <input type="hidden" name="period" value="<?= e($filters['period']) ?>">
        <label class="search-box"><span>⌕</span><input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Tìm mã giao dịch, nhân viên..."></label>
        <select name="department"><option value="">Tất cả phòng ban</option><?php foreach ($departments as $item): ?><option value="<?= (int) $item['id'] ?>" <?= $filters['department'] == $item['id'] ? 'selected' : '' ?>><?= e($item['name']) ?></option><?php endforeach; ?></select>
        <select name="category"><option value="">Tất cả khoản chi</option><?php foreach ($categories as $item): ?><option value="<?= (int) $item['id'] ?>" <?= $filters['category'] == $item['id'] ? 'selected' : '' ?>><?= e($item['name']) ?></option><?php endforeach; ?></select>
        <select name="status"><option value="">Mọi trạng thái</option><?php foreach (['pending_manager'=>'Chờ trưởng phòng','pending_accounting'=>'Chờ kế toán','pending_executive'=>'Chờ ban giám đốc','approved'=>'Đã duyệt','paid'=>'Đã thanh toán','rejected'=>'Từ chối'] as $key=>$label): ?><option value="<?= $key ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
        <button class="button button-outline" type="submit">Lọc</button>
    </form>
    <div class="table-wrap"><table class="expense-table transactions"><thead><tr><th>MÃ GIAO DỊCH</th><th>NGÀY</th><th>NHÂN VIÊN / PHÒNG BAN</th><th>LOẠI CHI</th><th>SỐ TIỀN</th><th>TRẠNG THÁI</th><th></th></tr></thead><tbody>
    <?php foreach ($listing['rows'] as $row): ?><tr><td><a class="transaction-code" href="<?= e(url('expenses/history?id=' . (int) $row['id'])) ?>"><?= e($row['transaction_code']) ?></a><small class="row-subline"><?= e($row['description']) ?></small></td><td><?= e(date('d/m/Y',strtotime($row['expense_date']))) ?></td><td><strong><?= e($row['full_name']) ?></strong><small class="row-subline"><?= e($row['department_name'] ?? '—') ?> · <?= e($row['employee_code']) ?></small></td><td><?= e($row['category_name']) ?></td><td><strong class="expense-total"><?= e(money_vnd($row['amount'])) ?></strong></td><td><span class="expense-status status-<?= e($row['status']) ?>"><?= e(ExpenseController::statusLabel($row['status'])) ?></span></td><td class="actions">
        <?php if ($row['status']==='pending_manager' && (can('expenses.create') || (can('expenses.create_self') && (int) $row['proposed_by']===(int) current_user()['id']))): ?><a class="icon-button" href="<?= e(url('expenses/form?id='.(int)$row['id'])) ?>" title="Sửa đề xuất">↗</a><form method="post" action="<?= e(url('expenses/remove')) ?>" data-confirm="Thu hồi đề xuất này? Lịch sử vẫn được lưu."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="icon-button danger" type="submit" title="Thu hồi">⌫</button></form><?php endif; ?>
        <?php if ($row['status']==='approved' && can('expenses.pay')): ?><form method="post" action="<?= e(url('expenses/pay')) ?>" data-confirm="Xác nhận giao dịch này đã được thanh toán?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input class="payment-reference" name="payment_reference" maxlength="120" placeholder="Mã thanh toán (tùy chọn)"><button class="button button-small button-pay" type="submit">Đã thanh toán</button></form><?php endif; ?>
    </td></tr><?php endforeach; ?>
    <?php if (!$listing['rows']): ?><tr><td colspan="7"><div class="empty-state"><span>⌁</span><strong>Không có giao dịch phù hợp</strong><p>Thử điều chỉnh bộ lọc hoặc tạo đề xuất chi phí mới.</p></div></td></tr><?php endif; ?>
    </tbody></table></div>
    <div class="table-footer"><span>Hiển thị <?= count($listing['rows']) ?> / <?= number_format($listing['total']) ?> giao dịch</span><div class="pagination"><?php for($i=1;$i<=$listing['pages'];$i++): ?><a class="<?= $page===$i?'current':'' ?>" href="<?= e(url('expenses?'.http_build_query(array_merge($filters,['page'=>$i])))) ?>"><?= $i ?></a><?php endfor; ?></div></div>
</section>
<?php $content = ob_get_clean(); require ROOT_PATH . '/resources/views/layouts/app.php'; ?>
