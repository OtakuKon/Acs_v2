<?php
/* نظام التطريز - منفّذ رئيسي يوجه للشاشات الثلاث */
$tab = $_GET['tab'] ?? 'factories';
$msg = '';
$accSettings = getAccSettings($pdo);
$perms = getUserPerms($pdo);
function embQueueOrderSync(PDO $pdo,int $id):void{$s=$pdo->prepare('SELECT * FROM embroidery_orders WHERE id=? LIMIT 1');$s->execute([$id]);$h=$s->fetch();if(!$h)return;$d=$pdo->prepare('SELECT * FROM embroidery_order_lines WHERE order_id=? ORDER BY id');$d->execute([$id]);erpSyncQueueAggregate($pdo,'embroidery_order_aggregate',$h['order_no'],['header'=>$h,'details'=>$d->fetchAll()],(int)($h['branch_id']??($_SESSION['branch_id']??1)));}
function embQueueReceiptSync(PDO $pdo,int $id):void{$s=$pdo->prepare('SELECT * FROM embroidery_receipts WHERE id=? LIMIT 1');$s->execute([$id]);$h=$s->fetch();if(!$h)return;erpSyncQueueAggregate($pdo,'embroidery_receipt_aggregate',$h['receipt_no'],['header'=>$h],(int)($h['branch_id']??($_SESSION['branch_id']??1)));}
$currencies=$pdo->query('SELECT currency_code,currency_name,exchange_rate,is_local FROM currencies ORDER BY is_local DESC,currency_code')->fetchAll();
$factories = $factories ?? [];
$orders = $orders ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_embroidery_send'])) {
    $factoryId = (int)($_POST['factory_id'] ?? 0);
    $orderDate = $_POST['order_date'] ?? date('Y-m-d');
    $whId = (int)($_POST['wh_id'] ?? 0);
    $itemCode = trim($_POST['item_code'] ?? '');
    $unitName = trim($_POST['unit_name'] ?? '');
    $qty = (float)($_POST['qty'] ?? 0);
    $price = (float)($_POST['price'] ?? 0);
    $currencyCode=trim((string)($_POST['currency_code']??'YER'));$exchangeRate=erpResolveCurrencyRate($pdo,$currencyCode,(float)($_POST['exchange_rate']??0));
    $notes = trim($_POST['notes'] ?? '');
    $editId = (int)($_POST['edit_order_id'] ?? 0);
    try {
        erpAssertUserWarehouse($pdo,$perms,'embroidery_source',$whId);
        if (!$factoryId || !$whId || !$itemCode || $qty <= 0) throw new Exception('المعمل والمخزن والصنف والكمية حقول إلزامية.');
        $factorySt = $pdo->prepare('SELECT * FROM embroidery_factories WHERE id=? AND is_active=1');
        $factorySt->execute([$factoryId]);
        $factory = $factorySt->fetch();
        if (!$factory) throw new Exception('المعمل المحدد غير موجود أو غير فعال.');
        $factor = embItemUnitFactor($pdo, $itemCode, $unitName);
        $price = round((embItemCost($pdo, $itemCode) * $factor) / $exchangeRate, 2);
        $pdo->beginTransaction();
        if ($editId) {
            $oldSt=$pdo->prepare('SELECT * FROM embroidery_orders WHERE id=? FOR UPDATE'); $oldSt->execute([$editId]); $old=$oldSt->fetch();
            if (!$old) throw new Exception('العملية غير موجودة.');
            if ((int)$old['is_posted']) throw new Exception('لا يمكن تعديل عملية مرحلة؛ ألغِ ترحيلها أولاً.');
            $pdo->prepare('UPDATE embroidery_orders SET order_date=?,currency_code=?,exchange_rate=?,factory_id=?,issue_wh_id=?,raw_item_code=?,raw_unit=?,raw_factor=?,raw_qty=?,notes=? WHERE id=?')
                ->execute([$orderDate,$currencyCode,$exchangeRate,$factoryId,$whId,$itemCode,$unitName,$factor,$qty,$notes,$editId]);
            $nameSt=$pdo->prepare('SELECT item_name FROM items WHERE item_code=?'); $nameSt->execute([$itemCode]); $itemName=$nameSt->fetchColumn();
            if (!$itemName) throw new Exception('الصنف المحدد غير موجود.');
            $pdo->prepare('UPDATE embroidery_order_lines SET item_code=?,item_name=?,unit_name=?,factor=?,qty=?,price=?,total=? WHERE order_id=?')
                ->execute([$itemCode,$itemName,$unitName,$factor,$qty,$price,$qty*$price,$editId]);
             if (isset($_POST['post_now'])) embPostSendOrderNow($pdo,$editId,$accSettings); else embQueueOrderSync($pdo,$editId);
            $msg = '<div class="erp-alert erp-alert-success">تم تحديث العملية بنجاح'.(isset($_POST['post_now'])?' وترحيلها.':' وحفظها كمسودة.').'</div>';
        } else {
            $orderNo = embAutoOrderNo();
            $st = $pdo->prepare("INSERT INTO embroidery_orders (order_no,order_date,currency_code,exchange_rate,factory_id,issue_wh_id,raw_item_code,raw_unit,raw_factor,raw_qty,pattern_qty,pattern_price,notes,status,is_posted) VALUES (?,?,?,?,?,?,?,?,?,?,0,0,?,'sent',0)");
            $st->execute([$orderNo,$orderDate,$currencyCode,$exchangeRate,$factoryId,$whId,$itemCode,$unitName,$factor,$qty,$notes]);
            $orderId = (int)$pdo->lastInsertId();
            $line = $pdo->prepare('INSERT INTO embroidery_order_lines (order_id,item_code,item_name,unit_name,factor,qty,price,total) SELECT ?,item_code,item_name,?,?,?, ?,? FROM items WHERE item_code=?');
            $line->execute([$orderId,$unitName,$factor,$qty,$price,$qty*$price,$itemCode]);
            if (!$line->rowCount()) throw new Exception('الصنف المحدد غير موجود.');
             if (isset($_POST['post_now'])) embPostSendOrderNow($pdo,$orderId,$accSettings); else embQueueOrderSync($pdo,$orderId);
            $msg = '<div class="erp-alert erp-alert-success">تم حفظ عملية استلام عمل التطريز'.(isset($_POST['post_now'])?' وصرف القماش وترحيل القيد.':'.').'</div>';
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $msg = '<div class="erp-alert erp-alert-error">خطأ: '.embEsc($e->getMessage()).'</div>';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_embroidery_receive'])) {
    $receiptId=(int)($_POST['receipt_id']??0); $orderId=(int)($_POST['order_id']??0);
    $receiptDate=$_POST['receipt_date']??date('Y-m-d'); $fabricWh=(int)($_POST['fabric_wh_id']??0); $patternWh=(int)($_POST['pattern_wh_id']??0);
    $patternCode=trim($_POST['pattern_item_code']??''); $patternName=trim($_POST['pattern_name']??''); $patternUnit=trim($_POST['pattern_unit']??''); $patternPrice=(float)($_POST['pattern_price']??0);
    $currencyCode=trim((string)($_POST['currency_code']??'YER'));$exchangeRate=erpResolveCurrencyRate($pdo,$currencyCode,(float)($_POST['exchange_rate']??0));
    $totalQty=(float)($_POST['total_qty']??0); $embroideredQty=(float)($_POST['embroidered_qty']??0); $returnedQty=(float)($_POST['returned_qty']??0); $patternQty=$embroideredQty; $notes=trim($_POST['receipt_notes']??'');
    try {
        erpAssertUserWarehouse($pdo,$perms,'embroidery_destination',$fabricWh);erpAssertUserWarehouse($pdo,$perms,'embroidery_destination',$patternWh);
        if(!$orderId||!$fabricWh||!$patternWh||(!$patternCode&&!$patternName)||$totalQty<0||$embroideredQty<0||$returnedQty<0||$patternQty<0) throw new Exception('بيانات الاستلام غير مكتملة.');
        if(abs($embroideredQty-($totalQty-$returnedQty))>0.001) throw new Exception('الكمية المطرزة يجب أن تساوي إجمالي الكمية الواردة ناقص الفارق.');
        $os=$pdo->prepare('SELECT * FROM embroidery_orders WHERE id=?'); $os->execute([$orderId]); $order=$os->fetch();
        if(!$order) throw new Exception('عملية التطريز غير موجودة.');
        if(!$receiptId && (int)$order['is_posted']!==1) throw new Exception('لا يمكن استلام عملية غير مرحلة.');
        if($patternCode){
            $ps=$pdo->prepare('SELECT item_name,unit_code,cost_price FROM items WHERE item_code=?'); $ps->execute([$patternCode]); $pattern=$ps->fetch();
            if(!$pattern) throw new Exception('الصنف المطرز المحدد غير موجود.');
            $patternName=$pattern['item_name']; if(!$patternUnit) $patternUnit=$pattern['unit_code']?:'حبة'; if($patternPrice<=0) $patternPrice=(float)$pattern['cost_price']/$exchangeRate;
        } else {
            $patternCode=embGetOrCreatePattern($pdo,$patternName,$patternUnit,$patternPrice*$exchangeRate);
        }
        $patternFactor=embItemUnitFactor($pdo,$patternCode,$patternUnit);
        $sumSt=$pdo->prepare('SELECT COALESCE(SUM((embroidered_qty+returned_qty)*?),0) FROM embroidery_receipts WHERE order_id=? AND id<>?'); $sumSt->execute([(float)($order['raw_factor']?:1),$orderId,$receiptId]);
        $receivedBase=(float)$sumSt->fetchColumn(); $dispatchBase=(float)$order['raw_qty']*(float)($order['raw_factor']?:1); $incomingBase=($embroideredQty+$returnedQty)*(float)($order['raw_factor']?:1);
        if($receivedBase+$incomingBase>$dispatchBase+0.001) throw new Exception('إجمالي الدفعات المستلمة يتجاوز كمية العملية المرحلة. المتبقي: '.round(max(0,($dispatchBase-$receivedBase)/(float)($order['raw_factor']?:1)),3));
        $pdo->beginTransaction();
        if($receiptId){
            $rs=$pdo->prepare('SELECT * FROM embroidery_receipts WHERE id=? FOR UPDATE'); $rs->execute([$receiptId]); $old=$rs->fetch();
            if(!$old) throw new Exception('سند الاستلام غير موجود.'); if((int)$old['is_posted']) throw new Exception('لا يمكن تعديل استلام مرحّل.');
            $pdo->prepare('UPDATE embroidery_receipts SET order_id=?,receipt_date=?,fabric_wh_id=?,pattern_wh_id=?,embroidered_qty=?,returned_qty=?,pattern_qty=?,pattern_item_code=?,pattern_name=?,pattern_unit=?,pattern_factor=?,pattern_price=?,currency_code=?,exchange_rate=?,notes=? WHERE id=?')
                ->execute([$orderId,$receiptDate,$fabricWh,$patternWh,$embroideredQty,$returnedQty,$patternQty,$patternCode,$patternName,$patternUnit,$patternFactor,$patternPrice,$currencyCode,$exchangeRate,$notes,$receiptId]);
        } else {
            $receiptNo=embAutoReceiptNo();
            $pdo->prepare('INSERT INTO embroidery_receipts (order_id,receipt_no,receipt_date,fabric_wh_id,pattern_wh_id,embroidered_qty,returned_qty,pattern_qty,pattern_item_code,pattern_name,pattern_unit,pattern_factor,pattern_price,currency_code,exchange_rate,notes,is_posted) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)')
                ->execute([$orderId,$receiptNo,$receiptDate,$fabricWh,$patternWh,$embroideredQty,$returnedQty,$patternQty,$patternCode,$patternName,$patternUnit,$patternFactor,$patternPrice,$currencyCode,$exchangeRate,$notes]);
            $receiptId=(int)$pdo->lastInsertId();
        }
         if(isset($_POST['post_now'])) embPostReceiveReceipt($pdo,$receiptId,$accSettings); else embQueueReceiptSync($pdo,$receiptId);
        $pdo->commit(); $msg='<div class="erp-alert erp-alert-success">تم حفظ استلام العمل المطرز'.(isset($_POST['post_now'])?' وترحيله.':'.').'</div>';
    } catch(Throwable $e){ if($pdo->inTransaction())$pdo->rollBack(); $msg='<div class="erp-alert erp-alert-error">خطأ: '.embEsc($e->getMessage()).'</div>'; }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_factory'])) {
    $factoryId=(int)($_POST['factory_id']??0);
    $factoryCode=trim($_POST['factory_code']??'');
    $factoryName=trim($_POST['factory_name']??'');
    $phone=trim($_POST['phone']??'');
    $notes=trim($_POST['notes']??($_POST['factory_notes']??''));
    try {
        if(!$factoryName) throw new Exception('اسم المعمل حقل إلزامي.');
        if(!$factoryCode) $factoryCode=embAutoFactoryCode();
        $dup=$pdo->prepare('SELECT id FROM embroidery_factories WHERE (factory_code=? OR factory_name=?) AND id<>? LIMIT 1');
        $dup->execute([$factoryCode,$factoryName,$factoryId]);
        if($dup->fetchColumn()) throw new Exception('رقم أو اسم المعمل مستخدم مسبقاً.');
        $pdo->beginTransaction();
        if($factoryId){
            $oldFactory=$pdo->prepare('SELECT account_code FROM embroidery_factories WHERE id=? FOR UPDATE');$oldFactory->execute([$factoryId]);$oldAccount=(string)$oldFactory->fetchColumn();
            $factoryAccount=erpEnsureLinkedPayableAccount($pdo,(string)($accSettings['embroidery_payable_parent_account']??''),'معمل تطريز / '.$factoryName,$oldAccount);
            $st=$pdo->prepare('UPDATE embroidery_factories SET factory_name=?,account_code=?,phone=?,notes=? WHERE id=?');
            $st->execute([$factoryName,$factoryAccount,$phone,$notes,$factoryId]);
            $msg='<div class="erp-alert erp-alert-success">تم تعديل بيانات المعمل بنجاح.</div>';
        }else{
            $factoryAccount=erpEnsureLinkedPayableAccount($pdo,(string)($accSettings['embroidery_payable_parent_account']??''),'معمل تطريز / '.$factoryName);
            $st=$pdo->prepare('INSERT INTO embroidery_factories(factory_code,factory_name,account_code,phone,notes,is_active) VALUES(?,?,?,?,?,1)');
            $st->execute([$factoryCode,$factoryName,$factoryAccount,$phone,$notes]);
            $msg='<div class="erp-alert erp-alert-success">تم إضافة المعمل بنجاح.</div>';
        }
        $pdo->commit();
    } catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        $msg='<div class="erp-alert erp-alert-error">خطأ: '.embEsc($e->getMessage()).'</div>';
    }
}

