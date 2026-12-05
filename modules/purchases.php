<?php
$invType = isset($_GET['return']) ? 'purchases_return' : 'purchases';
require __DIR__ . '/../app/invoice_module.php';
return;
// Legacy implementation below is retained as fallback only.
?>
<?php
$msg = '';
$accSet = getAccSettings($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_invoice'])) {
    $invNo = trim($_POST['inv_no']);
    $invDate = $_POST['inv_date'];
    $partnerId = intval($_POST['partner_id']);
    $whId = intval($_POST['wh_id']);
    $payMethod = $_POST['payment_method'];
    $currCode = $_POST['currency_code'];
    $exRate = floatval($_POST['exchange_rate']) ?: 1;
    $notes = trim($_POST['notes']);
    $postNow = isset($_POST['post_now']) ? 1 : 0;

    $itemsArr = $_POST['item_code'] ?? [];
    $unitsArr = $_POST['unit_name'] ?? [];
    $qtyArr = $_POST['qty'] ?? [];
    $priceArr = $_POST['price'] ?? [];

    $totalForeign = 0;
    $lines = [];
    for ($i=0; $i<count($itemsArr); $i++) {
        if (empty($itemsArr[$i])) continue;
        $q = floatval($qtyArr[$i]);
        $p = floatval($priceArr[$i]);
        if ($q <= 0) continue;
        $t = $q * $p;
        $totalForeign += $t;
        $lines[] = ['code'=>$itemsArr[$i], 'unit'=>$unitsArr[$i], 'qty'=>$q, 'price'=>$p, 'total'=>$t];
    }

    if (count($lines) > 0) {
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("INSERT INTO invoice_headers (inv_no, inv_type, inv_date, partner_id, wh_id, payment_method, currency_code, exchange_rate, total_amount, notes, is_posted) VALUES (?, 'purchases', ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $st->execute([$invNo, $invDate, $partnerId, $whId, $payMethod, $currCode, $exRate, $totalForeign, $notes, $postNow]);
            $invId = $pdo->lastInsertId();

            $insD = $pdo->prepare("INSERT INTO invoice_details (inv_id, item_code, unit_name, qty, price, total) VALUES (?, ?, ?, ?, ?, ?)");
            foreach ($lines as $l) {
                $insD->execute([$invId, $l['code'], $l['unit'], $l['qty'], $l['price'], $l['total']]);
            }

            if ($postNow) {
                $partyAcc = ($payMethod == 'cash') ? $accSet['cash_account'] : (($payMethod == 'bank') ? $accSet['bank_account'] : $accSet["suppliers_account"]);
                if ('purchases' == 'sales') {
                    $jLines = [
                        ['account' => $partyAcc, 'currency' => $currCode, 'rate' => $exRate, 'debit' => $totalForeign, 'credit' => 0],
                        ['account' => $accSet['sales_account'], 'currency' => $currCode, 'rate' => $exRate, 'debit' => 0, 'credit' => $totalForeign]
                    ];
                } else {
                    $jLines = [
                        ['account' => $accSet['inventory_account'], 'currency' => $currCode, 'rate' => $exRate, 'debit' => $totalForeign, 'credit' => 0],
                        ['account' => $partyAcc, 'currency' => $currCode, 'rate' => $exRate, 'debit' => 0, 'credit' => $totalForeign]
                    ];
                }
                $jId = createAutoJournal($pdo, 'purchases', $invNo, $invDate, "فاتورة مشتريات رقم $invNo", $jLines);
                $pdo->prepare("UPDATE invoice_headers SET journal_id = ? WHERE id = ?")->execute([$jId, $invId]);
            }

            $pdo->commit();
            $msg = '<div class="bg-emerald-500/20 border border-emerald-500 text-emerald-300 p-3 rounded-xl mb-4">تم حفظ الفاتورة وترحيلها بنجاح!</div>';
        } catch (Exception $e) {
            $pdo->rollBack();
            $msg = '<div class="bg-red-500/20 border border-red-500 text-red-300 p-3 rounded-xl mb-4">خطأ: '.$e->getMessage().'</div>';
        }
    }
}

