<?php
$expense = isset($expense) && is_array($expense) ? $expense : [];
$employees = isset($employees) && is_array($employees) ? $employees : [];
$categories = isset($categories) && is_array($categories) ? $categories : [];
$old = isset($_SESSION['_old']) && is_array($_SESSION['_old']) ? $_SESSION['_old'] : [];
unset($_SESSION['_old']);
$values = array_merge($expense, $old);
$editing = !empty($expense['id']);
ob_start();
?>
<div class="page-heading"><div><div class="eyebrow"><a href="<?= e(url('expenses')) ?>">CHI PHÍ</a> / ĐỀ XUẤT</div><h1><?= $editing ? 'Cập nhật đề xuất' : 'Tạo đề xuất chi phí' ?></h1><p class="muted">Giao dịch sẽ được gửi trưởng phòng, kế toán và ban giám đốc theo hạn mức duyệt.</p></div><a class="button button-outline" href="<?= e(url('expenses')) ?>">← Quay lại</a></div>
<?php if ($message=flash('error')): ?><div class="toast toast-error" role="alert"><?= e($message) ?></div><?php endif; ?>
<form class="panel form-panel expense-form-panel" method="post" action="<?= e(url('expenses/save')) ?>">
    <?= csrf_field() ?><?php if($editing): ?><input type="hidden" name="id" value="<?= (int)$expense['id'] ?>"><?php endif; ?>
    <div class="expense-form-intro"><span class="kpi-icon kpi-blue">◉</span><div><strong>Thông tin khoản chi</strong><p>Nhập chính xác thông tin để hỗ trợ phê duyệt và thanh toán.</p></div></div>
    <div class="form-grid">
        <label>Nhân viên liên quan *<select name="employee_id" required><option value="">Chọn nhân viên</option><?php foreach($employees as $employee): ?><option value="<?= (int)$employee['id'] ?>" <?= (string)($values['employee_id']??'')===(string)$employee['id']?'selected':'' ?>><?= e($employee['employee_code'].' · '.$employee['full_name']) ?></option><?php endforeach; ?></select></label>
        <label>Loại chi phí *<select name="category_id" required><option value="">Chọn loại chi phí</option><?php foreach($categories as $category): ?><option value="<?= (int)$category['id'] ?>" <?= (string)($values['category_id']??'')===(string)$category['id']?'selected':'' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></label>
        <label>Ngày phát sinh *<input type="date" name="expense_date" required value="<?= e($values['expense_date']??date('Y-m-d')) ?>"></label>
        <label>Số tiền (VND) *<input type="number" name="amount" min="1" max="999999999999" step="1" required value="<?= e($values['amount']??'') ?>" placeholder="VD: 1.500.000"></label>
        <label class="span-2">Nội dung chi phí *<textarea name="description" rows="3" maxlength="500" required placeholder="Mô tả mục đích và nội dung khoản chi"><?= e($values['description']??'') ?></textarea></label>
        <label class="span-2">Nhà cung cấp / nơi phát sinh<input name="vendor" maxlength="190" value="<?= e($values['vendor']??'') ?>" placeholder="Không bắt buộc"></label>
    </div>
    <div class="approval-steps"><strong>Quy trình phê duyệt</strong><div><span>01</span> Trưởng phòng <i>→</i><span>02</span> Kế toán <i>→</i><span>03</span> Ban giám đốc nếu đạt hạn mức</div></div>
    <div class="form-actions"><a class="button button-outline" href="<?= e(url('expenses')) ?>">Hủy</a><button type="submit" class="button button-primary"><?= $editing?'Lưu thay đổi':'Gửi đề xuất' ?></button></div>
</form>
<?php $content=ob_get_clean(); require ROOT_PATH . '/resources/views/layouts/app.php'; ?>