$factories = $pdo->query("SELECT * FROM embroidery_factories WHERE is_active=1 ORDER BY factory_name")->fetchAll();
$warehouses = $pdo->query('SELECT * FROM warehouses ORDER BY wh_name')->fetchAll();
$embroideryWarehouseScope=$tab==='receive'?'embroidery_destination':'embroidery_source';$embroideryWarehouseIds=erpUserWarehouseIds($perms,$embroideryWarehouseScope);if($embroideryWarehouseIds!==null)$warehouses=array_values(array_filter($warehouses,static fn($w)=>in_array((int)$w['id'],$embroideryWarehouseIds,true)));
$items = $pdo->query('SELECT * FROM items ORDER BY item_name')->fetchAll();
$sendWarehouseId=(int)($_GET['wh_id']??($warehouses[0]['id']??0));if($tab==='send')$items=array_values(array_filter($items,function($it)use($pdo,$sendWarehouseId){return getItemStock($pdo,$it['item_code'],$sendWarehouseId)>0;}));
$units = $pdo->query('SELECT * FROM units_master ORDER BY unit_name')->fetchAll();
$embroiderySearch=trim($_GET['search']??'');$ordersSql="SELECT o.*,f.factory_name,i.item_name FROM embroidery_orders o JOIN embroidery_factories f ON f.id=o.factory_id LEFT JOIN items i ON i.item_code=o.raw_item_code";$ordersParams=[];if($tab==='send'&&$embroiderySearch!==''){$ordersSql.=' WHERE o.order_no LIKE ? OR f.factory_name LIKE ? OR o.raw_item_code LIKE ? OR i.item_name LIKE ?';$like='%'.$embroiderySearch.'%';$ordersParams=[$like,$like,$like,$like];}$ordersSql.=' ORDER BY o.id DESC LIMIT 100';$ordersStmt=$pdo->prepare($ordersSql);$ordersStmt->execute($ordersParams);$orders=$ordersStmt->fetchAll();
$editReceipt = null;
if (isset($_GET['edit_receipt'])) {
    $st = $pdo->prepare("SELECT r.*,o.order_no,o.factory_id,o.raw_qty,o.raw_factor,o.raw_item_code,f.factory_name,w1.wh_name AS fabric_wh_name,w2.wh_name AS pattern_wh_name FROM embroidery_receipts r JOIN embroidery_orders o ON o.id=r.order_id JOIN embroidery_factories f ON f.id=o.factory_id LEFT JOIN warehouses w1 ON w1.id=r.fabric_wh_id LEFT JOIN warehouses w2 ON w2.id=r.pattern_wh_id WHERE r.id=?");
    $st->execute([(int)$_GET['edit_receipt']]);
    $editReceipt = $st->fetch() ?: null;
}
$editReceiptOrderId = (int)($editReceipt['order_id'] ?? 0);
$receiveOrders = $pdo->query("SELECT o.*,f.factory_name,i.item_name,COALESCE(x.received_base,0) received_base,ROUND(((o.raw_qty*COALESCE(o.raw_factor,1)-COALESCE(x.received_base,0))/COALESCE(o.raw_factor,1)),3) remaining_qty FROM embroidery_orders o JOIN embroidery_factories f ON f.id=o.factory_id LEFT JOIN items i ON i.item_code=o.raw_item_code LEFT JOIN (SELECT r.order_id,SUM((r.embroidered_qty+r.returned_qty)*COALESCE(o2.raw_factor,1)) received_base FROM embroidery_receipts r JOIN embroidery_orders o2 ON o2.id=r.order_id GROUP BY r.order_id) x ON x.order_id=o.id WHERE o.is_posted=1 AND (COALESCE(x.received_base,0)<o.raw_qty*COALESCE(o.raw_factor,1)-0.001 OR o.id={$editReceiptOrderId}) ORDER BY o.id DESC")->fetchAll();
$receiptSql="SELECT r.*,o.order_no,o.factory_id,f.factory_name,i.item_name,pi.item_name AS embroidered_item_name,(r.embroidered_qty+r.returned_qty) AS total_qty FROM embroidery_receipts r JOIN embroidery_orders o ON o.id=r.order_id JOIN embroidery_factories f ON f.id=o.factory_id LEFT JOIN items i ON i.item_code=o.raw_item_code LEFT JOIN items pi ON pi.item_code=r.pattern_item_code";$receiptParams=[];if($tab==='receive'&&$embroiderySearch!==''){$receiptSql.=' WHERE r.receipt_no LIKE ? OR o.order_no LIKE ? OR f.factory_name LIKE ? OR i.item_name LIKE ? OR COALESCE(pi.item_name,r.pattern_name) LIKE ? OR r.pattern_item_code LIKE ?';$like='%'.$embroiderySearch.'%';$receiptParams=[$like,$like,$like,$like,$like,$like];}$receiptSql.=' ORDER BY r.id DESC LIMIT 100';$receiptStmt=$pdo->prepare($receiptSql);$receiptStmt->execute($receiptParams);$receipts=$receiptStmt->fetchAll();

