<?php

/** Tables whose rows belong to one branch. Users, their permissions and the
 * branch directory are deliberately shared across branches. */
const ERP_BRANCH_TABLES = [
    'company_info','fiscal_periods','currencies','accounts','accounting_settings','partners','cost_centers','employee_positions','employees','employee_absences','employee_leaves','employee_payroll_events','employee_payroll_accruals','warehouses',
    'units_master','item_groups','items','item_units','journal_headers','journal_details','invoice_headers',
    'invoice_details','stock_headers','stock_details','inventory_count_headers','inventory_count_details',
    'fiscal_opening_balances','fiscal_opening_stock','fiscal_months','production_orders','production_materials',
    'production_performers','advanced_production_operations','advanced_production_materials','advanced_production_receipts',
    'embroidery_factories','embroidery_orders','embroidery_order_lines','embroidery_receipts'
];

function erpBranchId(): int
{
    $branch=$GLOBALS['erpBranchOverride']??$_SESSION['branch_id']??$_POST['branch_id']??$_GET['branch_id']??$GLOBALS['erpBranchContext']??1;
    return max(1,(int)$branch);
}

function erpSqlTokens(string $sql): array
{
    $tokens=[];$depth=0;$length=strlen($sql);
    for($i=0;$i<$length;){
        $char=$sql[$i];
        if($char==="'"||$char==='"'){$quote=$char;$i++;while($i<$length){if($sql[$i]==='\\'){$i+=2;continue;}if($sql[$i]===$quote){if(($sql[$i+1]??'')===$quote){$i+=2;continue;}$i++;break;}$i++;}continue;}
        if($char==='`'){$start=++$i;$value='';while($i<$length){if($sql[$i]==='`'){if(($sql[$i+1]??'')==='`'){$value.='`';$i+=2;continue;}break;}$value.=$sql[$i++];}$i++;$tokens[]=['v'=>strtolower($value),'s'=>$start-1,'e'=>$i,'d'=>$depth];continue;}
        if($char==='-'&&($sql[$i+1]??'')==='-'){$newline=strpos($sql,"\n",$i);$i=$newline===false?$length:$newline+1;continue;}
        if($char==='#'){$newline=strpos($sql,"\n",$i);$i=$newline===false?$length:$newline+1;continue;}
        if($char==='('){$tokens[]=['v'=>'(','s'=>$i,'e'=>$i+1,'d'=>$depth];$depth++;$i++;continue;}
        if($char===')'){$depth=max(0,$depth-1);$tokens[]=['v'=>')','s'=>$i,'e'=>$i+1,'d'=>$depth];$i++;continue;}
        if(preg_match('/[A-Za-z_]/',$char)){$start=$i++;while($i<$length&&preg_match('/[A-Za-z0-9_$]/',$sql[$i]))$i++;$tokens[]=['v'=>strtolower(substr($sql,$start,$i-$start)),'s'=>$start,'e'=>$i,'d'=>$depth];continue;}
        if($char===',')$tokens[]=['v'=>',','s'=>$i,'e'=>$i+1,'d'=>$depth];
        $i++;
    }
    return $tokens;
}

function erpFindParenEnd(string $sql,int $open): int
{
    $depth=0;$length=strlen($sql);
    for($i=$open;$i<$length;$i++){
        $c=$sql[$i];if($c==="'"||$c==='"'||$c==='`'){$q=$c;for($i++;$i<$length;$i++){if($sql[$i]==='\\'){$i++;continue;}if($sql[$i]===$q){if(($sql[$i+1]??'')===$q){$i++;continue;}break;}}continue;}
        if($c==='(')$depth++;elseif($c===')'&&--$depth===0)return $i;
    }
    return -1;
}

