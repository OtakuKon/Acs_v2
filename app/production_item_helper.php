<?php
function productionItemUnitFactor(PDO $pdo, string $itemCode, string $unitName): float
{
    $unit = $pdo->prepare('SELECT factor FROM item_units WHERE item_code=? AND unit_name=? LIMIT 1');
    $unit->execute([$itemCode, $unitName]);
    $factor = $unit->fetchColumn();
    if ($factor !== false) {
        $factor = (float)$factor;
        if ($factor > 0) return $factor;
    }
    $base = $pdo->prepare('SELECT unit_code FROM items WHERE item_code=?');
    $base->execute([$itemCode]);
    if ($base->fetchColumn() === $unitName) return 1.0;
    throw new Exception('وحدة القياس غير مرتبطة بالصنف المحدد.');
}

function productionCreateOutputItem(PDO $pdo, string $name, string $itemType, string $unitCode): string
{
    $name = trim($name);
    $unitCode = trim($unitCode);
    if ($name === '' || $unitCode === '') {
        throw new Exception('اكتب اسم الصنف الجديد وحدد وحدته الأساسية.');
    }
    if (!in_array($itemType, ['work_in_process', 'finished_good'], true)) {
        throw new Exception('نوع الصنف المنتج غير صالح.');
    }

    $existing = $pdo->prepare('SELECT item_code FROM items WHERE item_name=? LIMIT 1');
    $existing->execute([$name]);
    if ($existing->fetchColumn()) {
        throw new Exception('اسم الصنف مسجل مسبقاً؛ اختره من قائمة الأصناف الموجودة.');
    }

    $groupName = $itemType === 'finished_good' ? 'ملبوسات جاهزة' : 'منتجات تحت التشغيل';
    $group = $pdo->prepare('SELECT COUNT(*) FROM item_groups WHERE group_name=?');
    $group->execute([$groupName]);
    if (!(int)$group->fetchColumn()) {
        $pdo->prepare('INSERT INTO item_groups(group_name,notes) VALUES(?,?)')->execute([
            $groupName,
            $itemType === 'finished_good' ? 'أصناف ناتجة عن الإنتاج النهائي' : 'أصناف ناتجة عن مراحل الإنتاج',
        ]);
    }

    $code = erpNextItemCode($pdo);
    $pdo->prepare('INSERT INTO items(item_code,item_name,group_code,item_type,unit_code,cost_price,sale_price) VALUES(?,?,?,?,?,0,0)')
        ->execute([$code, $name, $groupName, $itemType, $unitCode]);
    return $code;
}
