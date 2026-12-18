const filters = document.querySelector('#filters');
filters?.addEventListener('change', () => filters.requestSubmit());
const search = document.querySelector('#search');
search?.addEventListener('input', () => {
    const query = search.value.toLowerCase().trim();
    let matches = 0;
    for (const row of document.querySelectorAll('tbody tr[data-item]')) {
        const text = Array.from(row.cells, cell => cell.textContent.trim()).join(' ');
        row.hidden = !text.toLowerCase().replace(/\s+/g, ' ').includes(query.replace(/\s+/g, ' '));
        if (!row.hidden) matches++;
    }
    document.querySelector('#empty').hidden = matches > 0;
});