function embEsc($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function embAutoFactoryCode(){
    return 'EFC-'.date('ymd').'-'.str_pad(random_int(1,999),3,'0',STR_PAD_LEFT);
}

function embAutoOrderNo(){
    return 'EMB-'.date('ymdHis').'-'.random_int(10,99);
}

function embAutoReceiptNo(){
    return 'EMR-'.date('ymdHis').'-'.random_int(10,99);
}

function embItemCost(PDO $p, string $code): float {
    $s=$p->prepare("SELECT cost_price FROM items WHERE item_code=?");
    $s->execute([$code]);
    return (float)($s->fetchColumn() ?: 0);
}

function embItemUnitFactor(PDO $p, string $code, string $unit): float {
    if(!$unit) return 1.0;
    $s=$p->prepare("SELECT factor FROM item_units WHERE item_code=? AND unit_name=? LIMIT 1");
    $s->execute([$code,$unit]);
    $f=$s->fetchColumn();
    return $f!==false ? (float)$f : 1.0;
}

function embPostSendOrderNow(PDO $p, int $orderId, array $a): void {
    $s=$p->prepare("SELECT o.*,f.factory_name FROM embroidery_orders o JOIN embroidery_factories f ON f.id=o.factory_id WHERE o.id=?");
    $s->execute([$orderId]); $o=$s->fetch();
    if(!$o || $o['is_posted']) return;
    $ls=$p->prepare("SELECT l.*,i.item_name FROM embroidery_order_lines l LEFT JOIN items i ON i.item_code=l.item_code WHERE l.order_id=?");
    $ls->execute([$orderId]); $lines=$ls->fetchAll();
    if(!$lines) throw new Exception('يجب إضافة صنف واحد على الأقل قبل الترحيل');
    $totalCost=0; $stockLines=[];
    foreach($lines as $l){
        $factor=(float)$l['factor']; $baseQty=(float)$l['qty']*$factor;
        $available=getItemStock($p,$l['item_code'],(int)$o['issue_wh_id']);
        if($baseQty>$available+0.0001) throw new Exception('الرصيد غير كافٍ للصنف '.embEsc($l['item_name']??$l['item_code']));
        $cost=embItemCost($p,$l['item_code']); $lineCost=round($baseQty*$cost,2); $totalCost+=$lineCost;
        $stockLines[]=['item_code'=>$l['item_code'],'unit_name'=>$l['unit_name'],'factor'=>$factor,'qty'=>$baseQty,'cost_price'=>$cost,'total_cost'=>$lineCost];
    }
    if($totalCost<=0) throw new Exception('لا توجد أصناف صالحة للترحيل');
    $jid=createAutoJournal($p,'embroidery',$o['order_no'],$o['order_date'],'صرف قماش للتطريز '.$o['order_no'].' - المعمل '.$o['factory_name'],[
        ['account'=>$a['wip_account'],'debit'=>$totalCost,'credit'=>0,'notes'=>'تحت التشغيل - '.$o['factory_name']],
        ['account'=>$a['inventory_account'],'debit'=>0,'credit'=>$totalCost,'notes'=>'صرف مخزني للتطريز']
    ]);
    // إعادة الترحيل بعد إلغاء الترحيل يجب أن تستبدل حركة الصرف القديمة.
    $p->prepare("DELETE FROM stock_headers WHERE doc_no=? AND op_type='embroidery_send'")->execute([$o['order_no']]);
    $p->prepare("INSERT INTO stock_headers(doc_no,op_type,doc_date,wh_id,notes,is_posted,journal_id) VALUES(?, 'embroidery_send',?,?,?,1,?)")
      ->execute([$o['order_no'],$o['order_date'],$o['issue_wh_id'],'صرف قماش للتطريز - المعمل '.$o['factory_name'],$jid]);
    $shId=(int)$p->lastInsertId();
    $ins=$p->prepare("INSERT INTO stock_details(header_id,item_code,unit_name,factor,book_qty,qty,cost_price,total_cost) VALUES(?,?,?,?,0,?,?,?)");
    foreach($stockLines as $sl) $ins->execute([$shId,$sl['item_code'],$sl['unit_name'],$sl['factor'],$sl['qty'],$sl['cost_price'],$sl['total_cost']]);
     $p->prepare("UPDATE embroidery_orders SET is_posted=1,journal_id=? WHERE id=?")->execute([$jid,$orderId]);embQueueOrderSync($p,$orderId);
}

function embUnpostSendOrderNow(PDO $p, int $orderId): void {
    $s=$p->prepare('SELECT * FROM embroidery_orders WHERE id=?'); $s->execute([$orderId]); $o=$s->fetch();
    if(!$o || !$o['is_posted']) return;
    $r=$p->prepare('SELECT id FROM embroidery_receipts WHERE order_id=? AND is_posted=1'); $r->execute([$orderId]);
    if($r->fetchColumn()) throw new Exception('لا يمكن إلغاء الترحيل لأن العملية لديها استلام مطرز مرحّل.');
    if($o['journal_id']) $p->prepare('UPDATE journal_headers SET is_posted=0 WHERE id=?')->execute([$o['journal_id']]);
    $p->prepare("UPDATE stock_headers SET is_posted=0,journal_id=NULL WHERE doc_no=? AND op_type='embroidery_send'")->execute([$o['order_no']]);
     $p->prepare("UPDATE embroidery_orders SET is_posted=0,journal_id=NULL WHERE id=?")->execute([$orderId]);embQueueOrderSync($p,$orderId);
}

function embGetOrCreatePattern(PDO $p, string $name, string $unit, float $price): string {
    $name=trim($name);
    if(!$name) throw new Exception('يجب إدخال اسم النقشة');
    $s=$p->prepare("SELECT item_code FROM items WHERE item_name=? LIMIT 1");
    $s->execute([$name]);
    $code=$s->fetchColumn();
    if($code) return $code;
    if(!$p->query("SELECT 1 FROM item_groups WHERE group_name='نقشات' LIMIT 1")->fetchColumn()){
        $sql="INSERT INTO item_groups(group_name,notes) VALUES('نقشات','أصناف النقش والتطريز')";
        $p->prepare($sql)->execute();
    }
    $code=erpNextItemCode($p);
    $unit=$unit?:'حبة';
    $price=floatval($price);
    $p->prepare("INSERT INTO items(item_code,item_name,group_code,unit_code,cost_price,sale_price) VALUES(?,?,'نقشات',?,?,?)")
      ->execute([$code,$name,$unit,$price,$price]);
    return $code;
}
function embPostReceiveReceipt(PDO $p, int $receiptId, array $a): void {
    $s=$p->prepare("SELECT r.*, o.order_no,o.order_date,o.issue_wh_id,o.raw_item_code,o.raw_unit,o.raw_factor, f.factory_name,f.account_code AS factory_account_code FROM embroidery_receipts r JOIN embroidery_orders o ON o.id=r.order_id JOIN embroidery_factories f ON f.id=o.factory_id WHERE r.id=?");
    $s->execute([$receiptId]);
    $r=$s->fetch();
    if(!$r || $r['is_posted']) return;
    $orderId=(int)$r['order_id'];
    $rawItem=$r['raw_item_code']; $rawUnit=$r['raw_unit']?: 'حبة'; $rawFactor=(float)($r['raw_factor']?:1);
    if(!$rawItem){
        $rawSt=$p->prepare('SELECT item_code,unit_name,factor FROM embroidery_order_lines WHERE order_id=? ORDER BY id LIMIT 1'); $rawSt->execute([$orderId]); $raw=$rawSt->fetch();
        $rawItem=$raw['item_code']??null; $rawUnit=$raw['unit_name']??$rawUnit; $rawFactor=(float)($raw['factor']??$rawFactor);
    }
    if(!$rawItem) throw new Exception('لا يوجد صنف خام مرتبط بعملية التطريز، ولا يمكن ترحيل الاستلام.');
    $rawCost=embItemCost($p,$rawItem);
    $returnedQty=(float)$r['returned_qty']; $embroideredQty=(float)$r['embroidered_qty'];
    $patternQty=(float)$r['pattern_qty']; $patternPrice=(float)$r['pattern_price'];$currencyCode=(string)($r['currency_code']??'YER');$exchangeRate=(float)($r['exchange_rate']??1);if($exchangeRate<=0)throw new Exception('سعر صرف استلام التطريز غير صالح.');$patternUnit=$r['pattern_unit']?: 'حبة'; $patternFactor=(float)($r['pattern_factor']?:1);
    $ls=$p->prepare("SELECT item_code,unit_name,qty FROM embroidery_order_lines WHERE order_id=? ORDER BY id");
    $ls->execute([$orderId]);
    $dispatchedRawValue=0; $dispatchedBaseQty=0;
    foreach($ls->fetchAll() as $l){
        $factor=embItemUnitFactor($p,$l['item_code'],$l['unit_name']);
        $bq=(float)$l['qty']*$factor;
        $dispatchedBaseQty+=$bq;
        $dispatchedRawValue+=$bq*embItemCost($p,$l['item_code']);
    }
    $sumPrev=$p->prepare('SELECT COALESCE(SUM((embroidered_qty+returned_qty)*?),0) FROM embroidery_receipts WHERE order_id=? AND id<>?'); $sumPrev->execute([$rawFactor,$orderId,$receiptId]);
    if((float)$sumPrev->fetchColumn()+(($returnedQty+$embroideredQty)*$rawFactor)>$dispatchedBaseQty+0.001) throw new Exception('إجمالي الدفعات المستلمة يتجاوز الكمية المنصرفة.');
    if($returnedQty<0||$embroideredQty<0||$patternQty<0) throw new Exception('الكميات لا يمكن أن تكون سالبة');
    if(($returnedQty+$embroideredQty)*$rawFactor > $dispatchedBaseQty + 0.001){
        throw new Exception('إجمالي الكمية المستلمة والفارق أكبر من الكمية المنصرفة من المخزن');
    }
    $returnedFabricValue=$returnedQty*$rawFactor*$rawCost;
    $rawEmbroideredValue=$embroideredQty*$rawFactor*$rawCost;
    $patternLaborFee=$patternQty*$patternPrice;
    $patternLaborLocal=round($patternLaborFee*$exchangeRate,2);
    $patternTotalCost=$rawEmbroideredValue+$patternLaborLocal;
    $closeWip=$returnedFabricValue+$rawEmbroideredValue;
    $jlines=[];
    if($patternLaborFee>0&&!$r['factory_account_code']) throw new Exception('حساب معمل التطريز غير مرتبط؛ اربطه من شاشة معامل التطريز قبل الترحيل.');
    if($returnedFabricValue>0) $jlines[]=['account'=>$a['inventory_account'],'currency'=>'YER','rate'=>1,'debit'=>$returnedFabricValue,'credit'=>0,'notes'=>'إرجاع قماش غير مطرز '.$r['receipt_no']];
    if($patternTotalCost>0) $jlines[]=['account'=>$a['inventory_account'],'currency'=>'YER','rate'=>1,'debit'=>$patternTotalCost,'credit'=>0,'notes'=>'توريد صنف مطرز '.$r['receipt_no']];
    if($closeWip>0) $jlines[]=['account'=>$a['wip_account'],'currency'=>'YER','rate'=>1,'debit'=>0,'credit'=>$closeWip,'notes'=>'إغلاق تشغيل تطريز '.$r['order_no']];
    if($patternLaborFee>0){
        $jlines[]=['account'=>$r['factory_account_code'],'currency'=>$currencyCode,'rate'=>$exchangeRate,'debit'=>0,'credit'=>$patternLaborFee,'notes'=>'أجور معمل التطريز '.$r['factory_name']];
    }
    $jid=createAutoJournal($p,'embroidery',$r['receipt_no'],$r['receipt_date'],'استلام عمل مطرز '.$r['receipt_no'].' (عملية '.$r['order_no'].')',$jlines);
    $p->prepare("DELETE FROM stock_headers WHERE doc_no LIKE ? AND op_type='embroidery_receive'")->execute([$r['receipt_no'].'%']);
    if($returnedQty>0){
        $wh=(int)($r['fabric_wh_id']?:$r['issue_wh_id']);
        $p->prepare("INSERT INTO stock_headers(doc_no,op_type,doc_date,wh_id,notes,is_posted,journal_id) VALUES(?, 'embroidery_receive',?,?,?,1,?)")
          ->execute([$r['receipt_no'].'-RET',$r['receipt_date'],$wh,'إرجاع قماش غير مطرز من معمل '.$r['factory_name'],$jid]);
        $shIdRet=(int)$p->lastInsertId();
        $p->prepare("INSERT INTO stock_details(header_id,item_code,unit_name,factor,book_qty,qty,cost_price,total_cost) VALUES(?,?,?,?,0,?,?,?)")
          ->execute([$shIdRet,$rawItem,$rawUnit,$rawFactor,$returnedQty*$rawFactor,$rawCost,$returnedFabricValue]);
    }
    if($patternQty>0){
        $totalPatQty=$patternQty*$patternFactor;
        $unitCostPat=$totalPatQty>0 ? round($patternTotalCost/$totalPatQty,4) : $patternPrice;
        $p->prepare("INSERT INTO stock_headers(doc_no,op_type,doc_date,wh_id,notes,is_posted,journal_id) VALUES(?, 'embroidery_receive',?,?,?,1,?)")
          ->execute([$r['receipt_no'].'-PAT',$r['receipt_date'],(int)$r['pattern_wh_id'],'استلام صنف مطرز من معمل '.$r['factory_name'],$jid]);
        $shIdPat=(int)$p->lastInsertId();
        $p->prepare("INSERT INTO stock_details(header_id,item_code,unit_name,factor,book_qty,qty,cost_price,total_cost) VALUES(?,?,?,?,0,?,?,?)")
          ->execute([$shIdPat,$r['pattern_item_code'],$patternUnit,$patternFactor,$totalPatQty,$unitCostPat,$patternTotalCost]);
    }
     $p->prepare("UPDATE embroidery_receipts SET is_posted=1,journal_id=? WHERE id=?")->execute([$jid,$receiptId]);embQueueReceiptSync($p,$receiptId);
     $p->prepare("UPDATE embroidery_orders SET status='received' WHERE id=?")->execute([$orderId]);embQueueOrderSync($p,$orderId);
}

function embUnpostReceiveReceipt(PDO $p, int $receiptId): void {
    $s=$p->prepare("SELECT * FROM embroidery_receipts WHERE id=?"); $s->execute([$receiptId]);
    $r=$s->fetch();
    if(!$r || !$r['is_posted']) return;
    if($r['journal_id']) $p->prepare("UPDATE journal_headers SET is_posted=0 WHERE id=?")->execute([$r['journal_id']]);
    $p->prepare("UPDATE stock_headers SET is_posted=0,journal_id=NULL WHERE doc_no LIKE ? AND op_type='embroidery_receive'")->execute([$r['receipt_no'].'%']);
    $p->prepare("UPDATE embroidery_receipts SET is_posted=0,journal_id=NULL WHERE id=?")->execute([$receiptId]);
     $p->prepare("UPDATE embroidery_orders SET status='sent' WHERE id=?")->execute([$r['order_id']]);embQueueReceiptSync($p,$receiptId);embQueueOrderSync($p,(int)$r['order_id']);
}

if (isset($_GET['receipt_action'], $_GET['receipt_id'])) {
    $receiptAction = $_GET['receipt_action'];
    $receiptActionId = (int)$_GET['receipt_id'];
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM embroidery_receipts WHERE id=? FOR UPDATE');
        $st->execute([$receiptActionId]);
        $receipt = $st->fetch();
        if (!$receipt) throw new Exception('سند الاستلام غير موجود.');
        erpAssertAccountingDateOpen($pdo,$receipt['receipt_date']);
        if ($receiptAction === 'unpost') {
            embUnpostReceiveReceipt($pdo, $receiptActionId);
            $check = $pdo->prepare('SELECT COUNT(*) FROM embroidery_receipts WHERE order_id=? AND is_posted=1');
            $check->execute([(int)$receipt['order_id']]);
            $pdo->prepare("UPDATE embroidery_orders SET status=? WHERE id=?")
                ->execute([(int)$check->fetchColumn() ? 'received' : 'sent', (int)$receipt['order_id']]);
            $msg = '<div class="erp-alert erp-alert-success">تم إلغاء ترحيل سند الاستلام وإلغاء الحركة والقيد.</div>';
        } elseif ($receiptAction === 'delete') {
            if ((int)$receipt['is_posted']) throw new Exception('لا يمكن حذف سند مرحّل؛ استخدم إلغاء الترحيل أولاً.');
            $pdo->prepare('DELETE FROM embroidery_receipts WHERE id=?')->execute([$receiptActionId]);
            erpSyncQueueAggregateDelete($pdo,'embroidery_receipt_aggregate',$receipt['receipt_no'],['receipt_id'=>$receiptActionId],(int)($_SESSION['branch_id']??1));
            $msg = '<div class="erp-alert erp-alert-success">تم حذف مسودة الاستلام.</div>';
        }
        $pdo->commit();
        header('Location: index.php?page=embroidery&tab=receive');
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $msg = '<div class="erp-alert erp-alert-error">خطأ: '.embEsc($e->getMessage()).'</div>';
    }
}

