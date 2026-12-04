<?php
$rows = isset($rows) && is_array($rows) ? $rows : [];
$departments = isset($departments) && is_array($departments) ? $departments : [];
$canManage = isset($canManage) ? (bool) $canManage : false;
$year = isset($year) ? (int) $year : (int) date('Y');
$month = isset($month) ? (int) $month : (int) date('n');
ob_start();
?>
<div class="page-heading"><div><div class="eyebrow">KIỂM SOÁT CHI PHÍ</div><h1>Ngân sách nhân sự</h1><p class="muted">Theo dõi ngân sách tháng, năm và mức chi thực tế theo từng phạm vi.</p></div><a class="button button-outline" href="<?= e(url('expenses')) ?>">← Tổng quan chi phí</a></div>
<form class="expense-period" method="get" action="<?= e(url('budgets')) ?>"><label for="budget-month">Kỳ xem</label><input id="budget-month" type="month" name="month" value="<?= e(sprintf('%04d-%02d',$year,$month)) ?>"><button class="button button-outline" type="submit">Cập nhật</button></form>
<?php if($canManage): ?><section class="panel budget-editor"><div class="panel-heading"><div><h2>Thiết lập ngân sách</h2><p class="muted">Cập nhật ngân sách công ty hoặc phân bổ riêng cho phòng ban.</p></div></div><form class="form-grid budget-form" method="post" action="<?= e(url('budgets/save')) ?>"><?= csrf_field() ?>
    <label>Phạm vi ngân sách<select name="department_id"><option value="">Toàn công ty</option><?php foreach($departments as $department): ?><option value="<?= (int)$department['id'] ?>"><?= e($department['name']) ?></option><?php endforeach; ?></select></label>
    <label>Chu kỳ<select name="period_type"><option value="monthly">Hàng tháng</option><option value="annual">Hàng năm</option></select></label>
    <label>Tháng<input type="number" name="period_month" min="1" max="12" value="<?= (int)$month ?>"></label>
    <label>Năm<input type="number" name="period_year" min="2020" max="2100" value="<?= (int)$year ?>" required></label>
    <label>Ngân sách (VND)<input type="number" name="amount" min="1" step="1" required placeholder="VD: 500.000.000"></label>
    <label>Ghi chú<input name="notes" maxlength="500" placeholder="Không bắt buộc"></label>
    <div class="budget-form-action"><button class="button button-primary" type="submit">Lưu ngân sách</button></div>
</form></section><?php endif; ?>
<section class="panel expense-table-panel budget-list-panel"><div class="panel-heading expense-table-heading"><div><h2>Ngân sách và mức sử dụng</h2><p class="muted">Kỳ <?= e(sprintf('%02d/%04d',$month,$year)) ?> · Chi phí thực tế chỉ tính giao dịch đã duyệt hoặc thanh toán.</p></div></div>
    <div class="table-wrap"><table class="expense-table"><thead><tr><th>PHẠM VI</th><th>CHU KỲ</th><th>NGÂN SÁCH</th><th>THỰC CHI</th><th>CÒN LẠI</th><th>MỨC SỬ DỤNG</th></tr></thead><tbody>
    <?php foreach($rows as $row): $percent=(float)$row['amount']>0?((float)$row['spent']/(float)$row['amount'])*100:0; ?><tr><td><strong><?= e($row['department_name']??'Toàn công ty') ?></strong></td><td><?= $row['period_type']==='annual'?'Năm '.$year:sprintf('%02d/%04d',(int)$row['period_month'],(int)$row['period_year']) ?></td><td><?= e(money_vnd($row['amount'])) ?></td><td><?= e(money_vnd($row['spent'])) ?></td><td><strong class="<?= $percent>=100?'budget-over-text':'' ?>"><?= e(money_vnd((float)$row['amount']-(float)$row['spent'])) ?></strong></td><td><div class="budget-list-meter"><div class="budget-meter-track"><i class="<?= $percent>=100?'over':($percent>=80?'warning':'') ?>" style="width:<?= min(100,$percent) ?>%"></i></div><strong><?= number_format($percent,1,',','.') ?>%</strong></div></td></tr><?php endforeach; ?>
    <?php if(!$rows): ?><tr><td colspan="6"><div class="empty-state"><span>▤</span><strong>Chưa có ngân sách cho kỳ này</strong><p><?php if($canManage): ?>Tạo ngân sách ở trên để theo dõi chi phí và cảnh báo hạn mức.<?php else: ?>Liên hệ kế toán hoặc quản trị viên để cập nhật ngân sách.<?php endif; ?></p></div></td></tr><?php endif; ?>
    </tbody></table></div>
    <div class="budget-warning-legend"><span><i class="legend-dot green"></i>Dưới 80%</span><span><i class="legend-dot amber"></i>Cảnh báo từ 80%</span><span><i class="legend-dot red"></i>Đạt/vượt 100%</span></div>
</section>
<?php $content=ob_get_clean(); require ROOT_PATH . '/resources/views/layouts/app.php'; ?>
