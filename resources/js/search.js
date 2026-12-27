// The search works as a plain form. With JavaScript the list changes without a reload.
const form = document.querySelector('[data-search-form]');
// On a wide screen the list is in sight, so the button is not needed.
form.classList.add('is-live');
let request = null;
let timer = null;

// Left out of the address: links stay short.
const defaults = { type: 'apartment', sort: 'price', currency: 'UZS' };

const address = () => {
    const query = new URLSearchParams();
    new FormData(form).forEach((value, name) => value !== '' && defaults[name] !== value && query.append(name, value));

    return `${form.action}${query.size ? `?${query}` : ''}`;
};

async function update() {
    clearTimeout(timer);
    request?.abort();
    request = new AbortController();
    const { signal } = request;
    const url = address();
    const results = document.querySelector('[data-results]');
    if (url === location.href.split('#')[0]) {
        results.removeAttribute('aria-busy');

        return;
    }
    results.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(url, { signal });
        if (!response.ok) throw new Error(response.status);
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const next = page.querySelector('[data-results]');
        // The status line stays in place, otherwise screen readers do not announce the new number.
        const count = results.querySelector('[data-count]');
        count.textContent = next.querySelector('[data-count]').textContent;
        next.querySelector('[data-count]').replaceWith(count);
        results.replaceChildren(...next.childNodes);
        document.querySelector('[data-langs]').replaceChildren(...page.querySelector('[data-langs]').childNodes);
        history.replaceState(history.state, '', url);
        results.removeAttribute('aria-busy');
    } catch (error) {
        if (error.name !== 'AbortError') location.assign(url);
    }
}

const showRooms = () => {
    const rooms = form.querySelector('[data-rooms]');
    rooms.hidden = form.querySelector('[data-type]').value !== 'apartment';
    if (rooms.hidden) rooms.querySelectorAll('input').forEach((input) => { input.checked = false; });
};

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    await update();
    document.querySelector('[data-results]').scrollIntoView();
});
form.addEventListener('change', () => {
    showRooms();
    update();
});
form.addEventListener('input', (event) => {
    if (event.target.type !== 'number') return;
    clearTimeout(timer);
    timer = setTimeout(update, 500);
});
