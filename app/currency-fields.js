(function () {
  function initialize(select) {
    const targetId = select.dataset.rateTarget;
    const rateInput = targetId ? document.getElementById(targetId) : null;
    if (!rateInput) return;
    const sync = (isInitial = false) => {
      const option = select.options[select.selectedIndex];
      if (!option) return;
      const isLocal = option.dataset.local === '1';
      if (isLocal) {
        rateInput.value = '1';
        rateInput.readOnly = true;
      } else {
        if (!isInitial || rateInput.readOnly || !rateInput.value) {
          rateInput.value = option.dataset.rate || '1';
        }
        rateInput.readOnly = false;
      }
      rateInput.dispatchEvent(new Event('input', { bubbles: true }));
    };
    select.addEventListener('change', () => sync(false));
    sync(true);
  }
  document.querySelectorAll('select[data-rate-target]').forEach(initialize);
})();
