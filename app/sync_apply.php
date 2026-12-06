<?php
/** Apply only safe draft aggregates. Posted/deleted records remain for review. */

function erpSyncApplyUpsert(PDO $pdo, string $table, array $match, array $data, array $allowed): int
{
    $values=[];
    foreach ($allowed as $column) if (array_key_exists($column,$data)) $values[$column]=$data[$column];
    foreach ($match as $column=>$value) $values[$column]=$value;
    $where=implode(' AND ',array_map(static fn($column)=>"`{$column}`=?",array_keys($match)));
    $find=$pdo->prepare("SELECT id FROM `{$table}` WHERE {$where} LIMIT 1");
    $find->execute(array_values($match));
    $id=$find->fetchColumn();
    if ($id) {
        $updates=[];$params=[];
        foreach ($values as $column=>$value) if (!array_key_exists($column,$match) && $column!=='id' && $column!=='created_at') {$updates[]="`{$column}`=?";$params[]=$value;}
        if ($updates) {$params[]=$id;$pdo->prepare("UPDATE `{$table}` SET ".implode(',',$updates).' WHERE id=?')->execute($params);}
        return (int)$id;
    }
    $columns=array_keys($values);$marks=implode(',',array_fill(0,count($columns),'?'));
    $pdo->prepare("INSERT INTO `{$table}` (`".implode('`,`',$columns)."`) VALUES ({$marks})")->execute(array_values($values));
    return (int)$pdo->lastInsertId();
}

function erpSyncRequireDraft(array $header): void
{
    if ((int)($header['is_posted'] ?? 0) !== 0) throw new RuntimeException('Posted aggregate requires controlled journal mapping.');
}

