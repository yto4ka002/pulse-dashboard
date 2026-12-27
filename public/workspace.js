const byId = id => document.getElementById(id);
const sidebar = byId('rail');
const finder = byId('finder');
const searchBox = finder?.querySelector('input');
let pending;
document.addEventListener('click', event => {
    const button = event.target.closest('button');
    if (button?.id === 'menu') sidebar.classList.toggle('open');
    else if (!event.target.closest('aside')) sidebar?.classList.remove('open');
    if (button?.id === 'theme') {
        const root = document.documentElement;
        root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        try { localStorage.setItem('pulse-theme', root.dataset.theme); } catch {}
    }
    if (button?.id === 'find') finder.showModal();
    if (button?.hasAttribute('data-close')) button.closest('dialog').close();
    if (button?.dataset.open) {
        const dialog = byId(button.dataset.open);
        if (dialog.id === 'new' && dialog.querySelector('[name=stage]')) dialog.querySelector('[name=stage]').value = button.dataset.newstage || 'todo';
        dialog.showModal();
    }
});
document.addEventListener('keydown', e => {
    if (finder && (e.ctrlKey || e.metaKey) && e.code === 'KeyK') {
        e.preventDefault();
        if (!document.querySelector('dialog[open]')) finder.showModal();
        searchBox.focus();
    }
    if (e.key === 'Escape') sidebar?.classList.remove('open');
});
document.querySelectorAll('[data-remove]').forEach(form => form.addEventListener('submit', e => {
    if (!confirm('Удалить запись?')) e.preventDefault();
}));
searchBox?.addEventListener('input', async () => {
    pending?.abort();
    pending = new AbortController();
    const results = byId('results');
    const q = searchBox.value.trim();
    results.textContent = q ? 'Ищем…' : '';
    if (!q) return;
    try {
        const response = await fetch('/search?q=' + encodeURIComponent(q), {signal:pending.signal,headers:{Accept:'application/json'}});
        if (!response.ok) throw Error();
        const matches = await response.json();
        results.textContent = matches.length ? '' : 'Совпадений нет';
        for (const match of matches) {
            const a = document.createElement('a');
            a.className = 'line';
            a.href = match.link;
            a.textContent = match.text;
            a.onclick = () => finder.close();
            results.append(a);
        }
    } catch (e) { if (e.name !== 'AbortError') results.textContent = 'Поиск недоступен. Повторите позже.'; }
});
let moving;
document.querySelectorAll('.ticket').forEach(card => {
    card.ondragstart = e => { moving = card; e.dataTransfer.setData('text/plain',card.id); };
    card.ondragend = () => { moving = null; document.querySelectorAll('.over').forEach(n => n.classList.remove('over')); };
});
document.querySelectorAll('.lane').forEach(lane => {
    lane.ondragover = e => { if (moving) { e.preventDefault(); lane.classList.add('over'); } };
    lane.ondragleave = () => lane.classList.remove('over');
    lane.ondrop = e => {
        e.preventDefault();
        if (!moving || lane.contains(moving)) return;
        const form = byId(moving.dataset.open).querySelector('form');
        form.elements.stage.value = lane.dataset.stage;
        form.requestSubmit();
    };
});
const tip = document.createElement('div');
tip.id = 'tip';
tip.hidden = true;
document.body.append(tip);
document.querySelectorAll('[data-tip]').forEach(point => {
    point.onfocus = point.onmouseenter = () => {
        const rect = point.getBoundingClientRect();
        tip.textContent = point.dataset.tip;
        tip.hidden = false;
        tip.style.left = Math.max(4, Math.min(rect.left, innerWidth-tip.offsetWidth-8))+'px';
        tip.style.top = Math.max(4,rect.top-40)+'px';
    };
    point.onblur = point.onmouseleave = () => tip.hidden = true;
});

const aiForm = byId('ai');
aiForm?.addEventListener('submit',async event => {
    event.preventDefault();
    const output = byId('answer');
    const button = aiForm.querySelector('button');
    button.disabled = true;
    output.textContent = 'Gemini анализирует показатели…';
    try {
        const response = await fetch(aiForm.action, {method:'POST', body:new URLSearchParams(new FormData(aiForm)), headers:{Accept:'application/json'}});
        const data = await response.json();
        output.textContent = data.summary || data.error || (response.status === 429 ? 'Подождите минуту и попробуйте снова.' : 'Обновите страницу и повторите запрос.');
    } catch {
        output.textContent = 'Не удалось получить сводку. Повторите позже.';
    } finally { button.disabled = false; }
});
