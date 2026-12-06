<?php
$invType = $invType ?? 'purchases';
$isPurchase = $invType === 'purchases';
$msg = '';
$accSet = getAccSettings($pdo);

function invoiceFindItemUnit(PDO $pdo, string $itemCode, string $unitName): array {
    $st = $pdo->prepare("SELECT iu.factor, iu.sale_price, i.cost_price, i.sale_price AS item_sale_price FROM item_units iu JOIN items i ON i.item_code=iu.item_code WHERE iu.item_code=? AND iu.unit_name=? LIMIT 1");
    $st->execute([$itemCode, $unitName]);
    $row = $st->fetch();
    if ($row) return $row;
    $st = $pdo->prepare("SELECT cost_price, sale_price FROM items WHERE item_code=? LIMIT 1");
    $st->execute([$itemCode]);
    $it = $st->fetch() ?: ['cost_price'=>0,'sale_price'=>0];
    return ['factor'=>1,'sale_price'=>$it['sale_price'],'cost_price'=>$it['cost_price'],'item_sale_price'=>$it['sale_price']];
}

function invoiceQueueSync(PDO $pdo, int $id): void {
    $h=$pdo->prepare('SELECT * FROM invoice_headers WHERE id=? LIMIT 1');$h->execute([$id]);$header=$h->fetch();
    if(!$header)return;
    $d=$pdo->prepare('SELECT * FROM invoice_details WHERE inv_id=? ORDER BY id');$d->execute([$id]);
    erpSyncQueueAggregate($pdo,'invoice_aggregate',$header['inv_type'].':'.$header['inv_no'],['header'=>$header,'details'=>$d->fetchAll()],(int)($header['branch_id']??($_SESSION['branch_id']??1)));
}

function invoicePost(PDO $pdo, int $id): void {
    $st = $pdo->prepare("SELECT * FROM invoice_headers WHERE id=? LIMIT 1"); $st->execute([$id]); $h = $st->fetch();
    if (!$h || $h['is_posted']) return;
    $accSet = getAccSettings($pdo);
    $ds = $pdo->prepare("SELECT * FROM invoice_details WHERE inv_id=?"); $ds->execute([$id]); $details = $ds->fetchAll();
    $totalLocal = floatval($h['total_amount']) * floatval($h['exchange_rate']);
    $lines = [];
    if ($h['inv_type'] === 'purchases') {
        $party = $h['payment_method']==='cash' ? $accSet['cash_account'] : ($h['payment_method']==='bank' ? $accSet['bank_account'] : $accSet['suppliers_account']);
        $lines[] = ['account'=>$accSet['inventory_account'],'currency'=>$h['currency_code'],'rate'=>$h['exchange_rate'],'debit'=>floatval($h['total_amount']),'credit'=>0];
        $lines[] = ['account'=>$party,'currency'=>$h['currency_code'],'rate'=>$h['exchange_rate'],'debit'=>0,'credit'=>floatval($h['total_amount'])];
    } else {
        $party = $h['payment_method']==='cash' ? $accSet['cash_account'] : ($h['payment_method']==='bank' ? $accSet['bank_account'] : $accSet['customers_account']);
        $lines[] = ['account'=>$party,'currency'=>$h['currency_code'],'rate'=>$h['exchange_rate'],'debit'=>floatval($h['total_amount']),'credit'=>0];
        $lines[] = ['account'=>$accSet['sales_account'],'currency'=>$h['currency_code'],'rate'=>$h['exchange_rate'],'debit'=>0,'credit'=>floatval($h['total_amount'])];
        $cogs = 0;
        foreach ($details as $d) {
            $it = $pdo->prepare("SELECT cost_price FROM items WHERE item_code=? LIMIT 1"); $it->execute([$d['item_code']]);
            $cost = floatval($it->fetchColumn());
            $cogs += $cost * floatval($d['qty']) * floatval($d['factor']);
        }
        if ($cogs > 0) {
            $lines[] = ['account'=>$accSet['purchases_account'],'currency'=>'YER','rate'=>1,'debit'=>$cogs,'credit'=>0];
            $lines[] = ['account'=>$accSet['inventory_account'],'currency'=>'YER','rate'=>1,'debit'=>0,'credit'=>$cogs];
        }
    }
    $jId = createAutoJournal($pdo, $h['inv_type'], $h['inv_no'], $h['inv_date'], ($h['inv_type']==='purchases'?'فاتورة مشتريات رقم ':'فاتورة مبيعات رقم ').$h['inv_no'], $lines);
    $pdo->prepare("UPDATE invoice_headers SET is_posted=1,journal_id=? WHERE id=?")->execute([$jId,$id]);
    invoiceQueueSync($pdo,$id);
}

