<?php
session_start();$GLOBALS['erpBranchOverride']=(int)($_GET['branch_id']??$_POST['branch_id']??$_SESSION['branch_id']??1);require_once 'db.php'; $err = '';
$branches=$pdo->query("SELECT * FROM branches WHERE is_active=1 ORDER BY branch_name")->fetchAll();
$periods=$pdo->query("SELECT * FROM fiscal_periods WHERE is_closed=0 ORDER BY start_date DESC")->fetchAll();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $branchId=(int)($_POST['branch_id']??0);$periodId=(int)($_POST['period_id']??0);
    $branchOk=false;foreach($branches as$b){if((int)$b['id']===$branchId)$branchOk=true;}
    $periodOk=false;foreach($periods as$p){if((int)$p['id']===$periodId)$periodOk=true;}
    if(!$branchOk||!$periodOk){$err='اختر فرعاً وسنة مالية مفتوحة.';}else{
    $st = $pdo->prepare("SELECT * FROM users WHERE username = ? AND password = ?");
    $st->execute([trim($_POST['username']), trim($_POST['password'])]);
    if ($u = $st->fetch()) { $_SESSION['user_id']=$u['id']; $_SESSION['full_name']=$u['full_name']; $_SESSION['branch_id']=$branchId; $_SESSION['period_id']=$periodId; header("Location: index.php"); exit; }
    $err = "بيانات الدخول غير صحيحة!";}
}
?><!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>دخول النظام</title><link rel="stylesheet" href="assets/css/tailwind.css"><link rel="stylesheet" href="assets/css/app.css"><link rel="stylesheet" href="assets/css/fonts.css"><link rel="stylesheet" href="assets/css/responsive.css"></head>
<body class="bg-slate-950 text-white min-h-screen flex items-center justify-center"><div class="bg-slate-900 border border-slate-800 p-8 rounded-3xl w-full max-w-md">
<h1 class="text-2xl font-bold text-center mb-6">النظام المحاسبي المتكامل ERP</h1>
<?php if($err) echo "<div class='bg-red-500/20 text-red-300 p-3 rounded-xl mb-4 text-center'>$err</div>"; ?>
<form method="POST" class="space-y-4"><label class="block text-xs text-slate-400">الفرع<select name="branch_id" id="loginBranch" required class="w-full mt-1 bg-slate-950 border border-slate-800 rounded-xl px-4 py-3 text-white"><?php foreach($branches as$b):?><option value="<?=$b['id']?>" <?=((int)($_GET['branch_id']??$_SESSION['branch_id']??1)===(int)$b['id'])?'selected':''?>><?=htmlspecialchars($b['branch_name'])?></option><?php endforeach;?></select></label><label class="block text-xs text-slate-400">السنة المالية<select name="period_id" required class="w-full mt-1 bg-slate-950 border border-slate-800 rounded-xl px-4 py-3 text-white"><?php foreach($periods as$p):?><option value="<?=$p['id']?>"><?=htmlspecialchars($p['period_name'].' ('.$p['start_date'].' - '.$p['end_date'].')')?></option><?php endforeach;?></select></label><input type="text" name="username" value="admin" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-3 text-white">
<input type="password" name="password" value="admin123" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-3 text-white">
<button class="w-full bg-indigo-600 py-3 rounded-xl font-bold">دخول</button></form></div><script>document.getElementById('loginBranch').addEventListener('change',e=>{window.location='login.php?branch_id='+encodeURIComponent(e.target.value)});</script></body></html>
