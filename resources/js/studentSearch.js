export function initStudentSearch() {
    const input = document.getElementById('globalSearchInput');
    const results = document.getElementById('globalSearchResults');
    const status = document.getElementById('globalSearchStatus');
    if (!input || !results) return;

    let controller;
    let version = 0;
    let timer;
    const close = () => {
        version += 1;
        clearTimeout(timer);
        controller?.abort();
        results.classList.add('hidden');
        results.setAttribute('aria-busy', 'false');
    };
    const message = (text) => {
        results.textContent = '';
        const item = document.createElement('p');
        item.className = 'px-4 py-3 text-sm text-slate-500';
        item.textContent = text;
        results.append(item);
        results.classList.remove('hidden');
        if (status) status.textContent = text;
    };
    input.addEventListener('input', () => {
        close();
        const query = input.value.trim();
        if (query.length < 2) {
            if (status) status.textContent = '';
            return;
        }
        const current = version;
        timer = setTimeout(async () => {
            controller = new AbortController();
            message('Searching…');
            results.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(`/api/search/students?q=${encodeURIComponent(query)}`, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error('Search failed');
                const payload = await response.json();
                if (current !== version) return;
                const rows = payload.data || [];
                if (!rows.length) {
                    message('No students found.');
                    return;
                }
                results.replaceChildren();
                rows.forEach((row) => {
                    const link = document.createElement('a');
                    link.href = row.profile_url;
                    link.className = 'block min-h-11 border-b border-slate-100 px-4 py-3 hover:bg-slate-50 focus:bg-indigo-50 focus:outline focus:outline-2 focus:outline-indigo-600';
                    const name = document.createElement('p');
                    name.className = 'text-sm font-semibold text-slate-900';
                    name.textContent = `${row.name} (${row.student_id})`;
                    const detail = document.createElement('p');
                    detail.className = 'text-xs text-slate-600';
                    detail.textContent = `Father: ${row.father_name || '-'} | Class: ${row.class_name || '-'}`;
                    link.append(name, detail);
                    results.append(link);
                });
                results.classList.remove('hidden');
                if (status) status.textContent = `${rows.length} students found. Use the down arrow to browse results.`;
            } catch (error) {
                if (current === version && error.name !== 'AbortError') message('Search failed. Please try again.');
            } finally {
                if (current === version) results.setAttribute('aria-busy', 'false');
            }
        }, 300);
    });
    input.parentElement.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.stopPropagation();
            close();
            input.focus();
        }
        if (results.classList.contains('hidden') || !['ArrowDown', 'ArrowUp'].includes(event.key)) return;
        const links = [...results.querySelectorAll('a')];
        if (!links.length) return;
        event.preventDefault();
        const index = links.indexOf(document.activeElement);
        if (event.key === 'ArrowDown') links[(index + 1) % links.length].focus();
        else if (index <= 0) input.focus();
        else links[index - 1].focus();
    });
    input.parentElement.addEventListener('focusout', (event) => {
        if (!input.parentElement.contains(event.relatedTarget)) close();
    });
    document.addEventListener('click', (event) => {
        if (!input.parentElement.contains(event.target)) close();
    });
}
