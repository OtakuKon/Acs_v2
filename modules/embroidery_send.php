<?php
/* شاشة استلام عمل تطريز */
$title = ($edit ? 'تعديل' : 'إضافة') . ' أمر إرسال القماش';
?>
<h3><?= $title ?></h3>
<form method="post">
<input type="hidden" name="save_send" value="1">
<input type="hidden" name="order_id" value="<?=$edit['id']??0?>">
<div class="erp-form-grid">
<label>رقم العملية<input value="<?=embEsc($edit['order_no']??'يولد تلقائيًا')?>" readonly></label>
<label>التاريخ<input type="date" name="order_date" value="<?=embEsc($edit['order_date']??date('Y-m-d'))?>" required></label>
<label>العملة<select name="currency_code"><?php foreach($currencies as$c): ?><option value="<?=embEsc($c['currency_code'])?>" <?=($edit['currency_code']??'YER')===$c['currency_code']?'selected':''?>><?=embEsc($c['currency_name'])?></option><?php endforeach; ?></select></label>
<label>معمل التطريز<select name="factory_id" required><?php foreach($factories as$f): ?><option value="<?=$f['id']?>" <?=($edit['factory_id']??0)==$f['id']?'selected':''?>><?=embEsc($f['factory_name'])?></option><?php endforeach; ?></select></label>
<label>المخزن المنصرف منه القماش<select name="issue_wh_id" onchange="filterEmbroideryWarehouse(this)" required><?php foreach($warehouses as$w): ?><option value="<?=$w['id']?>" <?=($edit['issue_wh_id']??0)==$w['id']?'selected':''?>><?=embEsc($w['wh_name'])?></option><?php endforeach; ?></select></label>
<label style="grid-column:span 3">ملاحظات<textarea name="notes" rows="2"><?=embEsc($edit['notes']??'')?></textarea></label>
</div>
<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الصنف</th><th>الوحدة</th><th>الكمية</th><th>السعر</th><th>الإجمالي</th><th></th></tr></thead><tbody id="sendLines">
<?php $rows=$editLines?:[['item_code'=>'','unit_name'=>'','qty'=>1,'price'=>0]]; foreach($rows as$r): ?>
<tr>
<td><select name="line_item_code[]"><option value="">اختر الصنف</option><?php foreach($items as$it): ?><option value="<?=embEsc($it['item_code'])?>" <?=($r['item_code']??'')===$it['item_code']?'selected':''?>><?=embEsc($it['item_code'].' - '.$it['item_name'])?></option><?php endforeach; ?></select></td>
<td><select name="line_unit[]" class="line-unit"><?php if(!empty($r['item_code'])){foreach($unitMap[$r['item_code']]??[] as$u): ?><option value="<?=embEsc($u['name'])?>" <?=($r['unit_name']??'')===$u['name']?'selected':''?>><?=embEsc($u['name'])?></option><?php endforeach; }else{foreach($units as$u): ?><option><?=embEsc($u['unit_name'])?></option><?php endforeach; } ?></select></td>
<td><input type="number" name="line_qty[]" value="<?=embEsc($r['qty']??1)?>"></td>
<td><input type="number" name="line_price[]" value="<?=embEsc($r['price']??0)?>"></td>
<td class="line-total">0.00</td>
<td><button type="button" class="erp-icon-btn danger" onclick="this.closest('tr').remove();calcSendTotal()">×</button></td>
</tr>
<?php endforeach; ?></tbody></table></div>
<div class="erp-actions">
<button type="button" class="erp-btn erp-btn-secondary" onclick="addSendLine()"><i class="fas fa-plus"></i> إضافة سطر</button>
<label class="erp-check"><input type="checkbox" name="post_now" checked> ترحيل الأمر وإنشاء القيد وحركة المخزون</label>
<button type="submit" class="erp-btn erp-btn-primary"><i class="fas fa-save"></i> حفظ الأمر</button>
</div></form>
<script>
function filterEmbroideryWarehouse(select){const u=new URL(window.location.href);u.searchParams.set('wh_id',select.value);window.location.href=u.toString()}
const sendUnitMap=<?=json_encode($unitMap,JSON_UNESCAPED_UNICODE)?>;
function addSendLine(){
const t=document.getElementById('sendLines'); const r=t.insertRow();
r.innerHTML=`<td><select name="line_item_code[]"><option value="">اختر الصنف</option><?php foreach($items as$it): ?><option value="<?=embEsc($it['item_code'])?>"><?=embEsc($it['item_code'].' - '.$it['item_name'])?></option><?php endforeach; ?></select></td>
<td><select name="line_unit[]" class="line-unit"><?php foreach($units as$u): ?><option><?=embEsc($u['unit_name'])?></option><?php endforeach; ?></select></td>
<td><input type="number" name="line_qty[]" value="1"></td>
<td><input type="number" name="line_price[]" value="0"></td>
<td class="line-total">0.00</td>
<td><button type="button" class="erp-icon-btn danger" onclick="this.closest('tr').remove();calcSendTotal()">×</button></td>`;
}
function calcSendLine(input){
const row=input.closest('tr'); const qty=parseFloat(row.querySelector('input[name="line_qty[]"]').value)||0;
const price=parseFloat(row.querySelector('input[name="line_price[]"]').value)||0;
row.querySelector('.line-total').textContent=(qty*price).toFixed(3);
calcSendTotal();
}
function calcSendTotal(){let t=0;document.querySelectorAll('.line-total').forEach(el=>t+=parseFloat(el.textContent)||0);}
document.addEventListener('DOMContentLoaded',()=>{
document.querySelectorAll('select[name="line_item_code[]"]').forEach(sel=>{sel.addEventListener('change',function(){
const row=this.closest('tr'); const unitSel=row.querySelector('.line-unit'); const code=this.value;
const old=unitSel.value; unitSel.innerHTML=''; const opts=sendUnitMap[code]||[]; if(!opts.length){unitSel.innerHTML=''; document.querySelectorAll('.line-unit option').forEach(o=>unitSel.add(new Option(o.text,o.value)));}else{opts.forEach(u=>unitSel.add(new Option(u.name,u.name)));}
if([...unitSel.options].some(o=>o.value===old))unitSel.value=old; else if(unitSel.options.length)unitSel.selectedIndex=0;
calcSendLine(row);
});});
calcSendTotal();
});
</script>
