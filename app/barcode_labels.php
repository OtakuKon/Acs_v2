<?php
$barcodeItems=array_map(static fn($item)=>[
    'id'=>(int)$item['id'],
    'code'=>(string)$item['item_code'],
    'name'=>(string)$item['item_name'],
    'unit'=>(string)$item['unit_code'],
    'price'=>(float)$item['sale_price'],
],$items);
$barcodeBranchId=(int)($_SESSION['branch_id']??1);
$barcodeBranchName=(string)($branch['branch_name']??'');
?>
<section class="erp-card no-print">
 <h3>توليد وطباعة ملصقات EAN-13</h3>
 <p style="color:#94a3b8;font-size:12px">اختر الأصناف والكميات، ثم اضبط مقاس الملصق بما يناسب الطابعة الحرارية. يمكن اختيار الطابعة من نافذة الطباعة في المتصفح.</p>
 <div class="erp-form-grid" style="grid-template-columns:repeat(6,minmax(0,1fr))">
  <label style="grid-column:span 2">بحث بالاسم أو الكود<input id="barcodeSearch" type="search" placeholder="اكتب جزءاً من اسم الصنف أو كوده"></label>
  <label>مقاس جاهز<select id="barcodePreset"><option value="40x30">40 × 30 مم</option><option value="50x30">50 × 30 مم</option><option value="50x40">50 × 40 مم</option><option value="60x40">60 × 40 مم</option><option value="30x20">30 × 20 مم</option><option value="custom">مقاس مخصص</option></select></label>
  <label>العرض (مم)<input id="barcodeWidth" type="number" min="20" max="120" value="40"></label>
  <label>الطول (مم)<input id="barcodeHeight" type="number" min="15" max="100" value="30"></label>
  <label>الفاصل بين الملصقات (مم)<input id="barcodeGap" type="number" min="0" max="10" step="0.5" value="0"></label>
 </div>
 <div style="display:flex;gap:16px;flex-wrap:wrap;margin:10px 0;color:#cbd5e1;font-size:12px">
  <label><input type="checkbox" id="showBarcodeName" checked> اسم الصنف</label>
  <label><input type="checkbox" id="showBarcodePrice" checked> السعر</label>
  <label><input type="checkbox" id="showBarcodeUnit" checked> الوحدة</label>
  <label><input type="checkbox" id="showBarcodeBranch" checked> اسم الفرع</label>
 </div>
 <div class="erp-table-wrap" style="max-height:420px;overflow:auto">
  <table class="erp-table"><thead><tr><th>اختيار</th><th>الكود</th><th>اسم الصنف</th><th>الوحدة</th><th>السعر</th><th>عدد الملصقات</th></tr></thead>
   <tbody id="barcodeItemRows"><?php foreach($barcodeItems as $item):?><tr data-search="<?=htmlspecialchars(mb_strtolower($item['code'].' '.$item['name'],'UTF-8'),ENT_QUOTES,'UTF-8')?>">
    <td><input type="checkbox" class="barcode-select"></td><td><?=htmlspecialchars($item['code'])?></td><td><?=htmlspecialchars($item['name'])?></td><td><?=htmlspecialchars($item['unit'])?></td><td><?=number_format($item['price'],2)?></td><td><input class="barcode-qty" type="number" min="1" step="1" value="1" disabled style="width:80px"></td>
   </tr><?php endforeach;?></tbody>
  </table>
 </div>
 <div class="erp-actions"><button class="erp-btn erp-btn-secondary" type="button" id="barcodePreview"><i class="fas fa-eye"></i> معاينة الملصقات</button><button class="erp-btn erp-btn-primary" type="button" id="barcodePrint"><i class="fas fa-print"></i> طباعة الباركودات</button></div>
