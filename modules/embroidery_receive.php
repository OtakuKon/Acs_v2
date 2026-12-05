<?php
/* شاشة استلام العمل المطرز */
$title = ($editReceipt ? 'تعديل' : 'إضافة') . ' استلام العمل المطرز';
?>
<h3><?= $title ?></h3>
<form method="post">
<input type="hidden" name="save_receive" value="1">
<input type="hidden" name="receipt_id" value="<?=$editReceipt['id']??0?>">
<div class="erp-form-grid">
<label>معمل التطريز<select name="factory_id" id="recFactory" required onchange="filterRecOrders()"><?php foreach($factories as$f): ?><option value="<?=$f['id']?>" <?=($editReceipt['factory_id']??($edit['factory_id']??0))==$f['id']?'selected':''?>><?=embEsc($f['factory_name'])?></option><?php endforeach; ?></select></label>
<label>العملية المرتبطة بالمعمل<select name="order_id" id="recOrder" required onchange="showRecRef(this.value);calcRecQty();"><?php foreach($orders as$o): if($o['is_posted']&&!$o['receipt_id']): ?><option value="<?=$o['id']?>" data-factory="<?=$o['factory_id']?>" <?=($editReceipt['order_id']??0)==$o['id']?'selected':''?>><?=embEsc($o['order_no'].' - '.$o['factory_name'].' - '.$o['raw_name'].' - المنصرف '.$o['raw_qty'])?></option><?php endif;endforeach; ?></select></label>
<div id="recRefInfo" style="grid-column:span 2;background:#f1f5f9;padding:8px;border-radius:8px;font-size:13px;color:#334155;margin-top:8px;"><b>الصنف المنصرف:</b> <span id="recRefItem">-</span> | <b>الكمية المنصرفة:</b> <span id="recRefQty">-</span></div>
<label>تاريخ الاستلام<input type="date" name="receipt_date" value="<?=embEsc($editReceipt['receipt_date']??date('Y-m-d'))?>" required></label>
<label>المخزن الوارد إليه القماش (يعود إليه الفارق)<select name="fabric_wh_id" required><?php foreach($warehouses as$w): ?><option value="<?=$w['id']?>" <?=($editReceipt['fabric_wh_id']??0)==$w['id']?'selected':''?>><?=embEsc($w['wh_name'])?></option><?php endforeach; ?></select></label>
<label>مخزن وارد النقشات<select name="pattern_wh_id" required><?php foreach($warehouses as$w): ?><option value="<?=$w['id']?>" <?=($editReceipt['pattern_wh_id']??0)==$w['id']?'selected':''?>><?=embEsc($w['wh_name'])?></option><?php endforeach; ?></select></label>
<label>اسم النقشة (يُحفظ كصنف إن جديد)<input id="recPatternName" name="pattern_name" list="recPatterns" value="<?=embEsc($editReceipt['pattern_name']??'')?>" placeholder="اكتب اسم النقشة أو اختر من القائمة" required><datalist id="recPatterns"><?php foreach($patterns as$p): ?><option value="<?=embEsc($p['item_name'])?>"><?php endforeach; ?></datalist></label>
<label>وحدة النقشة<select id="recPatternUnit" name="pattern_unit" required><?php foreach($units as$u): ?><option <?=($editReceipt['pattern_unit']??'')===$u['unit_name']?'selected':''?>><?=embEsc($u['unit_name'])?></option><?php endforeach; ?></select></label>
<label>سعر النقشة / وحدة<input type="number" step="0.01" min="0" name="pattern_price" value="<?=embEsc($editReceipt['pattern_price']??0)?>"></label>
<div style="grid-column:span 2;display:flex;gap:8px;margin-top:8px;">
<div style="flex:1"><label>إجمالي الكمية الواردة<input type="number" id="recTotalQty" name="total_qty" step="0.001" min="0" value="<?=embEsc($editReceipt['embroidered_qty']??0)?>"></label></div>
<div style="flex:1"><label>الكمية الواردة (مطرز)<input type="number" id="recEmbQty" name="embroidered_qty" step="0.001" min="0" value="<?=embEsc($editReceipt['embroidered_qty']??0)?>"></label></div>
<div style="flex:1"><label>الفارق غير المطرز (يعود للمخزن)<input type="number" id="recReturnQty" name="returned_qty" step="0.001" min="0" value="<?=embEsc($editReceipt['returned_qty']??0)?>"></label></div>
</div>
<label>كمية الصنف المطرز لمخزن النقشات<input type="number" step="0.001" min="0" name="pattern_qty" value="<?=embEsc($editReceipt['pattern_qty']??0)?>"></label>
<label style="grid-column:span 3">ملاحظات<textarea name="receipt_notes" rows="2"><?=embEsc($editReceipt['notes']??'')?></textarea></label>
</div>
<div class="erp-actions">
<label class="erp-check"><input type="checkbox" name="post_now" checked> ترحيل الاستلام وإنشاء القيد وحركات المخزون</label>
<button type="submit" class="erp-btn erp-btn-primary"><i class="fas fa-save"></i> حفظ الاستلام</button>
</div></form>
<script>
const recOrders=<?=json_encode(array_map(function($o){return ['id'=>$o['id'],'order_no'=>$o['order_no'],'factory_name'=>$o['factory_name'],'raw_name'=>$o['raw_name']??'','raw_qty'=>$o['raw_qty']??0,'factory_id'=>$o['factory_id'],'is_posted'=>$o['is_posted'],'receipt_id'=>$o['receipt_id']];},$orders),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>;
function filterRecOrders(){
const f=document.getElementById('recFactory').value; const sel=document.getElementById('recOrder');
const info=document.getElementById('recRefInfo'); const itemEl=document.getElementById('recRefItem'); const qtyEl=document.getElementById('recRefQty');
sel.innerHTML=''; let first=true;
recOrders.forEach(o=>{
if(!o.is_posted||o.receipt_id) return;
if(f&&o.factory_id!=f) return;
const op=document.createElement('option'); op.value=o.id;
op.textContent=o.order_no+' - '+o.factory_name+' - '+o.raw_name+' - المنصرف '+o.raw_qty;
if(first){sel.selectedIndex=0; first=false; showRecRef(o);}
sel.add(op);
});
info.style.display=sel.options.length?'block':'none';
}
function showRecRef(o){
document.getElementById('recRefItem').textContent=o.raw_name;
document.getElementById('recRefQty').textContent=o.raw_qty;
}
document.getElementById('recOrder').addEventListener('change',function(){
const o=recOrders.find(x=>String(x.id)===this.value);
if(o) showRecRef(o);
});
function calcRecQty(){
const emb=parseFloat(document.getElementById('recEmbQty').value)||0;
const ret=parseFloat(document.getElementById('recReturnQty').value)||0;
document.getElementById('recTotalQty').value=(emb+ret).toFixed(3);
}
document.addEventListener('DOMContentLoaded',()=>{filterRecOrders();calcRecQty();});
</script>