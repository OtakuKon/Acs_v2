(() => {
    const unitMapNode = document.getElementById('stock-unit-map');
    const costMapNode = document.getElementById('stock-cost-map');
    const unitMap = unitMapNode ? JSON.parse(unitMapNode.textContent) : {};
    const costMap = costMapNode ? JSON.parse(costMapNode.textContent) : {};
    const operationType = document.getElementById('stock-operation-type')?.value || '';
    const editingStock = document.getElementById('editing-stock')?.value === '1';

    function updateUnitOptions(itemSelect, preferredUnit) {
        const row = itemSelect.closest('tr');
        const unitSelect = row?.querySelector('[name="unit_name[]"]');
        if (!unitSelect) return 1;
        unitSelect.innerHTML = '';

        if (!itemSelect.value) {
            unitSelect.add(new Option('اختر الصنف أولاً', ''));
            return 1;
        }

        const options = unitMap[itemSelect.value] || [];
        options.forEach((unit) => unitSelect.add(new Option(unit.name, unit.name)));
        if (!options.length) {
            unitSelect.add(new Option('لا توجد وحدات معرفة', ''));
            return 1;
        }

        const selected = options.find((unit) => unit.name === preferredUnit) || options[0];
        unitSelect.value = selected.name;
        return Number(selected.factor) || 1;
    }

    function selectedFactor(row) {
        const itemCode = row.querySelector('[name="item_code[]"]').value;
        const unitName = row.querySelector('[name="unit_name[]"]').value;
        const unit = (unitMap[itemCode] || []).find((option) => option.name === unitName);
        return Number(unit?.factor) || 1;
    }

    function updateUnitCost(row, factor) {
        const itemCode = row.querySelector('[name="item_code[]"]').value;
        const baseCost = Number(costMap[itemCode]) || 0;
        if (baseCost > 0) {
            row.querySelector('[name="cost_price[]"]').value = (baseCost * factor).toFixed(2);
        }
    }

    function calculateTotals() {
        let grandTotal = 0;
        document.querySelectorAll('#stockRows tr').forEach((row) => {
            const quantity = Number(row.querySelector('[name="qty[]"]').value) || 0;
            const bookQuantity = Number(row.querySelector('[name="book_qty[]"]').value) || 0;
            const unitCost = Number(row.querySelector('[name="cost_price[]"]').value) || 0;
            const pricedQuantity = ['stocktaking', 'adjustment'].includes(operationType)
                ? Math.abs(quantity - bookQuantity)
                : quantity;
            const lineTotal = pricedQuantity * unitCost;
            const totalCell = row.querySelector('.stock-line-total');
            if (totalCell) totalCell.textContent = lineTotal.toFixed(2);
            grandTotal += lineTotal;
        });

        const totalOutput = document.getElementById('stockGrandTotal');
        if (totalOutput) totalOutput.textContent = grandTotal.toFixed(2);
    }

    function addTotalColumn() {
        const body = document.getElementById('stockRows');
        if (!body || body.dataset.totalsReady === '1') return;
        body.dataset.totalsReady = '1';
        body.closest('table').querySelector('thead tr').insertAdjacentHTML('beforeend', '<th>إجمالي السطر</th>');
        body.querySelectorAll('tr').forEach((row) => row.insertAdjacentHTML('beforeend', '<td class="stock-line-total">0.00</td>'));
        const footer = document.createElement('tfoot');
        footer.innerHTML = '<tr><th colspan="5">إجمالي الحركة</th><th id="stockGrandTotal">0.00</th></tr>';
        body.closest('table').appendChild(footer);
    }

    function initialize() {
        const rows = document.querySelectorAll('#stockRows tr');
        if (!rows.length) return;
        document.querySelectorAll('input[name="cost_price[]"],input[name="cost_price"],input[name="sale_price"],input[name="unit_prices[]"]').forEach((input) => { input.min = '0.01'; });
        addTotalColumn();
        rows.forEach((row) => {
            const itemSelect = row.querySelector('[name="item_code[]"]');
            const unitSelect = row.querySelector('[name="unit_name[]"]');
            if (!itemSelect || !unitSelect) return;
            if (!itemSelect.value) {
                updateUnitOptions(itemSelect, '');
                return;
            }
            const factor = updateUnitOptions(itemSelect, unitSelect.value);
            if (editingStock) {
                row.querySelector('[name="book_qty[]"]').value = (Number(row.querySelector('[name="book_qty[]"]').value) || 0) / factor;
                row.querySelector('[name="qty[]"]').value = (Number(row.querySelector('[name="qty[]"]').value) || 0) / factor;
                row.querySelector('[name="cost_price[]"]').value = ((Number(row.querySelector('[name="cost_price[]"]').value) || 0) * factor).toFixed(2);
            } else {
                updateUnitCost(row, factor);
            }
        });
        calculateTotals();
    }

    document.addEventListener('change', (event) => {
        const target = event.target;
        if (target.matches('#stockRows [name="item_code[]"]')) {
            const row = target.closest('tr');
            updateUnitCost(row, updateUnitOptions(target, ''));
            calculateTotals();
        } else if (target.matches('#stockRows [name="unit_name[]"]')) {
            const row = target.closest('tr');
            updateUnitCost(row, selectedFactor(row));
            calculateTotals();
        }
    });

    document.addEventListener('input', (event) => {
        if (event.target.matches('#stockRows input')) calculateTotals();
    });

    document.addEventListener('click', (event) => {
        const button = event.target.closest('button[onclick="addStockRow()"]');
        if (!button) return;
        event.preventDefault();
        event.stopPropagation();
        const row = document.querySelector('#stockRows tr').cloneNode(true);
        const itemSelect = row.querySelector('[name="item_code[]"]');
        itemSelect.value = '';
        updateUnitOptions(itemSelect, '');
        row.querySelectorAll('input').forEach((input) => { input.value = '0'; });
        row.querySelector('.stock-line-total').textContent = '0.00';
        document.getElementById('stockRows').appendChild(row);
        calculateTotals();
    }, true);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    } else {
        initialize();
    }
})();
