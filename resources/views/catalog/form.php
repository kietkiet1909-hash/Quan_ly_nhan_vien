<?php
$type = $type ?? $active ?? throw new RuntimeException('Thiếu loại danh mục.');
$formRow = isset($row) && is_array($row) ? $row : [];
$editing = !empty($formRow['id']);
$title = $title ?? ($editing ? 'Cập nhật' : 'Thêm mới');
ob_start();
?>
<div class="page-heading"><div><div class="eyebrow"><a href="<?= e(url($type)) ?>"><?= e(strtoupper($title)) ?></a></div><h1><?= e($title) ?> <?= $type === 'departments' ? 'phòng ban' : 'chức vụ' ?></h1><p class="muted">Cập nhật danh mục tổ chức của doanh nghiệp.</p></div><a class="button button-outline" href="<?= e(url($type)) ?>">← Quay lại</a></div>
<form class="panel form-panel compact-form" method="post" action="<?= e(url($type . '/save')) ?>"><?= csrf_field() ?><?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $formRow['id'] ?>"><?php endif; ?>
    <div class="form-grid"><label class="span-2">Tên *<input name="name" required maxlength="120" value="<?= e($formRow['name'] ?? '') ?>" autofocus></label><label class="span-2">Mô tả<textarea name="description" rows="4"><?= e($formRow['description'] ?? '') ?></textarea></label><label>Trạng thái<select name="status"><option value="active" <?= ($formRow['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Đang hoạt động</option><option value="inactive" <?= ($formRow['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Ngừng hoạt động</option></select></label></div>
    <div class="form-actions"><a class="button button-outline" href="<?= e(url($type)) ?>">Hủy</a><button type="submit" class="button button-primary">Lưu thay đổi</button></div>
</form>
<?php $content = ob_get_clean(); require ROOT_PATH . '/resources/views/layouts/app.php'; ?>
