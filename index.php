<?php
ob_start();
require __DIR__ . '/app/layout_offline.php';
$pageHtml = ob_get_clean();
echo str_replace('</body>', '<script src="app/submit-guard.js"></script></body>', $pageHtml);
exit;
// Legacy entry-point markup below is no longer executed.
?><!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"><title><?php echo htmlspecialchars($comp['company_name'] ?? 'ACS ERP'); ?></title>
<script src="https://cdn.tailwindcss.com"></script><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>@import url('https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;900&display=swap'); * { font-family: 'Cairo', sans-serif; } body { background: #060b14; color: #e2e8f0; } @media print { aside, header, .no-print { display: none !important; } body, main { background: #fff !important; color: #000 !important; } }</style>
</head><body class="flex min-h-screen">
<aside class="w-64 bg-slate-900 border-l border-slate-800 flex flex-col justify-between shrink-0">
<div><div class="p-5 border-b border-slate-800"><h2 class="font-black text-white text-sm"><?php echo htmlspecialchars($comp['company_name'] ?? 'ACS ERP'); ?></h2><span class="text-xs text-emerald-400"><?php echo htmlspecialchars($branch['branch_name'] ?? ''); ?></span></div>
<nav class="p-3 space-y-1 text-sm">
<a href="index.php?page=dashboard" class="flex items-center gap-3 px-4 py-2.5 rounded-xl font-bold <?php echo $page=='dashboard'?'bg-indigo-600 text-white':'text-slate-400 hover:bg-slate-800'; ?>"><i class="fas fa-home w-5"></i> الرئيسية</a>
<a href="index.php?page=system_setup" class="flex items-center gap-3 px-4 py-2.5 rounded-xl font-bold <?php echo $page=='system_setup'?'bg-indigo-600 text-white':'text-slate-400 hover:bg-slate-800'; ?>"><i class="fas fa-sliders-h w-5"></i> تهيئة النظام والصلاحيات</a>
<a href="index.php?page=financial" class="flex items-center gap-3 px-4 py-2.5 rounded-xl font-bold <?php echo $page=='financial'?'bg-indigo-600 text-white':'text-slate-400 hover:bg-slate-800'; ?>"><i class="fas fa-vault w-5"></i> النظام المالي والقيود</a>
<a href="index.php?page=employees" class="flex items-center gap-3 px-4 py-2.5 rounded-xl font-bold <?php echo $page=='employees'?'bg-indigo-600 text-white':'text-slate-400 hover:bg-slate-800'; ?>"><i class="fas fa-users w-5"></i> شؤون الموظفين</a>
<a href="index.php?page=inventory" class="flex items-center gap-3 px-4 py-2.5 rounded-xl font-bold <?php echo $page=='inventory'?'bg-indigo-600 text-white':'text-slate-400 hover:bg-slate-800'; ?>"><i class="fas fa-boxes w-5"></i> النظام المخزني</a>
<a href="index.php?page=purchases" class="flex items-center gap-3 px-4 py-2.5 rounded-xl font-bold <?php echo $page=='purchases'?'bg-indigo-600 text-white':'text-slate-400 hover:bg-slate-800'; ?>"><i class="fas fa-shopping-cart w-5"></i> فواتير المشتريات</a>
<a href="index.php?page=sales" class="flex items-center gap-3 px-4 py-2.5 rounded-xl font-bold <?php echo $page=='sales'?'bg-indigo-600 text-white':'text-slate-400 hover:bg-slate-800'; ?>"><i class="fas fa-cash-register w-5"></i> فواتير المبيعات</a>
<a href="index.php?page=production" class="flex items-center gap-3 px-4 py-2.5 rounded-xl font-bold <?php echo $page=='production'?'bg-indigo-600 text-white':'text-slate-400 hover:bg-slate-800'; ?>"><i class="fas fa-cut w-5"></i> معمل الخياطة والإنتاج</a>
<a href="index.php?page=embroidery" class="flex items-center gap-3 px-4 py-2.5 rounded-xl font-bold <?php echo $page=='embroidery'?'bg-indigo-600 text-white':'text-slate-400 hover:bg-slate-800'; ?>"><i class="fas fa-cut w-5"></i> معمل التطريز</a>
<a href="index.php?page=reports" class="flex items-center gap-3 px-4 py-2.5 rounded-xl font-bold <?php echo $page=='reports'?'bg-indigo-600 text-white':'text-slate-400 hover:bg-slate-800'; ?>"><i class="fas fa-chart-pie w-5"></i> التقارير وكشوف الحساب</a>
</nav></div>
<div class="p-4 border-t border-slate-800"><a href="logout.php" class="text-red-400 font-bold text-sm"><i class="fas fa-sign-out-alt ml-2"></i> خروج</a></div>
</aside>
<div class="flex-1 flex flex-col min-w-0">
<header class="bg-slate-900 border-b border-slate-800 px-6 py-3.5 flex justify-between items-center text-sm">
<span class="font-bold text-white"><?php echo htmlspecialchars($_SESSION['full_name']); ?> | <?php echo htmlspecialchars($period['period_name'] ?? '2026'); ?></span>
<span class="text-xs bg-emerald-500/10 text-emerald-400 px-3 py-1 rounded-full font-bold">الربط المحاسبي الآلي مفعل</span>
</header>
<main class="p-6 flex-1"><?php $allowed=['dashboard','system_setup','financial','cost_centers','partners','employees','inventory','purchases','sales','production','embroidery','reports']; if(in_array($page,$allowed)) include "modules/$page.php"; ?></main>
</div></body></html>
