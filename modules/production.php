<?php
if(($_GET['tab']??'')==='advanced'){require __DIR__.'/production_advanced.php';return;}
if(($_GET['tab']??'')==='performers'){require __DIR__.'/production_performers.php';return;}
if(($_GET['tab']??'')==='movements'){require __DIR__.'/production_movements.php';return;}
require __DIR__ . '/../app/production_module_v2.php';
return;
// Legacy implementation below is retained as fallback only.
$accSet = getAccSettings($pdo);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_production'])) {
    $orderNo = $_POST['order_no']; $orderDate = $_POST['order_date']; $rawItem = $_POST['raw_item_code'];
    $rawQty = floatval($_POST['raw_qty_used']); $rawCost = floatval($_POST['raw_unit_cost']); $labor = floatval($_POST['labor_cost']);
    $fgItem = $_POST['fg_item_code']; $fgQty = floatval($_POST['fg_qty_produced']);
    $totCost = ($rawQty * $rawCost) + $labor; $unitCost = ($fgQty > 0) ? ($totCost / $fgQty) : 0;
    $pdo->prepare("INSERT INTO production_orders (order_no, order_date, raw_item_code, raw_qty_used, raw_unit_cost, labor_cost, fg_item_code, fg_qty_produced, fg_unit_cost, is_posted) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)")
        ->execute([$orderNo, $orderDate, $rawItem, $rawQty, $rawCost, $labor, $fgItem, $fgQty, $unitCost]);
    $pdo->prepare("UPDATE items SET cost_price = ? WHERE item_code = ?")->execute([$unitCost, $fgItem]);
    if ($totCost > 0) {
        $lines = [['account'=>$accSet['inventory_account'],'debit'=>$totCost,'credit'=>0],['account'=>$accSet['wip_account'],'debit'=>0,'credit'=>$rawQty*$rawCost]];
        if ($labor > 0) $lines[] = ['account'=>erpAccountCodeByRole($pdo,'production_payable',$accSet['suppliers_account']),'debit'=>0,'credit'=>$labor];
        createAutoJournal($pdo, 'production', $orderNo, $orderDate, "إنتاج معمل الخياطة $orderNo", $lines);
    }
}
$items = $pdo->query("SELECT * FROM items")->fetchAll();
$orders = $pdo->query("SELECT * FROM production_orders ORDER BY id DESC")->fetchAll();
?>
<div class="bg-slate-900 border border-slate-800 p-6 rounded-2xl mb-6">
    <h2 class="text-xl font-bold text-white mb-4">معمل الخياطة والإنتاج</h2>
    <form method="POST" class="grid grid-cols-4 gap-3"><input type="hidden" name="save_production" value="1">
        <input type="text" name="order_no" value="PRD-<?php echo date('ymdHis'); ?>" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white">
        <input type="date" name="order_date" value="<?php echo date('Y-m-d'); ?>" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white">
        <select name="raw_item_code" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white"><?php foreach($items as $it) echo "<option value='{$it['item_code']}'>خام: {$it['item_name']}</option>"; ?></select>
        <input type="number" step="0.01" name="raw_qty_used" placeholder="كمية القماش" required class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white">
        <input type="number" step="0.01" name="raw_unit_cost" placeholder="تكلفة المتر/الوار" required class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white">
        <input type="number" step="0.01" name="labor_cost" placeholder="أجور الخياطة" value="0" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white">
        <select name="fg_item_code" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white"><?php foreach($items as $it) echo "<option value='{$it['item_code']}'>منتج: {$it['item_name']}</option>"; ?></select>
        <input type="number" step="0.01" name="fg_qty_produced" placeholder="العدد المنتج" required class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white">
        <button class="col-span-4 bg-purple-600 py-2.5 rounded-xl font-bold">اعتماد الإنتاج واحتساب التكلفة</button>
    </form>
</div>
<div class="bg-slate-900 border border-slate-800 p-6 rounded-2xl"><table class="w-full text-right text-sm"><thead><tr class="bg-slate-800/60"><th class="p-3">الأمر</th><th class="p-3">الخام</th><th class="p-3">المصروف</th><th class="p-3">المنتج</th><th class="p-3">المنتج الكمي</th><th class="p-3">تكلفة القطعة</th></tr></thead><tbody><?php foreach($orders as $o) echo "<tr class='border-t border-slate-800'><td class='p-3'>{$o['order_no']}</td><td class='p-3'>{$o['raw_item_code']}</td><td class='p-3'>{$o['raw_qty_used']}</td><td class='p-3'>{$o['fg_item_code']}</td><td class='p-3 text-emerald-400 font-bold'>{$o['fg_qty_produced']}</td><td class='p-3 font-bold'>".number_format($o['fg_unit_cost'],2)."</td></tr>"; ?></tbody></table></div>
