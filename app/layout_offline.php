<?php
session_start();
if(!isset($_SESSION['user_id'])){header('Location: login.php');exit;}
require_once __DIR__.'/../db.php';
require_once __DIR__.'/shortcut_catalog.php';
$perms=getUserPerms($pdo);
$company=$pdo->query("SELECT * FROM company_info WHERE id=1")->fetch();
$branchStmt=$pdo->prepare("SELECT * FROM branches WHERE id=? AND is_active=1");$branchStmt->execute([(int)($_SESSION['branch_id']??1)]);$branch=$branchStmt->fetch()?:$pdo->query("SELECT * FROM branches WHERE is_active=1 LIMIT 1")->fetch();
$periodStmt=$pdo->prepare("SELECT * FROM fiscal_periods WHERE id=? AND is_closed=0");$periodStmt->execute([(int)($_SESSION['period_id']??0)]);$period=$periodStmt->fetch()?:$pdo->query("SELECT * FROM fiscal_periods WHERE is_current=1 AND is_closed=0 LIMIT 1")->fetch();
$page=$_GET['page']??'dashboard';
$allowed=['dashboard','system_setup','financial','cost_centers','partners','employees','inventory','purchases','sales','production','embroidery','reports'];
$globalShortcutCatalog=erpShortcutCatalog();$globalShortcutData=[];$shortcutStmt=$pdo->prepare('SELECT shortcut_key FROM user_home_shortcuts WHERE user_id=? ORDER BY sort_order,id');$shortcutStmt->execute([(int)($_SESSION['user_id']??0)]);foreach($shortcutStmt->fetchAll(PDO::FETCH_COLUMN)as$key){if(!isset($globalShortcutCatalog[$key]))continue;[$label,$url,$system,$screen,$icon]=$globalShortcutCatalog[$key];if(erpIsAdministrator($perms)||(erpUserCanSystem($perms,$system)&&erpUserCanScreen($perms,$screen,'can_view')))$globalShortcutData[]=['label'=>$label,'url'=>$url,'icon'=>$icon];}
$isAdmin=erpIsAdministrator($perms);$screenKey=erpResolveScreenKey($page,$_GET);$systemKey=erpPageSystemKey($page);$authorizationError='';
$canPrint=$isAdmin||erpUserCanScreen($perms,$screenKey,'can_print');
if(!$isAdmin){if($page==='system_setup')$authorizationError='تهيئة النظام وإدارة المستخدمين متاحة لمدير النظام فقط.';elseif($page!=='dashboard'&&!erpUserCanSystem($perms,$systemKey))$authorizationError='ليست لديك صلاحية دخول هذا النظام.';elseif($page!=='dashboard'&&!erpUserCanScreen($perms,$screenKey,'can_view'))$authorizationError='ليست لديك صلاحية عرض هذه الشاشة.';}
$screenPermission=$perms['screen_permissions'][$screenKey]??[];
if(!$isAdmin&&$authorizationError===''){
    $requestedAction='';
    if($_SERVER['REQUEST_METHOD']==='GET'&&isset($_GET['action'])){$action=(string)$_GET['action'];$requestedAction=['post'=>'can_post','reconcile_count'=>'can_post','unpost'=>'can_unpost','unpost_batch'=>'can_unpost','delete'=>'can_delete','delete_stock'=>'can_delete','delete_item'=>'can_delete','delete_warehouse'=>'can_delete','delete_unit'=>'can_delete','delete_group'=>'can_delete'][$action]??(str_starts_with($action,'unpost')?'can_unpost':(str_starts_with($action,'delete')?'can_delete':''));}
    if($_SERVER['REQUEST_METHOD']==='GET'&&($page==='financial'||$page==='inventory')&&in_array($_GET['account_action']??$_GET['item_action']??'', ['delete','delete_account','delete_item'],true))$requestedAction='can_delete';
    if($_SERVER['REQUEST_METHOD']==='POST'){
        foreach($_POST as$key=>$value)if(str_contains(strtolower((string)$key),'unpost')){$requestedAction='can_unpost';break;}
        if($requestedAction==='')foreach($_POST as$key=>$value)if(str_starts_with((string)$key,'save_')||str_starts_with((string)$key,'add_')||str_starts_with((string)$key,'quick_add_')||str_starts_with((string)$key,'toggle_')||str_starts_with((string)$key,'receive_')||str_starts_with((string)$key,'start_')||str_starts_with((string)$key,'stop_')||str_starts_with((string)$key,'update_')||str_starts_with((string)$key,'close_')||str_starts_with((string)$key,'cancel_')){$requestedAction=str_starts_with((string)$key,'toggle_')?'can_edit':'can_create';break;}
        if(isset($_POST['save_invoice'])&&!empty($_POST['invoice_id']))$requestedAction='can_edit';elseif(isset($_POST['save_stock'])&&!empty($_POST['stock_id']))$requestedAction='can_edit';elseif(isset($_POST['save_absence'])&&!empty($_POST['absence_id']))$requestedAction='can_edit';elseif(isset($_POST['save_leave'])&&!empty($_POST['leave_id']))$requestedAction='can_edit';elseif(isset($_POST['save_production'])&&!empty($_POST['order_id']))$requestedAction='can_edit';elseif(isset($_POST['save_advanced_operation'])&&!empty($_POST['operation_id']))$requestedAction='can_edit';elseif(isset($_POST['save_embroidery_send'])&&!empty($_POST['edit_order_id']))$requestedAction='can_edit';elseif(isset($_POST['save_embroidery_receive'])&&!empty($_POST['receipt_id']))$requestedAction='can_edit';elseif(isset($_POST['save_item'])&&!empty($_POST['item_id']))$requestedAction='can_edit';elseif(isset($_POST['save_employee'])&&!empty($_POST['employee_id']))$requestedAction='can_edit';elseif(isset($_POST['save_voucher'])&&!empty($_POST['voucher_id']))$requestedAction='can_edit';elseif(isset($_POST['save_position'])&&!empty($_POST['position_id']))$requestedAction='can_edit';elseif(isset($_POST['save_account'])&&!empty($_POST['account_id']))$requestedAction='can_edit';elseif(isset($_POST['save_warehouse'])&&!empty($_POST['warehouse_id']))$requestedAction='can_edit';elseif(isset($_POST['save_group'])&&!empty($_POST['group_id']))$requestedAction='can_edit';elseif(isset($_POST['save_unit'])&&!empty($_POST['unit_id']))$requestedAction='can_edit';elseif(isset($_POST['save_company_and_branch'])&&!empty($_POST['branch_id']))$requestedAction='can_edit';elseif(isset($_POST['save_currency'])&&!empty($_POST['currency_id']))$requestedAction='can_edit';
        if(isset($_POST['post_now'])&&!erpUserCanScreen($perms,$screenKey,'can_post'))$authorizationError='ليست لديك صلاحية ترحيل العمليات من هذه الشاشة.';
        if($page==='financial'){$postedAccounts=[];foreach(['acc_code','account_code','counter_account_code','cash_account']as$field)if(isset($_POST[$field]))$postedAccounts=array_merge($postedAccounts,(array)$_POST[$field]);foreach($postedAccounts as$accountCode){$accountCode=trim((string)$accountCode);if($accountCode==='')continue;$accountRoleStmt=$pdo->prepare('SELECT account_role FROM accounts WHERE account_code=?');$accountRoleStmt->execute([$accountCode]);$accountRole=(string)$accountRoleStmt->fetchColumn();$accountGroup=match($accountRole){'cash'=>'cash','bank'=>'bank','receivable'=>'credit_customer','payable'=>'credit_supplier',default=>'general'};if(!erpUserCanUseAccount($pdo,$perms,$accountGroup,$accountCode)){$authorizationError='الحساب المحدد خارج نطاق صلاحياتك.';break;}}}
    }
    if($requestedAction!==''&&!erpUserCanScreen($perms,$screenKey,$requestedAction))$authorizationError='ليست لديك صلاحية تنفيذ هذا الإجراء في الشاشة المحددة.';
    if(isset($screenPermission['can_create'])){$perms['can_add']=(int)$screenPermission['can_create'];$perms['can_post']=(int)$screenPermission['can_post'];$perms['can_unpost']=(int)$screenPermission['can_unpost'];$perms['can_edit']=(int)$screenPermission['can_edit'];$perms['can_delete']=(int)$screenPermission['can_delete'];}
}
?><!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=htmlspecialchars($company['company_name']??'ACS ERP')?></title>
<link rel="stylesheet" href="assets/css/tailwind.css">
<link rel="stylesheet" href="assets/css/fontawesome.min.css">
<link rel="stylesheet" href="assets/css/app.css">
<link rel="stylesheet" href="assets/css/fonts.css">
<link rel="stylesheet" href="assets/css/responsive.css">
<style>
.erp-print-header,.erp-print-footer{display:none}
@media print{
 body.erp-no-print-permission .erp-main{display:none!important}
 @page{margin:12mm}
 body{background:#fff!important;color:#111!important;font-family:Tahoma,Arial,sans-serif!important}
 .erp-print-header{display:block!important;border-bottom:2px solid #111;margin:0 0 18px;padding:0 0 10px;color:#111}
 .erp-print-head-row{display:grid;grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);align-items:center;gap:18px;direction:rtl;min-height:84px}
 .erp-print-company{text-align:right;font-size:14px;font-weight:700;line-height:1.7}.erp-print-company small,.erp-print-branch-en small{display:block;font-size:9px;font-weight:400;margin-top:2px}
 .erp-print-brand{display:flex;align-items:center;justify-content:center;min-width:80px}.erp-print-logo{max-width:90px;max-height:72px;object-fit:contain;display:block;margin:auto}.erp-print-brand-placeholder{font-size:18px;font-weight:900;color:#334155;border:2px solid #334155;padding:8px 12px;border-radius:50%}
 .erp-print-branch-en{text-align:left;direction:ltr;font-size:14px;font-weight:700;line-height:1.7;overflow-wrap:anywhere}
 .erp-print-title{text-align:center;font-size:19px;font-weight:700;padding-top:10px}
 .erp-print-period{text-align:center;font-size:10px;padding-top:2px}
 .erp-print-meta{display:flex;justify-content:center;gap:28px;margin-top:12px;font-size:11px}
 .erp-print-meta span{font-weight:700;margin-left:4px}
 .erp-print-footer{display:grid!important;grid-template-columns:repeat(3,1fr);gap:25px;margin-top:40px;padding-top:10px;border-top:1px solid #111;text-align:center;font-size:11px;color:#111}
 .erp-print-footer div{padding-top:18px}
 .no-print,.erp-top,.erp-nav,.erp-actions,.erp-history{display:none!important}
 .erp-main{max-width:none!important;padding:0!important;margin:0!important;color:#111!important}
 .erp-card{border:0!important;background:#fff!important;box-shadow:none!important;padding:0!important}
 .erp-table{color:#111!important;border:1px solid #444!important}
 .erp-table-wrap{overflow:visible!important}.erp-table{width:100%!important;page-break-inside:auto}.erp-table tr{page-break-inside:avoid;page-break-after:auto}
 .erp-table th,.erp-table td{color:#111!important;border:1px solid #aaa!important;background:#fff!important}
 .erp-table th{font-weight:700!important}
 input,select,textarea{color:#111!important;background:#fff!important;border:0!important}
}
</style>
</head>
<body class="<?=$canPrint?'':'erp-no-print-permission'?>">
<div class="erp-shell">
<header class="erp-top no-print">
 <div class="erp-brandbar">
  <div class="erp-brand"><div class="erp-logo"><i class="fas fa-chart-line"></i></div><div><b><?=htmlspecialchars($company['company_name']??'ACS ERP')?></b><small style="display:block;color:#34d399;font-size:10px"><?=htmlspecialchars($branch['branch_name']??'')?></small></div></div>
  <div style="text-align:left;font-size:11px"><b><?=htmlspecialchars($_SESSION['full_name'])?></b><br><span style="color:#64748b"><?=htmlspecialchars($period['period_name']??'')?></span></div>
 </div>
 <nav class="erp-nav"><?php $nav=[['dashboard','home','الرئيسية'],['system_setup','sliders-h','الإعدادات'],['financial','vault','المالي'],['employees','users','شؤون الموظفين'],['inventory','boxes','المخزون'],['purchases','shopping-cart','المشتريات'],['sales','cash-register','المبيعات'],['production','cut','الإنتاج'],['embroidery','border-style','التطريز'],['reports','chart-pie','التقارير']];foreach($nav as$item):if(!$isAdmin&&($item[0]==='system_setup'||($item[0]!=='dashboard'&&!erpUserCanSystem($perms,erpPageSystemKey($item[0])))))continue;?><a class="<?=$page===$item[0]?'active':''?>" href="index.php?page=<?=$item[0]?>"><i class="fas fa-<?=$item[1]?>"></i> <?=$item[2]?></a><?php endforeach;?><a href="logout.php" style="color:#fb7185"><i class="fas fa-sign-out-alt"></i> خروج</a></nav>
</header>
<?php
$printTitle='النظام المحاسبي المتكامل';
$printMeta=[];
if($page==='purchases'||$page==='sales'){$printTitle=!empty($_GET['return'])?($page==='purchases'?'مردود مشتريات':'مردود مبيعات'):($page==='purchases'?'فاتورة مشتريات':'فاتورة مبيعات');if(isset($_GET['edit'])){$ps=$pdo->prepare('SELECT inv_no,inv_date FROM invoice_headers WHERE id=?');$ps->execute([(int)$_GET['edit']]);if($pm=$ps->fetch())$printMeta=['رقم المستند'=>$pm['inv_no'],'التاريخ'=>$pm['inv_date']];}}
elseif($page==='financial'){$financialTitles=['opening'=>'رصيد افتتاحي','journal'=>'قيد يومية','payment'=>'سند صرف','receipt'=>'سند قبض'];$printTitle=($_GET['tab']??'operations')==='operations'?($financialTitles[$_GET['sub']??'journal']??'النظام المالي'):'تهيئة النظام المالي';}elseif($page==='reports'){$reportTitles=['journal_detail'=>'اليومية العامة التفصيلية','item_movement'=>'حركة الصنف التفصيلية','stock'=>'أرصدة المخازن','statement'=>'كشف الحساب','trial'=>'ميزان المراجعة'];$printTitle=$reportTitles[($_GET['sub']??'')]??'التقارير المالية والمخزنية';}
elseif($page==='inventory'){$printTitle='الحركة المخزنية';}
elseif($page==='production'){$productionTab=$_GET['tab']??'';$printTitle=$productionTab==='advanced'?'إنتاج خياطة':($productionTab==='performers'?'المنفذون الخارجيون':($productionTab==='movements'?'حركة الإنتاج':'إنتاج - تصنيع'));}
elseif($page==='embroidery'){$printTitle='معمل التطريز';}
?>
<main class="erp-main"><?php if($authorizationError!==''):?><div class="erp-alert erp-alert-error"><?=htmlspecialchars($authorizationError)?></div><?php else:?><div class="erp-print-header"><div class="erp-print-head-row"><div class="erp-print-company"><strong><?=htmlspecialchars($company['company_name']??'ACS ERP')?></strong><?php if(!empty($company['address'])):?><small><?=htmlspecialchars($company['address'])?></small><?php endif;?><?php if(!empty($company['phone'])):?><small>هاتف: <?=htmlspecialchars($company['phone'])?></small><?php endif;?><?php if(!empty($company['tax_number'])):?><small>الرقم الضريبي: <?=htmlspecialchars($company['tax_number'])?></small><?php endif;?></div><div class="erp-print-brand"><?php if(!empty($branch['logo_path'])):?><img class="erp-print-logo" src="<?=htmlspecialchars($branch['logo_path'],ENT_QUOTES)?>" alt="شعار الفرع"><?php else:?><span class="erp-print-brand-placeholder">ACS</span><?php endif;?></div><div class="erp-print-branch-en" dir="ltr"><strong><?=htmlspecialchars($branch['branch_name_en']??$branch['branch_code']??'')?></strong><small><?=htmlspecialchars($branch['branch_code']??'')?></small></div></div><div class="erp-print-title"><?=htmlspecialchars($printTitle)?></div><div class="erp-print-period"><?=htmlspecialchars($period['period_name']??'')?><br><?=date('Y-m-d')?></div><?php if($printMeta):?><div class="erp-print-meta"><?php foreach($printMeta as$k=>$v):?><div><span><?=htmlspecialchars($k)?>:</span><?=htmlspecialchars($v)?></div><?php endforeach;?></div><?php endif;?></div><?php $periodGuardError='';try{if($_SERVER['REQUEST_METHOD']==='POST'&&(isset($_POST['save_invoice'])||isset($_POST['save_stock'])||isset($_POST['save_production'])||isset($_POST['save_advanced_operation'])||isset($_POST['receive_external_batch'])||isset($_POST['save_embroidery_send'])||isset($_POST['save_embroidery_receive'])||isset($_POST['save_voucher']))){$guardDate=$_POST['inv_date']??$_POST['doc_date']??$_POST['operation_date']??$_POST['order_date']??$_POST['receipt_date']??$_POST['voucher_date']??date('Y-m-d');erpAssertAccountingDateOpen($pdo,$guardDate);}if($_SERVER['REQUEST_METHOD']==='GET'&&($_GET['action']??'')==='unpost_batch'&&isset($_GET['receipt_id'])){$q=$pdo->prepare('SELECT receipt_date FROM advanced_production_receipts WHERE id=?');$q->execute([(int)$_GET['receipt_id']]);$batchDate=$q->fetchColumn();if($batchDate)erpAssertAccountingDateOpen($pdo,$batchDate);}if($_SERVER['REQUEST_METHOD']==='GET'&&isset($_GET['action'],$_GET['id'])&&in_array($_GET['action'],['post','unpost','delete','delete_stock'],true)){if($page==='purchases'||$page==='sales'){$q=$pdo->prepare('SELECT inv_date FROM invoice_headers WHERE id=?');$q->execute([(int)$_GET['id']]);$guardDate=$q->fetchColumn();}elseif($page==='inventory'){$q=$pdo->prepare('SELECT doc_date FROM stock_headers WHERE id=?');$q->execute([(int)$_GET['id']]);$guardDate=$q->fetchColumn();}elseif($page==='production'){if(($_GET['tab']??'')==='advanced'){$q=$pdo->prepare('SELECT operation_date FROM advanced_production_operations WHERE id=?');$q->execute([(int)$_GET['id']]);$guardDate=$q->fetchColumn();}else{$q=$pdo->prepare('SELECT order_date FROM production_orders WHERE id=?');$q->execute([(int)$_GET['id']]);$guardDate=$q->fetchColumn();}}elseif($page==='embroidery'){$q=$pdo->prepare('SELECT order_date FROM embroidery_orders WHERE id=?');$q->execute([(int)$_GET['id']]);$guardDate=$q->fetchColumn();}if(!empty($guardDate))erpAssertAccountingDateOpen($pdo,$guardDate);}}catch(Throwable$e){$periodGuardError=$e->getMessage();}if($periodGuardError):?><div class="erp-alert erp-alert-error"><?=htmlspecialchars($periodGuardError)?></div><?php elseif(in_array($page,$allowed,true)):if($page==='purchases'||$page==='sales'){$invType=$page==='purchases'?(!empty($_GET['return'])?'purchases_return':'purchases'):(!empty($_GET['return'])?'sales_return':'sales');include __DIR__.'/invoice_module_v3.php';}elseif($page==='inventory'){include __DIR__.'/inventory_module_v5.php';}elseif($page==='financial'){include __DIR__.'/financial_module_v3.php';}else include __DIR__.'/../modules/'.$page.'.php';endif;endif;?></main><div class="erp-print-footer"><div>المحاسب<br>التوقيع: ______________</div><div>مدير المبيعات<br>التوقيع: ______________</div><div>مدير الفرع<br>التوقيع: ______________</div></div>
</div>
<script src="app/item-search.js?v=20261204-employee-search"></script>
<script src="app/history-search.js?v=20261130"></script>
<script src="app/currency-fields.js?v=20261205"></script>
<?php if(!$canPrint):?><script>window.print=function(){alert('ليست لديك صلاحية طباعة هذه الشاشة.');};</script><?php endif;?>
<script>(function(){function init(){document.querySelectorAll('.home-shortcuts').forEach(function(el){el.remove();});var logo=document.querySelector('.erp-logo');if(logo&&!logo.dataset.homeBound){logo.dataset.homeBound='1';logo.style.cursor='pointer';logo.title='العودة إلى الصفحة الرئيسية';logo.addEventListener('click',function(){window.location.href='index.php?page=dashboard';});}var nav=document.querySelector('.erp-nav');if(!nav||document.querySelector('.erp-shortcut-bar'))return;var items=<?=json_encode($globalShortcutData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>;if(!items.length)return;var bar=document.createElement('div');bar.className='erp-shortcut-bar';bar.innerHTML='<strong>اختصاراتي:</strong>'+items.map(function(i){return '<a class="erp-btn erp-btn-secondary" href="'+String(i.url).replace(/"/g,'&quot;')+'"><i class="fas '+String(i.icon).replace(/"/g,'&quot;')+'"></i> '+String(i.label).replace(/[&<>]/g,'')+'</a>';}).join('');nav.parentNode.insertBefore(bar,nav.nextSibling);var css=document.createElement('style');css.textContent='.erp-shortcut-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:10px 16px;background:#0f172a;border-top:1px solid #1e293b;border-bottom:1px solid #1e293b}.erp-shortcut-bar strong{color:#34d399;font-size:12px}.erp-shortcut-bar a{white-space:nowrap;color:#e2e8f0;background:#1e293b;padding:7px 11px;border-radius:8px;text-decoration:none;font-size:11px}.erp-shortcut-bar a:hover{background:#4f46e5;color:#fff}';document.head.appendChild(css);}if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();})();</script>
</body>
</html>
