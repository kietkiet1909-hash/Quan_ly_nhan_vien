<?php $assistantUser = current_user() ?? []; ?>
<button class="assistant-launcher" type="button" data-assistant-open aria-label="Mở AI HR Assistant" aria-expanded="false">
    <span aria-hidden="true">✦</span><span class="assistant-launcher-label">AI HR</span>
</button>
<section class="assistant-panel" data-assistant-panel aria-label="AI HR Assistant" aria-hidden="true">
    <header class="assistant-header">
        <span class="assistant-avatar">✦</span>
        <span class="assistant-heading"><strong>AI HR Assistant</strong><small>Phân tích từ dữ liệu HRM</small></span>
        <button type="button" class="assistant-close" data-assistant-close aria-label="Đóng trợ lý">×</button>
    </header>
    <div class="assistant-messages" data-assistant-messages aria-live="polite">
        <article class="assistant-message assistant-message-bot">
            <strong>Xin chào <?= e($assistantUser['name'] ?? '') ?>!</strong>
            <p>Tôi có thể thống kê hồ sơ, nghỉ phép và lương trong phạm vi quyền của bạn. Câu trả lời được tính từ dữ liệu hiện có; tôi không tự tạo số liệu.</p>
        </article>
        <div class="assistant-suggestions" data-assistant-suggestions>
            <button type="button">Tổng số nhân viên hiện tại?</button>
            <button type="button">Nhân viên nào nghỉ nhiều nhất tháng này?</button>
            <?php if (can('salary.view') || can('expenses.payroll_view')): ?><button type="button">Top 10 nhân viên có lương cao nhất?</button><?php endif; ?>
            <button type="button">Ai đạt KPI cao nhất?</button>
        </div>
    </div>
    <form class="assistant-form" data-assistant-form data-user-id="<?= (int) ($assistantUser['id'] ?? 0) ?>" action="<?= e(url('assistant/ask')) ?>">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <label class="sr-only" for="assistant-question">Câu hỏi cho AI HR Assistant</label>
        <textarea id="assistant-question" name="question" rows="1" maxlength="500" placeholder="Hỏi về nhân sự, nghỉ phép, lương..." required></textarea>
        <button type="submit" aria-label="Gửi câu hỏi">➤</button>
    </form>
    <footer class="assistant-footnote">Dữ liệu hiển thị tuân theo quyền truy cập của tài khoản.</footer>
</section>
