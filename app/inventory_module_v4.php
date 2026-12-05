<?php
$tab=$_GET['tab']??'setup';
$sub=$_GET['sub']??($tab==='setup'?'items':'opening_stock');
$msg='';

if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(isset($_POST['add_warehouse'])){
   $pdo->prepare("INSERT INTO warehouses(wh_code,wh_name) VALUES(?,?)")->execute([trim($_POST['wh_code']),trim($_POST['wh_name'])]);
   $msg='<div class="erp-alert erp-alert-success">تم حفظ المخزن.</div>';
  }
  if(isset($_POST['add_unit'])){
   $pdo->prepare("INSERT IGNORE INTO units_master(unit_name) VALUES(?)")->execute([trim($_POST['unit_name'])]);
   $msg='<div class="erp-alert erp-alert-success">تم حفظ الوحدة.</div>';
  }
  if(isset($_POST['add_group'])){
   $pdo->prepare("INSERT INTO item_groups(group_name,notes) VALUES(?,?)")->execute([trim($_POST['group_name']),trim($_POST['notes']??'')]);
   $msg='<div class="erp-alert erp-alert-success">تم حفظ المجموعة المخزنية.</div>';
  }
  if(isset($_POST['save_item'])){
   $id=intval($_POST['item_id']??0);
   $code=trim($_POST['item_code']);$name=trim($_POST['item_name']);$group=$_POST['group_code'];$unit=$_POST['unit_code'];$cost=floatval($_POST['cost_price']);$sale=floatval($_POST['sale_price']);
   if($id){$pdo->prepare("UPDATE items SET item_code=?,item_name=?,group_code=?,unit_code=?,cost_price=?,sale_price=? WHERE id=?")->execute([$code,$name,$group,$unit,$cost,$sale,$id]);}
   else{$pdo->prepare("INSERT INTO items(item_code,item_name,group_code,unit_code,cost_price,sale_price) VALUES(?,?,?,?,?,?)")->execute([$code,$name,$group,$unit,$cost,$sale]);}
   $pdo->prepare("DELETE FROM item_units WHERE item_code=?")->execute([$code]);
   foreach($_POST['unit_names']??[] as$i=>$uname){if(trim($uname)==='')continue;$pdo->prepare("INSERT INTO item_units(item_code,unit_name,factor,sale_price) VALUES(?,?,?,?)")->execute([$code,trim($uname),floatval($_POST['unit_factors'][$i]?:1),floatval($_POST['unit_prices'][$i]?:0)]);}
   $msg='<div class="erp-alert erp-alert-success">تم حفظ الصنف ووحدات القياس المرتبط بها.</div>';
  }
  if(isset($_POST['save_stock'])){
   $doc=trim($_POST['doc_no']);$type=$_POST['op_type'];$date=$_POST['doc_date'];$wh=intval($_POST['wh_id']);$notes=trim($_POST['notes']);
   $pdo->prepare("INSERT INTO stock_headers(doc_no,op_type,doc_date,wh_id,notes,is_posted) VALUES(?,?,?,?,?,0)")->execute([$doc,$type,$date,$wh,$notes]);$hid=(int)$pdo->lastInsertId();
   $effect=0;$has=false;$ins=$pdo->prepare("INSERT INTO stock_details(header_id,item_code,unit_name,factor,book_qty,qty,cost_price,total_cost) VALUES(?,?,?,?,?,?,?,?)");
   foreach($_POST['item_code']??[] as$i=>$code){if(!$code)continue;$unit=$_POST['unit_name'][$i]??'';$q=floatval($_POST['qty'][$i]??0);$b=floatval($_POST['book_qty'][$i]??0);$c=floatval($_POST['cost_price'][$i]??0);$u=$pdo->prepare("SELECT factor FROM item_units WHERE item_code=? AND unit_name=? LIMIT 1");$u->execute([$code,$unit]);$factor=floatval($u->fetchColumn()?:1);$eff=in_array($type,['stocktaking','adjustment'])?($q-$b)*$factor:$q*$factor;$ins->execute([$hid,$code,$unit,$factor,$b*$factor,$q*$factor,$c,abs($eff)*$c]);$effect+=$eff*$c;$has=true;}
   if(!$has)throw new Exception('يجب إدخال صنف واحد على الأقل');
   if(isset($_POST['post_now'])){$acc=getAccSettings($pdo);$contra=$type==='opening_stock'?$acc['opening_account']:$acc['adjustment_account'];$lines=$effect>=0?[['account'=>$acc['inventory_account'],'debit'=>abs($effect),'credit'=>0],['account'=>$contra,'debit'=>0,'credit'=>abs($effect)]]:[['account'=>$contra,'debit'=>abs($effect),'credit'=>0],['account'=>$acc['inventory_account'],'debit'=>0,'credit'=>abs($effect)]];$jid=createAutoJournal($pdo,'inventory',$doc,$date,"حركة مخزنية $doc",$lines);$pdo->prepare("UPDATE stock_headers SET is_posted=1,journal_id=? WHERE id=?")->execute([$jid,$hid]);}
   $msg='<div class="erp-alert erp-alert-success">تم حفظ الحركة المخزنية.</div>';
  }
 }catch(Throwable$e){$msg='<div class="erp-alert erp-alert-error">خطأ: '.htmlspecialchars($e->getMessage()).'</div>';}
}

