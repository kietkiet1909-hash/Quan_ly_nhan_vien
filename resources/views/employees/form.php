<?php
$employee = isset($employee) && is_array($employee) ? $employee : [];
$departments = isset($departments) && is_array($departments) ? $departments : [];
$positions = isset($positions) && is_array($positions) ? $positions : [];
$old = isset($_SESSION['_old']) && is_array($_SESSION['_old']) ? $_SESSION['_old'] : [];
unset($_SESSION['_old']);
$values = array_merge($employee, $old);
$editing = !empty($employee['id']);
ob_start();
?>
<div class="page-heading"><div><div class="eyebrow"><a href="<?= e(url('employees')) ?>">NHÂN VIÊN</a> / HỒ SƠ</div><h1><?= $editing ? 'Cập nhật hồ sơ' : 'Thêm nhân viên mới' ?></h1><p class="muted">Các trường có dấu * là bắt buộc.</p></div><a class="button button-outline" href="<?= e(url('employees')) ?>">← Quay lại</a></div>
<form class="panel form-panel" method="post" action="<?= e(url('employees/save')) ?>">
    <?= csrf_field() ?><?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $employee['id'] ?>"><?php endif; ?>
    <h2>Thông tin cơ bản</h2><div class="form-grid">
        <label>Mã nhân viên *<input name="employee_code" required maxlength="40" value="<?= e($values['employee_code'] ?? '') ?>" placeholder="VD: PD-001"></label>
        <label>Họ và tên *<input name="full_name" required maxlength="150" value="<?= e($values['full_name'] ?? '') ?>"></label>
        <label>Email công việc *<input type="email" name="email" required maxlength="190" value="<?= e($values['email'] ?? '') ?>"></label>
        <label>Số điện thoại<input name="phone" maxlength="30" value="<?= e($values['phone'] ?? '') ?>"></label>
        <label>Ngày sinh<input type="date" name="birth_date" value="<?= e($values['birth_date'] ?? '') ?>"></label>
        <label>Giới tính<select name="gender"><option value="">Chưa cập nhật</option><?php foreach (['male'=>'Nam','female'=>'Nữ','other'=>'Khác'] as $key=>$label): ?><option value="<?= $key ?>" <?= ($values['gender'] ?? '') === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <label class="span-2">Địa chỉ<input name="address" maxlength="255" value="<?= e($values['address'] ?? '') ?>"></label>
        <label>Số giấy tờ tùy thân<input name="identity_number" maxlength="50" value="<?= e($values['identity_number'] ?? '') ?>"></label>
    </div>
    <h2 class="form-section-title">Công việc</h2><div class="form-grid">
        <label>Phòng ban<select name="department_id"><option value="">Chưa phân công</option><?php foreach ($departments as $item): ?><option value="<?= (int) $item['id'] ?>" <?= ($values['department_id'] ?? '') == $item['id'] ? 'selected' : '' ?>><?= e($item['name']) ?></option><?php endforeach; ?></select></label>
        <label>Chức vụ<select name="position_id"><option value="">Chưa phân công</option><?php foreach ($positions as $item): ?><option value="<?= (int) $item['id'] ?>" <?= ($values['position_id'] ?? '') == $item['id'] ? 'selected' : '' ?>><?= e($item['name']) ?></option><?php endforeach; ?></select></label>
        <label>Ngày vào làm *<input type="date" name="hire_date" required value="<?= e($values['hire_date'] ?? '') ?>"></label>
        <label>Loại hợp đồng<input name="contract_type" maxlength="60" value="<?= e($values['contract_type'] ?? '') ?>" placeholder="VD: Toàn thời gian"></label>
        <label>Trạng thái<select name="employment_status"><?php foreach (['working'=>'Đang làm việc','on_leave'=>'Nghỉ phép','resigned'=>'Đã nghỉ việc'] as $key=>$label): ?><option value="<?= $key ?>" <?= ($values['employment_status'] ?? 'working') === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
    </div>
    <h2 class="form-section-title">Liên hệ khẩn cấp & ghi chú</h2><div class="form-grid">
        <label>Họ tên liên hệ<input name="emergency_contact_name" maxlength="150" value="<?= e($values['emergency_contact_name'] ?? '') ?>"></label>
        <label>Số điện thoại liên hệ<input name="emergency_contact_phone" maxlength="30" value="<?= e($values['emergency_contact_phone'] ?? '') ?>"></label>
        <label class="span-2">Ghi chú<textarea name="notes" rows="3"><?= e($values['notes'] ?? '') ?></textarea></label>
    </div><div class="form-actions"><a class="button button-outline" href="<?= e(url('employees')) ?>">Hủy</a><button type="submit" class="button button-primary">Lưu hồ sơ</button></div>
</form>
<?php $content = ob_get_clean(); require ROOT_PATH . '/resources/views/layouts/app.php'; ?>