</section>
<section id="barcodePreviewArea" aria-live="polite"></section>
<script type="application/json" id="barcodeItemsData"><?=json_encode($barcodeItems,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?></script>
<script>
(()=>{
 const products=JSON.parse(document.getElementById('barcodeItemsData').textContent);
 const branchId=<?=json_encode($barcodeBranchId)?>, branchName=<?=json_encode($barcodeBranchName,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;
 const parity=['LLLLLL','LLGLGG','LLGGLG','LLGGGL','LGLLGG','LGGLLG','LGGGLL','LGLGLG','LGLGGL','LGGLGL'];
 const left=['0001101','0011001','0010011','0111101','0100011','0110001','0101111','0111011','0110111','0001011'];
 const right=['1110010','1100110','1101100','1000010','1011100','1001110','1010000','1000100','1001000','1110100'];
 function eanFor(id){const payload='20'+String(branchId%100).padStart(2,'0')+String(id%100000000).padStart(8,'0');let sum=0;for(let i=0;i<12;i++)sum+=Number(payload[i])*(i%2?3:1);return payload+((10-sum%10)%10)}
 function svgFor(code){let bits='101';const mode=parity[Number(code[0])];for(let i=1;i<=6;i++)bits+=(mode[i-1]==='L'?left:right)[Number(code[i])];bits+='01010';for(let i=7;i<13;i++)bits+=right[Number(code[i])];bits+='101';let bars='';let x=10;for(const bit of bits){if(bit==='1')bars+=`<rect x="${x}" y="0" width="1" height="48"/>`;x++}return `<svg class="ean-svg" viewBox="0 0 115 62" role="img" aria-label="${code}"><g fill="#000">${bars}</g><text x="57.5" y="60" text-anchor="middle" font-size="9" font-family="Arial">${code}</text></svg>`}
 const preview=document.getElementById('barcodePreviewArea');
 function makeLabels(){const width=Number(document.getElementById('barcodeWidth').value),height=Number(document.getElementById('barcodeHeight').value),gap=Number(document.getElementById('barcodeGap').value);if(width<20||width>120||height<15||height>100||gap<0||gap>10){alert('تحقق من مقاس الملصق: العرض 20–120 مم والطول 15–100 مم.');return false}const selected=[];document.querySelectorAll('#barcodeItemRows tr').forEach((row,index)=>{const check=row.querySelector('.barcode-select'),qty=Math.floor(Number(row.querySelector('.barcode-qty').value));if(check.checked&&qty>0)selected.push({product:products[index],qty})});if(!selected.length){alert('اختر صنفاً واحداً على الأقل وحدد عدد الملصقات.');return false}preview.replaceChildren();preview.style.setProperty('--label-width',width+'mm');preview.style.setProperty('--label-height',height+'mm');preview.style.setProperty('--label-gap',gap+'mm');for(const entry of selected){for(let n=0;n<entry.qty;n++){const p=entry.product,label=document.createElement('article');label.className='barcode-label';let info='';if(document.getElementById('showBarcodeName').checked)info+=`<div class="barcode-name"></div>`;if(document.getElementById('showBarcodePrice').checked)info+=`<div class="barcode-price"></div>`;if(document.getElementById('showBarcodeUnit').checked)info+=`<div class="barcode-unit"></div>`;if(document.getElementById('showBarcodeBranch').checked)info+=`<div class="barcode-branch"></div>`;label.innerHTML=`${info}<div class="barcode-symbol">${svgFor(eanFor(p.id))}</div>`;const name=label.querySelector('.barcode-name');if(name)name.textContent=p.name;const price=label.querySelector('.barcode-price');if(price)price.textContent=Number(p.price).toFixed(2);const unit=label.querySelector('.barcode-unit');if(unit)unit.textContent=p.unit;const branch=label.querySelector('.barcode-branch');if(branch)branch.textContent=branchName;preview.appendChild(label)}}return true}
 document.getElementById('barcodeSearch').addEventListener('input',event=>{const q=event.target.value.trim().toLocaleLowerCase();document.querySelectorAll('#barcodeItemRows tr').forEach(row=>row.hidden=!row.dataset.search.includes(q))});
 document.querySelectorAll('.barcode-select').forEach(check=>check.addEventListener('change',()=>{const qty=check.closest('tr').querySelector('.barcode-qty');qty.disabled=!check.checked;if(check.checked&&!Number(qty.value))qty.value=1}));
 document.getElementById('barcodePreset').addEventListener('change',event=>{if(event.target.value==='custom')return;const [w,h]=event.target.value.split('x');document.getElementById('barcodeWidth').value=w;document.getElementById('barcodeHeight').value=h});
 document.getElementById('barcodePreview').addEventListener('click',()=>{if(makeLabels())preview.scrollIntoView({behavior:'smooth',block:'start'})});
 document.getElementById('barcodePrint').addEventListener('click',()=>{if(!makeLabels())return;let pageStyle=document.getElementById('barcodePageStyle');if(!pageStyle){pageStyle=document.createElement('style');pageStyle.id='barcodePageStyle';document.head.appendChild(pageStyle)}pageStyle.textContent=`@media print{@page{size:${document.getElementById('barcodeWidth').value}mm ${document.getElementById('barcodeHeight').value}mm;margin:0}}`;document.body.classList.add('barcode-print-mode');window.print();setTimeout(()=>document.body.classList.remove('barcode-print-mode'),1000)});
 const printStyle=document.createElement('style');printStyle.textContent=`#barcodePreviewArea{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px}.barcode-label{box-sizing:border-box;width:var(--label-width,40mm);height:var(--label-height,30mm);padding:1.2mm;overflow:hidden;display:flex;flex-direction:column;align-items:center;justify-content:space-around;text-align:center;background:#fff;color:#000;border:1px dashed #64748b;font-family:Arial,Tahoma,sans-serif}.barcode-label>div:not(.barcode-symbol){font-size:8pt;line-height:1.1;max-width:100%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.barcode-label .barcode-name{font-weight:bold}.barcode-symbol{width:100%;max-height:70%;display:flex;justify-content:center}.ean-svg{display:block;width:100%;height:auto;max-height:100%;shape-rendering:crispEdges}@media print{@page{size:var(--label-width,40mm) var(--label-height,30mm);margin:0}body.barcode-print-mode *{visibility:hidden!important}body.barcode-print-mode #barcodePreviewArea,body.barcode-print-mode #barcodePreviewArea *{visibility:visible!important}body.barcode-print-mode #barcodePreviewArea{position:absolute!important;inset:0 auto auto 0!important;display:block!important;margin:0!important;padding:0!important}body.barcode-print-mode .barcode-label{width:var(--label-width)!important;height:var(--label-height)!important;margin:0 0 var(--label-gap,0mm)!important;border:0!important;break-after:page;page-break-after:always}body.barcode-print-mode .barcode-label:last-child{break-after:auto;page-break-after:auto}body.barcode-print-mode .erp-print-header,body.barcode-print-mode .erp-print-footer{display:none!important}}`;
 document.head.appendChild(printStyle);
})();
</script>