function erpScopeNestedSql(string $sql,int $branchId): string
{
    $out='';$length=strlen($sql);
    for($i=0;$i<$length;$i++){
        $c=$sql[$i];if($c==="'"||$c==='"'||$c==='`'){$q=$c;$start=$i;for($i++;$i<$length;$i++){if($sql[$i]==='\\'){$i++;continue;}if($sql[$i]===$q){if(($sql[$i+1]??'')===$q){$i++;continue;}break;}}$out.=substr($sql,$start,$i-$start+1);continue;}
        if($c==='('){$end=erpFindParenEnd($sql,$i);if($end>$i){$inside=substr($sql,$i+1,$end-$i-1);if(preg_match('/\bSELECT\b/i',$inside))$inside=erpScopeSelectSql(erpScopeNestedSql($inside,$branchId),$branchId,false);$out.='('.$inside.')';$i=$end;continue;}}
        $out.=$c;
    }
    return $out;
}

function erpAddScopeWhere(string $sql,string $condition): string
{
    $tokens=erpSqlTokens($sql);$where=null;$end=strlen($sql);
    foreach($tokens as$t){if($t['d']!==0)continue;if($where===null&&$t['v']==='where'){$where=$t;continue;}if(in_array($t['v'],['group','having','order','limit','union','for','lock'],true)){$end=$t['s'];break;}}
    if($where===null){$semicolon=strrpos(substr($sql,0,$end),';');if($semicolon!==false)$end=$semicolon;return rtrim(substr($sql,0,$end)).' WHERE '.$condition.' '.ltrim(substr($sql,$end));}
    if($end===strlen($sql)&&str_ends_with(rtrim($sql),';'))$end=strrpos($sql,';');
    $exprStart=$where['e'];$expression=trim(substr($sql,$exprStart,$end-$exprStart));$before=substr($sql,0,$where['s']);$after=substr($sql,$end);
    return $before.'WHERE ('.$expression.') AND '.$condition.' '.ltrim($after);
}

function erpScopeSelectSql(string $sql,int $branchId,bool $rewriteNested=true): string
{
    if($rewriteNested)$sql=erpScopeNestedSql($sql,$branchId);$tokens=erpSqlTokens($sql);$unions=array_values(array_filter($tokens,fn($token)=>$token['d']===0&&$token['v']==='union'));if($unions){$out='';$cursor=0;foreach($unions as$union){$nextSelect=null;foreach($tokens as$token)if($token['d']===0&&$token['v']==='select'&&$token['s']>$union['e']){$nextSelect=$token;break;}if(!$nextSelect)continue;$out.=erpScopeSelectSql(substr($sql,$cursor,$union['s']-$cursor),$branchId,false);$out.=substr($sql,$union['s'],$nextSelect['s']-$union['s']);$cursor=$nextSelect['s'];}return $out.erpScopeSelectSql(substr($sql,$cursor),$branchId,false);}$reserved=['where','left','right','inner','outer','cross','join','on','using','group','having','order','limit','union','for','lock','straight_join','set','use','force','ignore','index','key','partition'];$aliases=[];
    foreach($tokens as$i=>$token){if($token['d']!==0||!in_array($token['v'],['from','join'],true))continue;$next=$tokens[$i+1]??null;if(!$next||$next['d']!==0||in_array($next['v'],['(','select'],true))continue;$table=$next['v'];if(!in_array($table,ERP_BRANCH_TABLES,true))continue;$alias=$table;$aliasToken=$tokens[$i+2]??null;if($aliasToken&&$aliasToken['d']===0){if($aliasToken['v']==='as'){$possible=$tokens[$i+3]??null;if($possible&&$possible['d']===0&&!in_array($possible['v'],$reserved,true))$alias=$possible['v'];}elseif(!in_array($aliasToken['v'],$reserved,true)&&!in_array($aliasToken['v'],['on','using'],true))$alias=$aliasToken['v'];}$aliases[$alias]=true;}
    if(!$aliases)return $sql;$conditions=[];foreach(array_keys($aliases)as$alias)$conditions[]='('.$alias.'.branch_id='.$branchId.' OR '.$alias.'.branch_id IS NULL)';return erpAddScopeWhere($sql,implode(' AND ',$conditions));
}

