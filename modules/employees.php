<?php
$sub = $_GET['sub'] ?? 'employees';
$message = '';
$editPosition = null;
$editEmployee = null;
if (!function_exists('employeeIsValidDate')) {
    function employeeIsValidDate(string $date): bool {
        $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        return $parsed instanceof DateTimeImmutable && $parsed->format('Y-m-d')===$date;
    }
}
if (!function_exists('employeeNextAccountCode')) {
    function employeeNextAccountCode(PDO $pdo,string $parentCode): string {
        $start=strlen($parentCode)+1;
        $stmt=$pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING(account_code,?) AS UNSIGNED)),0)+1 FROM accounts WHERE parent_code=? AND account_code LIKE ? AND account_code REGEXP '^[0-9]+$'");
        $stmt->execute([$start,$parentCode,$parentCode.'%']);
        return $parentCode.str_pad((string)(int)$stmt->fetchColumn(),4,'0',STR_PAD_LEFT);
    }
}
if (!function_exists('employeeRecordPayrollEvent')) {
    function employeeRecordPayrollEvent(PDO $pdo, int $employeeId, string $eventType, ?string $oldStart, ?string $newStart, ?string $oldStop, ?string $newStop): int {
        $pdo->prepare('INSERT INTO employee_payroll_events(employee_id,event_type,old_start_date,new_start_date,old_stop_date,new_stop_date,created_by) VALUES(?,?,?,?,?,?,?)')
            ->execute([$employeeId, $eventType, $oldStart, $newStart, $oldStop, $newStop, (int)($_SESSION['user_id'] ?? 0) ?: null]);
        return (int)$pdo->lastInsertId();
    }
}
if (!function_exists('employeeCreatePayrollAccrual')) {
    function employeeCreateAutoJournalForDate(PDO $pdo,string $type,string $reference,string $date,string $description,array $lines): int {
        $periodStmt=$pdo->prepare('SELECT id,is_closed FROM fiscal_periods WHERE start_date<=? AND end_date>=? ORDER BY id DESC LIMIT 1');
        $periodStmt->execute([$date,$date]);$period=$periodStmt->fetch();
        if(!$period)throw new Exception('لا توجد سنة مالية تغطي تاريخ القيد '.$date.'.');
        if((int)$period['is_closed'])throw new Exception('الفترة المالية مغلقة؛ لا يمكن إنشاء قيد الخصم.');
        $oldPeriod=$_SESSION['period_id']??null;$_SESSION['period_id']=(int)$period['id'];
        try{return (int)createAutoJournal($pdo,$type,$reference,$date,$description,$lines);}
        finally{if($oldPeriod===null)unset($_SESSION['period_id']);else $_SESSION['period_id']=$oldPeriod;}
    }
    function employeeCreateDeductionJournal(PDO $pdo,array $employee,string $kind,int $recordId,string $date,float $amount): int {
        if($amount<=0)return 0;
        if(!employeeIsValidDate($date))throw new Exception('تاريخ الخصم غير صالح.');
        $currency=(string)($employee['salary_currency_code']??'YER');
        $rateStmt=$pdo->prepare('SELECT exchange_rate FROM currencies WHERE currency_code=?');$rateStmt->execute([$currency]);$rate=(float)$rateStmt->fetchColumn();
        if($rate<=0)throw new Exception('سعر صرف عملة الراتب غير صالح.');
        $payable=(string)($employee['salary_payable_account']??'');$expense=(string)($employee['salary_expense_account']??'5401');
        if($payable===$expense)throw new Exception('حساب الرواتب المستحقة يجب أن يختلف عن حساب مصروف الرواتب.');
        $accountCheck=$pdo->prepare('SELECT account_type,is_transactional,account_role,parent_code FROM accounts WHERE account_code=?');
        $accountCheck->execute([$payable]);$payableRow=$accountCheck->fetch();
        $accountCheck->execute([$expense]);$expenseRow=$accountCheck->fetch();
        if(!$payableRow||(int)$payableRow['is_transactional']!==1||$payableRow['account_type']!=='خصوم'||$payableRow['account_role']!=='employee_payable'||$payableRow['parent_code']!=='22204'||!$expenseRow||(int)$expenseRow['is_transactional']!==1||$expenseRow['account_type']!=='مصروفات')throw new Exception('حسابات خصم الراتب غير صالحة؛ راجع حسابي الرواتب المحددين للموظف.');
        $description=($kind==='absence'?'خصم غياب':'خصم إجازة بدون راتب').' - '.$employee['full_name'].' · '.$date;
        $reference=($kind==='absence'?'ABS-':'LEV-').$recordId;
        $journalId=employeeCreateAutoJournalForDate($pdo,'journal',$reference,$date,$description,[
            ['account'=>$payable,'currency'=>$currency,'rate'=>$rate,'debit'=>$amount,'credit'=>0,'notes'=>$description],
            ['account'=>$expense,'currency'=>$currency,'rate'=>$rate,'debit'=>0,'credit'=>$amount,'notes'=>$description]
        ]);
        $pdo->prepare('UPDATE journal_details SET employee_id=? WHERE header_id=?')->execute([(int)$employee['id'],$journalId]);
        return $journalId;
    }
    function employeeAssertPayrollJournalOpen(PDO $pdo,string $date): void {
        $periodStmt=$pdo->prepare('SELECT id,is_closed FROM fiscal_periods WHERE start_date<=? AND end_date>=? ORDER BY id DESC LIMIT 1');
        $periodStmt->execute([$date,$date]);$period=$periodStmt->fetch();
        if(!$period)throw new Exception('لا توجد سنة مالية تغطي تاريخ القيد '.$date.'.');
        if((int)$period['is_closed'])throw new Exception('الفترة المالية مغلقة؛ لا يمكن تعديل حالة قيد الراتب.');
        $oldPeriod=$_SESSION['period_id']??null;$_SESSION['period_id']=(int)$period['id'];
        try{erpAssertAccountingDateOpen($pdo,$date);}finally{if($oldPeriod===null)unset($_SESSION['period_id']);else $_SESSION['period_id']=$oldPeriod;}
    }
    function employeeCreatePayrollAccrual(PDO $pdo, array $employee, string $throughDate): array {
        $eventId = (int)($employee['payroll_event_id'] ?? 0);
        if ($eventId < 1 || empty($employee['payroll_start_date'])) throw new Exception('لا يوجد بدء احتساب راتب نشط مرتبط بدورة استحقاق.');
        $cutoff = $throughDate;
        if (!empty($employee['payroll_stop_date']) && $employee['payroll_stop_date'] < $cutoff) $cutoff = $employee['payroll_stop_date'];
        if ($cutoff < $employee['payroll_start_date']) return [];
        $currency = (string)($employee['salary_currency_code'] ?? 'YER');
        $currencyStmt = $pdo->prepare('SELECT exchange_rate FROM currencies WHERE currency_code=?');
        $currencyStmt->execute([$currency]);
        $rate = (float)$currencyStmt->fetchColumn();
        if ($rate <= 0) throw new Exception('سعر صرف عملة راتب الموظف غير صالح.');
        $expenseAccount = (string)($employee['salary_expense_account'] ?? '5401');
        $payableAccount = (string)($employee['salary_payable_account'] ?? '');
        if($expenseAccount===$payableAccount)throw new Exception('يجب اختيار حساب مصروف مختلف عن حساب الرواتب المستحقة.');
        foreach ([$expenseAccount,$payableAccount] as $accountCode) {
            $accountStmt = $pdo->prepare('SELECT account_code,account_type,account_role,parent_code FROM accounts WHERE account_code=? AND is_transactional=1');
            $accountStmt->execute([$accountCode]);
            $accountRow=$accountStmt->fetch();
            if (!$accountRow) throw new Exception('حساب راتب الموظف غير موجود أو غير ترحيلي: '.$accountCode);
            $expectedType=$accountCode===$expenseAccount?'مصروفات':'خصوم';
            if($accountRow['account_type']!==$expectedType)throw new Exception('نوع الحساب المحدد لا يناسب استحقاق الراتب: '.$accountCode);
            if($accountCode===$payableAccount&&($accountRow['account_role']!=='employee_payable'||$accountRow['parent_code']!=='22204'))throw new Exception('حساب الرواتب المستحقة يجب أن يكون الحساب المساعد الخاص بالموظف.');
        }
        $postedThroughStmt = $pdo->prepare('SELECT MAX(a.covered_through) FROM employee_payroll_accruals a JOIN journal_headers h ON h.id=a.journal_id AND h.is_posted=1 WHERE a.employee_id=? AND a.payroll_event_id=? AND a.month_start=?');
        $processedStmt = $pdo->prepare('SELECT a.*,h.is_posted,h.voucher_date FROM employee_payroll_accruals a JOIN journal_headers h ON h.id=a.journal_id WHERE a.employee_id=? AND a.payroll_event_id=? AND a.month_start=? AND a.covered_through=? ORDER BY a.id DESC LIMIT 1');
        $accrualInsert = $pdo->prepare('INSERT INTO employee_payroll_accruals(employee_id,payroll_event_id,month_start,covered_through,amount,journal_id) VALUES(?,?,?,?,?,?)');
        $eventStmt = $pdo->prepare('SELECT new_start_date FROM employee_payroll_events WHERE id=? AND employee_id=?');
        $eventStmt->execute([$eventId,(int)$employee['id']]);
        $eventStart = $eventStmt->fetchColumn();
        if (!$eventStart) $eventStart = $employee['payroll_start_date'];
        $monthCursor = new DateTimeImmutable(substr(max($eventStart,$employee['payroll_start_date']),0,7).'-01');
        $cutoffDate = new DateTimeImmutable($cutoff);
        $created = [];
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) $pdo->beginTransaction();
        try {
            while ($monthCursor <= $cutoffDate) {
                $monthStart = $monthCursor->format('Y-m-01');
                $monthEnd = $monthCursor->modify('last day of this month')->format('Y-m-d');
                $monthDays = (int)$monthCursor->format('t');
                $coveredTo = min($monthEnd,$cutoff);
                $postedThroughStmt->execute([(int)$employee['id'],$eventId,$monthStart]);
                $lastPosted = $postedThroughStmt->fetchColumn();
                $coveredFrom = max($monthStart,substr(max($eventStart,$employee['payroll_start_date']),0,10));
                if ($lastPosted) $coveredFrom = max($coveredFrom,(new DateTimeImmutable($lastPosted))->modify('+1 day')->format('Y-m-d'));
                if ($coveredFrom <= $coveredTo) {
                    $processedStmt->execute([(int)$employee['id'],$eventId,$monthStart,$coveredTo]);
                    $existing = $processedStmt->fetch();
                    if ($existing && !(int)$existing['is_posted']) {
                        employeeAssertPayrollJournalOpen($pdo,$existing['voucher_date']);
                        $pdo->prepare('UPDATE journal_headers SET is_posted=1 WHERE id=?')->execute([(int)$existing['journal_id']]);
                        $created[] = ['journal_id'=>(int)$existing['journal_id'],'amount'=>(float)$existing['amount'],'month'=>$monthStart,'reposted'=>true];
                        $postedThroughStmt->execute([(int)$employee['id'],$eventId,$monthStart]);
                        $lastPosted = $postedThroughStmt->fetchColumn();
                        $coveredFrom = max($coveredFrom,(new DateTimeImmutable($lastPosted))->modify('+1 day')->format('Y-m-d'));
                    }
                    if ($coveredFrom <= $coveredTo) {
                        $days = (new DateTimeImmutable($coveredFrom))->diff(new DateTimeImmutable($coveredTo))->days + 1;
                        $amount = round(((float)$employee['base_salary'] / $monthDays) * $days,2);
                        if ($amount > 0) {
                            $periodStmt = $pdo->prepare('SELECT id,is_closed FROM fiscal_periods WHERE start_date<=? AND end_date>=? ORDER BY id DESC LIMIT 1');
                            $periodStmt->execute([$coveredTo,$coveredTo]);
                            $period = $periodStmt->fetch();
                            if (!$period) throw new Exception('لا توجد سنة مالية تغطي تاريخ استحقاق '.$coveredTo.'.');
                            if ((int)$period['is_closed']) throw new Exception('سنة الاستحقاق '.$coveredTo.' مغلقة؛ لا يمكن إنشاء قيد راتب فيها.');
                            $oldPeriod = $_SESSION['period_id'] ?? null;
                            $_SESSION['period_id'] = (int)$period['id'];
                            $reference = 'PAY-'.$eventId.'-'.str_replace('-','',$monthStart).'-'.str_replace('-','',$coveredTo);
                            $description = 'استحقاق راتب '.$employee['full_name'].' عن '.date('Y-m',strtotime($monthStart)).' حتى '.$coveredTo;
                            try {
                                $journalId = (int)createAutoJournal($pdo,'journal',$reference,$coveredTo,$description,[
                                    ['account'=>$expenseAccount,'currency'=>$currency,'rate'=>$rate,'debit'=>$amount,'credit'=>0,'notes'=>$description],
                                    ['account'=>$payableAccount,'currency'=>$currency,'rate'=>$rate,'debit'=>0,'credit'=>$amount,'notes'=>$description]
                                ]);
                            } finally {
                                if ($oldPeriod === null) unset($_SESSION['period_id']); else $_SESSION['period_id'] = $oldPeriod;
                            }
                            $pdo->prepare('UPDATE journal_details SET employee_id=? WHERE header_id=?')->execute([(int)$employee['id'],$journalId]);
                            $accrualInsert->execute([(int)$employee['id'],$eventId,$monthStart,$coveredTo,$amount,$journalId]);
                            $created[] = ['journal_id'=>$journalId,'amount'=>$amount,'month'=>$monthStart,'reposted'=>false];
                        }
                    }
                }
                $monthCursor = $monthCursor->modify('first day of next month');
            }
            if ($ownsTransaction) $pdo->commit();
        } catch (Throwable $error) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        return $created;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['edit_payroll_dates'])) {
            if (empty($perms['can_edit'])) throw new Exception('ليس لديك صلاحية تعديل تواريخ احتساب الراتب.');
            $employeeId = (int)($_POST['employee_id'] ?? 0);
            $startDate = trim($_POST['payroll_start_date'] ?? '');
            $stopDate = trim($_POST['payroll_stop_date'] ?? '');
            $stmt = $pdo->prepare('SELECT * FROM employees WHERE id=?');
            $stmt->execute([$employeeId]);
            $employee = $stmt->fetch();
            if (!$employee || empty($employee['payroll_start_date'])) throw new Exception('لا يوجد بدء احتساب راتب محفوظ لهذا الموظف.');
            if (!employeeIsValidDate($startDate) || $startDate < $employee['hire_date']) throw new Exception('تاريخ بدء الراتب مطلوب ولا يجوز أن يسبق تاريخ الالتحاق.');
            if ((int)$employee['is_active'] === 0 && $stopDate === '') throw new Exception('تاريخ الإيقاف مطلوب للموظف الموقوف.');
            if ($stopDate !== '' && (!employeeIsValidDate($stopDate) || $stopDate < $startDate || $stopDate > date('Y-m-d'))) throw new Exception('تاريخ آخر يوم عمل يجب أن يقع بين تاريخ بدء الراتب واليوم.');
            $postedCheck = $pdo->prepare('SELECT COUNT(*) FROM employee_payroll_accruals a JOIN journal_headers h ON h.id=a.journal_id AND h.is_posted=1 WHERE a.employee_id=? AND a.payroll_event_id=?');
            $postedCheck->execute([$employeeId,(int)$employee['payroll_event_id']]);
            if ((int)$postedCheck->fetchColumn() > 0) throw new Exception('ألغِ ترحيل قيود الاستحقاق المرتبطة بدورة الموظف أولاً قبل تعديل التواريخ.');
            $newActive = (int)$employee['is_active'] === 1 && $stopDate !== '' ? 0 : (int)$employee['is_active'];
            $pdo->beginTransaction();
            $eventId=employeeRecordPayrollEvent($pdo,$employeeId,'date_edit',$employee['payroll_start_date'],$startDate,$employee['payroll_stop_date'],$stopDate!==''?$stopDate:null);
            $pdo->prepare('UPDATE employees SET payroll_start_date=?,payroll_stop_date=?,payroll_event_id=?,is_active=? WHERE id=?')->execute([$startDate,$stopDate!==''?$stopDate:null,$eventId,$newActive,$employeeId]);
            $employee['payroll_start_date']=$startDate;$employee['payroll_stop_date']=$stopDate!==''?$stopDate:null;$employee['payroll_event_id']=$eventId;
            $accrueUntil=$employee['payroll_stop_date']?:date('Y-m-d');
            $newAccruals=employeeCreatePayrollAccrual($pdo,$employee,$accrueUntil);
            $pdo->commit();
            $message = '<div class="erp-alert erp-alert-success">تم تعديل التواريخ وإنشاء '.count($newAccruals).' قيد استحقاق جديد.</div>';
            $sub = 'payroll';
        } elseif (isset($_POST['start_payroll'])) {
            if (empty($perms['can_edit'])) throw new Exception('ليس لديك صلاحية بدء احتساب الرواتب.');
            $employeeId = (int)($_POST['employee_id'] ?? 0);
            $startDate = trim($_POST['payroll_start_date'] ?? '');
            if ($employeeId < 1 || $startDate === '') throw new Exception('حدد الموظف وتاريخ بدء احتساب الراتب.');
            $hireCheck = $pdo->prepare('SELECT * FROM employees WHERE id=? AND is_active=1 AND payroll_start_date IS NULL AND payroll_stop_date IS NULL');
            $hireCheck->execute([$employeeId]);
            $employee = $hireCheck->fetch();
            if (!$employee) throw new Exception('الموظف غير نشط أو سبق بدء احتساب راتبه.');
            if (!employeeIsValidDate($startDate) || $startDate < $employee['hire_date']) throw new Exception('تاريخ بدء الراتب لا يجوز أن يسبق تاريخ الالتحاق.');
            $pdo->beginTransaction();
            $startUpdate=$pdo->prepare('UPDATE employees SET payroll_start_date=? WHERE id=? AND is_active=1 AND payroll_start_date IS NULL AND payroll_stop_date IS NULL');
            $startUpdate->execute([$startDate, $employeeId]);
            if ($startUpdate->rowCount() !== 1) throw new Exception('لا يمكن بدء الاحتساب: الموظف غير نشط أو سبق بدء احتساب راتبه.');
            $eventId=employeeRecordPayrollEvent($pdo,$employeeId,'start',null,$startDate,null,null);
            $pdo->prepare('UPDATE employees SET payroll_event_id=? WHERE id=?')->execute([$eventId,$employeeId]);
            $employee['payroll_start_date']=$startDate;$employee['payroll_event_id']=$eventId;
            $newAccruals=employeeCreatePayrollAccrual($pdo,$employee,date('Y-m-d'));
            $pdo->commit();
            $message = '<div class="erp-alert erp-alert-success">تم بدء احتساب الراتب وإنشاء '.count($newAccruals).' قيد استحقاق تلقائي للفترة المستحقة.</div>';
            $sub = 'payroll';
        } elseif (isset($_POST['stop_payroll'])) {
            if (empty($perms['can_edit'])) throw new Exception('ليس لديك صلاحية إيقاف احتساب الرواتب.');
            $employeeId = (int)($_POST['employee_id'] ?? 0);
            $stopDate = trim($_POST['payroll_stop_date'] ?? '');
            $stmt = $pdo->prepare('SELECT * FROM employees WHERE id=? AND is_active=1');
            $stmt->execute([$employeeId]);
            $employee = $stmt->fetch();
            if (!$employee || empty($employee['payroll_start_date']) || !empty($employee['payroll_stop_date'])) throw new Exception('الموظف ليس لديه احتساب راتب نشط.');
            if (!employeeIsValidDate($stopDate) || $stopDate < $employee['payroll_start_date'] || $stopDate > date('Y-m-d')) throw new Exception('تاريخ آخر يوم عمل يجب أن يقع بين تاريخ بدء الاحتساب واليوم.');
            $overAccrued=$pdo->prepare('SELECT COUNT(*) FROM employee_payroll_accruals a JOIN journal_headers h ON h.id=a.journal_id AND h.is_posted=1 WHERE a.employee_id=? AND a.payroll_event_id=? AND a.covered_through>?');
            $overAccrued->execute([$employeeId,(int)$employee['payroll_event_id'],$stopDate]);
            if((int)$overAccrued->fetchColumn()>0)throw new Exception('يوجد قيد استحقاق يغطي أياماً بعد تاريخ الإيقاف. ألغِ ترحيل القيد المتأثر ثم أعد الإيقاف ليُعاد حسابه حتى آخر يوم عمل.');
            $pdo->beginTransaction();
            $newAccruals=employeeCreatePayrollAccrual($pdo,$employee,$stopDate);
            $pdo->prepare('UPDATE employees SET payroll_stop_date=?,is_active=0 WHERE id=?')->execute([$stopDate, $employeeId]);
            employeeRecordPayrollEvent($pdo, $employeeId, 'stop', $employee['payroll_start_date'], $employee['payroll_start_date'], null, $stopDate);
            $pdo->commit();
            $message = '<div class="erp-alert erp-alert-success">تم إيقاف الموظف وإنشاء '.count($newAccruals).' قيد استحقاق حتى آخر يوم عمل.</div>';
            $sub = 'payroll';
        } elseif (isset($_POST['cancel_payroll_stop'])) {
            if (empty($perms['can_edit'])) throw new Exception('ليس لديك صلاحية إلغاء إيقاف الراتب.');
            $employeeId = (int)($_POST['employee_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT payroll_start_date,payroll_stop_date,is_active FROM employees WHERE id=?');
            $stmt->execute([$employeeId]);
            $employee = $stmt->fetch();
            if (!$employee || (int)$employee['is_active'] === 1 || empty($employee['payroll_start_date']) || empty($employee['payroll_stop_date'])) throw new Exception('لا يوجد إيقاف راتب سابق لهذا الموظف لإلغائه.');
            $resumeDate = trim($_POST['resume_date'] ?? '');
            if (!employeeIsValidDate($resumeDate) || $resumeDate <= $employee['payroll_stop_date'] || $resumeDate > date('Y-m-d')) throw new Exception('تاريخ إعادة البدء يجب أن يكون بعد آخر يوم عمل السابق وحتى اليوم.');
            $pdo->beginTransaction();
            $eventId=employeeRecordPayrollEvent($pdo,$employeeId,'resume',$employee['payroll_start_date'],$resumeDate,$employee['payroll_stop_date'],null);
            $pdo->prepare('UPDATE employees SET payroll_start_date=?,payroll_stop_date=NULL,payroll_event_id=?,is_active=1 WHERE id=?')->execute([$resumeDate,$eventId,$employeeId]);
            $employee['payroll_start_date']=$resumeDate;$employee['payroll_stop_date']=null;$employee['payroll_event_id']=$eventId;
            $newAccruals=employeeCreatePayrollAccrual($pdo,$employee,date('Y-m-d'));
            $pdo->commit();
            $message = '<div class="erp-alert erp-alert-success">تم إلغاء الإيقاف وإعادة بدء الراتب من '.$resumeDate.'، وإنشاء '.count($newAccruals).' قيد استحقاق جديد مع حفظ تاريخ الإيقاف السابق.</div>';
            $sub = 'payroll';
        } elseif (isset($_POST['update_payroll_accruals'])) {
            if (empty($perms['can_post'])) throw new Exception('ليس لديك صلاحية إنشاء قيود الاستحقاق.');
            $employeeId=(int)($_POST['employee_id']??0);
            $employeeStmt=$pdo->prepare('SELECT * FROM employees WHERE id=? AND payroll_start_date IS NOT NULL AND payroll_event_id IS NOT NULL');$employeeStmt->execute([$employeeId]);$row=$employeeStmt->fetch();
            if(!$row)throw new Exception('حدد موظفًا لديه دورة احتساب راتب.');
            $through=!empty($row['payroll_stop_date'])?$row['payroll_stop_date']:date('Y-m-d');
            $created=employeeCreatePayrollAccrual($pdo,$row,$through);
            $message='<div class="erp-alert erp-alert-success">تم تحديث استحقاق الموظف المحدد فقط. عدد القيود التي أُنشئت أو أعيد ترحيلها: '.count($created).'.</div>';
            $sub='payroll';
        } elseif (isset($_POST['unpost_payroll_accrual'])) {
            if (empty($perms['can_unpost'])) throw new Exception('ليس لديك صلاحية إلغاء ترحيل قيد.');
            $accrualId=(int)($_POST['accrual_id']??0);
            $stmt=$pdo->prepare('SELECT a.journal_id,h.voucher_date,h.is_posted FROM employee_payroll_accruals a JOIN journal_headers h ON h.id=a.journal_id WHERE a.id=?');
            $stmt->execute([$accrualId]);$accrual=$stmt->fetch();
            if(!$accrual||!(int)$accrual['is_posted'])throw new Exception('قيد الاستحقاق غير موجود أو سبق إلغاء ترحيله.');
            employeeAssertPayrollJournalOpen($pdo,$accrual['voucher_date']);
            $pdo->prepare('UPDATE journal_headers SET is_posted=0 WHERE id=?')->execute([(int)$accrual['journal_id']]);
            $message='<div class="erp-alert erp-alert-success">تم إلغاء ترحيل قيد استحقاق الراتب. يمكنك الآن تعديل تاريخ الدورة أو إعادة تحديث الاستحقاق.</div>';
            $sub='payroll';
        } elseif (isset($_POST['unpost_employee_operations'])) {
            if(empty($perms['can_unpost']))throw new Exception('ليس لديك صلاحية إلغاء ترحيل القيود.');
            $employeeId=(int)($_POST['employee_id']??0);
            $stmt=$pdo->prepare("SELECT DISTINCT h.id,h.voucher_date FROM journal_headers h JOIN journal_details d ON d.header_id=h.id WHERE d.employee_id=? AND h.is_posted=1 AND (h.reference_no LIKE 'PAY-%' OR h.reference_no LIKE 'ABS-%' OR h.reference_no LIKE 'LEV-%') ORDER BY h.voucher_date,h.id");
            $stmt->execute([$employeeId]);$journals=$stmt->fetchAll();
            if(!$journals)throw new Exception('لا توجد قيود مرحّلة لهذا الموظف لإلغاء ترحيلها.');
            $pdo->beginTransaction();
            foreach($journals as$journal){employeeAssertPayrollJournalOpen($pdo,$journal['voucher_date']);$pdo->prepare('UPDATE journal_headers SET is_posted=0 WHERE id=?')->execute([(int)$journal['id']]);}
            $pdo->commit();
            $message='<div class="erp-alert erp-alert-success">تم إلغاء ترحيل '.count($journals).' قيد/قيود مرتبطة بالموظف المحدد فقط.</div>';
            $sub='payroll';
        } elseif (isset($_POST['unpost_employee_deduction'])) {
            if(empty($perms['can_unpost']))throw new Exception('ليس لديك صلاحية إلغاء ترحيل الخصم.');
            $kind=$_POST['deduction_kind']??'';$recordId=(int)($_POST['record_id']??0);
            if(!in_array($kind,['absence','leave'],true))throw new Exception('نوع حركة الخصم غير صحيح.');
            $table=$kind==='absence'?'employee_absences':'employee_leaves';
            $stmt=$pdo->prepare("SELECT r.journal_id,h.voucher_date,h.is_posted FROM {$table} r LEFT JOIN journal_headers h ON h.id=r.journal_id WHERE r.id=?");
            $stmt->execute([$recordId]);$deduction=$stmt->fetch();
            if(!$deduction||empty($deduction['journal_id'])||!(int)$deduction['is_posted'])throw new Exception('لا يوجد قيد خصم مرحّل مرتبط بهذه الحركة.');
            employeeAssertPayrollJournalOpen($pdo,$deduction['voucher_date']);
            $pdo->prepare('UPDATE journal_headers SET is_posted=0 WHERE id=?')->execute([(int)$deduction['journal_id']]);
            $message='<div class="erp-alert erp-alert-success">تم إلغاء ترحيل قيد الخصم دون تحديث حركات الموظفين الأخرى.</div>';
            $sub=$kind==='absence'?'absence':'leaves';
        } elseif (isset($_POST['save_absence'])) {
            $absenceId=(int)($_POST['absence_id']??0);
            if ($absenceId>0 ? empty($perms['can_edit']) : empty($perms['can_add'])) throw new Exception($absenceId>0?'ليس لديك صلاحية تعديل سجل الغياب.':'ليس لديك صلاحية تسجيل الغياب.');
            $oldAbsence=null;
            if($absenceId>0){$oldStmt=$pdo->prepare('SELECT a.*,h.is_posted,h.voucher_date FROM employee_absences a LEFT JOIN journal_headers h ON h.id=a.journal_id WHERE a.id=?');$oldStmt->execute([$absenceId]);$oldAbsence=$oldStmt->fetch();if(!$oldAbsence)throw new Exception('سجل الغياب المطلوب غير موجود.');if(!empty($oldAbsence['is_posted']))throw new Exception('ألغِ ترحيل قيد الخصم قبل تعديل سجل الغياب.');}
            $employeeId = (int)($_POST['employee_id'] ?? 0);
            $date = trim($_POST['absence_date'] ?? '');
            $type = $_POST['absence_type'] ?? '';
            $duration = $_POST['duration_type'] ?? '';
            $hours = isset($_POST['absence_hours']) && $_POST['absence_hours'] !== '' ? (float)$_POST['absence_hours'] : null;
            if ($employeeId < 1 || !employeeIsValidDate($date) || $date>date('Y-m-d') || !in_array($type, ['excused','unexcused'], true) || !in_array($duration, ['hours','half_day','day'], true)) throw new Exception('أكمل بيانات الموظف والتاريخ ونوع الغياب ومدته، ولا تسجل غيابًا بتاريخ مستقبلي.');
            $startTime=trim($_POST['start_time']??'');$endTime=trim($_POST['end_time']??'');
            if(($startTime==='')!==($endTime===''))throw new Exception('أدخل وقت البداية والنهاية معًا أو اتركهما فارغين واكتب عدد الساعات.');
            if($duration!=='hours'&&($startTime!==''||$endTime!==''))throw new Exception('أوقات البداية والنهاية تستخدم عند تسجيل الغياب بالساعات فقط.');
            if($duration==='hours'&&$startTime!==''&&$endTime!==''){$startMinutes=(int)substr($startTime,0,2)*60+(int)substr($startTime,3,2);$endMinutes=(int)substr($endTime,0,2)*60+(int)substr($endTime,3,2);if($endMinutes<=$startMinutes)throw new Exception('وقت النهاية يجب أن يكون بعد وقت البداية في اليوم نفسه.');$hours=($endMinutes-$startMinutes)/60;}
            if ($duration === 'hours' && ($hours === null || $hours <= 0 || $hours > 8)) throw new Exception('أدخل مدة غياب لا تتجاوز 8 ساعات؛ أو حدد وقت البداية والنهاية.');
            $employeeCheck = $pdo->prepare('SELECT * FROM employees WHERE id=?');
            $employeeCheck->execute([$employeeId]);
            $employee=$employeeCheck->fetch();
            if (!$employee) throw new Exception('الموظف المحدد غير موجود.');
            if(empty($employee['payroll_start_date'])||$date<$employee['payroll_start_date']||(!empty($employee['payroll_stop_date'])&&$date>$employee['payroll_stop_date']))throw new Exception('تاريخ الغياب يجب أن يقع ضمن فترة احتساب راتب الموظف.');
            $deductionDays=$duration==='day'?1.0:($duration==='half_day'?0.5:($hours/8));
            $deduction=round(((float)$employee['base_salary']/30)*$deductionDays,2);
            $pdo->beginTransaction();
            if($oldAbsence){$pdo->prepare('UPDATE employee_absences SET employee_id=?,absence_date=?,absence_type=?,duration_type=?,hours=?,start_time=?,end_time=?,notes=?,deduction_amount=? WHERE id=?')->execute([$employeeId,$date,$type,$duration,$duration==='hours'?$hours:null,$startTime?:null,$endTime?:null,trim($_POST['absence_notes']??''),$deduction,$absenceId]);}
            else{$pdo->prepare('INSERT INTO employee_absences(employee_id,absence_date,absence_type,duration_type,hours,start_time,end_time,notes,deduction_amount) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$employeeId,$date,$type,$duration,$duration==='hours'?$hours:null,$startTime?:null,$endTime?:null,trim($_POST['absence_notes']??''),$deduction]);$absenceId=(int)$pdo->lastInsertId();}
            if($deduction>0){$journalId=employeeCreateDeductionJournal($pdo,$employee,'absence',$absenceId,$date,$deduction);$pdo->prepare('UPDATE employee_absences SET journal_id=? WHERE id=?')->execute([$journalId,$absenceId]);}
            elseif($oldAbsence&&!empty($oldAbsence['journal_id'])){$pdo->prepare('DELETE FROM journal_headers WHERE id=? AND is_posted=0')->execute([(int)$oldAbsence['journal_id']]);$pdo->prepare('UPDATE employee_absences SET journal_id=NULL WHERE id=?')->execute([$absenceId]);}
            $pdo->commit();
            $message = $oldAbsence?'<div class="erp-alert erp-alert-success">تم تعديل سجل الغياب وإعادة احتساب الخصم والقيد المرتبط به.</div>':($deduction>0?'<div class="erp-alert erp-alert-success">تم تسجيل الغياب وإنشاء قيد خصم بقيمة '.number_format($deduction,2).' '.$employee['salary_currency_code'].'.</div>':'<div class="erp-alert erp-alert-success">تم تسجيل الغياب دون خصم لأن المبلغ المحسوب صفر.</div>');
            $sub = 'absence';
        } elseif (isset($_POST['save_leave'])) {
            $leaveId=(int)($_POST['leave_id']??0);
            if ($leaveId>0 ? empty($perms['can_edit']) : empty($perms['can_add'])) throw new Exception($leaveId>0?'ليس لديك صلاحية تعديل سجل الإجازة.':'ليس لديك صلاحية تسجيل الإجازات.');
            $oldLeave=null;
            if($leaveId>0){$oldStmt=$pdo->prepare('SELECT l.*,h.is_posted,h.voucher_date FROM employee_leaves l LEFT JOIN journal_headers h ON h.id=l.journal_id WHERE l.id=?');$oldStmt->execute([$leaveId]);$oldLeave=$oldStmt->fetch();if(!$oldLeave)throw new Exception('سجل الإجازة المطلوب غير موجود.');if(!empty($oldLeave['is_posted']))throw new Exception('ألغِ ترحيل قيد الخصم قبل تعديل سجل الإجازة.');}
            $employeeId = (int)($_POST['employee_id'] ?? 0);
            $type = $_POST['leave_type'] ?? '';
            $startDate = trim($_POST['start_date'] ?? '');
            $endDate = trim($_POST['end_date'] ?? '');
            if ($employeeId < 1 || !in_array($type, ['paid','unpaid'], true) || !employeeIsValidDate($startDate) || !employeeIsValidDate($endDate) || $endDate < $startDate || $endDate>date('Y-m-d')) throw new Exception('أكمل بيانات الموظف ونوع الإجازة، ويجب أن تكون الفترة صحيحة ومنتهية.');
            $employeeCheck = $pdo->prepare('SELECT * FROM employees WHERE id=?');
            $employeeCheck->execute([$employeeId]);
            $employee=$employeeCheck->fetch();
            if (!$employee) throw new Exception('الموظف المحدد غير موجود.');
            if(empty($employee['payroll_start_date'])||$startDate<$employee['payroll_start_date']||(!empty($employee['payroll_stop_date'])&&$endDate>$employee['payroll_stop_date']))throw new Exception('فترة الإجازة يجب أن تقع ضمن فترة احتساب راتب الموظف.');
            $overlap = $pdo->prepare('SELECT COUNT(*) FROM employee_leaves WHERE employee_id=? AND start_date<=? AND end_date>=? AND id<>?');
            $overlap->execute([$employeeId, $endDate, $startDate,$leaveId]);
            if ((int)$overlap->fetchColumn() > 0) throw new Exception('تتداخل هذه الفترة مع إجازة مسجلة للموظف.');
            $dayCount = (new DateTimeImmutable($startDate))->diff(new DateTimeImmutable($endDate))->days + 1;
            $deduction=$type==='unpaid'?round(((float)$employee['base_salary']/30)*$dayCount,2):0.0;
            $pdo->beginTransaction();
            if($oldLeave){$pdo->prepare('UPDATE employee_leaves SET employee_id=?,leave_type=?,start_date=?,end_date=?,day_count=?,notes=?,deduction_amount=? WHERE id=?')->execute([$employeeId,$type,$startDate,$endDate,$dayCount,trim($_POST['leave_notes']??''),$deduction,$leaveId]);}
            else{$pdo->prepare('INSERT INTO employee_leaves(employee_id,leave_type,start_date,end_date,day_count,notes,deduction_amount) VALUES(?,?,?,?,?,?,?)')->execute([$employeeId,$type,$startDate,$endDate,$dayCount,trim($_POST['leave_notes']??''),$deduction]);$leaveId=(int)$pdo->lastInsertId();}
            if($deduction>0){$journalId=employeeCreateDeductionJournal($pdo,$employee,'leave',$leaveId,$endDate,$deduction);$pdo->prepare('UPDATE employee_leaves SET journal_id=? WHERE id=?')->execute([$journalId,$leaveId]);}
            elseif($oldLeave&&!empty($oldLeave['journal_id'])){$pdo->prepare('DELETE FROM journal_headers WHERE id=? AND is_posted=0')->execute([(int)$oldLeave['journal_id']]);$pdo->prepare('UPDATE employee_leaves SET journal_id=NULL WHERE id=?')->execute([$leaveId]);}
            $pdo->commit();
            $message = $oldLeave?'<div class="erp-alert erp-alert-success">تم تعديل سجل الإجازة وإعادة احتساب الخصم والقيد المرتبط به.</div>':($deduction>0?'<div class="erp-alert erp-alert-success">تم تسجيل الإجازة بدون راتب وإنشاء قيد خصم بقيمة '.number_format($deduction,2).' '.$employee['salary_currency_code'].'.</div>':'<div class="erp-alert erp-alert-success">تم تسجيل الإجازة براتب دون قيد خصم.</div>');
            $sub = 'leaves';
        } elseif (isset($_POST['save_position'])) {
            $id = (int)($_POST['position_id'] ?? 0);
            $name = trim($_POST['position_name'] ?? '');
            if ($name === '') throw new Exception('اسم المسمى الوظيفي مطلوب.');
            if ($id > 0) {
                if (empty($perms['can_edit'])) throw new Exception('ليس لديك صلاحية تعديل البيانات.');
                $stmt = $pdo->prepare('UPDATE employee_positions SET position_name=? WHERE id=?');
                $stmt->execute([$name, $id]);
            } else {
                if (empty($perms['can_add'])) throw new Exception('ليس لديك صلاحية إضافة البيانات.');
                $stmt = $pdo->prepare('INSERT INTO employee_positions(position_name) VALUES(?)');
                $stmt->execute([$name]);
            }
            $message = '<div class="erp-alert erp-alert-success">تم حفظ المسمى الوظيفي.</div>';
            $sub = 'positions';
        } elseif (isset($_POST['toggle_position'])) {
            if (empty($perms['can_edit'])) throw new Exception('ليس لديك صلاحية تعديل البيانات.');
            $stmt = $pdo->prepare('UPDATE employee_positions SET is_active=1-is_active WHERE id=?');
            $stmt->execute([(int)$_POST['position_id']]);
            $message = '<div class="erp-alert erp-alert-success">تم تحديث حالة المسمى.</div>';
            $sub = 'positions';
        } elseif (isset($_POST['save_employee'])) {
            $id = (int)($_POST['employee_id'] ?? 0);
            $employeeNo = trim($_POST['employee_no'] ?? '');
            $fullName = trim($_POST['full_name'] ?? '');
            $positionId = (int)($_POST['job_title_id'] ?? 0);
            $hireDate = trim($_POST['hire_date'] ?? '');
            $salary = (float)($_POST['base_salary'] ?? 0);
            $currency = trim($_POST['salary_currency_code'] ?? 'YER');
            if ($employeeNo === '' || $fullName === '' || $hireDate === '' || $positionId < 1) throw new Exception('الرقم الوظيفي والاسم والمسمى الوظيفي وتاريخ الالتحاق حقول مطلوبة.');
            if ($salary < 0) throw new Exception('الراتب الأساسي لا يمكن أن يكون سالباً.');
            if ($positionId > 0) {
                $positionCheck = $pdo->prepare('SELECT id FROM employee_positions WHERE id=? AND is_active=1');
                $positionCheck->execute([$positionId]);
                if (!$positionCheck->fetchColumn()) throw new Exception('المسمى الوظيفي المحدد غير نشط أو غير موجود.');
            }
            $currencyCheck = $pdo->prepare('SELECT currency_code FROM currencies WHERE currency_code=?');
            $currencyCheck->execute([$currency]);
            if (!$currencyCheck->fetchColumn()) throw new Exception('العملة المحددة غير موجودة في تهيئة العملات.');
            $salaryExpenseAccount=trim($_POST['salary_expense_account']??'5401');
            $salaryPayableAccount='';$existingEmployeeAccounts=null;
            if($id>0){$employeeAccountsStmt=$pdo->prepare('SELECT account_code,salary_payable_account FROM employees WHERE id=?');$employeeAccountsStmt->execute([$id]);$existingEmployeeAccounts=$employeeAccountsStmt->fetch();if(!$existingEmployeeAccounts)throw new Exception('الموظف المطلوب غير موجود.');$salaryPayableAccount=(string)$existingEmployeeAccounts['salary_payable_account'];}
            $accountCheck=$pdo->prepare('SELECT account_type,is_transactional,account_role,parent_code FROM accounts WHERE account_code=?');
            $accountCheck->execute([$salaryExpenseAccount]);$expenseRow=$accountCheck->fetch();
            if(!$expenseRow||(int)$expenseRow['is_transactional']!==1||$expenseRow['account_type']!=='مصروفات')throw new Exception('اختر حساب مصروف ترحيلي من نوع مصروفات.');
            if($id>0){$accountCheck->execute([$salaryPayableAccount]);$payableRow=$accountCheck->fetch();if(!$payableRow||(int)$payableRow['is_transactional']!==1||$payableRow['account_type']!=='خصوم'||$payableRow['account_role']!=='employee_payable'||$payableRow['parent_code']!=='22204')throw new Exception('حساب الرواتب المستحقة المساعد للموظف غير صحيح.');}

            if ($id > 0) {
                if (empty($perms['can_edit'])) throw new Exception('ليس لديك صلاحية تعديل البيانات.');
                $pdo->prepare('UPDATE employees SET employee_no=?,full_name=?,job_title_id=?,hire_date=?,base_salary=?,salary_currency_code=?,salary_expense_account=?,phone=?,address=?,notes=? WHERE id=?')
                    ->execute([$employeeNo, $fullName, $positionId ?: null, $hireDate, $salary, $currency, $salaryExpenseAccount, trim($_POST['phone'] ?? ''), trim($_POST['address'] ?? ''), trim($_POST['notes'] ?? ''), $id]);
                $pdo->prepare("UPDATE accounts SET account_name=? WHERE account_code=?")->execute(['سلف وعهد / '.$fullName,$existingEmployeeAccounts['account_code']]);
                $pdo->prepare("UPDATE accounts SET account_name=? WHERE account_code=?")->execute(['موظف / '.$fullName,$salaryPayableAccount]);
                $message = '<div class="erp-alert erp-alert-success">تم تحديث بيانات الموظف مع الإبقاء على حسابي السلف والرواتب المستحقة.</div>';
            } else {
                if (empty($perms['can_add'])) throw new Exception('ليس لديك صلاحية إضافة البيانات.');
                $pdo->beginTransaction();
                $accountCode=employeeNextAccountCode($pdo,'12203');
                $salaryPayableAccount=employeeNextAccountCode($pdo,'22204');
                $payableParent=$pdo->prepare("SELECT account_code,account_type,is_transactional FROM accounts WHERE account_code='22204'");$payableParent->execute();$parentRow=$payableParent->fetch();
                if(!$parentRow||$parentRow['account_type']!=='خصوم')throw new Exception('مجموعة حسابات الرواتب المستحقة للموظفين غير مهيأة في الدليل.');
                $pdo->prepare("INSERT INTO accounts(account_code,account_name,account_type,account_role,parent_code,is_transactional) VALUES(?,?,'أصول','employee_subledger','12203',1)")
                    ->execute([$accountCode, 'سلف وعهد / '.$fullName]);
                $pdo->prepare("UPDATE accounts SET is_transactional=0 WHERE account_code='22204'")->execute();
                $pdo->prepare("INSERT INTO accounts(account_code,account_name,account_type,account_role,parent_code,is_transactional) VALUES(?,?,'خصوم','employee_payable','22204',1)")->execute([$salaryPayableAccount,'موظف / '.$fullName]);
                $pdo->prepare('INSERT INTO employees(employee_no,full_name,job_title_id,hire_date,base_salary,salary_currency_code,salary_expense_account,salary_payable_account,phone,address,notes,account_code) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$employeeNo, $fullName, $positionId ?: null, $hireDate, $salary, $currency, $salaryExpenseAccount, $salaryPayableAccount, trim($_POST['phone'] ?? ''), trim($_POST['address'] ?? ''), trim($_POST['notes'] ?? ''), $accountCode]);
                $pdo->commit();
                $message = '<div class="erp-alert erp-alert-success">تمت إضافة الموظف وإنشاء حساب السلف والعهد '.$accountCode.' وحساب الراتب المستحق '.$salaryPayableAccount.'.</div>';
            }
            $sub = 'employees';
        } elseif (isset($_POST['toggle_employee'])) {
            if (empty($perms['can_edit'])) throw new Exception('ليس لديك صلاحية تعديل البيانات.');
            $employeeId = (int)$_POST['employee_id'];
            $stmt = $pdo->prepare('SELECT is_active,payroll_start_date,payroll_stop_date FROM employees WHERE id=?');
            $stmt->execute([$employeeId]);
            $employee = $stmt->fetch();
            if (!$employee) throw new Exception('الموظف غير موجود.');
            if (!(int)$employee['is_active'] && !empty($employee['payroll_stop_date'])) throw new Exception('تم إيقاف هذا الموظف نهائياً في دورة الراتب، ولا يمكن إعادة تفعيله.');
            if ((int)$employee['is_active'] && !empty($employee['payroll_start_date']) && empty($employee['payroll_stop_date'])) throw new Exception('أوقف احتساب راتب الموظف من شاشة بدء / إيقاف الراتب أولاً.');
            $pdo->prepare('UPDATE employees SET is_active=1-is_active WHERE id=?')->execute([$employeeId]);
            $message = '<div class="erp-alert erp-alert-success">تم تحديث حالة الموظف.</div>';
            $sub = 'employees';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = '<div class="erp-alert erp-alert-error">تعذر حفظ البيانات: '.htmlspecialchars($e->getMessage()).'</div>';
    }
}

if (isset($_GET['edit_position'])) {
    $stmt = $pdo->prepare('SELECT * FROM employee_positions WHERE id=?');
    $stmt->execute([(int)$_GET['edit_position']]);
    $editPosition = $stmt->fetch() ?: null;
    $sub = 'positions';
}
if (isset($_GET['edit_employee'])) {
    $stmt = $pdo->prepare('SELECT e.*,pa.account_name salary_payable_account_name FROM employees e LEFT JOIN accounts pa ON pa.account_code=e.salary_payable_account WHERE e.id=?');
    $stmt->execute([(int)$_GET['edit_employee']]);
    $editEmployee = $stmt->fetch() ?: null;
    $sub = 'employees';
}
$editAbsence=null;$editLeave=null;
if(isset($_GET['edit_absence'])){$stmt=$pdo->prepare('SELECT * FROM employee_absences WHERE id=?');$stmt->execute([(int)$_GET['edit_absence']]);$editAbsence=$stmt->fetch()?:null;if($editAbsence)$sub='absence';}
if(isset($_GET['edit_leave'])){$stmt=$pdo->prepare('SELECT * FROM employee_leaves WHERE id=?');$stmt->execute([(int)$_GET['edit_leave']]);$editLeave=$stmt->fetch()?:null;if($editLeave)$sub='leaves';}
$positions = $pdo->query('SELECT * FROM employee_positions ORDER BY is_active DESC,position_name')->fetchAll();
$activePositions = array_values(array_filter($positions, static fn($position) => (int)$position['is_active'] === 1));
$currencies = $pdo->query('SELECT currency_code,currency_name FROM currencies ORDER BY is_local DESC,currency_code')->fetchAll();
$payrollAccounts = $pdo->query("SELECT account_code,account_name,account_type FROM accounts WHERE is_transactional=1 AND account_type IN ('مصروفات','خصوم') ORDER BY account_type,account_code")->fetchAll();
$employees = $pdo->query('SELECT e.*,p.position_name,pa.account_name salary_payable_account_name FROM employees e LEFT JOIN employee_positions p ON p.id=e.job_title_id LEFT JOIN accounts pa ON pa.account_code=e.salary_payable_account ORDER BY e.is_active DESC,e.full_name')->fetchAll();
$payrollSearch=trim($_GET['payroll_search']??'');$payrollLike='%'.$payrollSearch.'%';
$payrollEventStmt=$pdo->prepare('SELECT v.*,e.employee_no,e.full_name FROM employee_payroll_events v JOIN employees e ON e.id=v.employee_id WHERE (?=\'\' OR e.employee_no LIKE ? OR e.full_name LIKE ?) ORDER BY v.id DESC LIMIT 300');$payrollEventStmt->execute([$payrollSearch,$payrollLike,$payrollLike]);$payrollEvents=$payrollEventStmt->fetchAll();
$payrollAccrualStmt=$pdo->prepare('SELECT a.*,e.employee_no,e.full_name,e.salary_currency_code,h.voucher_no,h.voucher_date,h.is_posted FROM employee_payroll_accruals a JOIN employees e ON e.id=a.employee_id JOIN journal_headers h ON h.id=a.journal_id WHERE (?=\'\' OR e.employee_no LIKE ? OR e.full_name LIKE ?) ORDER BY a.covered_through DESC,a.id DESC LIMIT 500');$payrollAccrualStmt->execute([$payrollSearch,$payrollLike,$payrollLike]);$payrollAccruals=$payrollAccrualStmt->fetchAll();
$absenceSearch=trim($_GET['absence_search']??'');$absenceLike='%'.$absenceSearch.'%';$absenceStmt=$pdo->prepare("SELECT a.*,e.employee_no,e.full_name,e.salary_currency_code,h.is_posted deduction_posted FROM employee_absences a JOIN employees e ON e.id=a.employee_id LEFT JOIN journal_headers h ON h.id=a.journal_id WHERE (?='' OR e.employee_no LIKE ? OR e.full_name LIKE ? OR a.absence_date LIKE ? OR a.notes LIKE ?) ORDER BY a.absence_date DESC,a.id DESC LIMIT 300");$absenceStmt->execute([$absenceSearch,$absenceLike,$absenceLike,$absenceLike,$absenceLike]);$absenceRows=$absenceStmt->fetchAll();
$leaveSearch=trim($_GET['leave_search']??'');$leaveLike='%'.$leaveSearch.'%';$leaveStmt=$pdo->prepare("SELECT l.*,e.employee_no,e.full_name,e.salary_currency_code,h.is_posted deduction_posted FROM employee_leaves l JOIN employees e ON e.id=l.employee_id LEFT JOIN journal_headers h ON h.id=l.journal_id WHERE (?='' OR e.employee_no LIKE ? OR e.full_name LIKE ? OR l.start_date LIKE ? OR l.end_date LIKE ? OR l.notes LIKE ?) ORDER BY l.start_date DESC,l.id DESC LIMIT 300");$leaveStmt->execute([$leaveSearch,$leaveLike,$leaveLike,$leaveLike,$leaveLike,$leaveLike]);$leaveRows=$leaveStmt->fetchAll();
$accrualGroups=[];foreach($payrollAccruals as$accrual)$accrualGroups[(int)$accrual['employee_id']]['rows'][]=$accrual;
$payrollEventGroups=[];foreach($payrollEvents as$payrollEvent)$payrollEventGroups[(int)$payrollEvent['employee_id']]['rows'][]=$payrollEvent;
$startEligible = array_values(array_filter($employees, static fn($employee) => (int)$employee['is_active'] === 1 && empty($employee['payroll_start_date']) && empty($employee['payroll_stop_date'])));
$stopEligible = array_values(array_filter($employees, static fn($employee) => (int)$employee['is_active'] === 1 && !empty($employee['payroll_start_date']) && empty($employee['payroll_stop_date'])));
?>
<div class="erp-page-head"><div><span class="erp-kicker">شؤون الموظفين · المرحلة الأولى</span><h2>إدارة الموظفين</h2></div></div>
<?=$message?>
<div class="no-print" style="display:flex;gap:8px;margin-bottom:12px">
 <a class="erp-btn <?=$sub==='employees'?'erp-btn-primary':'erp-btn-secondary'?>" href="index.php?page=employees&sub=employees"><i class="fas fa-users"></i> بيانات الموظفين</a>
 <a class="erp-btn <?=$sub==='positions'?'erp-btn-primary':'erp-btn-secondary'?>" href="index.php?page=employees&sub=positions"><i class="fas fa-id-badge"></i> المسميات الوظيفية</a>
 <a class="erp-btn <?=$sub==='payroll'?'erp-btn-primary':'erp-btn-secondary'?>" href="index.php?page=employees&sub=payroll"><i class="fas fa-play-circle"></i> بدء / إيقاف الراتب</a>
 <a class="erp-btn <?=$sub==='absence'?'erp-btn-primary':'erp-btn-secondary'?>" href="index.php?page=employees&sub=absence"><i class="fas fa-user-clock"></i> الغياب</a>
 <a class="erp-btn <?=$sub==='leaves'?'erp-btn-primary':'erp-btn-secondary'?>" href="index.php?page=employees&sub=leaves"><i class="fas fa-calendar-check"></i> الإجازات</a>
</div>
<?php if($sub==='positions'): ?>
<div class="erp-grid erp-grid-main"><section class="erp-card">
 <h3><?=$editPosition?'تعديل المسمى الوظيفي':'إضافة مسمى وظيفي'?></h3>
 <form method="POST" class="erp-form-grid"><input type="hidden" name="save_position" value="1"><input type="hidden" name="position_id" value="<?=$editPosition['id']??0?>">
  <label style="grid-column:span 4">اسم المسمى الوظيفي<input name="position_name" required value="<?=htmlspecialchars($editPosition['position_name']??'')?>" placeholder="مثال: محاسب، خياط، أمين مخزن"></label>
  <div class="erp-actions" style="grid-column:span 2"><button class="erp-btn erp-btn-primary"><i class="fas fa-save"></i> حفظ</button><?php if($editPosition):?><a class="erp-btn erp-btn-secondary" href="index.php?page=employees&sub=positions">إلغاء</a><?php endif;?></div>
 </form>
 <div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>المسمى الوظيفي</th><th>الحالة</th><th>إجراءات</th></tr></thead><tbody>
 <?php foreach($positions as $position): ?><tr><td><?=htmlspecialchars($position['position_name'])?></td><td><?=$position['is_active']?'نشط':'موقوف'?></td><td><a href="index.php?page=employees&sub=positions&edit_position=<?=$position['id']?>">تعديل</a><form method="POST" style="display:inline"><input type="hidden" name="toggle_position" value="1"><input type="hidden" name="position_id" value="<?=$position['id']?>"><button class="erp-icon-btn" title="تغيير الحالة"><?=$position['is_active']?'إيقاف':'تفعيل'?></button></form></td></tr><?php endforeach;?>
 <?php if(!$positions): ?><tr><td colspan="3">لا توجد مسميات وظيفية حتى الآن.</td></tr><?php endif; ?>
 </tbody></table></div>
</section><aside class="erp-card"><h3>ملاحظة</h3><p class="erp-report-period">يمكن إيقاف المسمى عند عدم الحاجة إليه؛ وتبقى بيانات الموظفين المرتبطة به محفوظة.</p></aside></div>
<?php elseif($sub==='employees'): ?>
<div class="erp-grid erp-grid-main"><section class="erp-card">
 <h3><?=$editEmployee?'تعديل بيانات الموظف: '.htmlspecialchars($editEmployee['full_name']):'إضافة موظف'?></h3>
 <form method="POST"><input type="hidden" name="save_employee" value="1"><input type="hidden" name="employee_id" value="<?=$editEmployee['id']??0?>">
  <div class="erp-form-grid">
   <label>الرقم الوظيفي<input name="employee_no" required value="<?=htmlspecialchars($editEmployee['employee_no']??'')?>" placeholder="EMP-001"></label>
   <label style="grid-column:span 2">اسم الموظف<input name="full_name" required value="<?=htmlspecialchars($editEmployee['full_name']??'')?>"></label>
   <label>المسمى الوظيفي<select name="job_title_id" required><option value="">اختر المسمى الوظيفي</option><?php foreach($activePositions as $position): ?><option value="<?=$position['id']?>" <?=((int)($editEmployee['job_title_id']??0)===(int)$position['id'])?'selected':''?>><?=htmlspecialchars($position['position_name'])?></option><?php endforeach;?></select></label>
   <label>تاريخ الالتحاق<input type="date" name="hire_date" required value="<?=htmlspecialchars($editEmployee['hire_date']??date('Y-m-d'))?>"></label>
   <label>الراتب الأساسي<input type="number" name="base_salary" min="0" step="0.01" required value="<?=htmlspecialchars((string)($editEmployee['base_salary']??'0.00'))?>"></label>
   <label>عملة الراتب<select name="salary_currency_code" required><?php foreach($currencies as $currency): ?><option value="<?=htmlspecialchars($currency['currency_code'])?>" <?=($editEmployee['salary_currency_code']??'YER')===$currency['currency_code']?'selected':''?>><?=htmlspecialchars($currency['currency_code'].' - '.$currency['currency_name'])?></option><?php endforeach;?></select></label>
   <label>حساب مصروف الراتب<select name="salary_expense_account" required><?php foreach($payrollAccounts as $account): if($account['account_type']!=='مصروفات')continue; ?><option value="<?=$account['account_code']?>" <?=($editEmployee['salary_expense_account']??'5401')===$account['account_code']?'selected':''?>><?=htmlspecialchars($account['account_code'].' - '.$account['account_name'])?></option><?php endforeach;?></select></label>
   <label>حساب الموظف للراتب<input value="<?=htmlspecialchars($editEmployee?($editEmployee['salary_payable_account'].' - '.($editEmployee['salary_payable_account_name']??'موظف / '.$editEmployee['full_name'])):'ينشئه النظام تلقائيًا تحت رواتب مستحقة للموظفين')?>" disabled><small>يُستخدم مباشرةً في قيد استحقاق الراتب والخصومات.</small></label>
   <label>الهاتف<input name="phone" value="<?=htmlspecialchars($editEmployee['phone']??'')?>"></label>
   <label style="grid-column:span 2">العنوان<input name="address" value="<?=htmlspecialchars($editEmployee['address']??'')?>"></label>
   <label style="grid-column:span 3">ملاحظات<textarea name="notes" rows="2"><?=htmlspecialchars($editEmployee['notes']??'')?></textarea></label>
  </div>
  <div class="erp-actions"><button class="erp-btn erp-btn-primary"><i class="fas fa-save"></i> حفظ بيانات الموظف</button><?php if($editEmployee):?><a class="erp-btn erp-btn-secondary" href="index.php?page=employees&sub=employees">إلغاء التعديل</a><?php endif;?></div>
 </form>
 <div class="erp-table-wrap" style="margin-top:18px"><table class="erp-table"><thead><tr><th>الموظف</th><th>المسمى</th><th>الالتحاق</th><th>الراتب</th><th>حساب السلف والعهد</th><th>حساب راتب الموظف</th><th>الحالة</th><th>إجراءات</th></tr></thead><tbody>
 <?php foreach($employees as $employee): ?><tr><td><b><?=htmlspecialchars($employee['employee_no'])?></b><br><?=htmlspecialchars($employee['full_name'])?></td><td><?=htmlspecialchars($employee['position_name']??'—')?></td><td><?=$employee['hire_date']?></td><td><?=number_format((float)$employee['base_salary'],2)?> <?=htmlspecialchars($employee['salary_currency_code'])?></td><td><?=htmlspecialchars($employee['account_code'])?></td><td><?=htmlspecialchars($employee['salary_payable_account'].' - '.$employee['salary_payable_account_name'])?></td><td><?=$employee['is_active']?'نشط':'موقوف'?></td><td><a href="index.php?page=employees&sub=employees&edit_employee=<?=$employee['id']?>">تعديل</a><form method="POST" style="display:inline"><input type="hidden" name="toggle_employee" value="1"><input type="hidden" name="employee_id" value="<?=$employee['id']?>"><button class="erp-icon-btn" title="تغيير الحالة"><?=$employee['is_active']?'إيقاف':'تفعيل'?></button></form></td></tr><?php endforeach;?>
 <?php if(!$employees): ?><tr><td colspan="7">لا يوجد موظفون مسجلون حتى الآن.</td></tr><?php endif; ?>
 </tbody></table></div>
</section><aside class="erp-card"><h3>حسابات الموظف</h3><p class="erp-report-period">لكل موظف حسابان منفصلان: حساب مدين للسلف والعهد تحت 12203، وحساب دائن خاص بالراتب المستحق تحت مجموعة 22204. قيد الراتب والغياب والإجازة يستخدم حساب الراتب الخاص، لذلك يظهر مباشرةً في كشف حساب الموظف.</p><p class="erp-report-period">إيقاف الموظف لا يحذف الحسابات أو الحركات السابقة.</p></aside></div>
<?php elseif($sub==='payroll'): ?>
<div class="erp-grid erp-grid-main"><section class="erp-card">
 <h3>بدء احتساب الراتب</h3>
 <form method="POST" class="erp-form-grid"><input type="hidden" name="start_payroll" value="1">
  <label style="grid-column:span 2">الموظف<select name="employee_id" required><option value="">اختر الموظف</option><?php foreach($startEligible as $employee): ?><option value="<?=$employee['id']?>"><?=htmlspecialchars($employee['employee_no'].' - '.$employee['full_name'])?></option><?php endforeach;?></select></label>
  <label>تاريخ بدء الاستحقاق<input type="date" name="payroll_start_date" required value="<?=date('Y-m-d')?>"></label>
  <div class="erp-actions" style="grid-column:span 3"><button class="erp-btn erp-btn-primary"><i class="fas fa-play"></i> بدء الاحتساب</button></div>
 </form>
 <h3 style="margin-top:24px">إيقاف الموظف والراتب</h3>
 <form method="POST" class="erp-form-grid"><input type="hidden" name="stop_payroll" value="1">
  <label style="grid-column:span 2">الموظف<select name="employee_id" required><option value="">اختر موظفاً نشطاً</option><?php foreach($stopEligible as $employee): ?><option value="<?=$employee['id']?>"><?=htmlspecialchars($employee['employee_no'].' - '.$employee['full_name'].' · بدأ '.$employee['payroll_start_date'])?></option><?php endforeach;?></select></label>
  <label>آخر يوم عمل<input type="date" name="payroll_stop_date" required value="<?=date('Y-m-d')?>"></label>
  <div class="erp-actions" style="grid-column:span 3"><button class="erp-btn erp-btn-danger"><i class="fas fa-stop"></i> إيقاف الموظف والراتب</button></div>
 </form>
 <form method="POST" class="erp-form-grid" style="margin-top:12px"><input type="hidden" name="update_payroll_accruals" value="1"><label style="grid-column:span 2">الموظف الذي تريد تحديث استحقاقه<select name="employee_id" data-search-type="employee" required><option value="">اختر الموظف</option><?php foreach($employees as $employee): if(empty($employee['payroll_start_date']))continue; ?><option value="<?=$employee['id']?>"><?=htmlspecialchars($employee['employee_no'].' - '.$employee['full_name'])?></option><?php endforeach;?></select></label><div class="erp-actions" style="grid-column:span 2"><button class="erp-btn erp-btn-primary"><i class="fas fa-sync"></i> تحديث قيود هذا الموظف</button></div></form>
 <form method="GET" class="erp-search" style="margin-top:18px"><input type="hidden" name="page" value="employees"><input type="hidden" name="sub" value="payroll"><input name="payroll_search" value="<?=htmlspecialchars($payrollSearch)?>" placeholder="ابحث باسم الموظف أو رقمه في القيود والسجل"><button class="erp-btn erp-btn-secondary"><i class="fas fa-search"></i> بحث</button><?php if($payrollSearch!==''):?><a class="erp-btn erp-btn-secondary" href="index.php?page=employees&sub=payroll">مسح</a><?php endif;?></form>
 <div class="erp-table-wrap" style="margin-top:18px"><table class="erp-table"><thead><tr><th>الموظف</th><th>بدء الراتب</th><th>إيقاف الراتب / آخر يوم عمل</th><th>الحالة الوظيفية</th><th>إجراء</th></tr></thead><tbody><?php foreach($employees as $employee): $payrollForm='payroll-edit-'.$employee['id']; ?><tr><td><strong><?=htmlspecialchars($employee['full_name'])?></strong><small style="display:block;color:#94a3b8"><?=htmlspecialchars($employee['employee_no'])?></small><form id="<?=$payrollForm?>" method="POST"><input type="hidden" name="edit_payroll_dates" value="1"><input type="hidden" name="employee_id" value="<?=$employee['id']?>"></form></td><td><?php if(!empty($employee['payroll_start_date'])): ?><input form="<?=$payrollForm?>" type="date" name="payroll_start_date" required min="<?=$employee['hire_date']?>" value="<?=$employee['payroll_start_date']?>"><?php else: ?>لم يبدأ<?php endif;?></td><td><?php if(!empty($employee['payroll_start_date'])): ?><input form="<?=$payrollForm?>" type="date" name="payroll_stop_date" min="<?=$employee['payroll_start_date']?>" max="<?=date('Y-m-d')?>" value="<?=htmlspecialchars($employee['payroll_stop_date']??'')?>" <?=empty($employee['is_active'])?'required':''?> placeholder="فارغ للموظف النشط"><?php else: ?>—<?php endif;?></td><td><?=$employee['is_active']?'على رأس العمل':'موقوف'?></td><td><?php if(!empty($employee['payroll_start_date'])): ?><button form="<?=$payrollForm?>" class="erp-btn erp-btn-secondary"><i class="fas fa-save"></i> حفظ التواريخ</button><?php if(empty($employee['is_active'])): ?><form method="POST" style="display:inline-flex;gap:4px;align-items:center;flex-wrap:wrap" onsubmit="return confirm('إلغاء إيقاف الموظف وإعادة بدء احتسابه؟')"><input type="hidden" name="cancel_payroll_stop" value="1"><input type="hidden" name="employee_id" value="<?=$employee['id']?>"><label style="display:flex;gap:4px;align-items:center">تاريخ إعادة البدء<input type="date" name="resume_date" required min="<?=date('Y-m-d',strtotime($employee['payroll_stop_date'].' +1 day'))?>" max="<?=date('Y-m-d')?>" value="<?=date('Y-m-d')?>"></label><button class="erp-btn erp-btn-primary"><i class="fas fa-undo"></i> إلغاء الإيقاف</button></form><?php endif;?><?php else: ?>ابدأ الاحتساب أولاً<?php endif;?></td></tr><?php endforeach;?><?php if(!$employees): ?><tr><td colspan="5">أضف الموظفين أولاً لبدء احتساب رواتبهم.</td></tr><?php endif;?></tbody></table></div>
 <h3 style="margin-top:24px">قيود استحقاق الرواتب</h3><p class="erp-report-period">تُحسب الأيام الجزئية حسب أيام الشهر الفعلية. قيد كل فترة: مدين مصروف الراتب، دائن الرواتب المستحقة، مع ربطه بالموظف.</p>
 <?php foreach($accrualGroups as$employeeId=>$group):$groupRows=$group['rows'];$firstAccrual=$groupRows[0];$postedGroupCount=count(array_filter($groupRows,static fn($row)=>(int)$row['is_posted']===1));$groupTotal=array_sum(array_column($groupRows,'amount'));?><details class="erp-card" style="padding:12px;margin-top:8px"><summary style="cursor:pointer;font-weight:700"><?=htmlspecialchars($firstAccrual['full_name'].' · '.$firstAccrual['employee_no'])?> — <?=count($groupRows)?> قيد — <?=number_format($groupTotal,2)?> <?=htmlspecialchars($firstAccrual['salary_currency_code'])?> · <?=$postedGroupCount?> مرحّل</summary><?php if($postedGroupCount):?><form method="POST" class="erp-actions" onsubmit="return confirm('إلغاء ترحيل كل قيود الرواتب والخصومات الآلية لهذا الموظف فقط؟')"><input type="hidden" name="unpost_employee_operations" value="1"><input type="hidden" name="employee_id" value="<?=$employeeId?>"><button class="erp-btn erp-btn-danger"><i class="fas fa-undo"></i> إلغاء ترحيل كل قيود الموظف</button></form><?php endif;?><div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الفترة</th><th>المبلغ</th><th>رقم القيد</th><th>الحالة</th><th>إجراء</th></tr></thead><tbody><?php foreach($groupRows as$accrual):?><tr><td><?=$accrual['month_start']?> حتى <?=$accrual['covered_through']?></td><td><?=number_format((float)$accrual['amount'],2).' '.htmlspecialchars($accrual['salary_currency_code'])?></td><td><?=htmlspecialchars($accrual['voucher_no'])?></td><td><?=$accrual['is_posted']?'مرحّل':'ملغى الترحيل'?></td><td><?php if($accrual['is_posted']):?><form method="POST" style="display:inline" onsubmit="return confirm('إلغاء ترحيل قيد الاستحقاق المحدد فقط؟')"><input type="hidden" name="unpost_payroll_accrual" value="1"><input type="hidden" name="accrual_id" value="<?=$accrual['id']?>"><button class="erp-btn erp-btn-secondary">إلغاء هذا القيد</button></form><?php endif;?></td></tr><?php endforeach;?></tbody></table></div></details><?php endforeach;?><?php if(!$accrualGroups):?><div class="erp-alert">لا توجد قيود استحقاق مطابقة للبحث.</div><?php endif;?>
 <h3 style="margin-top:24px">سجل عمليات بدء وإيقاف الراتب</h3>
 <?php foreach($payrollEventGroups as$eventEmployeeId=>$eventGroup):$groupEvents=$eventGroup['rows'];$firstEvent=$groupEvents[0];?><details class="erp-card" style="padding:12px;margin-top:8px"><summary style="cursor:pointer;font-weight:700"><?=htmlspecialchars($firstEvent['full_name'].' · '.$firstEvent['employee_no'])?> — <?=count($groupEvents)?> عملية</summary><div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>العملية</th><th>البدء السابق / الحالي</th><th>الإيقاف السابق / الحالي</th><th>تاريخ التسجيل</th></tr></thead><tbody><?php foreach($groupEvents as$event):$eventLabels=['start'=>'بدء احتساب','stop'=>'إيقاف','date_edit'=>'تعديل التواريخ','cancel_stop'=>'إلغاء الإيقاف','resume'=>'إعادة بدء الاحتساب'];?><tr><td><?=$eventLabels[$event['event_type']]??'تحديث'?></td><td><?=htmlspecialchars(($event['old_start_date']?:'—').' ← '.($event['new_start_date']?:'—'))?></td><td><?=htmlspecialchars(($event['old_stop_date']?:'—').' ← '.($event['new_stop_date']?:'—'))?></td><td><?=$event['created_at']?></td></tr><?php endforeach;?></tbody></table></div></details><?php endforeach;?><?php if(!$payrollEventGroups):?><div class="erp-alert">لا توجد عمليات بدء أو إيقاف مطابقة للبحث.</div><?php endif;?>
</section><aside class="erp-card"><h3>قاعدة الإجراء</h3><p class="erp-report-period">يسجل البدء مرة واحدة لكل موظف. عند الإيقاف يُحفظ تاريخ آخر يوم عمل، ويتوقف الموظف عن إجراءات الرواتب اللاحقة. إيقاف الموظف لا يحذف حسابه أو سجلاته.</p><p class="erp-report-period">ينشئ النظام قيود استحقاق الراتب أثناء البدء والإيقاف. ويمكن البحث عن الموظف وطي سجل عملياته وإلغاء ترحيل قيوده فرديًا أو كلها للموظف المحدد.</p></aside></div>
<?php elseif($sub==='absence'): ?>
<div class="erp-grid erp-grid-main"><section class="erp-card"><h3>تسجيل غياب</h3>
 <?php if($editAbsence):?><div class="erp-alert">تعديل سجل غياب رقم <?=$editAbsence['id']?>. يجب إلغاء ترحيل قيد الخصم أولًا إن كان مرحّلًا.</div><?php endif;?>
 <form method="POST" class="erp-form-grid"><input type="hidden" name="save_absence" value="1"><input type="hidden" name="absence_id" value="<?=$editAbsence['id']??0?>">
  <label style="grid-column:span 2">الموظف<select name="employee_id" data-search-type="employee" required><option value="">اختر الموظف</option><?php foreach($employees as $employee): ?><option value="<?=$employee['id']?>" <?=((int)($editAbsence['employee_id']??0)===(int)$employee['id'])?'selected':''?>><?=htmlspecialchars($employee['employee_no'].' - '.$employee['full_name'])?></option><?php endforeach;?></select></label>
  <label>التاريخ<input type="date" name="absence_date" required value="<?=htmlspecialchars($editAbsence['absence_date']??date('Y-m-d'))?>"></label>
  <label>نوع الغياب<select name="absence_type" required><option value="unexcused" <?=($editAbsence['absence_type']??'unexcused')==='unexcused'?'selected':''?>>غياب بدون عذر</option><option value="excused" <?=($editAbsence['absence_type']??'')==='excused'?'selected':''?>>غياب بعذر</option></select></label>
  <label>المدة<select name="duration_type" id="absenceDuration"><option value="hours" <?=($editAbsence['duration_type']??'hours')==='hours'?'selected':''?>>بالساعة</option><option value="half_day" <?=($editAbsence['duration_type']??'')==='half_day'?'selected':''?>>نصف يوم</option><option value="day" <?=($editAbsence['duration_type']??'')==='day'?'selected':''?>>يوم كامل</option></select></label>
  <label id="absenceHoursField">عدد الساعات<input type="number" name="absence_hours" min="0.25" max="8" step="0.25" value="<?=htmlspecialchars((string)($editAbsence['hours']??1))?>"><small>يمكن حسابها تلقائيًا من وقت البداية والنهاية.</small></label>
 <label class="absence-time-field">من الساعة<input type="time" name="start_time" value="<?=htmlspecialchars($editAbsence['start_time']??'')?>"></label><label class="absence-time-field">إلى الساعة<input type="time" name="end_time" value="<?=htmlspecialchars($editAbsence['end_time']??'')?>"></label>
  <label style="grid-column:span 2">ملاحظة<input name="absence_notes" value="<?=htmlspecialchars($editAbsence['notes']??'')?>"></label>
  <div class="erp-actions" style="grid-column:span 2"><button class="erp-btn erp-btn-primary"><i class="fas fa-save"></i> <?=$editAbsence?'حفظ تعديل الغياب':'تسجيل الغياب'?></button><?php if($editAbsence):?><a class="erp-btn erp-btn-secondary" href="index.php?page=employees&sub=absence">إلغاء التعديل</a><?php endif;?></div>
 </form>
 <form method="GET" class="erp-search" style="margin:14px 0"><input type="hidden" name="page" value="employees"><input type="hidden" name="sub" value="absence"><input name="absence_search" value="<?=htmlspecialchars($absenceSearch)?>" placeholder="ابحث باسم الموظف أو رقمه أو التاريخ أو الملاحظة"><button class="erp-btn erp-btn-secondary"><i class="fas fa-search"></i> بحث السجلات</button><?php if($absenceSearch!==''):?><a class="erp-btn erp-btn-secondary" href="index.php?page=employees&sub=absence">مسح</a><?php endif;?></form>
 <div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الموظف</th><th>التاريخ</th><th>النوع</th><th>المدة</th><th>الخصم</th><th>حالة القيد</th><th>ملاحظة / إجراء</th></tr></thead><tbody><?php foreach($absenceRows as $row): ?><tr><td><?=htmlspecialchars($row['employee_no'].' - '.$row['full_name'])?></td><td><?=$row['absence_date']?></td><td><?=$row['absence_type']==='excused'?'بعذر':'بدون عذر'?></td><td><?=$row['duration_type']==='hours'?number_format((float)$row['hours'],2).' ساعة':($row['duration_type']==='half_day'?'نصف يوم':'يوم كامل')?></td><td><?=number_format((float)$row['deduction_amount'],2).' '.htmlspecialchars($row['salary_currency_code']??'')?></td><td><?=!empty($row['journal_id'])?($row['deduction_posted']?'مرحّل':'ملغى الترحيل'):'بدون خصم'?></td><td><?=htmlspecialchars($row['notes'])?><a class="erp-btn erp-btn-secondary" href="index.php?page=employees&sub=absence&edit_absence=<?=$row['id']?><?= $absenceSearch!==''?'&absence_search='.rawurlencode($absenceSearch):'' ?>">تعديل</a><?php if(!empty($row['journal_id'])&&!empty($row['deduction_posted'])): ?><form method="POST" style="display:inline"><input type="hidden" name="unpost_employee_deduction" value="1"><input type="hidden" name="deduction_kind" value="absence"><input type="hidden" name="record_id" value="<?=$row['id']?>"><button class="erp-btn erp-btn-secondary">إلغاء ترحيل الخصم</button></form><?php endif;?></td></tr><?php endforeach;?><?php if(!$absenceRows): ?><tr><td colspan="7">لا توجد سجلات غياب مطابقة للبحث.</td></tr><?php endif;?></tbody></table></div>
</section><aside class="erp-card"><h3>احتساب الخصم</h3><p class="erp-report-period">كل غياب يخصم على أساس الراتب ÷ 30 ÷ 8 ساعات لليوم، سواء كان بعذر أم بدونه. كل قيد مرتبط بعملية الغياب والموظف المحدد فقط.</p></aside></div>
<script>function toggleAbsenceDuration(){const hourly=document.getElementById('absenceDuration')?.value==='hours';const field=document.getElementById('absenceHoursField');if(field)field.hidden=!hourly;document.querySelectorAll('.absence-time-field').forEach(label=>label.hidden=!hourly)}document.getElementById('absenceDuration')?.addEventListener('change',toggleAbsenceDuration);toggleAbsenceDuration();</script>
<?php elseif($sub==='leaves'): ?>
<div class="erp-grid erp-grid-main"><section class="erp-card"><h3>تسجيل إجازة</h3>
 <?php if($editLeave):?><div class="erp-alert">تعديل سجل إجازة رقم <?=$editLeave['id']?>. يجب إلغاء ترحيل قيد الخصم أولًا إن كان مرحّلًا.</div><?php endif;?>
 <form method="POST" class="erp-form-grid"><input type="hidden" name="save_leave" value="1"><input type="hidden" name="leave_id" value="<?=$editLeave['id']??0?>">
  <label style="grid-column:span 2">الموظف<select name="employee_id" data-search-type="employee" required><option value="">اختر الموظف</option><?php foreach($employees as $employee): ?><option value="<?=$employee['id']?>" <?=((int)($editLeave['employee_id']??0)===(int)$employee['id'])?'selected':''?>><?=htmlspecialchars($employee['employee_no'].' - '.$employee['full_name'])?></option><?php endforeach;?></select></label>
  <label>نوع الإجازة<select name="leave_type" required><option value="unpaid" <?=($editLeave['leave_type']??'unpaid')==='unpaid'?'selected':''?>>إجازة بدون راتب (يخصم)</option><option value="paid" <?=($editLeave['leave_type']??'')==='paid'?'selected':''?>>إجازة براتب (بدون خصم)</option></select></label>
  <label>من تاريخ<input type="date" name="start_date" required value="<?=htmlspecialchars($editLeave['start_date']??date('Y-m-d'))?>"></label><label>حتى تاريخ<input type="date" name="end_date" required value="<?=htmlspecialchars($editLeave['end_date']??date('Y-m-d'))?>"></label>
  <label style="grid-column:span 2">ملاحظة<input name="leave_notes" value="<?=htmlspecialchars($editLeave['notes']??'')?>"></label>
  <div class="erp-actions" style="grid-column:span 3"><button class="erp-btn erp-btn-primary"><i class="fas fa-save"></i> <?=$editLeave?'حفظ تعديل الإجازة':'تسجيل الإجازة'?></button><?php if($editLeave):?><a class="erp-btn erp-btn-secondary" href="index.php?page=employees&sub=leaves">إلغاء التعديل</a><?php endif;?></div>
 </form>
 <form method="GET" class="erp-search" style="margin:14px 0"><input type="hidden" name="page" value="employees"><input type="hidden" name="sub" value="leaves"><input name="leave_search" value="<?=htmlspecialchars($leaveSearch)?>" placeholder="ابحث باسم الموظف أو رقمه أو التاريخ أو الملاحظة"><button class="erp-btn erp-btn-secondary"><i class="fas fa-search"></i> بحث السجلات</button><?php if($leaveSearch!==''):?><a class="erp-btn erp-btn-secondary" href="index.php?page=employees&sub=leaves">مسح</a><?php endif;?></form>
 <div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>الموظف</th><th>النوع</th><th>الفترة</th><th>الأيام</th><th>الخصم</th><th>حالة القيد</th><th>ملاحظة / إجراء</th></tr></thead><tbody><?php foreach($leaveRows as $row): ?><tr><td><?=htmlspecialchars($row['employee_no'].' - '.$row['full_name'])?></td><td><?=$row['leave_type']==='paid'?'براتب':'بدون راتب'?></td><td><?=$row['start_date']?> — <?=$row['end_date']?></td><td><?=number_format((float)$row['day_count'],0)?></td><td><?=number_format((float)$row['deduction_amount'],2).' '.htmlspecialchars($row['salary_currency_code']??'')?></td><td><?=!empty($row['journal_id'])?($row['deduction_posted']?'مرحّل':'ملغى الترحيل'):'بدون خصم'?></td><td><?=htmlspecialchars($row['notes'])?><a class="erp-btn erp-btn-secondary" href="index.php?page=employees&sub=leaves&edit_leave=<?=$row['id']?><?= $leaveSearch!==''?'&leave_search='.rawurlencode($leaveSearch):'' ?>">تعديل</a><?php if(!empty($row['journal_id'])&&!empty($row['deduction_posted'])): ?><form method="POST" style="display:inline"><input type="hidden" name="unpost_employee_deduction" value="1"><input type="hidden" name="deduction_kind" value="leave"><input type="hidden" name="record_id" value="<?=$row['id']?>"><button class="erp-btn erp-btn-secondary">إلغاء ترحيل الخصم</button></form><?php endif;?></td></tr><?php endforeach;?><?php if(!$leaveRows): ?><tr><td colspan="7">لا توجد إجازات مطابقة للبحث.</td></tr><?php endif;?></tbody></table></div>
</section><aside class="erp-card"><h3>احتساب الخصم</h3><p class="erp-report-period">الإجازة بدون راتب تخصم على أساس الراتب ÷ 30 × عدد الأيام التقويمية. الإجازة براتب لا تنشئ قيدًا. كل قيد مرتبط بعملية الإجازة والموظف المحدد فقط.</p></aside></div>
<?php endif; ?>
