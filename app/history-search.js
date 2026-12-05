(() => {
  document.addEventListener('submit', async (event) => {
    const form = event.target.closest('.erp-history form.erp-search');
    if (!form || form.method.toLowerCase() !== 'get') return;

    const currentPanel = form.closest('.erp-history');
    const panels = [...document.querySelectorAll('.erp-history')];
    const panelIndex = panels.indexOf(currentPanel);
    const submitButton = form.querySelector('[type="submit"],button:not([type])');
    event.preventDefault();
    if (form.dataset.searching === '1') return;

    const url = new URL(form.action || window.location.href, window.location.href);
    new FormData(form).forEach((value, key) => url.searchParams.set(key, value));
    url.searchParams.delete('p');
    form.dataset.searching = '1';
    if (submitButton) submitButton.disabled = true;
    currentPanel.setAttribute('aria-busy', 'true');

    try {
      const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (!response.ok) throw new Error('تعذر تحميل النتائج');
      const html = await response.text();
      const parsed = new DOMParser().parseFromString(html, 'text/html');
      const nextPanel = parsed.querySelectorAll('.erp-history')[panelIndex];
      if (!nextPanel) throw new Error('تعذر العثور على قائمة النتائج');
      currentPanel.replaceWith(nextPanel);
      window.history.pushState({}, '', url);
    } catch (error) {
      currentPanel.removeAttribute('aria-busy');
      form.dataset.searching = '0';
      if (submitButton) submitButton.disabled = false;
      const message = currentPanel.querySelector('[data-search-error]') || document.createElement('small');
      message.dataset.searchError = '1';
      message.textContent = 'تعذر تحديث النتائج. حاول مرة أخرى.';
      message.style.color = '#fb7185';
      form.append(message);
    }
  });
})();
