<?php
use App\Controllers\ExpenseController;
$listing = isset($listing) && is_array($listing) ? $listing : [];
$listing += ['rows' => [], 'total' => 0, 'pages' => 1];
$listing['rows'] = is_array($listing['rows']) ? $listing['rows'] : [];
$page = isset($page) ? max(1, (int) $page) : 1;
ob_start();
?>
<div class="page-heading"><div><div class="eyebrow">WORKFLOW</div><h1>Phê duyệt chi phí</h1><p class="muted">Chỉ hiển thị đề xuất đang chờ cấp duyệt mà bạn được phân quyền xử lý.</p></div><a class="button button-outline" href="<?= e(url('expenses')) ?>">← Tổng quan chi phí</a></div>
<section class="panel expense-table-panel">
    <div class="panel-heading expense-table-heading"><div><h2>Hàng đợi phê duyệt</h2><p class="muted"><?= number_format($listing['total']) ?> đề xuất chờ xử lý</p></div></div>
    <div class="table-wrap"><table class="expense-table transactions"><thead><tr><th>MÃ / NGÀY</th><th>NHÂN VIÊN</th><th>LOẠI CHI</th><th>SỐ TIỀN</th><th>ĐANG CHỜ</th><th>THAO TÁC</th></tr></thead><tbody>
    <?php foreach($listing['rows'] as $row): ?><tr><td><a class="transaction-code" href="<?= e(url('expenses/history?id='.(int)$row['id'])) ?>"><?= e($row['transaction_code']) ?></a><small class="row-subline"><?= e(date('d/m/Y',strtotime($row['expense_date']))) ?> · <?= e($row['description']) ?></small></td><td><strong><?= e($row['full_name']) ?></strong><small class="row-subline"><?= e($row['department_name']??'—') ?> · <?= e($row['proposer_name']) ?></small></td><td><?= e($row['category_name']) ?></td><td><strong class="expense-total"><?= e(money_vnd($row['amount'])) ?></strong></td><td><span class="expense-status status-<?= e($row['status']) ?>"><?= e(ExpenseController::statusLabel($row['status'])) ?></span></td><td>
        <?php $canStage=match($row['status']){'pending_manager'=>can('expenses.approve_manager'),'pending_accounting'=>can('expenses.approve_accounting'),'pending_executive'=>can('expenses.approve_executive'),default=>false}; ?>
        <?php if($canStage && (int)$row['proposed_by']!==(int)current_user()['id']): ?><form class="approval-form" method="post" action="<?= e(url('approvals/decide')) ?>" data-confirm="Xác nhận duyệt đề xuất này?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="decision" value="approve"><input name="comment" maxlength="500" placeholder="Ghi chú (không bắt buộc)"><button class="button button-small button-approve" type="submit">Duyệt</button></form><form method="post" action="<?= e(url('approvals/decide')) ?>" data-confirm="Từ chối đề xuất này?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="decision" value="reject"><input name="comment" maxlength="500" placeholder="Lý do từ chối *" required><button class="button button-small button-reject" type="submit">Từ chối</button></form><?php else: ?><span class="muted">Không có thao tác</span><?php endif; ?>
    </td></tr><?php endforeach; ?>
    <?php if(!$listing['rows']): ?><tr><td colspan="6"><div class="empty-state"><span>✓</span><strong>Không có đề xuất chờ bạn duyệt</strong><p>Các khoản chi cần xử lý sẽ xuất hiện tại đây.</p></div></td></tr><?php endif; ?>
    </tbody></table></div><div class="table-footer"><span><?= number_format($listing['total']) ?> đề xuất</span><div class="pagination"><?php for($i=1;$i<=$listing['pages'];$i++): ?><a class="<?= $page===$i?'current':'' ?>" href="<?= e(url('approvals?page='.$i)) ?>"><?= $i ?></a><?php endfor; ?></div></div>
</section>
<?php $content=ob_get_clean(); require ROOT_PATH . '/resources/views/layouts/app.php'; ?>
