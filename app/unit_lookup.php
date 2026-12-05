<?php
if(session_status()===PHP_SESSION_NONE)session_start();
header('Content-Type: application/json; charset=utf-8');
if(!isset($_SESSION['user_id'])){http_response_code(401);echo json_encode([],JSON_UNESCAPED_UNICODE);exit;}
require_once __DIR__.'/../db.php';
$item=trim($_GET['item']??'');
if($item===''){echo json_encode([],JSON_UNESCAPED_UNICODE);exit;}
$st=$pdo->prepare("SELECT iu.unit_name,iu.factor,iu.sale_price,(i.cost_price*iu.factor) AS cost_price FROM item_units iu JOIN items i ON i.item_code=iu.item_code WHERE iu.item_code=? ORDER BY iu.factor");$st->execute([$item]);$rows=$st->fetchAll();
if(!$rows){$st=$pdo->prepare("SELECT unit_code AS unit_name,1 AS factor,0 AS sale_price,cost_price FROM items WHERE item_code=?");$st->execute([$item]);$rows=$st->fetchAll();}
echo json_encode($rows,JSON_UNESCAPED_UNICODE);