$partners = $pdo->query("SELECT * FROM partners WHERE partner_type IN ('supplier','both')")->fetchAll();
$warehouses = $pdo->query("SELECT * FROM warehouses")->fetchAll();
$currencies = $pdo->query("SELECT * FROM currencies")->fetchAll();
$items = $pdo->query("SELECT * FROM items")->fetchAll();
$masterUnits = $pdo->query("SELECT * FROM units_master")->fetchAll();
$invoices = $pdo->query("SELECT ih.*, p.partner_name FROM invoice_headers ih LEFT JOIN partners p ON ih.partner_id = p.id WHERE ih.inv_type = 'purchases' ORDER BY ih.id DESC LIMIT 20")->fetchAll();
?>
<?php echo $msg; ?>
<div class="bg-slate-900 border border-slate-800 p-6 rounded-2xl mb-6 print-box">
    <div class="flex justify-between items-center mb-4 pb-3 border-b border-slate-800 no-print">
        <h2 class="text-xl font-bold text-white"><i class="fas fa-shopping-cart text-indigo-400 ml-2"></i> فاتورة مشتريات</h2>
        <button type="button" onclick="window.print()" class="bg-slate-800 text-white px-4 py-1.5 rounded-xl text-xs font-bold"><i class="fas fa-print ml-1"></i> طباعة الفاتورة</button>
    </div>

    <form method="POST">
        <input type="hidden" name="save_invoice" value="1">
        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-3 mb-4">
            <div><label class="text-xs text-slate-400">رقم الفاتورة</label><input type="text" name="inv_no" value="PNV-<?php echo date('ymdHis'); ?>" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white text-xs"></div>
            <div><label class="text-xs text-slate-400">التاريخ</label><input type="date" name="inv_date" value="<?php echo date('Y-m-d'); ?>" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white text-xs"></div>
            <div><label class="text-xs text-slate-400">المورد</label>
                <select name="partner_id" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white text-xs">
                    <?php foreach($partners as $p): ?><option value="<?php echo $p['id']; ?>"><?php echo $p['partner_name']; ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="text-xs text-slate-400">طريقة الدفع</label>
                <select name="payment_method" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white text-xs">
                    <option value="cash">نقداً (الصندوق)</option>
                    <option value="credit">آجل (ذمم)</option>
                    <option value="bank">تحويل بنكي / شبكة</option>
                </select>
            </div>
            <div><label class="text-xs text-slate-400">المخزن</label>
                <select name="wh_id" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white text-xs">
                    <?php foreach($warehouses as $w): ?><option value="<?php echo $w['id']; ?>"><?php echo $w['wh_name']; ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="text-xs text-slate-400">العملة</label>
                <select name="currency_code" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white text-xs">
                    <?php foreach($currencies as $c): ?><option value="<?php echo $c['currency_code']; ?>"><?php echo $c['currency_code']; ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>
        <input type="hidden" name="exchange_rate" value="1">

        <table class="w-full text-right text-xs mb-4 border border-slate-800">
            <thead><tr class="bg-slate-950 text-slate-300"><th class="p-2.5">الصنف</th><th class="p-2.5">الوحدة</th><th class="p-2.5">الكمية</th><th class="p-2.5">السعر</th><th class="p-2.5">الإجمالي</th><th class="p-2.5 no-print"></th></tr></thead>
            <tbody id="invBody">
                <tr class="inv-row border-t border-slate-800">
                    <td class="p-2">
                        <select name="item_code[]" onchange="setItemPrice(this)" class="w-full bg-slate-950 border border-slate-800 rounded-lg p-2 text-white">
                            <option value="">-- اختر الصنف --</option>
                            <?php foreach($items as $it): ?><option value="<?php echo $it['item_code']; ?>" data-price="<?php echo $it['cost_price']; ?>"><?php echo $it['item_code'].' - '.$it['item_name']; ?></option><?php endforeach; ?>
                        </select>
                    </td>
                    <td class="p-2">
                        <select name="unit_name[]" class="w-full bg-slate-950 border border-slate-800 rounded-lg p-2 text-white">
                            <?php foreach($masterUnits as $mu): ?><option value="<?php echo $mu['unit_name']; ?>"><?php echo $mu['unit_name']; ?></option><?php endforeach; ?>
                        </select>
                    </td>
                    <td class="p-2"><input type="number" step="0.01" name="qty[]" value="1" oninput="calcInv()" class="w-24 bg-slate-950 border border-slate-800 rounded-lg p-2 text-white qty-inp"></td>
                    <td class="p-2"><input type="number" step="0.01" name="price[]" value="0" oninput="calcInv()" class="w-28 bg-slate-950 border border-slate-800 rounded-lg p-2 text-white price-inp"></td>
                    <td class="p-2 font-bold text-emerald-400 row-tot">0.00</td>
                    <td class="p-2 no-print"><button type="button" onclick="this.closest('tr').remove(); calcInv();" class="text-red-400"><i class="fas fa-times"></i></button></td>
                </tr>
            </tbody>
            <tfoot><tr class="bg-slate-950 font-bold text-sm"><td colspan="4" class="p-3 text-left text-slate-400">إجمالي الفاتورة:</td><td colspan="2" class="p-3 text-emerald-400" id="invGrandTotal">0.00</td></tr></tfoot>
        </table>

        <div class="flex justify-between items-center no-print">
            <button type="button" onclick="addInvRow()" class="bg-slate-800 text-white px-4 py-2 rounded-xl text-xs font-bold">+ إضافة صنف للفاتورة</button>
            <div class="flex items-center gap-4">
                <input type="text" name="notes" placeholder="ملاحظات الفاتورة..." class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white">
                <label class="text-xs text-emerald-400 font-bold"><input type="checkbox" name="post_now" checked> ترحيل آلي</label>
                <button type="submit" class="bg-emerald-600 text-white font-bold px-6 py-2.5 rounded-xl text-sm">حفظ الفاتورة</button>
            </div>
        </div>
    </form>
