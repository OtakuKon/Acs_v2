<?php
require __DIR__ . '/../app/financial_module_v4.php';
return;
// Legacy implementation below is retained as fallback only.
?>
<?php
$tab = $_GET['tab'] ?? 'operations'; $sub = $_GET['sub'] ?? ($tab == 'setup' ? 'accounts' : 'journal'); $msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_account'])) {
        $pdo->prepare("INSERT INTO accounts (account_code, account_name, account_type) VALUES (?, ?, ?)")->execute([trim($_POST['account_code']), trim($_POST['account_name']), $_POST['account_type']]);
        $msg = '<div class="bg-emerald-500/20 text-emerald-300 p-3 rounded-xl mb-4">تم إضافة الحساب!</div>';
    }
    if (isset($_POST['add_currency'])) {
        $pdo->prepare("INSERT INTO currencies (currency_code, currency_name, exchange_rate) VALUES (?, ?, ?)")->execute([strtoupper(trim($_POST['currency_code'])), trim($_POST['currency_name']), floatval($_POST['exchange_rate'])]);
        $msg = '<div class="bg-emerald-500/20 text-emerald-300 p-3 rounded-xl mb-4">تم إضافة العملة!</div>';
    }
    if (isset($_POST['save_voucher'])) {
        $vType = $_POST['voucher_type']; $vNo = trim($_POST['voucher_no']); $vDate = $_POST['voucher_date']; $desc = trim($_POST['description']);
        $postNow = isset($_POST['post_now']) ? 1 : 0;
        $accCodes = $_POST['acc_code'] ?? []; $currCodes = $_POST['curr_code'] ?? []; $rates = $_POST['ex_rate'] ?? [];
        $debits = $_POST['debit'] ?? []; $credits = $_POST['credit'] ?? []; $notes = $_POST['line_note'] ?? [];
        $totD = 0; $totC = 0; $lines = [];
        for ($i=0; $i<count($accCodes); $i++) {
            if (empty($accCodes[$i])) continue;
            $d = floatval($debits[$i]); $c = floatval($credits[$i]); $r = floatval($rates[$i]) ?: 1;
            if ($d == 0 && $c == 0) continue;
            $totD += $d*$r; $totC += $c*$r;
            $lines[] = ['acc'=>$accCodes[$i],'curr'=>$currCodes[$i],'rate'=>$r,'df'=>$d,'cf'=>$c,'dl'=>$d*$r,'cl'=>$c*$r,'note'=>$notes[$i]??''];
        }
        if ($vType != 'opening' && abs($totD - $totC) > 0.01) {
            $msg = '<div class="bg-red-500/20 text-red-300 p-3 rounded-xl mb-4">القيد غير متوازن محلياً!</div>';
        } elseif (count($lines) > 0) {
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO journal_headers (voucher_no, voucher_type, voucher_date, description, is_posted) VALUES (?, ?, ?, ?, ?)")->execute([$vNo, $vType, $vDate, $desc, $postNow]);
            $hId = $pdo->lastInsertId();
            $ins = $pdo->prepare("INSERT INTO journal_details (header_id, account_code, currency_code, exchange_rate, debit_foreign, credit_foreign, debit_local, credit_local, line_notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($lines as $l) $ins->execute([$hId,$l['acc'],$l['curr'],$l['rate'],$l['df'],$l['cf'],$l['dl'],$l['cl'],$l['note']]);
            $pdo->commit();
            $msg = '<div class="bg-emerald-500/20 text-emerald-300 p-3 rounded-xl mb-4">تم حفظ السند بنجاح!</div>';
        }
    }
}
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    if ($_GET['action']=='post' && $perms['can_post']) $pdo->prepare("UPDATE journal_headers SET is_posted=1 WHERE id=?")->execute([$id]);
    if ($_GET['action']=='unpost' && $perms['can_unpost']) $pdo->prepare("UPDATE journal_headers SET is_posted=0 WHERE id=?")->execute([$id]);
    if ($_GET['action']=='delete' && $perms['can_delete']) $pdo->prepare("DELETE FROM journal_headers WHERE id=? AND is_posted=0")->execute([$id]);
}
$accounts = $pdo->query("SELECT * FROM accounts ORDER BY account_code ASC")->fetchAll();
$currencies = $pdo->query("SELECT * FROM currencies ORDER BY is_local DESC")->fetchAll();
?>
<?php echo $msg; ?>
<div class="bg-slate-900 border border-slate-800 p-4 rounded-2xl mb-6 flex justify-between items-center no-print">
    <h2 class="text-xl font-bold text-white">النظام المالي</h2>
    <div class="flex gap-2">
        <a href="index.php?page=financial&tab=setup&sub=accounts" class="px-4 py-2 rounded-xl text-sm font-bold <?php echo $tab=='setup'?'bg-indigo-600 text-white':'bg-slate-800 text-slate-400'; ?>">تهيئة النظام المالي</a>
        <a href="index.php?page=financial&tab=operations&sub=journal" class="px-4 py-2 rounded-xl text-sm font-bold <?php echo $tab=='operations'?'bg-emerald-600 text-white':'bg-slate-800 text-slate-400'; ?>">العمليات المالية</a>
    </div>