if(isset($_GET['action'],$_GET['id'])){
 $id=intval($_GET['id']);
 if($_GET['action']==='item_delete'){try{$st=$pdo->prepare("SELECT item_code FROM items WHERE id=?");$st->execute([$id]);$code=$st->fetchColumn();if($code){$pdo->prepare("DELETE FROM item_units WHERE item_code=?")->execute([$code]);$pdo->prepare("DELETE FROM items WHERE id=?")->execute([$id]);}$msg='<div class="erp-alert erp-alert-success">تم حذف الصنف.</div>';}catch(Throwable$e){$msg='<div class="erp-alert erp-alert-error">لا يمكن حذف صنف مرتبط بحركات سابقة.</div>';}}
 if(in_array($_GET['action'],['post','unpost','delete'],true)){$h=$pdo->query("SELECT * FROM stock_headers WHERE id=".$id)->fetch();if($h){if($_GET['action']==='delete'&&!$h['is_posted']){$pdo->prepare("DELETE FROM stock_headers WHERE id=?")->execute([$id]);$msg='<div class="erp-alert erp-alert-success">تم حذف الحركة.</div>';}if($_GET['action']==='unpost'&&$h['is_posted']){if($h['journal_id'])$pdo->prepare("UPDATE journal_headers SET is_posted=0 WHERE id=?")->execute([$h['journal_id']]);$pdo->prepare("UPDATE stock_headers SET is_posted=0,journal_id=NULL WHERE id=?")->execute([$id]);$msg='<div class="erp-alert erp-alert-success">تم إلغاء ترحيل الحركة المخزنية.</div>';}}}
}

$warehouses=$pdo->query("SELECT * FROM warehouses ORDER BY wh_name")->fetchAll();
$units=$pdo->query("SELECT * FROM units_master ORDER BY unit_name")->fetchAll();
$groups=$pdo->query("SELECT * FROM item_groups ORDER BY group_name")->fetchAll();
$items=$pdo->query("SELECT * FROM items ORDER BY item_name")->fetchAll();
$editItem=null;$itemUnits=[];
if(isset($_GET['item_edit'])){$st=$pdo->prepare("SELECT * FROM items WHERE id=?");$st->execute([intval($_GET['item_edit'])]);$editItem=$st->fetch();if($editItem){$st=$pdo->prepare("SELECT * FROM item_units WHERE item_code=? ORDER BY factor");$st->execute([$editItem['item_code']]);$itemUnits=$st->fetchAll();}}
?>
<?php echo $msg; ?>
<div class="erp-page-head"><div><div class="erp-kicker">التهيئة والحركات المخزنية</div><h2>النظام المخزني</h2></div></div>
<div class="no-print" style="display:flex;justify-content:center;gap:7px;margin-bottom:12px">
 <a class="erp-btn <?=$tab==='setup'?'erp-btn-primary':'erp-btn-secondary'?>" href="index.php?page=inventory&tab=setup&sub=items">تهيئة النظام المخزني</a>
 <a class="erp-btn <?=$tab==='operations'?'erp-btn-primary':'erp-btn-secondary'?>" href="index.php?page=inventory&tab=operations&sub=opening_stock">العمليات المخزنية</a>
</div>
<?php if($tab==='setup'): ?>
<div style="display:flex;justify-content:center;flex-wrap:wrap;gap:7px;margin-bottom:12px">
 <a class="erp-btn <?=$sub==='warehouses'?'erp-btn-primary':'erp-btn-secondary'?>" href="index.php?page=inventory&tab=setup&sub=warehouses">المخازن</a>
 <a class="erp-btn <?=$sub==='units'?'erp-btn-primary':'erp-btn-secondary'?>" href="index.php?page=inventory&tab=setup&sub=units">أسماء الوحدات</a>
 <a class="erp-btn <?=$sub==='groups'?'erp-btn-primary':'erp-btn-secondary'?>" href="index.php?page=inventory&tab=setup&sub=groups">المجموعات المخزنية للأصناف</a>
 <a class="erp-btn <?=$sub==='items'?'erp-btn-primary':'erp-btn-secondary'?>" href="index.php?page=inventory&tab=setup&sub=items">الأصناف ووحدات القياس</a>
