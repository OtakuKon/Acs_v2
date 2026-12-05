<?php
$editingFactory = $editFactory ?: null;
?>
<?= $msg ?>
<div class="erp-page-head"><div><div class="erp-kicker">التطريز</div><h2><i class="fas fa-building"></i> معامل التطريز</h2></div></div>
<div class="erp-grid erp-grid-main">
<section class="erp-card">
<h3><?= $editingFactory ? 'تعديل معمل التطريز' : 'إضافة معمل جديد' ?></h3>
<form method="post" class="erp-form-grid">
<input type="hidden" name="save_factory" value="1">
<?php if($editingFactory): ?><input type="hidden" name="factory_id" value="<?= (int)$editingFactory['id'] ?>"><?php endif; ?>
<label>رقم المعمل<input name="factory_code" required value="<?= embEsc($editingFactory['factory_code'] ?? embAutoFactoryCode()) ?>" readonly></label>
<label>اسم المعمل<input name="factory_name" required value="<?= embEsc($editingFactory['factory_name'] ?? '') ?>"></label>
<div class="erp-help">سيُنشئ النظام تلقائياً حساباً ترحيلياً باسم المعمل تحت حساب «مستحقات معامل التطريز» ضمن الخصوم المتداولة.</div>
<label>الهاتف<input name="phone" value="<?= embEsc($editingFactory['phone'] ?? '') ?>"></label>
<label>ملاحظات<input name="notes" value="<?= embEsc($editingFactory['notes'] ?? '') ?>"></label>
<div class="erp-actions"><button class="erp-btn erp-btn-primary"><i class="fas fa-save"></i> <?= $editingFactory ? 'حفظ التعديل' : 'حفظ المعمل' ?></button><?php if($editingFactory): ?><a class="erp-btn erp-btn-secondary" href="index.php?page=embroidery&tab=factories">معمل جديد</a><?php endif; ?></div>
</form>
</section>
<section class="erp-card"><h3>سجل المعامل</h3><div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>رقم المعمل</th><th>اسم المعمل</th><th>حساب الالتزام</th><th>الهاتف</th><th>الحالة</th><th>الإجراءات</th></tr></thead><tbody>
<?php if(!$factories): ?><tr><td colspan="6">لا توجد معامل مسجلة.</td></tr><?php endif; ?>
<?php foreach($factories as $f): ?><tr><td><?= embEsc($f['factory_code']) ?></td><td><?= embEsc($f['factory_name']) ?></td><td><?= embEsc($f['account_code'] ?? 'غير مرتبط') ?></td><td><?= embEsc($f['phone'] ?? '') ?></td><td><?= (int)$f['is_active'] ? '<span class="erp-status posted">فعال</span>' : '<span class="erp-status draft">غير فعال</span>' ?></td><td><a href="index.php?page=embroidery&tab=factories&edit_factory=<?= (int)$f['id'] ?>">تعديل</a><?php if((int)$f['is_active']): ?> <a class="danger" href="index.php?page=embroidery&tab=factories&action=delete_factory&id=<?= (int)$f['id'] ?>" onclick="return confirm('إلغاء تفعيل هذا المعمل؟')">إلغاء التفعيل</a><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
</div>