</div>
<?php if($tab=='setup'): ?>
    <div class="flex gap-3 mb-4"><a href="index.php?page=financial&tab=setup&sub=accounts" class="px-4 py-2 rounded-xl bg-slate-800 text-sm font-bold">الدليل المحاسبي</a><a href="index.php?page=financial&tab=setup&sub=currencies" class="px-4 py-2 rounded-xl bg-slate-800 text-sm font-bold">العملات</a></div>
    <?php if($sub=='accounts'): ?>
    <div class="bg-slate-900 border border-slate-800 p-6 rounded-2xl">
        <form method="POST" class="grid grid-cols-4 gap-3 mb-4"><input type="hidden" name="add_account" value="1"><input type="text" name="account_code" placeholder="رقم الحساب" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white"><input type="text" name="account_name" placeholder="اسم الحساب" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white"><select name="account_type" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white"><option>أصول</option><option>خصوم</option><option>حقوق ملكية</option><option>إيرادات</option><option>مصروفات</option></select><button class="bg-indigo-600 rounded-xl font-bold">إضافة</button></form>
        <?php foreach($accounts as $a) echo "<div class='p-2 border-b border-slate-800 text-sm'>{$a['account_code']} - {$a['account_name']} ({$a['account_type']})</div>"; ?>
    </div>
    <?php else: ?>
    <div class="bg-slate-900 border border-slate-800 p-6 rounded-2xl">
        <form method="POST" class="grid grid-cols-4 gap-3 mb-4"><input type="hidden" name="add_currency" value="1"><input type="text" name="currency_code" placeholder="الرمز" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white"><input type="text" name="currency_name" placeholder="العملة" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white"><input type="number" step="0.0001" name="exchange_rate" placeholder="سعر الصرف" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white"><button class="bg-indigo-600 rounded-xl font-bold">إضافة</button></form>
        <?php foreach($currencies as $c) echo "<div class='p-2 border-b border-slate-800 text-sm'>{$c['currency_code']} - {$c['currency_name']} (الصرف: {$c['exchange_rate']})</div>"; ?>
    </div>
    <?php endif; ?>