if (isset($_GET['action']) && (isset($_GET['id']) || isset($_GET['edit_order']))) {
    $action = $_GET['action']; $actionId = (int)($_GET['id'] ?? $_GET['edit_order'] ?? 0);
    try {
        $pdo->beginTransaction();
        if ($action === 'post') {
            embPostSendOrderNow($pdo,$actionId,$accSettings);
            $msg = '<div class="erp-alert erp-alert-success">تم ترحيل العملية وصرف المخزون وإنشاء القيد.</div>';
        } elseif ($action === 'unpost') {
            embUnpostSendOrderNow($pdo,$actionId);
            $msg = '<div class="erp-alert erp-alert-success">تم إلغاء ترحيل العملية وإلغاء حركة الصرف والقيد.</div>';
        } elseif ($action === 'delete') {
            $st=$pdo->prepare('SELECT is_posted FROM embroidery_orders WHERE id=?'); $st->execute([$actionId]);
            if ((int)$st->fetchColumn()) throw new Exception('لا يمكن حذف عملية مرحلة؛ استخدم إلغاء الترحيل أولاً.');
            $oldOrder=$pdo->prepare('SELECT order_no FROM embroidery_orders WHERE id=?');$oldOrder->execute([$actionId]);$oldOrderNo=(string)$oldOrder->fetchColumn();
            $pdo->prepare('DELETE FROM embroidery_orders WHERE id=?')->execute([$actionId]);
            erpSyncQueueAggregateDelete($pdo,'embroidery_order_aggregate',$oldOrderNo,['order_id'=>$actionId],(int)($_SESSION['branch_id']??1));
            $msg = '<div class="erp-alert erp-alert-success">تم حذف المسودة.</div>';
        } elseif ($action === 'delete_factory') {
            $check=$pdo->prepare('SELECT COUNT(*) FROM embroidery_orders WHERE factory_id=?');
            $check->execute([$actionId]);
            if((int)$check->fetchColumn()>0) throw new Exception('لا يمكن حذف المعمل لوجود عمليات تطريز مرتبطة به.');
            $pdo->prepare('UPDATE embroidery_factories SET is_active=0 WHERE id=?')->execute([$actionId]);
            $msg = '<div class="erp-alert erp-alert-success">تم إلغاء تفعيل المعمل.</div>';
        }
        $pdo->commit();
        if($action === 'delete_factory') { header('Location: index.php?page=embroidery&tab=factories'); exit; }
        if(in_array($action,['post','unpost','delete'],true)) { header('Location: index.php?page=embroidery&tab=send'); exit; }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $msg = '<div class="erp-alert erp-alert-error">خطأ: '.embEsc($e->getMessage()).'</div>';
    }
}