function invoiceUnpost(PDO $pdo, int $id): void {
    $st = $pdo->prepare("SELECT journal_id FROM invoice_headers WHERE id=?"); $st->execute([$id]); $jid = intval($st->fetchColumn());
    if ($jid) $pdo->prepare("UPDATE journal_headers SET is_posted=0 WHERE id=?")->execute([$jid]);
    $pdo->prepare("UPDATE invoice_headers SET is_posted=0,journal_id=NULL WHERE id=?")->execute([$id]);
    invoiceQueueSync($pdo,$id);
}

if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['save_invoice'])) {
    $id = intval($_POST['invoice_id'] ?? 0);
    $invNo = trim($_POST['inv_no']); $invDate = $_POST['inv_date']; $partnerId = intval($_POST['partner_id']);
    $whId = intval($_POST['wh_id']); $pay = $_POST['payment_method']; $curr = $_POST['currency_code'];
    $rate = floatval($_POST['exchange_rate']) ?: 1; $notes = trim($_POST['notes']); $postNow = isset($_POST['post_now']) ? 1 : 0;
    $items = $_POST['item_code'] ?? []; $units = $_POST['unit_name'] ?? []; $qtys = $_POST['qty'] ?? []; $prices = $_POST['price'] ?? [];
    $lines=[]; $total=0; $stockError='';
    for ($i=0;$i<count($items);$i++) {
        $code=trim($items[$i]??''); $qty=floatval($qtys[$i]??0); $price=floatval($prices[$i]??0); $unit=trim($units[$i]??'');
        if ($code==='' || $qty<=0 || $price<0) continue;
        $u=invoiceFindItemUnit($pdo,$code,$unit); $factor=floatval($u['factor'] ?: 1);
        $baseQty=$qty*$factor;
        if (!$isPurchase) {
            $avail=getItemStock($pdo,$code,$whId);
            if ($baseQty>$avail) { $stockError="الرصيد غير كافٍ للصنف $code (المتاح: $avail)"; break; }
        }
        $totalLine=$qty*$price; $total+=$totalLine;
        $lines[]=['code'=>$code,'unit'=>$unit,'factor'=>$factor,'qty'=>$qty,'price'=>$price,'total'=>$totalLine];
    }
    if ($stockError) $msg='<div class="erp-alert erp-alert-error">'.htmlspecialchars($stockError).'</div>';
    elseif (!$lines) $msg='<div class="erp-alert erp-alert-error">يجب إدخال صنف واحد على الأقل بكمية وسعر صحيحين.</div>';
    elseif (!$invNo || !$invDate) $msg='<div class="erp-alert erp-alert-error">رقم الفاتورة والتاريخ حقول إلزامية.</div>';
    else try {
        $pdo->beginTransaction();
        if ($id) {
            $old=$pdo->prepare("SELECT is_posted FROM invoice_headers WHERE id=?"); $old->execute([$id]);
            if (!$old->fetchColumn()) {
                $pdo->prepare("UPDATE invoice_headers SET inv_no=?,inv_date=?,partner_id=?,wh_id=?,payment_method=?,currency_code=?,exchange_rate=?,total_amount=?,notes=?,is_posted=0,journal_id=NULL WHERE id=?")
                    ->execute([$invNo,$invDate,$partnerId,$whId,$pay,$curr,$rate,$total,$notes,$id]);
                $pdo->prepare("DELETE FROM invoice_details WHERE inv_id=?")->execute([$id]);
                $pdo->prepare("DELETE FROM journal_headers WHERE reference_no=? AND voucher_type=?")->execute([$invNo,$invType]);
            } else throw new Exception('لا يمكن تعديل فاتورة مرحلة');
        } else {
            $st=$pdo->prepare("INSERT INTO invoice_headers (inv_no,inv_type,inv_date,partner_id,wh_id,payment_method,currency_code,exchange_rate,total_amount,notes,is_posted) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)");
            $st->execute([$invNo,$invType,$invDate,$partnerId,$whId,$pay,$curr,$rate,$total,$notes]); $id=(int)$pdo->lastInsertId();
        }
        $ins=$pdo->prepare("INSERT INTO invoice_details (inv_id,item_code,unit_name,factor,qty,price,total) VALUES (?,?,?,?,?,?,?)");
        foreach($lines as $l) $ins->execute([$id,$l['code'],$l['unit'],$l['factor'],$l['qty'],$l['price'],$l['total']]);
        if ($postNow) invoicePost($pdo,$id);
        if (!$postNow) invoiceQueueSync($pdo,$id);
        $pdo->commit(); $msg='<div class="erp-alert erp-alert-success">تم حفظ الفاتورة بنجاح.</div>';
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $msg='<div class="erp-alert erp-alert-error">خطأ: '.htmlspecialchars($e->getMessage()).'</div>'; }
}