<?php else: ?>
    <div class="grid grid-cols-4 gap-3 mb-6 no-print">
        <a href="index.php?page=financial&tab=operations&sub=opening" class="p-3 rounded-xl text-center font-bold text-sm <?php echo $sub=='opening'?'bg-emerald-600 text-white':'bg-slate-900 text-slate-400'; ?>">رصيد افتتاحي</a>
        <a href="index.php?page=financial&tab=operations&sub=journal" class="p-3 rounded-xl text-center font-bold text-sm <?php echo $sub=='journal'?'bg-emerald-600 text-white':'bg-slate-900 text-slate-400'; ?>">قيد يومية</a>
        <a href="index.php?page=financial&tab=operations&sub=payment" class="p-3 rounded-xl text-center font-bold text-sm <?php echo $sub=='payment'?'bg-emerald-600 text-white':'bg-slate-900 text-slate-400'; ?>">سند صرف</a>
        <a href="index.php?page=financial&tab=operations&sub=receipt" class="p-3 rounded-xl text-center font-bold text-sm <?php echo $sub=='receipt'?'bg-emerald-600 text-white':'bg-slate-900 text-slate-400'; ?>">سند قبض</a>
    </div>
    <div class="bg-slate-900 border border-slate-800 p-6 rounded-2xl mb-6">
        <form method="POST"><input type="hidden" name="save_voucher" value="1"><input type="hidden" name="voucher_type" value="<?php echo $sub; ?>">
            <div class="grid grid-cols-4 gap-3 mb-4">
                <input type="text" name="voucher_no" value="<?php echo strtoupper(substr($sub,0,3)).'-'.date('ymdHis'); ?>" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white text-sm">
                <input type="date" name="voucher_date" value="<?php echo date('Y-m-d'); ?>" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white text-sm">
                <input type="text" name="description" placeholder="البيان العام" required class="col-span-2 bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-white text-sm">
            </div>
            <table class="w-full text-right text-xs mb-4 border border-slate-800">
                <thead><tr class="bg-slate-950"><th class="p-2">الحساب</th><th class="p-2">العملة</th><th class="p-2">الصرف</th><th class="p-2">مدين</th><th class="p-2">دائن</th><th class="p-2">مدين محلي</th><th class="p-2">دائن محلي</th></tr></thead>
                <tbody id="vBody">
                    <?php for($r=0;$r<2;$r++): ?>
                    <tr class="v-row border-t border-slate-800">
                        <td class="p-1"><select name="acc_code[]" class="w-full bg-slate-950 border border-slate-800 rounded p-1.5 text-white"><option value="">-- الحساب --</option><?php foreach($accounts as $a) echo "<option value='{$a['account_code']}'>{$a['account_code']} - {$a['account_name']}</option>"; ?></select></td>
                        <td class="p-1"><select name="curr_code[]" onchange="this.closest('tr').querySelector('.rt').value=this.options[this.selectedIndex].dataset.rate; calcV();" class="w-full bg-slate-950 border border-slate-800 rounded p-1.5 text-white"><?php foreach($currencies as $c) echo "<option value='{$c['currency_code']}' data-rate='{$c['exchange_rate']}'>{$c['currency_code']}</option>"; ?></select></td>
                        <td class="p-1"><input type="number" step="0.0001" name="ex_rate[]" value="1" oninput="calcV()" class="w-20 bg-slate-950 border border-slate-800 rounded p-1.5 text-white rt"></td>
                        <td class="p-1"><input type="number" step="0.01" name="debit[]" value="0" oninput="calcV()" class="w-24 bg-slate-950 border border-slate-800 rounded p-1.5 text-emerald-400 db"></td>
                        <td class="p-1"><input type="number" step="0.01" name="credit[]" value="0" oninput="calcV()" class="w-24 bg-slate-950 border border-slate-800 rounded p-1.5 text-amber-400 cr"></td>
                        <td class="p-1"><input type="text" readonly value="0.00" class="w-24 bg-slate-900 rounded p-1.5 text-slate-300 dbl"></td>
                        <td class="p-1"><input type="text" readonly value="0.00" class="w-24 bg-slate-900 rounded p-1.5 text-slate-300 crl"></td>
                    </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
            <div class="flex justify-between"><button type="button" onclick="document.getElementById('vBody').appendChild(document.querySelector('.v-row').cloneNode(true))" class="bg-slate-800 px-4 py-2 rounded-xl text-xs font-bold">+ إضافة حساب</button>
            <div class="flex gap-4 items-center"><label class="text-xs text-emerald-400"><input type="checkbox" name="post_now" checked> ترحيل</label><button class="bg-emerald-600 px-6 py-2 rounded-xl font-bold text-sm">حفظ</button></div></div>
        </form>
    </div>
    <?php $vouchers = $pdo->query("SELECT * FROM journal_headers WHERE voucher_type='$sub' ORDER BY id DESC LIMIT 20")->fetchAll(); ?>
    <div class="bg-slate-900 border border-slate-800 p-6 rounded-2xl">
        <table class="w-full text-right text-sm"><thead><tr class="bg-slate-800/60"><th class="p-3">رقم السند</th><th class="p-3">التاريخ</th><th class="p-3">البيان</th><th class="p-3">الحالة</th><th class="p-3">التحكم</th></tr></thead>
        <tbody><?php foreach($vouchers as $v): ?>
        <tr class="border-t border-slate-800"><td class="p-3 text-indigo-400 font-bold"><?php echo $v['voucher_no']; ?></td><td class="p-3"><?php echo $v['voucher_date']; ?></td><td class="p-3"><?php echo htmlspecialchars($v['description']); ?></td>
        <td class="p-3"><?php echo $v['is_posted']?'مرحل':'غير مرحل'; ?></td>
        <td class="p-3 flex gap-2 text-xs">
            <?php if(!$v['is_posted']): ?><a href="index.php?page=financial&tab=operations&sub=<?php echo $sub; ?>&action=post&id=<?php echo $v['id']; ?>" class="text-emerald-400">ترحيل</a><?php endif; ?>
            <?php if($v['is_posted']): ?><a href="index.php?page=financial&tab=operations&sub=<?php echo $sub; ?>&action=unpost&id=<?php echo $v['id']; ?>" class="text-amber-400">إلغاء ترحيل</a><?php endif; ?>
            <?php if(!$v['is_posted']): ?><a href="index.php?page=financial&tab=operations&sub=<?php echo $sub; ?>&action=delete&id=<?php echo $v['id']; ?>" class="text-red-400">حذف</a><?php endif; ?>
        </td></tr><?php endforeach; ?></tbody></table>
    </div>
    <script>function calcV(){ document.querySelectorAll('.v-row').forEach(r=>{ const rt=parseFloat(r.querySelector('.rt').value)||1; r.querySelector('.dbl').value=((parseFloat(r.querySelector('.db').value)||0)*rt).toFixed(2); r.querySelector('.crl').value=((parseFloat(r.querySelector('.cr').value)||0)*rt).toFixed(2); }); }</script>
<?php endif; ?>