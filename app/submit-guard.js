(() => {
    const pendingForms = new WeakSet();

    function showFormError(form, message) {
        const existing = document.querySelector('.erp-submit-error');
        if (existing) existing.remove();

        const alert = document.createElement('div');
        alert.className = 'erp-alert erp-alert-error erp-submit-error';
        alert.setAttribute('role', 'alert');
        alert.textContent = message;
        form.insertAdjacentElement('beforebegin', alert);
    }

    function serverError(documentResponse) {
        const alert = documentResponse.querySelector('.erp-alert-error, [class*="bg-red-500/20"]');
        if (alert) return alert.textContent.trim();

        const bodyText = documentResponse.body?.textContent || '';
        if (/Fatal error|Uncaught (?:PDOException|Exception)|SQLSTATE|خطأ:/i.test(bodyText)) {
            return 'تعذر حفظ البيانات. راجع القيم المدخلة وحاول مرة أخرى.';
        }
        return '';
    }

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post') return;
        if (form.target && form.target !== '_self') return;
        if (form.enctype === 'multipart/form-data') return;

        if (!form.reportValidity()) {
            event.preventDefault();
            return;
        }

        event.preventDefault();
        if (pendingForms.has(form)) return;
        pendingForms.add(form);

        const submitButtons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
        submitButtons.forEach((button) => { button.disabled = true; });

        try {
            const response = await fetch(form.action || window.location.href, {
                method: 'POST',
                body: new FormData(form),
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            const responseHtml = await response.text();
            const parsed = new DOMParser().parseFromString(responseHtml, 'text/html');

            if (response.redirected) {
                window.location.assign(response.url);
                return;
            }

            const errorMessage = serverError(parsed);
            if (!response.ok || errorMessage) {
                showFormError(form, errorMessage || 'تعذر إكمال الحفظ. تحقق من البيانات وحاول مرة أخرى.');
                return;
            }

            const currentUrl = new URL(window.location.href);
            const responseUrl = new URL(response.url);
            if (responseUrl.pathname !== currentUrl.pathname || responseUrl.search !== currentUrl.search) {
                window.location.assign(responseUrl.href);
            } else {
                window.location.replace(currentUrl.pathname + currentUrl.search);
            }
        } catch (error) {
            showFormError(form, 'تعذر الاتصال بالخادم. بقيت البيانات المدخلة كما هي.');
        } finally {
            pendingForms.delete(form);
            submitButtons.forEach((button) => { button.disabled = false; });
        }
    });
})();