</div>
<section class="erp-card">
<?php if($sub==='warehouses'): ?>
 <h3>المخازن</h3><form method="POST" class="erp-form-grid"><input type="hidden" name="add_warehouse" value="1"><label>رمز المخزن<input name="wh_code" required></label><label style="grid-column:span 3">اسم المخزن<input name="wh_name" required></label><button class="erp-btn erp-btn-primary">حفظ المخزن</button></form>
 <div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الرمز</th><th>اسم المخزن</th></tr></thead><tbody><?php foreach($warehouses as$w):?><tr><td><?=$w['wh_code']?></td><td><?=$w['wh_name']?></td></tr><?php endforeach;?></tbody></table></div>
<?php elseif($sub==='units'): ?>
 <h3>أسماء الوحدات</h3><form method="POST" class="erp-form-grid"><input type="hidden" name="add_unit" value="1"><label style="grid-column:span 5">اسم الوحدة<input name="unit_name" required></label><button class="erp-btn erp-btn-primary">حفظ الوحدة</button></form>
 <div class="erp-table-wrap"><table class="erp-table"><tbody><?php foreach($units as$u):?><tr><td><?=$u['unit_name']?></td></tr><?php endforeach;?></tbody></table></div>
<?php elseif($sub==='groups'): ?>
 <h3>المجموعات المخزنية للأصناف</h3><form method="POST" class="erp-form-grid"><input type="hidden" name="add_group" value="1"><label>اسم المجموعة<input name="group_name" required></label><label style="grid-column:span 4">ملاحظات<input name="notes"></label><button class="erp-btn erp-btn-primary">حفظ المجموعة</button></form>
 <div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>المجموعة</th><th>الملاحظات</th></tr></thead><tbody><?php foreach($groups as$g):?><tr><td><?=$g['group_name']?></td><td><?=$g['notes']?></td></tr><?php endforeach;?></tbody></table></div>
<?php else: ?>
 <h3>الأصناف ووحدات القياس المرتبطة بكل صنف</h3>
 <form method="POST"><input type="hidden" name="save_item" value="1"><input type="hidden" name="item_id" value="<?=$editItem['id']??0?>"><div class="erp-form-grid"><label>الكود<input name="item_code" required value="<?=htmlspecialchars($editItem['item_code']??'')?>"></label><label style="grid-column:span 2">اسم الصنف<input name="item_name" required value="<?=htmlspecialchars($editItem['item_name']??'')?>"></label><label>المجموعة<select name="group_code"><?php foreach($groups as$g):?><option <?=($editItem&&$editItem['group_code']===$g['group_name'])?'selected':''?>><?=htmlspecialchars($g['group_name'])?></option><?php endforeach;?></select></label><label>الوحدة الأساسية<select name="unit_code"><?php foreach($units as$u):?><option <?=($editItem&&$editItem['unit_code']===$u['unit_name'])?'selected':''?>><?=htmlspecialchars($u['unit_name'])?></option><?php endforeach;?></select></label><label>التكلفة<input type="number" step="0.01" name="cost_price" value="<?=$editItem['cost_price']??0?>"></label><label>سعر البيع<input type="number" step="0.01" name="sale_price" value="<?=$editItem['sale_price']??0?>"></label></div>
 <div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الوحدة</th><th>المعامل إلى الوحدة الأساسية</th><th>سعر البيع للوحدة</th><th></th></tr></thead><tbody id="itemUnitRows"><?php $rows=$itemUnits?:[['unit_name'=>'','factor'=>1,'sale_price'=>0]];foreach($rows as$r):?><tr><td><select name="unit_names[]"><?php foreach($units as$u):?><option <?=$r['unit_name']===$u['unit_name']?'selected':''?>><?=htmlspecialchars($u['unit_name'])?></option><?php endforeach;?></select></td><td><input type="number" step="0.001" name="unit_factors[]" value="<?=$r['factor']?>"></td><td><input type="number" step="0.01" name="unit_prices[]" value="<?=$r['sale_price']?>"></td><td><button type="button" class="erp-icon-btn danger" onclick="this.closest('tr').remove()">×</button></td></tr><?php endforeach;?></tbody></table></div><div class="erp-actions"><button type="button" class="erp-btn erp-btn-secondary" onclick="addItemUnit()">+ وحدة للصنف</button><button type="submit" class="erp-btn erp-btn-primary"><i class="fas fa-save"></i> حفظ الصنف</button></div></form>
 <div class="erp-table-wrap" style="margin-top:16px"><table class="erp-table"><thead><tr><th>الكود</th><th>الصنف</th><th>المجموعة</th><th>الوحدة</th><th>الرصيد</th><th>الإجراءات</th></tr></thead><tbody><?php foreach($items as$i):?><tr><td><?=$i['item_code']?></td><td><?=$i['item_name']?></td><td><?=$i['group_code']?></td><td><?=$i['unit_code']?></td><td><?=getItemStock($pdo,$i['item_code'])?></td><td><a href="index.php?page=inventory&tab=setup&sub=items&item_edit=<?=$i['id']?>">تعديل</a> <a class="danger" href="index.php?page=inventory&tab=setup&sub=items&action=item_delete&id=<?=$i['id']?>" onclick="return confirm('حذف الصنف؟')">حذف</a></td></tr><?php endforeach;?></tbody></table></div>