</div>

<div class="bg-slate-900 border border-slate-800 p-6 rounded-2xl no-print">
    <h3 class="font-bold text-white mb-4">سجل الفواتير السابقة</h3>
    <table class="w-full text-right text-sm">
        <thead><tr class="bg-slate-800/60 text-slate-300"><th class="p-3">رقم الفاتورة</th><th class="p-3">التاريخ</th><th class="p-3">الجهة</th><th class="p-3">الدفع</th><th class="p-3">الإجمالي</th><th class="p-3">الحالة</th></tr></thead>
        <tbody class="divide-y divide-slate-800">
            <?php foreach($invoices as $iv): ?>
            <tr>
                <td class="p-3 font-bold text-indigo-400"><?php echo $iv['inv_no']; ?></td>
                <td class="p-3 text-slate-300"><?php echo $iv['inv_date']; ?></td>
                <td class="p-3 text-white"><?php echo htmlspecialchars($iv['partner_name'] ?? 'نقدي'); ?></td>
                <td class="p-3 text-xs"><?php echo $iv['payment_method']=='cash'?'نقداً':($iv['payment_method']=='bank'?'بنك':'آجل'); ?></td>
                <td class="p-3 font-bold text-emerald-400"><?php echo number_format($iv['total_amount'],2).' '.$iv['currency_code']; ?></td>
                <td class="p-3"><span class="bg-emerald-500/20 text-emerald-400 px-2 py-1 rounded-full text-xs"><?php echo $iv['is_posted']?'مرحلة':'مسودة'; ?></span></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<script>
function setItemPrice(sel) {
    const p = sel.options[sel.selectedIndex].getAttribute('data-price') || 0;
    sel.closest('tr').querySelector('.price-inp').value = p;
    calcInv();
}
function calcInv() {
    let grand = 0;
    document.querySelectorAll('.inv-row').forEach(r => {
        const q = parseFloat(r.querySelector('.qty-inp').value) || 0;
        const p = parseFloat(r.querySelector('.price-inp').value) || 0;
        const t = q * p;
        r.querySelector('.row-tot').innerText = t.toFixed(2);
        grand += t;
    });
    document.getElementById('invGrandTotal').innerText = grand.toFixed(2);
}
function addInvRow() {
    const tr = document.querySelector('.inv-row').cloneNode(true);
    tr.querySelector('.qty-inp').value = 1;
    tr.querySelector('.price-inp').value = 0;
    tr.querySelector('.row-tot').innerText = '0.00';
    document.getElementById('invBody').appendChild(tr);
}
</script>
