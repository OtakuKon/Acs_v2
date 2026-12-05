<?php
function erpShortcutCatalog(): array
{
    return [
        'system_setup.users'=>['تهيئة النظام والمستخدمين','index.php?page=system_setup&sub=users','system_setup','system_setup.users','fa-sliders'],
        'dashboard.accounts'=>['كشف الحساب','index.php?page=dashboard&tab=accounts','financial','dashboard.accounts','fa-scale-balanced'],
        'dashboard.items'=>['حركة الأصناف','index.php?page=dashboard&tab=items','inventory','dashboard.items','fa-boxes-stacked'],
        'financial.opening'=>['الرصيد الافتتاحي','index.php?page=financial&tab=operations&sub=opening','financial','financial.opening','fa-file-invoice-dollar'],
        'financial.journal'=>['قيد اليومية','index.php?page=financial&tab=operations&sub=journal','financial','financial.journal','fa-book'],
        'financial.payment'=>['سند صرف','index.php?page=financial&tab=operations&sub=payment','financial','financial.payment','fa-money-bill-transfer'],
        'financial.receipt'=>['سند قبض','index.php?page=financial&tab=operations&sub=receipt','financial','financial.receipt','fa-money-bill-wave'],
        'financial.setup'=>['تهيئة النظام المالي','index.php?page=financial&tab=setup&sub=linking','financial','financial.setup','fa-gears'],
        'inventory.items'=>['الأصناف والمخازن','index.php?page=inventory&tab=setup&sub=items','inventory','inventory.items','fa-boxes-stacked'],
        'inventory.opening'=>['رصيد مخزني افتتاحي','index.php?page=inventory&tab=operations&sub=opening_stock','inventory','inventory.opening','fa-box-open'],
        'inventory.supply'=>['توريد مخزني','index.php?page=inventory&tab=operations&sub=supply','inventory','inventory.supply','fa-arrow-down'],
        'inventory.issue'=>['أمر صرف مخزني','index.php?page=inventory&tab=operations&sub=issue','inventory','inventory.issue','fa-arrow-up'],
        'inventory.stocktaking'=>['الجرد المخزني','index.php?page=inventory&tab=operations&sub=stocktaking','inventory','inventory.stocktaking','fa-clipboard-check'],
        'inventory.transfer'=>['تحويل بين المخازن','index.php?page=inventory&tab=operations&sub=transfer','inventory','inventory.transfer','fa-right-left'],
        'sales.invoice'=>['فاتورة مبيعات','index.php?page=sales','sales','sales.invoice','fa-cash-register'],
        'purchases.invoice'=>['فاتورة مشتريات','index.php?page=purchases','purchases','purchases.invoice','fa-cart-shopping'],
        'production.advanced'=>['إنتاج الخياطة','index.php?page=production&tab=advanced','production','production.advanced','fa-scissors'],
        'production.performers'=>['المنفذون الخارجيون','index.php?page=production&tab=performers','production','production.performers','fa-people-carry-box'],
        'embroidery.setup'=>['معامل التطريز','index.php?page=embroidery&tab=factories','embroidery','embroidery.setup','fa-building'],
        'employees.records'=>['بيانات الموظفين','index.php?page=employees&sub=employees','employees','employees.records','fa-users'],
        'reports.stock'=>['أرصدة المخازن','index.php?page=reports&sub=stock','reports','reports.stock','fa-warehouse'],
        'reports.trial'=>['ميزان المراجعة','index.php?page=reports&sub=trial','reports','reports.trial','fa-scale-unbalanced']
    ];
}
