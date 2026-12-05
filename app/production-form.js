(() => {
    const unitMapNode = document.getElementById('production-unit-map');
    const unitMap = unitMapNode ? JSON.parse(unitMapNode.textContent) : {};
    const materialRows = document.getElementById('productionMaterials');
    if (!materialRows) return;
    const finishedItem = document.getElementById('finishedItem');
    const newFinishedName = document.getElementById('newFinishedItemName');
    const finishedUnit = document.getElementById('finishedUnit');
    const masterUnits = JSON.parse(document.getElementById('production-master-units').textContent);

    function syncFinishedItemMode(itemChanged = false) {
        const creating = !finishedItem.value;
        finishedItem.required = !creating;
        document.getElementById('newFinishedItemNameField').hidden = !creating;
        newFinishedName.required = creating;
        const previousUnit = finishedUnit.value;
        finishedUnit.replaceChildren(new Option('اختر الوحدة', ''));
        const units = creating ? masterUnits.map((name) => ({ name })) : (unitMap[finishedItem.value] || []);
        units.forEach((unit) => {
            const option = new Option(unit.name, unit.name);
            option.dataset.factor = unit.factor || 1;
            finishedUnit.add(option);
        });
        const selectedItem = finishedItem.options[finishedItem.selectedIndex];
        const preferredUnit = creating
            ? previousUnit
            : (itemChanged || !previousUnit ? selectedItem.dataset.unit : previousUnit);
        finishedUnit.value = units.some((unit) => unit.name === preferredUnit)
            ? preferredUnit
            : (units[0]?.name || '');
    }
    finishedItem.addEventListener('change', () => syncFinishedItemMode(true));
    syncFinishedItemMode();

    function updateRawRow(row, preferredUnit = '') {
        const itemSelect = row.querySelector('.raw-item');
        const unitSelect = row.querySelector('.raw-unit');
        const itemCode = itemSelect.value;
        unitSelect.innerHTML = '';
        if (!itemCode) {
            unitSelect.add(new Option('اختر الصنف أولاً', ''));
            row.querySelector('.raw-unit-cost').value = '';
            row.querySelector('.raw-total').textContent = '0.00';
            calculateProductionCost();
            return;
        }

        const units = unitMap[itemCode] || [];
        units.forEach((unit) => {
            const option = new Option(unit.name, unit.name);
            option.dataset.factor = unit.factor;
            unitSelect.add(option);
        });
        const selected = units.find((unit) => unit.name === preferredUnit) || units[0];
        if (selected) {
            unitSelect.value = selected.name;
            const averageCost = Number(itemSelect.options[itemSelect.selectedIndex].dataset.cost) || 0;
            row.querySelector('.raw-unit-cost').value = (averageCost * Number(selected.factor || 1)).toFixed(2);
        }
        calculateProductionCost();
    }

    function calculateProductionCost() {
        let materialsTotal = 0;
        materialRows.querySelectorAll('.production-material-row').forEach((row) => {
            const quantity = Number(row.querySelector('.raw-qty').value) || 0;
            const unitCost = Number(row.querySelector('.raw-unit-cost').value) || 0;
            const lineTotal = quantity * unitCost;
            row.querySelector('.raw-total').textContent = lineTotal.toFixed(2);
            materialsTotal += lineTotal;
        });
        document.getElementById('materialsTotal').textContent = materialsTotal.toFixed(2);
        const operatingCost = Number(document.getElementById('operatingCost').value) || 0;
        const finishedQuantity = Number(document.getElementById('finishedQty').value) || 0;
        const finishedFactor = Number(finishedUnit.selectedOptions[0]?.dataset.factor) || 1;
        document.getElementById('finishedUnitCost').value = finishedQuantity > 0
            ? ((materialsTotal + operatingCost) / (finishedQuantity * finishedFactor)).toFixed(2)
            : '0.00';
    }

    function addMaterialRow() {
        const row = materialRows.querySelector('.production-material-row').cloneNode(true);
        row.querySelector('.raw-item').value = '';
        row.querySelector('.raw-unit').innerHTML = '';
        row.querySelector('.raw-unit').add(new Option('اختر الصنف أولاً', ''));
        row.querySelector('.raw-qty').value = '1';
        row.querySelector('.raw-unit-cost').value = '';
        row.querySelector('.raw-total').textContent = '0.00';
        materialRows.appendChild(row);
        calculateProductionCost();
    }

    document.getElementById('addProductionMaterial').addEventListener('click', addMaterialRow);
    document.addEventListener('change', (event) => {
        if (event.target.matches('.raw-item')) updateRawRow(event.target.closest('tr'));
        if (event.target.matches('.raw-unit')) updateRawRow(event.target.closest('tr'), event.target.value);
    });
    document.addEventListener('input', (event) => {
        if (event.target.matches('.raw-qty,#operatingCost,#finishedQty')) calculateProductionCost();
    });
    finishedUnit.addEventListener('change', calculateProductionCost);
    document.addEventListener('click', (event) => {
        const removeButton = event.target.closest('.remove-material');
        if (!removeButton) return;
        const rows = materialRows.querySelectorAll('.production-material-row');
        if (rows.length > 1) removeButton.closest('tr').remove();
        calculateProductionCost();
    });

    materialRows.querySelectorAll('.production-material-row').forEach((row) => {
        const item = row.querySelector('.raw-item');
        const selectedUnit = row.querySelector('.raw-unit').value;
        if (item.value) updateRawRow(row, selectedUnit);
    });
    calculateProductionCost();
})();
