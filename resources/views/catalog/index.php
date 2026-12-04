<?php
$rows = isset($rows) && is_array($rows) ? $rows : [];
$title = $title ?? 'Cơ cấu tổ chức';
$type = $type ?? $active ?? throw new RuntimeException('Thiếu loại danh mục.');
ob_start();
?>
<div class="page-heading"><div><div class="eyebrow">CƠ CẤU TỔ CHỨC</div><h1><?= e($title) ?></h1><p class="muted">Quản lý danh mục và theo dõi số lượng nhân viên.</p></div><a class="button button-primary" href="<?= e(url($type . '/form')) ?>">＋ Thêm <?= $type === 'departments' ? 'phòng ban' : 'chức vụ' ?></a></div>
<section class="panel data-panel"><div class="table-wrap"><table><thead><tr><th>TÊN</th><th>MÔ TẢ</th><th>NHÂN VIÊN</th><th>TRẠNG THÁI</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><strong><?= e($row['name']) ?></strong></td><td class="description-cell"><?= e($row['description'] ?: '—') ?></td><td><?= number_format((int) $row['employee_count']) ?></td><td><span class="status status-<?= e($row['status']) ?>"><?= $row['status'] === 'active' ? 'Đang hoạt động' : 'Ngừng hoạt động' ?></span></td><td class="actions"><a class="icon-button" href="<?= e(url($type . '/form?id=' . (int) $row['id'])) ?>" aria-label="Sửa">↗</a></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><span>▦</span><strong>Danh mục đang trống</strong><p>Thêm mục đầu tiên để bắt đầu quản lý.</p></div></td></tr><?php endif; ?>
</tbody></table></div><div class="table-footer"><span><?= count($rows) ?> mục</span><span class="muted">Danh mục được lưu trong cơ sở dữ liệu</span></div></section>
<?php $content = ob_get_clean(); require ROOT_PATH . '/resources/views/layouts/app.php'; ?>