function erpSyncApplyAggregate(PDO $pdo, array $change): void
{
    $payload=$change['payload'] ?? [];
    if (!is_array($payload)) throw new RuntimeException('Invalid aggregate payload.');
    $header=$payload['header'] ?? [];
    if (!is_array($header)) throw new RuntimeException('Aggregate header is missing.');
    $branch=(int)($change['branch_id'] ?? $header['branch_id'] ?? 1);
    $name=(string)$change['table_name'];
    if (str_ends_with($name,'_aggregate') && $name!=='journal_aggregate') erpSyncRequireDraft($header);

    if ($name==='journal_aggregate') {
        erpSyncRequireDraft($header);
        $id=erpSyncApplyUpsert($pdo,'journal_headers',['branch_id'=>$branch,'voucher_no'=>(string)$header['voucher_no'],'voucher_type'=>(string)$header['voucher_type']],$header,['branch_id','voucher_date','period_id','reference_no','description','is_posted','created_by']);
        $pdo->prepare('DELETE FROM journal_details WHERE header_id=?')->execute([$id]);
        foreach (($payload['details']??[]) as $detail) $pdo->prepare('INSERT INTO journal_details(header_id,account_code,employee_id,currency_code,exchange_rate,debit_foreign,credit_foreign,debit_local,credit_local,line_notes,branch_id) VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([$id,$detail['account_code'],$detail['employee_id']??null,$detail['currency_code'],$detail['exchange_rate'],$detail['debit_foreign'],$detail['credit_foreign'],$detail['debit_local'],$detail['credit_local'],$detail['line_notes']??'',$branch]);
        return;
    }
    if ($name==='invoice_aggregate') {
        $id=erpSyncApplyUpsert($pdo,'invoice_headers',['branch_id'=>$branch,'inv_no'=>(string)$header['inv_no'],'inv_type'=>(string)$header['inv_type']],$header,['branch_id','inv_date','partner_id','cost_center_id','counter_account_code','wh_id','payment_method','currency_code','exchange_rate','total_amount','discount_amount','notes','is_posted']);
        $pdo->prepare('DELETE FROM invoice_details WHERE inv_id=?')->execute([$id]);
        foreach (($payload['details']??[]) as $detail) { $detail['inv_id']=$id;$detail['branch_id']=$branch;$pdo->prepare('INSERT INTO invoice_details(inv_id,item_code,unit_name,factor,qty,price,total,branch_id) VALUES(?,?,?,?,?,?,?,?)')->execute([$id,$detail['item_code'],$detail['unit_name'],$detail['factor'],$detail['qty'],$detail['price'],$detail['total'],$branch]); }
        return;
    }
    if ($name==='stock_aggregate') {
        $id=erpSyncApplyUpsert($pdo,'stock_headers',['branch_id'=>$branch,'doc_no'=>(string)$header['doc_no'],'op_type'=>(string)$header['op_type']],$header,['branch_id','doc_date','wh_id','destination_wh_id','counter_account_code','source_stock_id','currency_code','exchange_rate','notes','is_posted']);
        $pdo->prepare('DELETE FROM stock_details WHERE header_id=?')->execute([$id]);
        foreach (($payload['details']??[]) as $detail) $pdo->prepare('INSERT INTO stock_details(header_id,item_code,unit_name,factor,book_qty,qty,cost_price,total_cost,branch_id) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$id,$detail['item_code'],$detail['unit_name'],$detail['factor'],$detail['book_qty'],$detail['qty'],$detail['cost_price'],$detail['total_cost'],$branch]);
        return;
    }
    if ($name==='production_aggregate') {
        $id=erpSyncApplyUpsert($pdo,'production_orders',['branch_id'=>$branch,'order_no'=>(string)$header['order_no']],$header,['branch_id','order_date','currency_code','exchange_rate','raw_wh_id','fg_wh_id','raw_item_code','raw_qty_used','raw_unit_cost','labor_cost','fg_item_code','fg_unit_name','fg_unit_factor','fg_qty_produced','fg_unit_cost','notes','is_posted']);
        $pdo->prepare('DELETE FROM production_materials WHERE order_id=?')->execute([$id]);
        foreach (($payload['materials']??[]) as $detail) $pdo->prepare('INSERT INTO production_materials(order_id,item_code,unit_name,factor,qty,unit_cost,total_cost,branch_id) VALUES(?,?,?,?,?,?,?,?)')->execute([$id,$detail['item_code'],$detail['unit_name'],$detail['factor'],$detail['qty'],$detail['unit_cost'],$detail['total_cost'],$branch]);
        return;
    }
    if ($name==='embroidery_order_aggregate') {
        $id=erpSyncApplyUpsert($pdo,'embroidery_orders',['branch_id'=>$branch,'order_no'=>(string)$header['order_no']],$header,['branch_id','order_date','currency_code','exchange_rate','factory_id','customer_id','issue_wh_id','raw_item_code','raw_unit','raw_factor','raw_qty','pattern_item_code','pattern_name','pattern_unit','pattern_factor','pattern_qty','pattern_price','notes','status','is_posted']);
        $pdo->prepare('DELETE FROM embroidery_order_lines WHERE order_id=?')->execute([$id]);
        foreach (($payload['details']??[]) as $detail) $pdo->prepare('INSERT INTO embroidery_order_lines(order_id,item_code,item_name,unit_name,factor,qty,price,total,branch_id) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$id,$detail['item_code'],$detail['item_name'],$detail['unit_name'],$detail['factor'],$detail['qty'],$detail['price'],$detail['total'],$branch]);
        return;
    }
    if ($name==='embroidery_receipt_aggregate') {
        erpSyncRequireDraft($header);
        erpSyncApplyUpsert($pdo,'embroidery_receipts',['branch_id'=>$branch,'receipt_no'=>(string)$header['receipt_no']],$header,['branch_id','order_id','receipt_date','fabric_wh_id','pattern_wh_id','embroidered_qty','returned_qty','pattern_qty','currency_code','exchange_rate','pattern_item_code','pattern_name','pattern_unit','pattern_factor','pattern_price','notes','is_posted']);
        return;
    }
    throw new RuntimeException('No safe apply handler for aggregate: '.$name);
}

function erpSyncApplyPending(PDO $pdo, string $localDeviceId, int $limit=50): array
{
    $limit=max(1,min(200,$limit));
    $stmt=$pdo->query("SELECT * FROM erp_sync_changes WHERE sync_status='pending' AND origin_device_id<>".$pdo->quote($localDeviceId)." ORDER BY sequence_no ASC LIMIT {$limit}");
    $results=[];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $change) {
        try {
            $change['payload']=$change['payload']?json_decode($change['payload'],true,512,JSON_THROW_ON_ERROR):[];
            $pdo->beginTransaction();
            erpSyncApplyAggregate($pdo,$change);
            $pdo->prepare("UPDATE erp_sync_changes SET sync_status='sent',attempt_count=attempt_count+1,last_attempt_at=NOW(),last_error=NULL WHERE sequence_no=?")->execute([$change['sequence_no']]);
            $pdo->commit();$results[]=['event_id'=>$change['event_id'],'status'=>'applied'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $pdo->prepare("UPDATE erp_sync_changes SET sync_status='conflict',attempt_count=attempt_count+1,last_attempt_at=NOW(),last_error=? WHERE sequence_no=?")->execute([mb_substr($e->getMessage(),0,500),(int)$change['sequence_no']]);
            $results[]=['event_id'=>$change['event_id'],'status'=>'review','error'=>$e->getMessage()];
        }
    }
    return $results;
}