if (isset($_GET['action'],$_GET['id'])) {
    $id=intval($_GET['id']);
    if ($_GET['action']==='post' && ($perms['can_post']??1)) { try {$pdo->beginTransaction(); invoicePost($pdo,$id); $pdo->commit(); $msg='<div class="erp-alert erp-alert-success">تم ترحيل الفاتورة.</div>'; } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$msg='<div class="erp-alert erp-alert-error">'.$e->getMessage().'</div>';}}
    if ($_GET['action']==='unpost' && ($perms['can_unpost']??1)) { invoiceUnpost($pdo,$id); $msg='<div class="erp-alert erp-alert-success">تم إلغاء ترحيل الفاتورة.</div>'; }
    if ($_GET['action']==='delete' && ($perms['can_delete']??1)) { $st=$pdo->prepare("SELECT inv_type,inv_no,is_posted FROM invoice_headers WHERE id=?");$st->execute([$id]);$old=$st->fetch(); if($old&&!((int)$old['is_posted'])){$pdo->prepare("DELETE FROM invoice_headers WHERE id=?")->execute([$id]);erpSyncQueueAggregateDelete($pdo,'invoice_aggregate',$old['inv_type'].':'.$old['inv_no'],['invoice_id'=>$id],(int)($_SESSION['branch_id']??1));$msg='<div class="erp-alert erp-alert-success">تم حذف الفاتورة.</div>';} }
}

$editId=intval($_GET['edit']??0); $editHeader=null; $editDetails=[];
if($editId){$st=$pdo->prepare("SELECT * FROM invoice_headers WHERE id=? AND inv_type=?");$st->execute([$editId,$invType]);$editHeader=$st->fetch(); if($editHeader){$st=$pdo->prepare("SELECT * FROM invoice_details WHERE inv_id=?");$st->execute([$editId]);$editDetails=$st->fetchAll();}}
$partners=$pdo->query("SELECT * FROM partners WHERE partner_type IN ('".($isPurchase?'supplier':'customer')."','both') ORDER BY partner_name")->fetchAll();
$warehouses=$pdo->query("SELECT * FROM warehouses ORDER BY wh_name")->fetchAll();
$currencies=$pdo->query("SELECT * FROM currencies ORDER BY is_local DESC")->fetchAll();
$items=$pdo->query("SELECT * FROM items ORDER BY item_name")->fetchAll();
$search=trim($_GET['search']??'');
$sql="SELECT ih.*,p.partner_name FROM invoice_headers ih LEFT JOIN partners p ON p.id=ih.partner_id WHERE ih.inv_type=?";$params=[$invType];
if($search){$sql.=" AND (ih.inv_no LIKE ? OR p.partner_name LIKE ?)";$params[]='%'.$search.'%';$params[]='%'.$search.'%';}
$sql.=" ORDER BY ih.inv_date DESC,ih.id DESC LIMIT 100";$st=$pdo->prepare($sql);$st->execute($params);$invoices=$st->fetchAll();
?>
<?php echo $msg; ?>
<div class="erp-page-head no-print">
  <div><div class="erp-kicker">المشتريات والمخزون</div><h2><?php echo $isPurchase?'فاتورة مشتريات':'فاتورة مبيعات'; ?></h2></div>
  <button type="button" onclick="window.print()" class="erp-btn erp-btn-secondary"><i class="fas fa-print"></i> طباعة</button>