$editOrder = null;
if (isset($_GET['edit_order'])) {
    $st=$pdo->prepare('SELECT o.*,f.factory_name,i.item_name,w.wh_name FROM embroidery_orders o JOIN embroidery_factories f ON f.id=o.factory_id LEFT JOIN items i ON i.item_code=o.raw_item_code LEFT JOIN warehouses w ON w.id=o.issue_wh_id WHERE o.id=?');
    $st->execute([(int)$_GET['edit_order']]); $editOrder=$st->fetch();
}
$editFactory = null;
if (isset($_GET['edit_factory'])) {
    $st=$pdo->prepare('SELECT * FROM embroidery_factories WHERE id=?');
    $st->execute([(int)$_GET['edit_factory']]); $editFactory=$st->fetch() ?: null;
}
// Rendering based on tab parameter
$tab = $_GET['tab'] ?? 'send';
$accSettings = getAccSettings($pdo);
$perms = getUserPerms($pdo);

echo '<div class="erp-actions" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">'
    .'<a class="erp-btn '.($tab === 'factories' ? 'erp-btn-primary' : 'erp-btn-secondary').'" href="index.php?page=embroidery&tab=factories"><i class="fas fa-building"></i> معامل التطريز</a>'
    .'<a class="erp-btn '.($tab === 'send' ? 'erp-btn-primary' : 'erp-btn-secondary').'" href="index.php?page=embroidery&tab=send"><i class="fas fa-cut"></i> استلام عمل للتطريز</a>'
    .'<a class="erp-btn '.($tab === 'receive' ? 'erp-btn-primary' : 'erp-btn-secondary').'" href="index.php?page=embroidery&tab=receive"><i class="fas fa-receipt"></i> استلام العمل المطرز</a>'
    .'</div>';