<?php endif; ?>
</section>
<script>function addItemUnit(){const r=document.querySelector('#itemUnitRows tr').cloneNode(true);r.querySelector('[name="unit_factors[]"]').value=1;r.querySelector('[name="unit_prices[]"]').value=0;document.getElementById('itemUnitRows').appendChild(r)}</script>
<?php else: ?>
<div style="display:flex;justify-content:center;flex-wrap:wrap;gap:7px;margin-bottom:12px"><?php foreach(['opening_stock'=>'مخزون افتتاحي','stocktaking'=>'جرد مخزني','supply'=>'توريد','supply_return'=>'مردود توريد','adjustment'=>'تسوية كميات']as$k=>$v):?><a class="erp-btn <?=$sub==$k?'erp-btn-primary':'erp-btn-secondary'?>" href="index.php?page=inventory&tab=operations&sub=<?=$k?>"><?=$v?></a><?php endforeach;?></div>
<section class="erp-card"><form method="POST"><input type="hidden" name="save_stock" value="1"><input type="hidden" name="op_type" value="<?=$sub?>"><div class="erp-form-grid"><label>رقم الحركة<input name="doc_no" required value="STK-<?=date('ymdHis')?>"></label><label>التاريخ<input type="date" name="doc_date" value="<?=date('Y-m-d')?>"></label><label>المخزن<select name="wh_id"><?php foreach($warehouses as$w):?><option value="<?=$w['id']?>"><?=htmlspecialchars($w['wh_name'])?></option><?php endforeach;?></select></label><label style="grid-column:span 3">ملاحظات<input name="notes"></label></div>
<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الصنف</th><th>الوحدة</th><th>الكمية الكتابية</th><th>الكمية الفعلية</th><th>التكلفة</th></tr></thead><tbody id="stockRows"><tr><td><select name="item_code[]"><option value="">اختر الصنف</option><?php foreach($items as$i):?><option value="<?=$i['item_code']?>"><?=htmlspecialchars($i['item_name'])?></option><?php endforeach;?></select></td><td><select name="unit_name[]"><?php foreach($units as$u):?><option><?=htmlspecialchars($u['unit_name'])?></option><?php endforeach;?></select></td><td><input type="number" step="0.001" name="book_qty[]" value="0"></td><td><input type="number" step="0.001" name="qty[]" value="1"></td><td><input type="number" step="0.01" name="cost_price[]" value="0"></td></tr></tbody></table></div><div class="erp-actions"><button type="button" class="erp-btn erp-btn-secondary" onclick="addStockRow()">+ صنف</button><label class="erp-check"><input type="checkbox" name="post_now" checked> ترحيل آلي</label><button type="submit" class="erp-btn erp-btn-primary"><i class="fas fa-save"></i> حفظ الحركة</button></div></form>
<?php $st=$pdo->prepare("SELECT * FROM stock_headers WHERE op_type=? ORDER BY doc_date DESC,id DESC LIMIT 100");$st->execute([$sub]);$stockOps=$st->fetchAll(); ?>
<div style="margin-top:16px" class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الرقم</th><th>التاريخ</th><th>الحالة</th><th>الإجراءات</th></tr></thead><tbody><?php foreach($stockOps as$o):?><tr><td><?=$o['doc_no']?></td><td><?=$o['doc_date']?></td><td><?=$o['is_posted']?'مرحلة':'مسودة'?></td><td><?php if(!$o['is_posted']):?><a class="danger" href="index.php?page=inventory&tab=operations&sub=<?=$sub?>&action=delete&id=<?=$o['id']?>">حذف</a><?php else:?><a href="index.php?page=inventory&tab=operations&sub=<?=$sub?>&action=unpost&id=<?=$o['id']?>">إلغاء ترحيل</a><?php endif;?></td></tr><?php endforeach;?></tbody></table></div></section><script>function addStockRow(){const r=document.querySelector('#stockRows tr').cloneNode(true);r.querySelectorAll('input').forEach(i=>i.value=0);document.getElementById('stockRows').appendChild(r)}</script>
<?php endif; ?>
