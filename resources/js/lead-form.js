/** Sends lead forms without leaving the page. Without JavaScript they are posted as usual. */
export function setupLeadForms({ onOpen, onClose }) {
    document.querySelectorAll('[data-lead-form]').forEach((form) => {
        const text = JSON.parse(form.dataset.text);
        const button = form.querySelector('[type=submit]');
        const status = form.querySelector('[data-status-text]');
        const showErrors = (errors) => {
            form.querySelectorAll('[data-error]').forEach((node) => {
                const message = errors[node.dataset.error]?.[0] ?? '';
                node.textContent = message;
                form.elements[node.dataset.error].setAttribute('aria-invalid', Boolean(message));
            });
            form.querySelector('[aria-invalid=true]')?.focus();
        };

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (button.disabled) return;
            button.disabled = true;
            button.textContent = text.sending;
            status.textContent = '';
            showErrors({});
            try {
                const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
                if (response.status === 422) showErrors((await response.json()).errors);
                else if (response.status === 429) status.textContent = text.many;
                else if (!response.ok) throw new Error(response.status);
                else {
                    status.textContent = (await response.json()).message;
                    form.reset();
                }
            } catch {
                status.textContent = text.failed;
            }
            button.disabled = false;
            button.textContent = text.submit;
        });
    });

    const dialog = document.querySelector('[data-lead-dialog]');
    if (!dialog) return;
    addEventListener('lead:open', ({ detail }) => {
        dialog.querySelector('[data-unit-title]').textContent = detail.title;
        dialog.querySelector('[name=unit_id]').value = detail.id;
        dialog.querySelector('[data-status-text]').textContent = '';
        dialog.showModal();
        onOpen();
    });
    dialog.addEventListener('close', onClose);
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog || event.target.closest('[data-close]')) dialog.close();
    });
}
