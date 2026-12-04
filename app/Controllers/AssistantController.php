<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\HrAssistant;

final class AssistantController
{
    public static function ask(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (!current_user()) {
            http_response_code(401);
            echo json_encode(['error' => 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $status = db()->prepare('SELECT status,must_change_password FROM users WHERE id=?');
        $status->execute([(int) current_user()['id']]);
        $account = $status->fetch();
        if (!$account || $account['status'] !== 'active') {
            $_SESSION = [];
            session_destroy();
            http_response_code(401);
            echo json_encode(['error' => 'Tài khoản không còn hoạt động. Vui lòng đăng nhập lại.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if ((bool) $account['must_change_password']) {
            http_response_code(403);
            echo json_encode(['error' => 'Vui lòng đổi mật khẩu trước khi sử dụng trợ lý.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
            http_response_code(419);
            echo json_encode(['error' => 'Phiên làm việc không hợp lệ. Hãy tải lại trang và thử lại.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $question = trim((string) ($_POST['question'] ?? ''));
        if ($question === '' || mb_strlen($question, 'UTF-8') > 500) {
            http_response_code(422);
            echo json_encode(['error' => 'Câu hỏi không được để trống và tối đa 500 ký tự.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $resolvedQuestion = HrAssistant::withContext($question, $_SESSION['assistant_last_question'] ?? null);
        $sensitive = HrAssistant::isSensitiveQuestion($resolvedQuestion);
        $result = HrAssistant::answer($resolvedQuestion);
        $title = mb_strtolower($result['title'], 'UTF-8');
        if (!str_contains($title, 'chưa') && !str_contains($title, 'không đủ quyền')) {
            $_SESSION['assistant_last_question'] = $resolvedQuestion;
        }
        audit(
            $sensitive ? 'assistant.salary_query' : 'assistant.query',
            'hr_assistant',
            null,
            ['title' => $result['title'], 'period' => $result['period'], 'sensitive' => $sensitive]
        );
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
