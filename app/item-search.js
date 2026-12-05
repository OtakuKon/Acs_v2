(() => {
    const itemSelector = 'select[name*="item_code"], select[name*="line_item_code"], select[name*="raw_item"], select[name*="fg_item"], select[name*="pattern_item"]';
    const selector = 'select';
    const isEmployeeSelect = select => select.dataset.searchType === 'employee';
    const isAccountSelect = select => {
        const firstOption = select.options[0]?.textContent?.trim() || '';
        return /اختر\s+(?:ال)?حساب/.test(firstOption) || /(?:^|_)(?:acc|account)(?:_|\[|$)/i.test(select.name);
    };
    const isSearchableSelect = select => select.matches(itemSelector) || isAccountSelect(select) || isEmployeeSelect(select);
    const style = document.createElement('style');
    style.textContent = `
        .item-search-control{display:inline-flex;align-items:center;gap:4px;width:100%;min-width:0}
        .item-search-control select{flex:1 1 auto;min-width:0;width:auto}
        #journalLines .item-search-control select,#voucherLines .item-search-control select{min-width:0;width:100%}
        #journalLines input[name="ex_rate[]"],#voucherLines input[name="line_rate[]"]{width:100%;min-width:0;padding-inline:5px}
        .journal-entry-table,.voucher-entry-table{width:100%;table-layout:fixed}
        .journal-entry-table th:nth-child(1){width:29%}.journal-entry-table th:nth-child(2){width:11%}.journal-entry-table th:nth-child(3){width:10%}.journal-entry-table th:nth-child(4),.journal-entry-table th:nth-child(5){width:13%}.journal-entry-table th:nth-child(6){width:24%}
        .voucher-entry-table th:nth-child(1){width:25%}.voucher-entry-table th:nth-child(2){width:10%}.voucher-entry-table th:nth-child(3){width:10%}.voucher-entry-table th:nth-child(4){width:12%}.voucher-entry-table th:nth-child(5){width:20%}.voucher-entry-table th:nth-child(6){width:12%}.voucher-entry-table th:nth-child(7){width:6%}
        @media(max-width:700px){.journal-entry-table thead,.voucher-entry-table thead{display:none}.journal-entry-table tbody tr,.voucher-entry-table tbody tr{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:4px;padding:8px 0;border-bottom:1px solid #334155}.journal-entry-table td,.voucher-entry-table td{display:flex;flex-direction:column;gap:4px;min-width:0;padding:5px}.journal-entry-table td:before,.voucher-entry-table td:before{font-size:10px;font-weight:700;color:#94a3b8}.journal-entry-table td:nth-child(1):before,.voucher-entry-table td:nth-child(1):before{content:'الحساب'}.journal-entry-table td:nth-child(2):before,.voucher-entry-table td:nth-child(2):before{content:'العملة'}.journal-entry-table td:nth-child(3):before,.voucher-entry-table td:nth-child(3):before{content:'سعر الصرف'}.journal-entry-table td:nth-child(4):before{content:'مدين'}.journal-entry-table td:nth-child(5):before{content:'دائن'}.journal-entry-table td:nth-child(6):before{content:'البيان'}.voucher-entry-table td:nth-child(4):before{content:'المبلغ'}.voucher-entry-table td:nth-child(5):before{content:'البيان'}.voucher-entry-table td:nth-child(6):before{content:'محلي'}.voucher-entry-table td:nth-child(7):before{content:'حذف'}.journal-entry-table td:first-child,.journal-entry-table td:last-child,.voucher-entry-table td:first-child,.voucher-entry-table td:nth-child(5){grid-column:1/-1}.journal-entry-table input,.voucher-entry-table input,.journal-entry-table select,.voucher-entry-table select{width:100%;min-width:0}.journal-entry-table tfoot,.voucher-entry-table tfoot{font-size:11px}}
        .item-search-button{flex:0 0 auto;padding:6px 9px;border:1px solid #475569;border-radius:8px;background:#1e293b;color:#e2e8f0;cursor:pointer}
        .item-search-button:hover{background:#334155}
        .item-search-dialog{position:fixed;inset:0;z-index:10000;display:grid;place-items:center;background:#020617b8;padding:16px}
        .item-search-panel{width:min(520px,100%);max-height:80vh;display:flex;flex-direction:column;gap:10px;background:#0f172a;color:#e2e8f0;border:1px solid #334155;border-radius:14px;padding:16px;box-shadow:0 20px 60px #0008}
        .item-search-panel input{width:100%;padding:10px;border:1px solid #475569;border-radius:8px;background:#020617;color:inherit}
        .item-search-results{overflow:auto;display:flex;flex-direction:column;gap:4px}
        .item-search-result{padding:9px 10px;text-align:right;border:0;border-radius:7px;background:transparent;color:inherit;cursor:pointer}
        .item-search-result:hover,.item-search-result:focus{background:#334155}
        .item-search-empty{padding:10px;color:#94a3b8}
    `;
    document.head.append(style);

    function enhance(root = document) {
        root.querySelectorAll(selector).forEach(select => {
            if (!isSearchableSelect(select)) return;
            if (select.closest('.item-search-control')) return;
            const entryBody = select.closest('#journalLines, #voucherLines');
            if (entryBody) entryBody.closest('table')?.classList.add(entryBody.id === 'journalLines' ? 'journal-entry-table' : 'voucher-entry-table');
            const control = document.createElement('span');
            control.className = 'item-search-control';
            select.parentNode.insertBefore(control, select);
            control.append(select);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'item-search-button';
            const isAccount = isAccountSelect(select);
            const isEmployee = isEmployeeSelect(select);
            button.title = isEmployee ? 'بحث عن موظف' : (isAccount ? 'بحث عن حساب' : 'بحث عن صنف بالاسم أو الرقم');
            button.setAttribute('aria-label', button.title);
            button.innerHTML = '<i class="fas fa-search" aria-hidden="true"></i>';
            control.append(button);
        });
    }

    function openSearch(select) {
        const dialog = document.createElement('div');
        dialog.className = 'item-search-dialog';
        const isAccount = isAccountSelect(select);
        const isEmployee = isEmployeeSelect(select);
        const entity = isEmployee ? 'موظف' : (isAccount ? 'حساب' : 'صنف');
        dialog.innerHTML = `<section class="item-search-panel" role="dialog" aria-modal="true" aria-label="بحث عن ${entity}"><input type="search" placeholder="اكتب اسم ${entity} أو رقمه" autocomplete="off"><div class="item-search-results"></div><button type="button" class="erp-btn erp-btn-secondary">إغلاق</button></section>`;
        document.body.append(dialog);
        const input = dialog.querySelector('input');
        const results = dialog.querySelector('.item-search-results');
        const options = [...select.options].filter(option => option.value !== '' && !option.hidden && !option.disabled);
        function render() {
            const query = input.value.trim().toLocaleLowerCase();
            const matches = options.filter(option => `${option.value} ${option.textContent}`.toLocaleLowerCase().includes(query)).slice(0, 100);
            results.replaceChildren();
            if (!matches.length) {
                const empty = document.createElement('div');
                empty.className = 'item-search-empty';
                empty.textContent = isEmployee ? 'لا يوجد موظفون مطابقون' : `لا توجد ${isAccount ? 'حسابات' : 'أصناف'} مطابقة`;
                results.append(empty);
                return;
            }
            matches.forEach(option => {
                const result = document.createElement('button');
                result.type = 'button';
                result.className = 'item-search-result';
                result.textContent = option.textContent.trim();
                result.addEventListener('click', () => {
                    select.value = option.value;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    select.dispatchEvent(new Event('input', { bubbles: true }));
                    dialog.remove();
                    select.focus();
                });
                results.append(result);
            });
        }
        input.addEventListener('input', render);
        dialog.querySelector('.erp-btn').addEventListener('click', () => dialog.remove());
        dialog.addEventListener('click', event => { if (event.target === dialog) dialog.remove(); });
        dialog.addEventListener('keydown', event => { if (event.key === 'Escape') dialog.remove(); });
        render();
        input.focus();
    }

    document.addEventListener('click', event => {
        const button = event.target.closest('.item-search-button');
        if (button) openSearch(button.parentElement.querySelector('select'));
    });
    enhance();
    new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(node => {
        if (node.nodeType === Node.ELEMENT_NODE) enhance(node.matches('select') ? node.parentElement || document : node);
    }))).observe(document.body, { childList: true, subtree: true });
})();