</div>
<div class="erp-grid erp-grid-main">
  <section class="erp-card">
    <form method="POST" id="invoiceForm">
      <input type="hidden" name="save_invoice" value="1"><input type="hidden" name="invoice_id" value="<?php echo $editHeader['id']??0; ?>">
      <div class="erp-form-grid">
        <label>رقم الفاتورة<input type="text" name="inv_no" required value="<?php echo htmlspecialchars($editHeader['inv_no']??($isPurchase?'PNV-':'SNV-').date('ymdHis')); ?>"></label>
        <label>التاريخ<input type="date" name="inv_date" required value="<?php echo $editHeader['inv_date']??date('Y-m-d'); ?>"></label>
        <label><?php echo $isPurchase?'المورد':'العميل'; ?><select name="partner_id"><option value="0">نقدي / عام</option><?php foreach($partners as$p): ?><option value="<?=$p['id']?>" <?=($editHeader&&$editHeader['partner_id']==$p['id'])?'selected':''?>><?=htmlspecialchars($p['partner_name'])?></option><?php endforeach;?></select></label>
        <label>الدفع<select name="payment_method"><option value="cash" <?=($editHeader['payment_method']??'cash')==='cash'?'selected':''?>>نقداً</option><option value="credit" <?=($editHeader['payment_method']??'')==='credit'?'selected':''?>>آجل</option><option value="bank" <?=($editHeader['payment_method']??'')==='bank'?'selected':''?>>بنك</option></select></label>
        <label>المخزن<select name="wh_id"><?php foreach($warehouses as$w):?><option value="<?=$w['id']?>" <?=($editHeader&&$editHeader['wh_id']==$w['id'])?'selected':''?>><?=htmlspecialchars($w['wh_name'])?></option><?php endforeach;?></select></label>
        <label>العملة<select name="currency_code" id="currencyCode"><?php foreach($currencies as$c):?><option value="<?=$c['currency_code']?>" data-rate="<?=$c['exchange_rate']?>" <?=($editHeader&&$editHeader['currency_code']==$c['currency_code'])?'selected':''?>><?=$c['currency_code']?></option><?php endforeach;?></select></label>
        <input type="hidden" name="exchange_rate" id="exchangeRate" value="<?php echo $editHeader['exchange_rate']??1; ?>">
      </div>
      <div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الصنف</th><th>الوحدة</th><th>الكمية</th><th>السعر</th><th>الإجمالي</th><th></th></tr></thead><tbody id="invoiceLines">
        <?php $rowCount=0; foreach(($editDetails?:[['item_code'=>'','unit_name'=>'','qty'=>1,'price'=>0]]) as$d): $rowCount++; ?>
        <tr class="invoice-row"><td><select name="item_code[]" onchange="refreshUnits(this)"><option value="">اختر الصنف</option><?php foreach($items as$it):?><option value="<?=$it['item_code']?>" data-cost="<?=$it['cost_price']?>" data-sale="<?=$it['sale_price']?>" <?=($d['item_code']===$it['item_code'])?'selected':''?>><?=htmlspecialchars($it['item_code'].' - '.$it['item_name'])?></option><?php endforeach;?></select></td><td><select name="unit_name[]" class="unit-select"><?php foreach($pdo->query("SELECT unit_name,factor,sale_price FROM item_units WHERE item_code=".$pdo->quote($d['item_code'])) as$u):?><option value="<?=htmlspecialchars($u['unit_name'])?>" <?=($d['unit_name']===$u['unit_name'])?'selected':''?>><?=htmlspecialchars($u['unit_name'])?></option><?php endforeach;?><?php if(!$d['item_code']){foreach($pdo->query("SELECT unit_name FROM units_master") as$u):?><option><?=htmlspecialchars($u['unit_name'])?></option><?php endforeach;}?></select></td><td><input type="number" step="0.001" min="0.001" name="qty[]" value="<?=$d['qty']?>" oninput="calcInvoice()"></td><td><input type="number" step="0.01" min="0" name="price[]" value="<?=$d['price']?>" oninput="calcInvoice()" class="line-price"></td><td class="line-total">0.00</td><td><button type="button" class="erp-icon-btn danger" onclick="removeInvoiceRow(this)"><i class="fas fa-times"></i></button></td></tr>
        <?php endforeach;?></tbody><tfoot><tr><th colspan="4">الإجمالي</th><th id="invoiceTotal">0.00</th><th></th></tr></tfoot></table></div>
      <div class="erp-actions"><button type="button" class="erp-btn erp-btn-secondary" onclick="addInvoiceRow()"><i class="fas fa-plus"></i> إضافة صنف</button><button type="button" class="erp-btn erp-btn-secondary" onclick="document.querySelector('#invoiceSearch').focus()"><i class="fas fa-search"></i> بحث</button><label class="erp-check"><input type="checkbox" name="post_now" <?=$editHeader&&$editHeader['is_posted']?'disabled':'checked'?> > ترحيل آلي</label><button type="submit" class="erp-btn erp-btn-primary"><i class="fas fa-save"></i> حفظ</button></div>
      <label class="erp-full">ملاحظات<textarea name="notes" rows="2"><?=htmlspecialchars($editHeader['notes']??'')?></textarea></label>
    </form>
  </section>
  <aside class="erp-card erp-history"><h3>سجل المعاملات السابقة</h3>
    <form method="GET" class="erp-search">
      <input type="hidden" name="page" value="<?=$isPurchase?'purchases':'sales'?>">
      <input id="invoiceSearch" name="search" value="<?=htmlspecialchars($search)?>" placeholder="رقم الفاتورة أو العميل">
      <button class="erp-btn erp-btn-secondary"><i class="fas fa-search"></i></button>
    </form>
    <div class="erp-list">
      <?php foreach($invoices as$iv):?>
        <a class="erp-list-row" href="index.php?page=<?=$isPurchase?'purchases':'sales'?>&edit=<?=$iv['id']?>">
          <div>
            <b><?=$iv['inv_no']?></b>
            <small><?=htmlspecialchars($iv['partner_name']??'نقدي')?></small>
          </div>
          <div class="erp-row-end">
            <b><?=number_format($iv['total_amount'],2)?></b>
            <span class="erp-status <?=$iv['is_posted']?'posted':'draft'?>"><?=$iv['is_posted']?'مرحلة':'مسودة'?></span>
          </div>
        </a>
        <div class="erp-row-actions">
          <a href="index.php?page=<?=$isPurchase?'purchases':'sales'?>&edit=<?=$iv['id']?>">عرض / تعديل</a>
          <?php if(!$iv['is_posted']):?>
            <a href="index.php?page=<?=$isPurchase?'purchases':'sales'?>&action=post&id=<?=$iv['id']?>">ترحيل</a>
          <?php endif;if($iv['is_posted']):?>
            <a href="index.php?page=<?=$isPurchase?'purchases':'sales'?>&action=unpost&id=<?=$iv['id']?>">إلغاء ترحيل</a>
          <?php endif;if(!$iv['is_posted']):?>
            <a class="danger" href="index.php?page=<?=$isPurchase?'purchases':'sales'?>&action=delete&id=<?=$iv['id']?>" onclick="return confirm('حذف الفاتورة؟')">حذف</a>
          <?php endif;?>
        </div>
      <?php endforeach;?>
    </div>
  </aside>