function erpAppendInsertBranch(string $sql,string $table,int $branchId): string
{
    $tokens=erpSqlTokens($sql);$tableToken=null;$intoIndex=null;foreach($tokens as$i=>$token){if($token['v']==='into'){$intoIndex=$i;break;}}if($intoIndex===null||!isset($tokens[$intoIndex+1]))return $sql;$tableToken=$tokens[$intoIndex+1];$tableName=$tableToken['v'];if(!in_array($tableName,ERP_BRANCH_TABLES,true))return $sql;$next=$tokens[$intoIndex+2]??null;
    if($next&&$next['v']==='('&&$next['d']===0){$close=null;foreach($tokens as$t)if($t['d']===0&&$t['v']===')'&&$t['s']>$next['s']){$close=$t;break;}if(!$close)return $sql;$cols=substr($sql,$next['e'],$close['s']-$next['e']);if(preg_match('/\bbranch_id\b/i',$cols))return $sql;$sql=substr($sql,0,$close['s']).', branch_id'.substr($sql,$close['s']);$tokens=erpSqlTokens($sql);$valueToken=null;foreach($tokens as$t)if($t['d']===0&&in_array($t['v'],['values','value'],true)){$valueToken=$t;break;}
        if($valueToken){$out='';$start=$valueToken['e'];$length=strlen($sql);for($i=$start;$i<$length;){if(ctype_space($sql[$i])){$out.=$sql[$i++];continue;}if($sql[$i]===','){$out.=$sql[$i++];continue;}if($sql[$i]!=='('){$out.=substr($sql,$i);break;}$open=$i;$end=erpFindParenEnd($sql,$open);if($end<0){$out.=substr($sql,$i);break;}$tuple=substr($sql,$open,$end-$open);$out.=$tuple.', '.$branchId.')';$i=$end+1;}$sql=substr($sql,0,$start).$out;}
        else{if(preg_match('/\bSELECT\b/i',$sql)){$tokens=erpSqlTokens($sql);$select=null;$from=null;foreach($tokens as$t){if($t['d']===0&&$t['v']==='select')$select=$t;elseif($select&&$t['d']===0&&$t['v']==='from'){$from=$t;break;}}if($select&&$from)$sql=substr($sql,0,$from['s']).', '.$branchId.' '.substr($sql,$from['s']);}}
        return $sql;
    }
    return $sql;
}

function erpBranchScopeSql(string $sql): string
{
    if(empty($GLOBALS['erpBranchReady']))return $sql;
    $branchId=erpBranchId();$trim=ltrim($sql);if(preg_match('/^(SELECT|WITH)\b/i',$trim))return erpScopeSelectSql($sql,$branchId);
    if(preg_match('/^(INSERT|REPLACE)\b/i',$trim))return erpAppendInsertBranch($sql,'',$branchId);
    $tokens=erpSqlTokens($sql);$table=null;$alias=null;$targetIndex=null;$isDelete=false;
    if(preg_match('/^\s*UPDATE\s+/i',$sql)){$targetIndex=0;foreach($tokens as$i=>$t)if($t['v']==='update'){$targetIndex=$i+1;break;}}
    elseif(preg_match('/^\s*DELETE\s+FROM\s+/i',$sql)){foreach($tokens as$i=>$t)if($t['v']==='from'){$targetIndex=$i+1;$isDelete=true;break;}}
    if($targetIndex!==null&&isset($tokens[$targetIndex])){$table=$tokens[$targetIndex]['v'];if(in_array($table,ERP_BRANCH_TABLES,true)){$alias=$table;$next=$tokens[$targetIndex+1]??null;if($next&&$next['d']===0&&$next['v']==='as')$next=$tokens[$targetIndex+2]??null;elseif($next&&$next['d']===0&&in_array($next['v'],['set','where','order','limit'],true))$next=null;if($next&&$next['d']===0)$alias=$next['v'];return erpAddScopeWhere($sql,$alias.'.branch_id='.$branchId);}}
    return $sql;
}

class ErpBranchPDO extends PDO
{
    public function prepare(string $query,array $options=[]): PDOStatement|false{return parent::prepare(erpBranchScopeSql($query),$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false{$query=erpBranchScopeSql($query);return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);}
    public function exec(string $statement): int|false{return parent::exec(erpBranchScopeSql($statement));}
}
