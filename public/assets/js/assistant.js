(() => {
    const panel = document.querySelector('[data-assistant-panel]');
    const launcher = document.querySelector('[data-assistant-open]');
    const closeButton = document.querySelector('[data-assistant-close]');
    const messages = document.querySelector('[data-assistant-messages]');
    const form = document.querySelector('[data-assistant-form]');
    const input = form?.querySelector('textarea[name="question"]');
    const send = form?.querySelector('button[type="submit"]');
    if (!panel || !launcher || !messages || !form || !input || !send) return;

    const historyKey = `peopledesk-assistant-${form.dataset.userId || 'user'}`;
    const history = [];
    const setOpen = (open) => {
        panel.classList.toggle('is-open', open);
        panel.setAttribute('aria-hidden', String(!open));
        launcher.setAttribute('aria-expanded', String(open));
        if (open) input.focus();
    };
    const scrollToEnd = () => { messages.scrollTop = messages.scrollHeight; };
    const text = (tag, value, className) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        node.textContent = value ?? '';
        return node;
    };
    const saveHistory = () => {
        try { sessionStorage.setItem(historyKey, JSON.stringify(history.slice(-20))); } catch {}
    };
    const addMessage = (className) => {
        const node = document.createElement('article');
        node.className = `assistant-message ${className}`;
        messages.append(node);
        return node;
    };
    const addUserMessage = (question) => {
        const node = addMessage('assistant-message-user');
        node.textContent = question;
        history.push({ role: 'user', text: question });
        scrollToEnd();
    };
    const renderTable = (container, table) => {
        if (!table?.columns || !Array.isArray(table.rows) || table.rows.length === 0) return;
        const wrapper = document.createElement('div');
        wrapper.className = 'table-wrap';
        const element = document.createElement('table');
        element.className = 'assistant-result-table';
        const head = document.createElement('thead');
        const headerRow = document.createElement('tr');
        Object.values(table.columns).forEach((label) => headerRow.append(text('th', label)));
        head.append(headerRow);
        const body = document.createElement('tbody');
        table.rows.forEach((row) => {
            const tr = document.createElement('tr');
            Object.keys(table.columns).forEach((key) => {
                let value = row[key] ?? '—';
                const numeric = Number(value);
                if (value !== '—' && Number.isFinite(numeric) && /salary|payroll|amount|bonus|allowance|deduction/i.test(key)) {
                    value = `${new Intl.NumberFormat('vi-VN').format(numeric)} ₫`;
                }
                tr.append(text('td', String(value)));
            });
            body.append(tr);
        });
        element.append(head, body);
        wrapper.append(element);
        container.append(wrapper);
    };
    const renderChart = (container, chart) => {
        if (!chart || !Array.isArray(chart.labels) || !Array.isArray(chart.values) || !chart.labels.length) return;
        const section = document.createElement('div');
        section.className = 'assistant-chart';
        section.append(text('strong', chart.label || 'Biểu đồ', 'assistant-chart-title'));
        const max = Math.max(...chart.values.map((value) => Math.abs(Number(value) || 0)), 1);
        chart.labels.forEach((label, index) => {
            const row = document.createElement('div');
            row.className = 'assistant-chart-row';
            const name = text('span', label, 'assistant-chart-label');
            name.title = label;
            const track = document.createElement('span');
            track.className = 'assistant-chart-track';
            const bar = document.createElement('span');
            bar.style.width = `${Math.max(3, Math.abs(Number(chart.values[index]) || 0) / max * 100)}%`;
            track.append(bar);
            const value = Number(chart.values[index]) || 0;
            const display = /lương|salary|payroll/i.test(chart.label || '')
                ? `${new Intl.NumberFormat('vi-VN').format(value)} ₫`
                : new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 2 }).format(value);
            row.append(name, track, text('span', display, 'assistant-chart-value'));
            section.append(row);
        });
        container.append(section);
    };
    const addAnswer = (data) => {
        const node = addMessage('assistant-message-bot');
        node.append(text('strong', data.title || 'Kết quả phân tích', 'assistant-response-title'));
        if (data.period) node.append(text('p', `Kỳ dữ liệu: ${data.period}`, 'assistant-response-period'));
        node.append(text('p', data.answer || 'Không có kết quả.'));
        if (Array.isArray(data.metrics) && data.metrics.length) {
            const grid = document.createElement('div');
            grid.className = 'assistant-metrics';
            data.metrics.forEach((metric) => {
                const card = document.createElement('div');
                card.className = 'assistant-metric';
                card.append(text('small', metric.label), text('strong', metric.value));
                grid.append(card);
            });
            node.append(grid);
        }
        renderTable(node, data.table);
        renderChart(node, data.chart);
        if (Array.isArray(data.suggestions) && data.suggestions.length) {
            const suggestions = document.createElement('div');
            suggestions.className = 'assistant-suggestions';
            data.suggestions.slice(0, 3).forEach((suggestion) => {
                const button = text('button', suggestion);
                button.type = 'button';
                button.addEventListener('click', () => ask(suggestion));
                suggestions.append(button);
            });
            node.append(suggestions);
        }
        history.push({ role: 'assistant', text: data.answer || 'Không có kết quả.' });
        saveHistory();
        scrollToEnd();
    };
    const typing = () => {
        const node = addMessage('assistant-message-bot assistant-typing');
        node.append(text('span', ' '), text('span', ' '), text('span', ' '), text('span', 'Đang phân tích dữ liệu...'));
        return node;
    };
    const ask = async (question) => {
        const value = question.trim();
        if (!value || send.disabled) return;
        addUserMessage(value);
        input.value = '';
        send.disabled = true;
        const indicator = typing();
        const body = new FormData(form);
        body.set('question', value);
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body,
                headers: { 'X-CSRF-Token': body.get('_csrf') || '' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            const data = await response.json();
            indicator.remove();
            if (!response.ok) throw new Error(data.error || 'Không thể xử lý câu hỏi.');
            addAnswer(data);
        } catch (error) {
            indicator.remove();
            const node = addMessage('assistant-message-bot');
            node.textContent = error instanceof Error ? error.message : 'Có lỗi khi kết nối trợ lý.';
        } finally {
            send.disabled = false;
            input.focus();
        }
    };

    try {
        const saved = JSON.parse(sessionStorage.getItem(historyKey) || '[]');
        if (Array.isArray(saved)) {
            saved.forEach((entry) => {
                const node = addMessage(entry.role === 'user' ? 'assistant-message-user' : 'assistant-message-bot');
                node.textContent = entry.text || '';
                history.push(entry);
            });
        }
    } catch {}
    launcher.addEventListener('click', () => setOpen(!panel.classList.contains('is-open')));
    closeButton?.addEventListener('click', () => setOpen(false));
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        ask(input.value);
    });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            form.requestSubmit();
        }
        if (event.key === 'Escape') setOpen(false);
    });
    messages.querySelectorAll('[data-assistant-suggestions] button').forEach((button) => {
        button.addEventListener('click', () => ask(button.textContent || ''));
    });
})();