</div>
<script>
function calcInvoice(){let total=0;document.querySelectorAll('.invoice-row').forEach(r=>{const q=parseFloat(r.querySelector('[name="qty[]"]').value)||0,p=parseFloat(r.querySelector('[name="price[]"]').value)||0,t=q*p;r.querySelector('.line-total').textContent=t.toFixed(2);total+=t});document.getElementById('invoiceTotal').textContent=total.toFixed(2)}
function addInvoiceRow(){const tr=document.querySelector('.invoice-row').cloneNode(true);tr.querySelector('[name="item_code[]"]').value='';tr.querySelector('[name="qty[]"]').value=1;tr.querySelector('[name="price[]"]').value=0;tr.querySelector('.line-total').textContent='0.00';document.getElementById('invoiceLines').appendChild(tr)}
function removeInvoiceRow(btn){const rows=document.querySelectorAll('.invoice-row');if(rows.length>1)btn.closest('tr').remove();calcInvoice()}
function refreshUnits(sel){const tr=sel.closest('tr'),code=sel.value,it=sel.options[sel.selectedIndex];const price=it.dataset.<?php echo $isPurchase?'cost':'sale'; ?>||0;tr.querySelector('.line-price').value=price;fetch('app/unit_lookup.php?item='+encodeURIComponent(code)).then(r=>r.json()).then(rows=>{const u=tr.querySelector('.unit-select');u.innerHTML='';rows.forEach(x=>u.add(new Option(x.unit_name,x.unit_name)));calcInvoice()})}
document.getElementById('currencyCode').addEventListener('change',e=>document.getElementById('exchangeRate').value=e.target.options[e.target.selectedIndex].dataset.rate||1);calcInvoice();
</script>
