<?php
require_once __DIR__.'/../app/shortcut_catalog.php';
$tab=(string)($_GET['tab']??'home');
$shortcutCatalog=erpShortcutCatalog(); /*
[
 'system_setup.users'=>['تهيئة النظام والمستخدمين','index.php?page=system_setup&sub=users','system_setup','system_setup.users','fa-sliders'],
 'dashboard.accounts'=>['كشف الحساب','index.php?page=dashboard&tab=accounts','financial','dashboard.accounts','fa-scale-balanced'],
 'dashboard.items'=>['حركة الأصناف','index.php?page=dashboard&tab=items','inventory','dashboard.items','fa-boxes-stacked'],
 'financial.opening'=>['الرصيد الافتتاحي','index.php?page=financial&tab=operations&sub=opening','financial','financial.opening','fa-file-invoice-dollar'],
 'financial.journal'=>['قيد اليومية','index.php?page=financial&tab=operations&sub=journal','financial','financial.journal','fa-book'],
 'financial.payment'=>['سند صرف','index.php?page=financial&tab=operations&sub=payment','financial','financial.payment','fa-money-bill-transfer'],
 'financial.receipt'=>['سند قبض','index.php?page=financial&tab=operations&sub=receipt','financial','financial.receipt','fa-money-bill-wave'],
 'financial.setup'=>['تهيئة النظام المالي','index.php?page=financial&tab=setup&sub=linking','financial','financial.setup','fa-gears'],
 'financial.reports'=>['تقارير النظام المالي','index.php?page=financial&tab=reports','financial','financial.reports','fa-chart-column'],
 'inventory.opening'=>['رصيد مخزني افتتاحي','index.php?page=inventory&tab=operations&sub=opening_stock','inventory','inventory.opening','fa-box-open'],
 'inventory.stocktaking'=>['الجرد المخزني','index.php?page=inventory&tab=operations&sub=stocktaking','inventory','inventory.stocktaking','fa-clipboard-check'],
 'inventory.supply'=>['توريد مخزني','index.php?page=inventory&tab=operations&sub=supply','inventory','inventory.supply','fa-arrow-down'],
 'inventory.supply_return'=>['مردود توريد','index.php?page=inventory&tab=operations&sub=supply_return','inventory','inventory.supply_return','fa-rotate-left'],
 'inventory.adjustment'=>['تسوية كميات','index.php?page=inventory&tab=operations&sub=adjustment','inventory','inventory.adjustment','fa-scale-balanced'],
 'inventory.issue'=>['أمر صرف مخزني','index.php?page=inventory&tab=operations&sub=issue','inventory','inventory.issue','fa-arrow-up'],
 'inventory.issue_return'=>['مردود أمر صرف','index.php?page=inventory&tab=operations&sub=issue_return','inventory','inventory.issue_return','fa-rotate-left'],
 'inventory.transfer'=>['تحويل بين المخازن','index.php?page=inventory&tab=operations&sub=transfer','inventory','inventory.transfer','fa-right-left'],
 'inventory.items'=>['الأصناف والمخازن','index.php?page=inventory&tab=setup&sub=items','inventory','inventory.items','fa-boxes-stacked'],
 'sales.invoice'=>['فاتورة مبيعات','index.php?page=sales','sales','sales.invoice','fa-cash-register'],
 'sales.return'=>['مردود مبيعات','index.php?page=sales&return=1','sales','sales.return','fa-rotate-left'],
 'purchases.invoice'=>['فاتورة مشتريات','index.php?page=purchases','purchases','purchases.invoice','fa-cart-shopping'],
 'purchases.return'=>['مردود مشتريات','index.php?page=purchases&return=1','purchases','purchases.return','fa-rotate-left'],
 'production.manufacturing'=>['إنتاج - تصنيع','index.php?page=production','production','production.manufacturing','fa-industry'],
 'production.advanced'=>['إنتاج الخياطة','index.php?page=production&tab=advanced','production','production.advanced','fa-scissors'],
 'production.movements'=>['حركة الإنتاج','index.php?page=production&tab=movements','production','production.movements','fa-arrow-right-arrow-left'],
 'production.performers'=>['المنفذون الخارجيون','index.php?page=production&tab=performers','production','production.performers','fa-people-carry-box'],
 'embroidery.send'=>['إرسال عمل للتطريز','index.php?page=embroidery&tab=send','embroidery','embroidery.send','fa-scissors'],
 'embroidery.receive'=>['استلام العمل المطرز','index.php?page=embroidery&tab=receive','embroidery','embroidery.receive','fa-receipt'],
 'embroidery.setup'=>['معامل التطريز','index.php?page=embroidery&tab=factories','embroidery','embroidery.setup','fa-building'],
 'employees.records'=>['بيانات الموظفين','index.php?page=employees&sub=employees','employees','employees.records','fa-users'],
 'employees.payroll'=>['بدء وإيقاف الرواتب','index.php?page=employees&sub=payroll','employees','employees.payroll','fa-money-check-dollar'],
 'employees.attendance'=>['الغياب والإجازات','index.php?page=employees&sub=absence','employees','employees.attendance','fa-calendar-days'],
 'reports.journal_detail'=>['اليومية العامة','index.php?page=reports&sub=journal_detail','reports','reports.journal_detail','fa-book-open'],
 'reports.item_movement'=>['حركة الصنف التفصيلية','index.php?page=reports&sub=item_movement','reports','reports.item_movement','fa-box'],
 'reports.stock'=>['أرصدة المخازن','index.php?page=reports&sub=stock','reports','reports.stock','fa-warehouse'],
 'reports.statement'=>['كشف الحساب التفصيلي','index.php?page=reports&sub=statement','reports','reports.statement','fa-file-lines'],
 'reports.trial'=>['ميزان المراجعة','index.php?page=reports&sub=trial','reports','reports.trial','fa-scale-unbalanced']
]; */
$userId=(int)($_SESSION['user_id']??0);$shortcutMessage='';
$shortcutAllowed=static function(string $key)use($shortcutCatalog,$perms):bool{if(!isset($shortcutCatalog[$key]))return false;[,,$system,$screen]=$shortcutCatalog[$key];return erpIsAdministrator($perms)||(erpUserCanSystem($perms,$system)&&erpUserCanScreen($perms,$screen,'can_view'));};
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['home_shortcut_add'])){try{$key=(string)($_POST['shortcut_key']??'');if(!$shortcutAllowed($key))throw new Exception('الشاشة المحددة غير موجودة أو لا تملك صلاحية عرضها.');$pdo->prepare('INSERT IGNORE INTO user_home_shortcuts(user_id,shortcut_key,sort_order) VALUES(?,?,?)')->execute([$userId,$key,(int)$pdo->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM user_home_shortcuts WHERE user_id='.(int)$userId)->fetchColumn()]);$shortcutMessage='<div class="erp-alert erp-alert-success">تمت إضافة الاختصار إلى الصفحة الرئيسية.</div>';}catch(Throwable $e){$shortcutMessage='<div class="erp-alert erp-alert-error">تعذرت إضافة الاختصار: '.htmlspecialchars($e->getMessage()).'</div>';}}
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['home_shortcut_remove'])){$key=(string)($_POST['shortcut_key']??'');$pdo->prepare('DELETE FROM user_home_shortcuts WHERE user_id=? AND shortcut_key=?')->execute([$userId,$key]);$shortcutMessage='<div class="erp-alert erp-alert-success">تم حذف الاختصار.</div>';}
$shortcutStmt=$pdo->prepare('SELECT shortcut_key FROM user_home_shortcuts WHERE user_id=? ORDER BY sort_order,id');$shortcutStmt->execute([$userId]);$userShortcutKeys=array_values(array_filter($shortcutStmt->fetchAll(PDO::FETCH_COLUMN),$shortcutAllowed));
$canFinancial=erpIsAdministrator($perms)||erpUserCanSystem($perms,'financial');
$canInventory=erpIsAdministrator($perms)||erpUserCanSystem($perms,'inventory');
$canAccountView=$canFinancial&&(erpIsAdministrator($perms)||erpUserCanScreen($perms,'dashboard.accounts','can_view'));
$canItemView=$canInventory&&(erpIsAdministrator($perms)||erpUserCanScreen($perms,'dashboard.items','can_view'));
$periodStart=(string)($period['start_date']??date('Y-01-01'));
$today=date('Y-m-d');
$from=trim((string)($_GET['from']??$periodStart));
$to=trim((string)($_GET['to']??$today));
$accountSearch=trim((string)($_GET['account_search']??''));
$accountType=(string)($_GET['account_type']??'all');
$itemSearch=trim((string)($_GET['item_search']??''));
$warehouseId=(int)($_GET['warehouse_id']??0);
$reportError='';
$h=static fn($value):string=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$validDate=static function(string $value):bool{$date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);return $date instanceof DateTimeImmutable&&$date->format('Y-m-d')===$value;};
if(!$validDate($from)||!$validDate($to)||$from>$to)$reportError='حدد فترة تاريخ صحيحة؛ يجب أن يكون تاريخ البداية قبل تاريخ النهاية.';
if(($tab==='accounts'&&!$canAccountView)||($tab==='items'&&!$canItemView))$reportError='ليست لديك صلاحية عرض هذا التقرير من الشاشة الرئيسية.';

$accountGroupForRole=static fn(string $role):string=>match($role){'cash'=>'cash','bank'=>'bank','receivable'=>'credit_customer','payable'=>'credit_supplier',default=>'general'};
$roleLabels=['cash'=>'صندوق','bank'=>'بنك / محفظة','receivable'=>'عميل','payable'=>'مورد'];
$accountTypeRoles=match($accountType){'customers'=>['receivable'],'suppliers'=>['payable'],'cash'=>['cash'],'banks'=>['bank'],'other'=>['general','employee_subledger','employee_payable','production_payable','inventory','wip','sales_revenue','cost_of_sales','inventory_adjustment','production_cost_expense','opening_equity','discount_allowed','discount_earned'],default=>null};
$visibleAccounts=[];
if($canFinancial){
    $accountStmt=$pdo->query('SELECT account_code,account_name,account_role,account_type,is_transactional FROM accounts ORDER BY account_code');
    foreach($accountStmt->fetchAll() as $account){
        $role=(string)($account['account_role']??'general');
        if($accountTypeRoles!==null&&!in_array($role,$accountTypeRoles,true))continue;
        if($accountSearch!==''&&stripos($account['account_code'].' '.$account['account_name'],$accountSearch)===false)continue;
        if(!erpIsAdministrator($perms)&&!erpUserCanUseAccount($pdo,$perms,$accountGroupForRole($role),(string)$account['account_code']))continue;
        $visibleAccounts[]=$account;
    }
}

$accountSummary=[];$accountTotalsByCurrency=[];$accountTotalLocal=0.0;
if($canFinancial&&$visibleAccounts&&$reportError===''&&$tab==='accounts'&&!isset($_GET['account_code'])){
    $codes=array_column($visibleAccounts,'account_code');
    $placeholders=implode(',',array_fill(0,count($codes),'?'));
    $sql="SELECT d.account_code,d.currency_code,
        SUM(CASE WHEN h.voucher_date<? THEN d.debit_foreign-d.credit_foreign ELSE 0 END) opening_foreign,
        SUM(CASE WHEN h.voucher_date>=? THEN d.debit_foreign ELSE 0 END) debit_foreign,
        SUM(CASE WHEN h.voucher_date>=? THEN d.credit_foreign ELSE 0 END) credit_foreign,
        SUM(CASE WHEN h.voucher_date<? THEN d.debit_local-d.credit_local ELSE 0 END) opening_local,
        SUM(CASE WHEN h.voucher_date>=? THEN d.debit_local ELSE 0 END) debit_local,
        SUM(CASE WHEN h.voucher_date>=? THEN d.credit_local ELSE 0 END) credit_local
        FROM journal_details d JOIN journal_headers h ON h.id=d.header_id
        WHERE h.is_posted=1 AND h.voucher_date<=? AND d.account_code IN ($placeholders)
        GROUP BY d.account_code,d.currency_code ORDER BY d.account_code,d.currency_code";
    $stmt=$pdo->prepare($sql);$stmt->execute(array_merge([$from,$from,$from,$from,$from,$from,$to],$codes));
    $accountNames=[];foreach($visibleAccounts as $account)$accountNames[(string)$account['account_code']]=$account;
    foreach($stmt->fetchAll() as $row){
        $account=$accountNames[(string)$row['account_code']]??null;if(!$account)continue;
        $row['account_name']=$account['account_name'];$row['account_role']=$account['account_role'];
        $row['closing_foreign']=(float)$row['opening_foreign']+(float)$row['debit_foreign']-(float)$row['credit_foreign'];
        $row['closing_local']=(float)$row['opening_local']+(float)$row['debit_local']-(float)$row['credit_local'];
        $accountSummary[]=$row;
        $currency=(string)$row['currency_code'];$accountTotalsByCurrency[$currency]??=['opening'=>0.0,'debit'=>0.0,'credit'=>0.0,'closing'=>0.0,'local'=>0.0];
        $accountTotalsByCurrency[$currency]['opening']+=(float)$row['opening_foreign'];$accountTotalsByCurrency[$currency]['debit']+=(float)$row['debit_foreign'];$accountTotalsByCurrency[$currency]['credit']+=(float)$row['credit_foreign'];$accountTotalsByCurrency[$currency]['closing']+=(float)$row['closing_foreign'];$accountTotalsByCurrency[$currency]['local']+=(float)$row['closing_local'];$accountTotalLocal+=(float)$row['closing_local'];
    }
}

$selectedAccount=null;$accountOpening=[];$accountDetailRows=[];$accountClosing=[];$accountClosingLocal=0.0;
if($canFinancial&&$tab==='accounts'&&isset($_GET['account_code'])){
    $accountCode=trim((string)$_GET['account_code']);foreach($visibleAccounts as $account)if((string)$account['account_code']===$accountCode){$selectedAccount=$account;break;}
    if(!$selectedAccount)$reportError='الحساب غير موجود أو خارج نطاق صلاحياتك.';
    elseif($reportError===''){
        $openingStmt=$pdo->prepare('SELECT d.currency_code,SUM(d.debit_foreign-d.credit_foreign) balance_foreign,SUM(d.debit_local-d.credit_local) balance_local FROM journal_details d JOIN journal_headers h ON h.id=d.header_id WHERE h.is_posted=1 AND d.account_code=? AND h.voucher_date<? GROUP BY d.currency_code');$openingStmt->execute([$accountCode,$from]);
        foreach($openingStmt->fetchAll() as $row){$accountOpening[(string)$row['currency_code']]=['foreign'=>(float)$row['balance_foreign'],'local'=>(float)$row['balance_local']];$accountClosing[(string)$row['currency_code']]=$accountOpening[(string)$row['currency_code']];$accountClosingLocal+=(float)$row['balance_local'];}
        $detailStmt=$pdo->prepare('SELECT d.currency_code,d.debit_foreign,d.credit_foreign,d.debit_local,d.credit_local,d.line_notes,h.voucher_date,h.voucher_no,h.voucher_type,h.description FROM journal_details d JOIN journal_headers h ON h.id=d.header_id WHERE h.is_posted=1 AND d.account_code=? AND h.voucher_date>=? AND h.voucher_date<=? ORDER BY h.voucher_date,h.id,d.id');$detailStmt->execute([$accountCode,$from,$to]);
        foreach($detailStmt->fetchAll() as $row){$currency=(string)$row['currency_code'];$accountClosing[$currency]??=['foreign'=>0.0,'local'=>0.0];$accountClosing[$currency]['foreign']+=(float)$row['debit_foreign']-(float)$row['credit_foreign'];$accountClosing[$currency]['local']+=(float)$row['debit_local']-(float)$row['credit_local'];$accountClosingLocal+=(float)$row['debit_local']-(float)$row['credit_local'];$row['running_foreign']=$accountClosing[$currency]['foreign'];$row['running_local']=$accountClosing[$currency]['local'];$accountDetailRows[]=$row;}
    }
}

$warehouseIds=null;
if(!erpIsAdministrator($perms)){$warehouseIds=array_values(array_unique(array_merge(erpUserWarehouseIds($perms,'stock_source')??[],erpUserWarehouseIds($perms,'stock_destination')??[],erpUserWarehouseIds($perms,'sales')??[],erpUserWarehouseIds($perms,'purchases')??[])));}
$warehouses=$pdo->query('SELECT id,wh_name FROM warehouses ORDER BY wh_name')->fetchAll();
if($warehouseIds!==null)$warehouses=array_values(array_filter($warehouses,static fn($w)=>in_array((int)$w['id'],$warehouseIds,true)));
if($warehouseId&&$warehouseIds!==null&&!in_array($warehouseId,$warehouseIds,true)){$warehouseId=0;$reportError='المخزن المحدد خارج نطاق صلاحياتك.';}
$itemRows=[];$itemTotals=[];$itemSelected=null;$itemOpening=0.0;$itemRunning=0.0;$itemDetailRows=[];
$movementSign=static function(string $type,float $qty,float $book):array{return match($type){'opening_stock','supply','production_receipt','issue_return','transfer_in','embroidery_receive'=>[$qty,0.0],'supply_return','production_issue','embroidery_send','issue','transfer_out'=>[0.0,$qty],'stocktaking','adjustment'=>$qty-$book>=0?[$qty-$book,0.0]:[0.0,abs($qty-$book)],default=>[0.0,0.0]};};
$movementLabels=['opening_stock'=>'رصيد افتتاحي','supply'=>'توريد','supply_return'=>'مردود توريد','stocktaking'=>'جرد','adjustment'=>'تسوية','issue'=>'صرف مخزني','issue_return'=>'مردود صرف','transfer_out'=>'تحويل صادر','transfer_in'=>'تحويل وارد','production_issue'=>'صرف إنتاج','production_receipt'=>'استلام إنتاج','embroidery_send'=>'إرسال تطريز','embroidery_receive'=>'استلام تطريز'];
$itemCode=trim((string)($_GET['item_code']??''));
if($canInventory&&$tab==='items'&&$reportError===''){
    $itemStmt=$pdo->query('SELECT item_code,item_name,unit_code FROM items ORDER BY item_name');$items=$itemStmt->fetchAll();$itemMap=[];
    foreach($items as $item){if($itemSearch!==''&&stripos($item['item_code'].' '.$item['item_name'],$itemSearch)===false)continue;$itemMap[(string)$item['item_code']]=$item;}
    $warehouseFilterSql='';$warehouseParams=[];
    if($warehouseId){$warehouseFilterSql=' AND h.wh_id=?';$warehouseParams[]=$warehouseId;}
    elseif($warehouseIds!==null){if(!$warehouseIds){$warehouseFilterSql=' AND 1=0';}else{$warehouseFilterSql=' AND h.wh_id IN ('.implode(',',array_fill(0,count($warehouseIds),'?')).')';$warehouseParams=$warehouseIds;}}
    $stockDetailSql='SELECT d.item_code,d.qty,d.book_qty,d.unit_name,h.doc_date,h.doc_no,h.op_type,h.notes,h.wh_id,w.wh_name FROM stock_details d JOIN stock_headers h ON h.id=d.header_id LEFT JOIN warehouses w ON w.id=h.wh_id WHERE h.is_posted=1 AND h.doc_date<=?'.$warehouseFilterSql.' ORDER BY h.doc_date,h.id,d.id';
    $stockStmt=$pdo->prepare($stockDetailSql);$stockStmt->execute(array_merge([$to],$warehouseParams));$movementRows=$stockStmt->fetchAll();$summaries=[];
    foreach($movementRows as $row){$code=(string)$row['item_code'];if(!isset($itemMap[$code]))continue;$key=$code.'|'.(int)$row['wh_id'];$summaries[$key]??=['item_code'=>$code,'item_name'=>$itemMap[$code]['item_name'],'unit_code'=>$itemMap[$code]['unit_code'],'warehouse_id'=>(int)$row['wh_id'],'warehouse_name'=>$row['wh_name'],'opening'=>0.0,'incoming'=>0.0,'outgoing'=>0.0,'closing'=>0.0];[$incoming,$outgoing]=$movementSign((string)$row['op_type'],(float)$row['qty'],(float)$row['book_qty']);if($row['doc_date']<$from)$summaries[$key]['opening']+=$incoming-$outgoing;else{$summaries[$key]['incoming']+=$incoming;$summaries[$key]['outgoing']+=$outgoing;}$summaries[$key]['closing']+=$incoming-$outgoing;}
    foreach($summaries as $summary){if($itemSearch!==''&&!isset($itemMap[$summary['item_code']]))continue;$itemRows[]=$summary;}
    usort($itemRows,static fn($a,$b)=>[$a['item_name'],$a['warehouse_name']]<=>[$b['item_name'],$b['warehouse_name']]);
    if($itemCode!==''){
        foreach($items as $item)if((string)$item['item_code']===$itemCode&&($itemSearch===''||isset($itemMap[$itemCode]))){$itemSelected=$item;break;}
        if(!$itemSelected)$reportError='الصنف غير موجود أو خارج نطاق البيانات المعروضة.';
        elseif(!$warehouseId)$reportError='اختر المخزن من سجل الحركة لعرض كشف الصنف التفصيلي.';
        else{
            $oneItemStmt=$pdo->prepare('SELECT d.item_code,d.qty,d.book_qty,d.unit_name,h.doc_date,h.doc_no,h.op_type,h.notes FROM stock_details d JOIN stock_headers h ON h.id=d.header_id WHERE h.is_posted=1 AND d.item_code=? AND h.wh_id=? AND h.doc_date<=? ORDER BY h.doc_date,h.id,d.id');$oneItemStmt->execute([$itemCode,$warehouseId,$to]);
            foreach($oneItemStmt->fetchAll() as $row){[$incoming,$outgoing]=$movementSign((string)$row['op_type'],(float)$row['qty'],(float)$row['book_qty']);$delta=$incoming-$outgoing;if($row['doc_date']<$from)$itemOpening+=$delta;else{$itemRunning+=$delta;$row['incoming']=$incoming;$row['outgoing']=$outgoing;$row['running']=$itemOpening+$itemRunning;$itemDetailRows[]=$row;}}
        }
    }
}

$balanceByRole=[];$balanceCurrencyByRole=[];$totalItems=(int)$pdo->query('SELECT COUNT(*) FROM items')->fetchColumn();
if($canFinancial){$balanceStmt=$pdo->query('SELECT a.account_code,a.account_role,d.currency_code,SUM(d.debit_local-d.credit_local) local_balance,SUM(d.debit_foreign-d.credit_foreign) foreign_balance FROM accounts a JOIN journal_details d ON d.account_code=a.account_code JOIN journal_headers h ON h.id=d.header_id WHERE h.is_posted=1 GROUP BY a.account_code,a.account_role,d.currency_code');foreach($balanceStmt->fetchAll() as $r){$role=(string)$r['account_role'];$group=$accountGroupForRole($role);if(!erpIsAdministrator($perms)&&!erpUserCanUseAccount($pdo,$perms,$group,(string)$r['account_code']))continue;$normal=in_array($role,['payable','employee_payable','production_payable'],true)?-1:1;$balanceByRole[$group]=($balanceByRole[$group]??0)+(float)$r['local_balance']*$normal;$balanceCurrencyByRole[$group][(string)$r['currency_code']]=($balanceCurrencyByRole[$group][(string)$r['currency_code']]??0)+(float)$r['foreign_balance']*$normal;}}
$inventoryLocal=0.0;if($canFinancial){$inventoryAccountStmt=$pdo->query("SELECT account_code FROM accounts WHERE account_role='inventory' AND is_transactional=1");$inventoryCodes=array_column($inventoryAccountStmt->fetchAll(),'account_code');if($inventoryCodes){$marks=implode(',',array_fill(0,count($inventoryCodes),'?'));$inventoryStmt=$pdo->prepare("SELECT COALESCE(SUM(d.debit_local-d.credit_local),0) FROM journal_details d JOIN journal_headers h ON h.id=d.header_id WHERE h.is_posted=1 AND d.account_code IN ($marks)");$inventoryStmt->execute($inventoryCodes);$inventoryLocal=(float)$inventoryStmt->fetchColumn();}}
?>
<style>
.home-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin-bottom:18px}.home-stat{background:#0f172a;border:1px solid #1e293b;border-radius:14px;padding:15px}.home-stat small{display:block;color:#94a3b8;font-size:11px}.home-stat strong{display:block;color:#f8fafc;font-size:20px;margin-top:5px}.home-stat .currency-lines{display:flex;flex-wrap:wrap;gap:5px;margin-top:9px}.home-stat .currency-lines span{font-size:10px;background:#111c30;border-radius:6px;padding:3px 6px;color:#cbd5e1}.home-filter{display:flex;flex-wrap:wrap;gap:9px;align-items:end;margin-bottom:14px}.home-filter label{display:grid;gap:4px;color:#94a3b8;font-size:11px;min-width:140px}.home-filter input,.home-filter select{background:#020617;color:#fff;border:1px solid #334155;border-radius:8px;padding:8px}.home-report-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}.home-report-link{background:#172033;color:#cbd5e1;padding:9px 13px;border-radius:9px;text-decoration:none}.home-report-link.active{background:#4f46e5;color:white}.home-section-title{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:12px 0}.home-total{font-weight:800;color:#6ee7b7}.home-note{color:#94a3b8;font-size:11px;line-height:1.8}.home-shortcuts{display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:12px;margin:0 0 14px;background:#0f172a;border:1px solid #1e293b;border-radius:12px}.home-shortcuts form{margin:0}.home-shortcut-remove{border:0;background:transparent;color:#fda4af;cursor:pointer;margin-inline-start:5px}
</style>
<div class="erp-page-head"><div><span class="erp-kicker">ملخص الفرع · <?=htmlspecialchars($branch['branch_name']??'')?></span><h2>الرئيسية</h2></div><span class="erp-report-period">الفترة المالية: <?=htmlspecialchars($period['period_name']??'')?></span></div>
<?=$shortcutMessage?><nav class="home-report-tabs"><a class="home-report-link <?=$tab==='home'?'active':''?>" href="index.php?page=dashboard&tab=home">الملخص</a><?php if($canAccountView):?><a class="home-report-link <?=$tab==='accounts'?'active':''?>" href="index.php?page=dashboard&tab=accounts">كشف الحساب</a><?php endif;?><?php if($canItemView):?><a class="home-report-link <?=$tab==='items'?'active':''?>" href="index.php?page=dashboard&tab=items">حركة الأصناف</a><?php endif;?><a class="home-report-link <?=$tab==='shortcuts'?'active':''?>" href="index.php?page=dashboard&tab=shortcuts">إدارة الاختصارات</a></nav>
<?php if($reportError!==''):?><div class="erp-alert erp-alert-error"><?=htmlspecialchars($reportError)?></div><?php endif;?>
<?php if($tab==='home'):?>
<?php if($userShortcutKeys):?><div class="home-shortcuts"><strong>اختصاراتي:</strong><?php foreach($userShortcutKeys as$key):[$label,$url,,$screen,$icon]=$shortcutCatalog[$key];?><a class="erp-btn erp-btn-secondary" href="<?=$h($url)?>"><i class="fas <?=$h($icon)?>"></i> <?=$h($label)?></a><?php endforeach;?></div><?php endif;?>
<div class="home-cards">
 <?php if($canFinancial):foreach([['customers','أرصدة العملاء'],['suppliers','أرصدة الموردين'],['cash','أرصدة الصناديق'],['bank','أرصدة البنوك والمحافظ']] as [$key,$label]):?><article class="home-stat"><small><?=$label?> · بالعملة المحلية</small><strong><?=number_format((float)($balanceByRole[$key]??0),2)?></strong><?php if(!empty($balanceCurrencyByRole[$key])):?><div class="currency-lines"><?php foreach($balanceCurrencyByRole[$key] as$currency=>$amount):?><span><?=htmlspecialchars($currency)?> <?=number_format($amount,2)?></span><?php endforeach;?></div><?php endif;?></article><?php endforeach;?><article class="home-stat"><small>قيمة رصيد المخزون دفتريًا · بالعملة المحلية</small><strong><?=number_format($inventoryLocal,2)?></strong></article><?php endif;?>
 <?php if($canInventory):?><article class="home-stat"><small>عدد الأصناف</small><strong><?=number_format($totalItems)?></strong></article><?php endif;?>
</div>
<div class="erp-card"><div class="home-section-title"><h3>ابدأ من التقارير</h3></div><p class="home-note">استخدم كشف الحساب لمراجعة أرصدة العملاء والموردين والصناديق والبنوك بحسب العملة والفترة، أو افتح حركة الصنف لمتابعة الوارد والمنصرف ورصيد كل مخزن.</p></div>
<?php elseif($tab==='shortcuts'):?><section class="erp-card"><h3>إدارة اختصارات الصفحة الرئيسية</h3><p class="home-note">أضف أي شاشة تحتاجها إلى أعلى الصفحة الرئيسية. تظهر هنا فقط الشاشات التي تملك صلاحية الوصول إليها، ويمكنك إضافة عدد غير محدود من الاختصارات.</p><form method="POST" class="home-filter"><input type="hidden" name="home_shortcut_add" value="1"><label>اختر الشاشة<select name="shortcut_key" required><?php $already=array_flip($userShortcutKeys);foreach($shortcutCatalog as$key=>$item):if(!$shortcutAllowed($key)||isset($already[$key]))continue;?><option value="<?=$h($key)?>"><?=$h($item[0])?></option><?php endforeach;?></select></label><button class="erp-btn erp-btn-primary"><i class="fas fa-plus"></i> إضافة اختصار</button></form><div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الشاشة</th><th>الرابط</th><th>إجراء</th></tr></thead><tbody><?php foreach($userShortcutKeys as$key):[$label,$url]=$shortcutCatalog[$key];?><tr><td><?=$h($label)?></td><td><a href="<?=$h($url)?>">فتح الشاشة</a></td><td><form method="POST"><input type="hidden" name="home_shortcut_remove" value="1"><input type="hidden" name="shortcut_key" value="<?=$h($key)?>"><button class="erp-btn erp-btn-secondary">إزالة</button></form></td></tr><?php endforeach;?><?php if(!$userShortcutKeys):?><tr><td colspan="3">لم تضف اختصارات بعد.</td></tr><?php endif;?></tbody></table></div></section>
<?php elseif($tab==='accounts'&&$canAccountView):?>
<?php if($selectedAccount):?><section class="erp-card"><div class="home-section-title"><div><h3><?=htmlspecialchars($selectedAccount['account_code'].' · '.$selectedAccount['account_name'])?></h3><div class="home-note">كشف تفصيلي من <?=$h($from)?> إلى <?=$h($to)?> · الرصيد السابق محسوب حتى ما قبل تاريخ البداية.</div></div><a class="erp-btn erp-btn-secondary" href="index.php?page=dashboard&tab=accounts&from=<?=$h(rawurlencode($from))?>&to=<?=$h(rawurlencode($to))?>&account_search=<?=$h(rawurlencode($accountSearch))?>&account_type=<?=$h(rawurlencode($accountType))?>">العودة إلى الملخص</a></div>
 <div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>التاريخ</th><th>رقم القيد والتفاصيل</th><th>العملة</th><th>مدين</th><th>دائن</th><th>الرصيد الجاري</th><th>الرصيد المحلي</th></tr></thead><tbody><?php foreach($accountOpening as$currency=>$opening):$final=$accountClosing[$currency]??$opening;?><tr><td colspan="2"><b>رصيد سابق</b></td><td><?=htmlspecialchars($currency)?></td><td>—</td><td>—</td><td><?=number_format($opening['foreign'],2)?></td><td><?=number_format($opening['local'],2)?></td></tr><?php endforeach;?><?php foreach($accountDetailRows as$row):?><tr><td><?=$h($row['voucher_date'])?></td><td><b><?=$h($row['voucher_no'])?></b><small style="display:block;color:#94a3b8"><?=$h($row['description']?:$row['line_notes'])?></small></td><td><?=$h($row['currency_code'])?></td><td><?=number_format((float)$row['debit_foreign'],2)?></td><td><?=number_format((float)$row['credit_foreign'],2)?></td><td><?=number_format((float)$row['running_foreign'],2)?></td><td><?=number_format((float)$row['running_local'],2)?></td></tr><?php endforeach;?><?php if(!$accountOpening&&!$accountDetailRows):?><tr><td colspan="7">لا توجد حركة لهذا الحساب خلال الفترة.</td></tr><?php endif;?></tbody></table></div><div class="home-section-title"><strong>الرصيد النهائي بالعملة المحلية</strong><strong class="home-total"><?=number_format($accountClosingLocal,2)?></strong></div></section>
<?php else:?><section class="erp-card"><h3>كشف أرصدة الحسابات</h3><form method="GET" class="home-filter"><input type="hidden" name="page" value="dashboard"><input type="hidden" name="tab" value="accounts"><label>بحث باسم أو رقم الحساب<input name="account_search" value="<?=$h($accountSearch)?>" placeholder="اسم الحساب أو رقمه"></label><label>نوع الحساب<select name="account_type"><option value="all" <?=$accountType==='all'?'selected':''?>>كل الحسابات</option><option value="customers" <?=$accountType==='customers'?'selected':''?>>العملاء</option><option value="suppliers" <?=$accountType==='suppliers'?'selected':''?>>الموردون</option><option value="cash" <?=$accountType==='cash'?'selected':''?>>الصناديق</option><option value="banks" <?=$accountType==='banks'?'selected':''?>>البنوك والمحافظ</option><option value="other" <?=$accountType==='other'?'selected':''?>>حسابات أخرى</option></select></label><label>من تاريخ<input type="date" name="from" value="<?=$h($from)?>"></label><label>إلى تاريخ<input type="date" name="to" value="<?=$h($to)?>"></label><button class="erp-btn erp-btn-primary">عرض الكشف</button></form>
<div class="home-note">الرصيد النهائي = الرصيد السابق + المدين − الدائن. الأرصدة المحلية مأخوذة من قيم القيود المحاسبية المحلية.</div><div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الحساب</th><th>العملة</th><th>الرصيد السابق</th><th>مدين الفترة</th><th>دائن الفترة</th><th>الرصيد النهائي</th><th>بالعملة المحلية</th></tr></thead><tbody><?php foreach($accountSummary as$row):?><tr><td><a href="index.php?page=dashboard&tab=accounts&account_code=<?=$h(rawurlencode($row['account_code']))?>&from=<?=$h(rawurlencode($from))?>&to=<?=$h(rawurlencode($to))?>&account_search=<?=$h(rawurlencode($accountSearch))?>&account_type=<?=$h(rawurlencode($accountType))?>"><b><?=$h($row['account_code'].' · '.$row['account_name'])?></b></a></td><td><?=$h($row['currency_code'])?></td><td><?=number_format((float)$row['opening_foreign'],2)?></td><td><?=number_format((float)$row['debit_foreign'],2)?></td><td><?=number_format((float)$row['credit_foreign'],2)?></td><td><?=number_format((float)$row['closing_foreign'],2)?></td><td><?=number_format((float)$row['closing_local'],2)?></td></tr><?php endforeach;?><?php if(!$accountSummary):?><tr><td colspan="7">لا توجد أرصدة مطابقة للبحث والفترة.</td></tr><?php endif;?></tbody><tfoot><?php foreach($accountTotalsByCurrency as$currency=>$sum):?><tr><th colspan="2">إجمالي <?=$h($currency)?></th><th><?=number_format($sum['opening'],2)?></th><th><?=number_format($sum['debit'],2)?></th><th><?=number_format($sum['credit'],2)?></th><th><?=number_format($sum['closing'],2)?></th><th><?=number_format($sum['local'],2)?></th></tr><?php endforeach;?><tr><th colspan="6">الإجمالي النهائي بالعملة المحلية</th><th><?=number_format($accountTotalLocal,2)?></th></tr></tfoot></table></div></section><?php endif;?>
<?php elseif($tab==='items'&&$canItemView):?>
<?php if($itemSelected&&$warehouseId&&$reportError===''):?><section class="erp-card"><div class="home-section-title"><div><h3><?=htmlspecialchars($itemSelected['item_code'].' · '.$itemSelected['item_name'])?></h3><div class="home-note">حركة تفصيلية في <?=htmlspecialchars((string)($warehouses[array_search($warehouseId,array_column($warehouses,'id'))]['wh_name']??''))?> من <?=$h($from)?> إلى <?=$h($to)?>.</div></div><a class="erp-btn erp-btn-secondary" href="index.php?page=dashboard&tab=items&item_search=<?=$h(rawurlencode($itemSearch))?>&warehouse_id=<?=$warehouseId?>&from=<?=$h(rawurlencode($from))?>&to=<?=$h(rawurlencode($to))?>">العودة إلى الملخص</a></div><div class="home-note">الرصيد السابق قبل تاريخ البداية: <b><?=number_format($itemOpening,3)?> <?=htmlspecialchars($itemSelected['unit_code'])?></b></div><div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>التاريخ</th><th>رقم الحركة</th><th>نوع الحركة</th><th>التفاصيل</th><th>وارد</th><th>منصرف</th><th>الرصيد</th></tr></thead><tbody><?php foreach($itemDetailRows as$row):?><tr><td><?=$h($row['doc_date'])?></td><td><b><?=$h($row['doc_no'])?></b></td><td><?=$h($movementLabels[$row['op_type']]??$row['op_type'])?></td><td><?=$h($row['notes'])?></td><td><?=number_format((float)$row['incoming'],3)?></td><td><?=number_format((float)$row['outgoing'],3)?></td><td><?=number_format((float)$row['running'],3)?></td></tr><?php endforeach;?><?php if(!$itemDetailRows):?><tr><td colspan="7">لا توجد حركة للصنف خلال الفترة المحددة.</td></tr><?php endif;?></tbody></table></div><div class="home-section-title"><strong>الرصيد النهائي</strong><strong class="home-total"><?=number_format($itemOpening+$itemRunning,3).' '.htmlspecialchars($itemSelected['unit_code'])?></strong></div></section>
<?php else:?><section class="erp-card"><h3>ملخص حركة الأصناف</h3><form method="GET" class="home-filter"><input type="hidden" name="page" value="dashboard"><input type="hidden" name="tab" value="items"><label>بحث باسم أو رقم الصنف<input name="item_search" value="<?=$h($itemSearch)?>" placeholder="اسم الصنف أو رقمه"></label><label>المخزن<select name="warehouse_id"><option value="0">كل المخازن المسموحة</option><?php foreach($warehouses as$w):?><option value="<?=$w['id']?>" <?=($warehouseId===(int)$w['id'])?'selected':''?>><?=$h($w['wh_name'])?></option><?php endforeach;?></select></label><label>من تاريخ<input type="date" name="from" value="<?=$h($from)?>"></label><label>إلى تاريخ<input type="date" name="to" value="<?=$h($to)?>"></label><button class="erp-btn erp-btn-primary">بحث</button></form><div class="home-note">الكميات بالوحدة الأساسية للصنف. انقر اسم الصنف لفتح حركته التفصيلية ورصيد ما قبل الفترة.</div><div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الصنف</th><th>المخزن</th><th>الوحدة الأساسية</th><th>الرصيد السابق</th><th>الوارد</th><th>المنصرف</th><th>الرصيد النهائي</th></tr></thead><tbody><?php foreach($itemRows as$row):?><tr><td><a href="index.php?page=dashboard&tab=items&item_code=<?=$h(rawurlencode($row['item_code']))?>&warehouse_id=<?=$row['warehouse_id']?>&from=<?=$h(rawurlencode($from))?>&to=<?=$h(rawurlencode($to))?>&item_search=<?=$h(rawurlencode($itemSearch))?>"><b><?=$h($row['item_code'].' · '.$row['item_name'])?></b></a></td><td><?=$h($row['warehouse_name'])?></td><td><?=$h($row['unit_code'])?></td><td><?=number_format($row['opening'],3)?></td><td><?=number_format($row['incoming'],3)?></td><td><?=number_format($row['outgoing'],3)?></td><td><?=number_format($row['closing'],3)?></td></tr><?php endforeach;?><?php if(!$itemRows):?><tr><td colspan="7">لا توجد حركة أصناف مطابقة للبحث والفترة.</td></tr><?php endif;?></tbody></table></div></section><?php endif;?>
<?php endif;?>