if ($tab === 'factories') {
    include __DIR__.'/embroidery_factories.php';
    return;
} elseif ($tab === 'send') {
    include __DIR__.'/embroidery_send_invoice.php';
    return;
    echo $msg;
    if ($editOrder) {
        echo '<section class="erp-card no-print"><div class="erp-page-head"><div><div class="erp-kicker">معاينة العملية</div><h3>'.embEsc($editOrder['order_no']).'</h3></div><a class="erp-btn erp-btn-secondary" href="index.php?page=embroidery&tab=send">عملية جديدة</a></div><div class="erp-form-grid"><label>التاريخ<input value="'.embEsc($editOrder['order_date']).'" readonly></label><label>المعمل<input value="'.embEsc($editOrder['factory_name']).'" readonly></label><label>المخزن<input value="'.embEsc($editOrder['wh_name'] ?? '-').'" readonly></label><label>الصنف<input value="'.embEsc($editOrder['item_name'] ?? $editOrder['raw_item_code']).'" readonly></label><label>الكمية<input value="'.embEsc($editOrder['raw_qty']).'" readonly></label><label>الحالة<input value="'.($editOrder['is_posted']?'مرحّل - مصروف':'مسودة').'" readonly></label></div><div class="erp-actions"><button type="button" class="erp-btn erp-btn-secondary" onclick="window.print()"><i class="fas fa-print"></i> طباعة</button>'.($editOrder['is_posted']?'<a class="erp-btn erp-btn-secondary" href="index.php?page=embroidery&tab=send&action=unpost&id='.$editOrder['id'].'" onclick="return confirm(\'إلغاء ترحيل العملية؟\')">إلغاء الترحيل</a>':'<a class="erp-btn erp-btn-danger" href="index.php?page=embroidery&tab=send&action=delete&id='.$editOrder['id'].'" onclick="return confirm(\'حذف المسودة؟\')">حذف</a>').'</div></section>';
    }
    echo '<div class="erp-page-head no-print"><div><div class="erp-kicker">التطريز والمخزون</div><h2><i class="fas fa-cut"></i> استلام عمل للتطريز</h2></div><button type="button" onclick="window.print()" class="erp-btn erp-btn-secondary"><i class="fas fa-print"></i> طباعة</button></div>';
    echo '<section class="erp-card"><form method="post" id="embroiderySendForm"><input type="hidden" name="save_embroidery_send" value="1"><div class="erp-form-grid">';
    echo '<label>رقم العملية<input value="'.embEsc(embAutoOrderNo()).'" readonly></label>';
    echo '<label>التاريخ<input type="date" name="order_date" value="'.date('Y-m-d').'" required></label>';
    echo '<label>المعمل<select name="factory_id" required><option value="">اختر المعمل</option>';
    foreach ($factories as $f) echo '<option value="'.$f['id'].'">'.embEsc($f['factory_name'].' - '.$f['factory_code']).'</option>';
    echo '</select></label><label>المخزن<select name="wh_id" required><option value="">اختر المخزن</option>';
    foreach ($warehouses as $w) echo '<option value="'.$w['id'].'">'.embEsc($w['wh_name']).'</option>';
    echo '</select></label></div><div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الصنف الخام</th><th>الوحدة</th><th>الكمية</th><th>السعر التقديري</th><th>الإجمالي</th></tr></thead><tbody><tr><td><select name="item_code" id="embItem" required><option value="">اختر الصنف</option>';
    foreach ($items as $it) echo '<option value="'.embEsc($it['item_code']).'" data-cost="'.(float)$it['cost_price'].'">'.embEsc($it['item_code'].' - '.$it['item_name']).'</option>';
    echo '</select></td><td><select name="unit_name">';
    foreach ($units as $u) echo '<option value="'.embEsc($u['unit_name']).'">'.embEsc($u['unit_name']).'</option>';
    echo '</select></td><td><input type="number" name="qty" id="embQty" min="0.001" step="0.001" value="1" required></td><td><input type="number" name="price" id="embPrice" min="0" step="0.01" value="0"></td><td id="embTotal">0.00</td></tr></tbody></table></div><div class="erp-actions"><label class="erp-check"><input type="checkbox" name="post_now" checked> صرف مخزني وترحيل قيد الأستاذ العام</label><input type="text" name="notes" placeholder="ملاحظات العملية"><button type="submit" class="erp-btn erp-btn-primary"><i class="fas fa-save"></i> حفظ وترحيل</button></div></form></section>';
    echo '<section class="erp-card"><h3>سجل عمليات استلام العمل للتطريز</h3><div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>رقم العملية</th><th>التاريخ</th><th>المعمل</th><th>الصنف</th><th>الكمية</th><th>الحالة</th><th>الإجراءات</th></tr></thead><tbody>';
    foreach ($orders as $o) {
        $view='index.php?page=embroidery&tab=send&edit_order='.$o['id'];
        $actions=$o['is_posted']?'<a href="'.$view.'&action=unpost&id='.$o['id'].'" onclick="return confirm(\'إلغاء ترحيل العملية؟\')">إلغاء الترحيل</a>':'<a class="danger" href="'.$view.'&action=delete&id='.$o['id'].'" onclick="return confirm(\'حذف المسودة؟\')">حذف</a>';
        echo '<tr><td><a href="'.$view.'">'.embEsc($o['order_no']).'</a></td><td>'.embEsc($o['order_date']).'</td><td>'.embEsc($o['factory_name']).'</td><td>'.embEsc($o['item_name'] ?? $o['raw_item_code']).'</td><td>'.embEsc($o['raw_qty']).'</td><td>'.($o['is_posted']?'<span class="erp-status posted">مرحّل - مصروف</span>':'<span class="erp-status draft">مسودة</span>').'</td><td><a href="'.$view.'">معاينة</a> '.$actions.'</td></tr>';
    }
    echo '</tbody></table></div></section><script>const ei=document.getElementById("embItem"),ep=document.getElementById("embPrice"),eq=document.getElementById("embQty"),et=document.getElementById("embTotal");function ec(){et.textContent=((parseFloat(eq.value)||0)*(parseFloat(ep.value)||0)).toFixed(2)}ei.addEventListener("change",()=>{ep.value=ei.options[ei.selectedIndex].dataset.cost||0;ec()});eq.addEventListener("input",ec);ep.addEventListener("input",ec);</script>';
} elseif ($tab === 'receive') {
    include __DIR__.'/embroidery_receive_invoice.php';
    return;
} else {
    echo '<div class="erp-page-head"><h2><i class="fas fa-cut"></i> معمل التطريز</h2></div><div class="erp-actions"><a href="index.php?page=embroidery&tab=factories" class="erp-btn">إدارة المعامل</a><a href="index.php?page=embroidery&tab=send" class="erp-btn">إرسال طلب جديد</a></div><div class="erp-card"><h3>طلبات التطريز الحالية</h3><table class="erp-table"><thead><tr><th>رقم الطلب</th><th>تاريخ الطلب</th><th>المصنع</th><th>الحالة</th></tr></thead><tbody>';
    if (empty($orders)) echo '<tr><td colspan="4" class="text-center">لا توجد طلبات تطريز</td></tr>';
    foreach ($orders as $order) echo '<tr><td>'.embEsc($order['order_no']).'</td><td>'.embEsc($order['order_date']).'</td><td>'.embEsc($order['factory_name'] ?? '-').'</td><td>'.embEsc($order['status']).'</td></tr>';
    echo '</tbody></table></div>';
}
