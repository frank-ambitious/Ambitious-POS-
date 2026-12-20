<?php
require 'config.php';require_once 'hubtel_config.php';require_once 'gateways/Gateway.php';require_once 'gateways/HubtelGateway.php';
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict']);
session_start(); header('Content-Type: application/json');
function out($d,$c=200){http_response_code($c);echo json_encode($d);exit;}
function audit($act,$det=''){db()->prepare("INSERT INTO audit_logs(user_id,action,detail,ip) VALUES(?,?,?,?)")->execute([$_SESSION['uid']??null,$act,$det,$_SERVER['REMOTE_ADDR']??'']);}
function q1($sql,$p=[]){$s=db()->prepare($sql);$s->execute($p);return $s->fetchColumn();}
function curShift(){$s=db()->prepare("SELECT * FROM shifts WHERE user_id=? AND closed_at IS NULL ORDER BY id DESC LIMIT 1");$s->execute([$_SESSION['uid']]);return $s->fetch()?:null;}
function expected($sh){$u=$_SESSION['uid'];$t=$sh['opened_at'];
 $cash=q1("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN sales s ON s.id=p.sale_id WHERE p.method='cash' AND s.user_id=? AND s.branch_id=? AND s.sold_at>=?",[$u,$sh['branch_id'],$t]);
 $in=q1("SELECT COALESCE(SUM(amount),0) FROM cash_movements WHERE shift_id=? AND type='in'",[$sh['id']]);
 $out=q1("SELECT COALESCE(SUM(amount),0) FROM cash_movements WHERE shift_id=? AND type='out'",[$sh['id']]);
 $ref=q1("SELECT COALESCE(SUM(refund_amount),0) FROM returns WHERE method='cash' AND user_id=? AND created_at>=?",[$u,$t]);
 $cp=q1("SELECT COALESCE(SUM(amount),0) FROM customer_payments WHERE method='cash' AND user_id=? AND created_at>=?",[$u,$t]);
 return round($sh['opening_cash']+$cash+$in-$out-$ref+$cp,2);}
function csvSafe($v){return(is_string($v)&&$v!==''&&strpos('=+-@',$v[0])!==false)?"'".$v:$v;}
$in=json_decode(file_get_contents('php://input'),true)?:[]; $a=$_GET['a']??'';
if($a==='login'){
  $st=db()->prepare("SELECT u.*,r.name role FROM users u JOIN roles r ON r.id=u.role_id WHERE username=? AND active=1");$st->execute([$in['username']??'']);$u=$st->fetch();
  if(!$u||!password_verify($in['password']??'',$u['password_hash'])){audit('login_failed',$in['username']??'');out(['error'=>'Invalid credentials'],401);}
  session_regenerate_id(true);
  $_SESSION=['uid'=>$u['id'],'role'=>$u['role'],'branch'=>$u['branch_id']??(int)($in['branch_id']??1),'t'=>time(),'name'=>$u['full_name']];
  audit('login');out(['name'=>$u['full_name'],'role'=>$u['role'],'branch_id'=>$_SESSION['branch'],'branch'=>q1("SELECT name FROM branches WHERE id=?",[$_SESSION['branch']])]);
}
if(empty($_SESSION['uid'])||time()-$_SESSION['t']>SESSION_TIMEOUT){session_destroy();out(['error'=>'Not logged in'],401);}
$_SESSION['t']=time();
$mgr=in_array($_SESSION['role'],['Super Administrator','Branch Manager','Accountant','Sales Supervisor']);
try{
$inv=in_array($_SESSION['role'],['Super Administrator','Branch Manager','Inventory Manager']);$adm=$_SESSION['role']==='Super Administrator';
if(in_array($a,['products_admin','product_save','product_delete','stock_adjust','category_save','suppliers','supplier_save','purchases','purchase_save','transfers','transfer_save'])&&!$inv)out(['error'=>'Forbidden'],403);
if(in_array($a,['branches','branch_save','users','user_save','roles','settings_save','audit_list','permissions_get','permissions_save'])&&!$adm)out(['error'=>'Forbidden'],403);
$fin=in_array($_SESSION['role'],['Super Administrator','Branch Manager','Accountant']);$sup=in_array($_SESSION['role'],['Super Administrator','Branch Manager','Sales Supervisor']);
if(in_array($a,['expenses','expense_save','export','employees','employee_save'])&&!$fin)out(['error'=>'Forbidden'],403);
if(in_array($a,['sale_lookup','refund_save'])&&!$sup)out(['error'=>'Forbidden'],403);
if($a==='dashboard'&&!$mgr)out(['error'=>'Forbidden'],403);
$all=$_SESSION['role']==='Super Administrator'?0:1;$B=$_SESSION['branch'];
$MODS=['products','stock','suppliers','purchases','transfers','expenses','refunds','dashboard','exports','customers','employees'];
$MOD=['products_admin'=>'products','product_save'=>'products','product_delete'=>'products','category_save'=>'products','stock_adjust'=>'stock','suppliers'=>'suppliers','supplier_save'=>'suppliers','purchases'=>'purchases','purchase_save'=>'purchases','transfers'=>'transfers','transfer_save'=>'transfers','expenses'=>'expenses','expense_save'=>'expenses','sale_lookup'=>'refunds','refund_save'=>'refunds','dashboard'=>'dashboard','export'=>'exports','customer_statement'=>'customers','employees'=>'employees','employee_save'=>'employees'];
if(isset($MOD[$a])&&!$adm&&q1("SELECT COUNT(*) FROM role_denied rd JOIN roles r ON r.id=rd.role_id WHERE r.name=? AND rd.module=?",[$_SESSION['role'],$MOD[$a]]))out(['error'=>'Your role is not allowed to use this module'],403);
switch($a){
case 'categories':out(db()->query("SELECT id,name FROM categories ORDER BY name")->fetchAll());
case 'category_save':$n=trim($in['name']??'');if($n==='')out(['error'=>'Name required'],422);
  try{db()->prepare("INSERT INTO categories(name) VALUES(?)")->execute([$n]);}catch(PDOException $e){out(['error'=>'Category exists'],409);}audit('category_add',$n);out(['ok'=>1]);
case 'products_admin':
  $st=db()->prepare("SELECT p.id,p.sku,p.barcode,p.name,p.category_id,p.cost,p.price,p.tax_rate,p.min_stock,COALESCE(i.qty,0) qty FROM products p LEFT JOIN inventory i ON i.product_id=p.id AND i.branch_id=? WHERE p.active=1 ORDER BY p.name");
  $st->execute([$_SESSION['branch']]);out($st->fetchAll());
case 'product_save':
  $n=trim($in['name']??'');$sku=trim($in['sku']??'');
  if($n===''||$sku===''||!is_numeric($in['price']??null)||$in['price']<0)out(['error'=>'Name, SKU and a valid price are required'],422);
  $v=[$sku,trim($in['barcode']??'')?:null,$n,(int)($in['category_id']??0)?:null,max(0,(float)($in['cost']??0)),(float)$in['price'],min(100,max(0,(float)($in['tax_rate']??0))),max(0,(int)($in['min_stock']??0))];
  try{
    if(!empty($in['id'])){db()->prepare("UPDATE products SET sku=?,barcode=?,name=?,category_id=?,cost=?,price=?,tax_rate=?,min_stock=? WHERE id=?")->execute([...$v,(int)$in['id']]);}
    else{db()->prepare("INSERT INTO products(sku,barcode,name,category_id,cost,price,tax_rate,min_stock) VALUES(?,?,?,?,?,?,?,?)")->execute($v);}
  }catch(PDOException $e){out(['error'=>'SKU or barcode already exists'],409);}
  audit('product_save',$sku);out(['ok'=>1]);
case 'product_delete':db()->prepare("UPDATE products SET active=0 WHERE id=?")->execute([(int)($in['id']??0)]);audit('product_delete',(string)($in['id']??''));out(['ok'=>1]);
case 'stock_adjust':
  $d=(int)($in['change']??0);$pid=(int)($in['product_id']??0);if(!$d||!$pid)out(['error'=>'Enter a non-zero quantity'],422);
  $b=$_SESSION['branch'];$pdo=db();$pdo->beginTransaction();
  $pdo->prepare("INSERT INTO inventory(branch_id,product_id,qty) VALUES(?,?,?) ON DUPLICATE KEY UPDATE qty=qty+?")->execute([$b,$pid,$d,$d]);
  $pdo->prepare("INSERT INTO stock_movements(branch_id,product_id,change_qty,reason,ref,user_id) VALUES(?,?,?,'adjustment',?,?)")->execute([$b,$pid,$d,substr($in['note']??'',0,60),$_SESSION['uid']]);
  $pdo->commit();audit('stock_adjust',"p$pid $d");out(['ok'=>1]);
case 'suppliers':out(db()->query("SELECT id,name,phone,address FROM suppliers ORDER BY name")->fetchAll());
case 'supplier_save':$n=trim($in['name']??'');if($n==='')out(['error'=>'Name required'],422);
  db()->prepare("INSERT INTO suppliers(name,phone,address) VALUES(?,?,?)")->execute([$n,$in['phone']??'',$in['address']??'']);audit('supplier_add',$n);out(['ok'=>1]);
case 'purchases':$st=db()->prepare("SELECT p.id,p.ref,p.total,p.created_at,s.name supplier FROM purchases p LEFT JOIN suppliers s ON s.id=p.supplier_id WHERE p.branch_id=? ORDER BY p.id DESC LIMIT 50");$st->execute([$_SESSION['branch']]);out($st->fetchAll());
case 'purchase_save': // receives stock into the current branch and updates each product's cost price
  $items=$in['items']??[];if(!$items)out(['error'=>'Add at least one line'],422);
  $tot=0;foreach($items as $it){if((int)($it['product_id']??0)<1||(int)($it['qty']??0)<1||!is_numeric($it['unit_cost']??null)||$it['unit_cost']<0)out(['error'=>'Invalid purchase line'],422);$tot+=(int)$it['qty']*(float)$it['unit_cost'];}
  $pdo=db();$b=$_SESSION['branch'];$pdo->beginTransaction();
  try{
    $pdo->prepare("INSERT INTO purchases(branch_id,supplier_id,ref,total,user_id) VALUES(?,?,?,?,?)")->execute([$b,(int)($in['supplier_id']??0)?:null,substr($in['ref']??'',0,60),round($tot,2),$_SESSION['uid']]);
    $id=$pdo->lastInsertId();
    foreach($items as $it){$pid=(int)$it['product_id'];$q=(int)$it['qty'];$c=(float)$it['unit_cost'];
      $pdo->prepare("INSERT INTO purchase_items(purchase_id,product_id,qty,unit_cost) VALUES(?,?,?,?)")->execute([$id,$pid,$q,$c]);
      $pdo->prepare("INSERT INTO inventory(branch_id,product_id,qty) VALUES(?,?,?) ON DUPLICATE KEY UPDATE qty=qty+?")->execute([$b,$pid,$q,$q]);
      $pdo->prepare("UPDATE products SET cost=? WHERE id=?")->execute([$c,$pid]);
      $pdo->prepare("INSERT INTO stock_movements(branch_id,product_id,change_qty,reason,ref,user_id) VALUES(?,?,?,'purchase',?,?)")->execute([$b,$pid,$q,"PO$id",$_SESSION['uid']]);}
    $pdo->commit();
  }catch(Throwable $e){$pdo->rollBack();out(['error'=>'Could not save purchase'],500);}
  audit('purchase',"PO$id total ".round($tot,2));out(['ok'=>1,'id'=>$id]);
case 'transfers':$st=db()->prepare("SELECT t.id,t.qty,t.created_at,p.name product,f.name from_branch,b.name to_branch FROM stock_transfers t JOIN products p ON p.id=t.product_id JOIN branches f ON f.id=t.from_branch JOIN branches b ON b.id=t.to_branch WHERE t.from_branch=? OR t.to_branch=? ORDER BY t.id DESC LIMIT 50");$st->execute([$_SESSION['branch'],$_SESSION['branch']]);out($st->fetchAll());
case 'transfer_save': // from the current branch to another; refuses to move more than is in stock
  $from=$_SESSION['branch'];$to=(int)($in['to_branch']??0);$pid=(int)($in['product_id']??0);$q=(int)($in['qty']??0);
  if($q<1||!$pid||!$to||$to===$from)out(['error'=>'Choose a different branch, a product and a quantity'],422);
  $x=db()->prepare("SELECT id FROM branches WHERE id=? AND active=1");$x->execute([$to]);if(!$x->fetch())out(['error'=>'Branch not found'],422);
  $pdo=db();$pdo->beginTransaction();
  $r=$pdo->prepare("SELECT qty FROM inventory WHERE branch_id=? AND product_id=? FOR UPDATE");$r->execute([$from,$pid]);$have=(int)($r->fetchColumn()?:0);
  if($have<$q){$pdo->rollBack();out(['error'=>"Not enough stock (only $have available)"],409);}
  try{
    $pdo->prepare("UPDATE inventory SET qty=qty-? WHERE branch_id=? AND product_id=?")->execute([$q,$from,$pid]);
    $pdo->prepare("INSERT INTO inventory(branch_id,product_id,qty) VALUES(?,?,?) ON DUPLICATE KEY UPDATE qty=qty+?")->execute([$to,$pid,$q,$q]);
    $pdo->prepare("INSERT INTO stock_transfers(from_branch,to_branch,product_id,qty,user_id) VALUES(?,?,?,?,?)")->execute([$from,$to,$pid,$q,$_SESSION['uid']]);
    $ref='TR'.$pdo->lastInsertId();
    $m=$pdo->prepare("INSERT INTO stock_movements(branch_id,product_id,change_qty,reason,ref,user_id) VALUES(?,?,?,?,?,?)");
    $m->execute([$from,$pid,-$q,'transfer_out',$ref,$_SESSION['uid']]);$m->execute([$to,$pid,$q,'transfer_in',$ref,$_SESSION['uid']]);
    $pdo->commit();
  }catch(Throwable $e){$pdo->rollBack();out(['error'=>'Transfer failed'],500);}
  audit('transfer',"p$pid x$q $from->$to");out(['ok'=>1]);
case 'branches_lite':out(db()->query("SELECT id,name FROM branches WHERE active=1 ORDER BY name")->fetchAll());
case 'expenses':$st=db()->prepare("SELECT id,category,description,amount,created_at FROM expenses WHERE branch_id=? ORDER BY id DESC LIMIT 100");$st->execute([$B]);out($st->fetchAll());
case 'expense_save':$c=trim($in['category']??'');$m=$in['amount']??null;if($c===''||!is_numeric($m)||$m<=0)out(['error'=>'Category and a positive amount are required'],422);
  db()->prepare("INSERT INTO expenses(branch_id,category,description,amount,user_id,created_at) VALUES(?,?,?,?,?,?)")->execute([$B,$c,substr($in['description']??'',0,255),$m,$_SESSION['uid'],date('Y-m-d H:i:s')]);audit('expense',"$c $m");out(['ok'=>1]);
case 'shift_current':$s=curShift();if($s)$s['expected']=expected($s);out(['shift'=>$s]);
case 'shift_open':if(curShift())out(['error'=>'You already have an open shift'],409);$o=$in['opening_cash']??null;if(!is_numeric($o)||$o<0)out(['error'=>'Enter the opening cash'],422);
  db()->prepare("INSERT INTO shifts(branch_id,user_id,opened_at,opening_cash) VALUES(?,?,?,?)")->execute([$B,$_SESSION['uid'],date('Y-m-d H:i:s'),$o]);audit('shift_open',(string)$o);out(['ok'=>1]);
case 'cash_move':$s=curShift();if(!$s)out(['error'=>'Open a shift first'],409);$m=$in['amount']??null;if(!in_array($in['type']??'',['in','out'])||!is_numeric($m)||$m<=0)out(['error'=>'Choose in/out and a positive amount'],422);
  db()->prepare("INSERT INTO cash_movements(shift_id,type,amount,note,created_at) VALUES(?,?,?,?,?)")->execute([$s['id'],$in['type'],$m,substr($in['note']??'',0,120),date('Y-m-d H:i:s')]);audit('cash_'.$in['type'],(string)$m);out(['ok'=>1]);
case 'shift_close':$s=curShift();if(!$s)out(['error'=>'No open shift'],409);$c=$in['closing_cash']??null;if(!is_numeric($c)||$c<0)out(['error'=>'Enter the counted cash'],422);
  $e=expected($s);db()->prepare("UPDATE shifts SET closed_at=?,closing_cash=?,expected_cash=? WHERE id=?")->execute([date('Y-m-d H:i:s'),$c,$e,$s['id']]);audit('shift_close',"exp $e got $c");out(['expected'=>$e,'counted'=>(float)$c,'variance'=>round($c-$e,2)]);
case 'sale_lookup':$r=trim($in['ref']??'');if(strlen($r)<6)out(['error'=>'Enter at least 6 characters of the receipt reference'],422);
  $st=db()->prepare("SELECT id,receipt_no,uuid,subtotal,discount,total,sold_at FROM sales WHERE (receipt_no=? OR uuid LIKE CONCAT(?,'%')) AND branch_id=? LIMIT 1");$st->execute([$r,$r,$B]);$s=$st->fetch();if(!$s)out(['error'=>'Sale not found in this branch'],404);
  $it=db()->prepare("SELECT si.product_id,p.name,si.qty,si.unit_price,si.tax_rate,COALESCE((SELECT SUM(r.qty) FROM returns r WHERE r.sale_id=si.sale_id AND r.product_id=si.product_id),0) returned FROM sale_items si JOIN products p ON p.id=si.product_id WHERE si.sale_id=?");$it->execute([$s['id']]);$s['items']=$it->fetchAll();out($s);
case 'refund_save':$pdo=db();$sid=(int)($in['sale_id']??0);$meth=$in['method']??'cash';if(!in_array($meth,['cash','momo','bank','card','other']))out(['error'=>'Bad method'],422);
  $st=$pdo->prepare("SELECT * FROM sales WHERE id=? AND branch_id=?");$st->execute([$sid,$B]);$s=$st->fetch();if(!$s)out(['error'=>'Sale not found'],404);
  $f=$s['subtotal']>0?($s['subtotal']-$s['discount'])/$s['subtotal']:1;$tot=0;$pdo->beginTransaction();
  try{foreach($in['items']??[] as $it){$q=(int)($it['qty']??0);if($q<1)continue;$pid=(int)$it['product_id'];
    $r=$pdo->prepare("SELECT si.qty,si.unit_price,si.tax_rate,si.disc_pct,COALESCE((SELECT SUM(qty) FROM returns WHERE sale_id=si.sale_id AND product_id=si.product_id),0) ret FROM sale_items si WHERE si.sale_id=? AND si.product_id=? FOR UPDATE");$r->execute([$sid,$pid]);$row=$r->fetch();
    if(!$row||$q+$row['ret']>$row['qty']){$pdo->rollBack();out(['error'=>'Cannot return more than was sold'],409);}
    $amt=round($row['unit_price']*(1-$row['disc_pct']/100)*$q*(1+$row['tax_rate']/100)*$f,2);$tot+=$amt;
    $pdo->prepare("INSERT INTO returns(sale_id,product_id,qty,refund_amount,method,user_id,created_at) VALUES(?,?,?,?,?,?,?)")->execute([$sid,$pid,$q,$amt,$meth,$_SESSION['uid'],date('Y-m-d H:i:s')]);
    $pdo->prepare("INSERT INTO inventory(branch_id,product_id,qty) VALUES(?,?,?) ON DUPLICATE KEY UPDATE qty=qty+?")->execute([$B,$pid,$q,$q]);
    $pdo->prepare("INSERT INTO stock_movements(branch_id,product_id,change_qty,reason,ref,user_id) VALUES(?,?,?,'return',?,?)")->execute([$B,$pid,$q,'RET'.$sid,$_SESSION['uid']]);}
    if($tot<=0){$pdo->rollBack();out(['error'=>'Select items to return'],422);}$pdo->commit();
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();out(['error'=>'Refund failed'],500);}
  audit('refund',"sale $sid $tot");out(['refund'=>round($tot,2)]);
case 'dashboard':$p=[$all,$B];$ms="DATE_FORMAT(CURDATE(),'%Y-%m-01')";
  $rev=(float)q1("SELECT COALESCE(SUM(subtotal-discount),0) FROM sales WHERE sold_at>=$ms AND (?=0 OR branch_id=?)",$p);
  $cogs=(float)q1("SELECT COALESCE(SUM(si.qty*p.cost),0) FROM sale_items si JOIN sales s ON s.id=si.sale_id JOIN products p ON p.id=si.product_id WHERE s.sold_at>=$ms AND (?=0 OR s.branch_id=?)",$p);
  $exp=(float)q1("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE created_at>=$ms AND (?=0 OR branch_id=?)",$p);
  $top=db()->prepare("SELECT p.name,SUM(si.qty) qty FROM sale_items si JOIN sales s ON s.id=si.sale_id JOIN products p ON p.id=si.product_id WHERE s.sold_at>=CURDATE()-INTERVAL 30 DAY AND (?=0 OR s.branch_id=?) GROUP BY p.id,p.name ORDER BY qty DESC LIMIT 5");$top->execute($p);
  $ser=db()->prepare("SELECT DATE(sold_at) d,SUM(total) t FROM sales WHERE sold_at>=CURDATE()-INTERVAL 13 DAY AND (?=0 OR branch_id=?) GROUP BY d ORDER BY d");$ser->execute($p);
  $rec=db()->prepare("SELECT receipt_no,total,sold_at FROM sales WHERE (?=0 OR branch_id=?) ORDER BY id DESC LIMIT 5");$rec->execute($p);
  out(['today'=>(float)q1("SELECT COALESCE(SUM(total),0) FROM sales WHERE DATE(sold_at)=CURDATE() AND (?=0 OR branch_id=?)",$p),'month'=>round($rev,2),'profit'=>round($rev-$cogs-$exp,2),'expenses'=>$exp,
   'products'=>(int)q1("SELECT COUNT(*) FROM products WHERE active=1"),'customers'=>(int)q1("SELECT COUNT(*) FROM customers"),'branches'=>(int)q1("SELECT COUNT(*) FROM branches WHERE active=1"),
   'low'=>(int)q1("SELECT COUNT(*) FROM inventory i JOIN products p ON p.id=i.product_id WHERE i.qty<=p.min_stock AND (?=0 OR i.branch_id=?)",$p),'top'=>$top->fetchAll(),'series'=>$ser->fetchAll(),'recent'=>$rec->fetchAll()]);
case 'export':$f=$_GET['from']??date('Y-m-01');$t=$_GET['to']??date('Y-m-d');$p=[$f,$t,$all,$B];$ty=$_GET['type']??'';
  $Q=['sales'=>"SELECT s.sold_at Date,s.receipt_no Receipt,b.name Branch,s.subtotal Subtotal,s.discount Discount,s.tax Tax,s.total Total,(SELECT GROUP_CONCAT(method) FROM payments WHERE sale_id=s.id) Payment FROM sales s JOIN branches b ON b.id=s.branch_id WHERE DATE(s.sold_at) BETWEEN ? AND ? AND (?=0 OR s.branch_id=?) ORDER BY s.sold_at",
   'tax'=>"SELECT DATE(sold_at) Date,SUM(subtotal-discount) Taxable,SUM(tax) Tax FROM sales WHERE DATE(sold_at) BETWEEN ? AND ? AND (?=0 OR branch_id=?) GROUP BY DATE(sold_at) ORDER BY 1",
   'purchases'=>"SELECT p.created_at Date,p.ref Reference,s.name Supplier,p.total Total FROM purchases p LEFT JOIN suppliers s ON s.id=p.supplier_id WHERE DATE(p.created_at) BETWEEN ? AND ? AND (?=0 OR p.branch_id=?) ORDER BY p.id",
   'expenses'=>"SELECT created_at Date,category Category,description Description,amount Amount FROM expenses WHERE DATE(created_at) BETWEEN ? AND ? AND (?=0 OR branch_id=?) ORDER BY id"];
  if($ty==='customers'||$ty==='suppliers'){$sql=$ty==='customers'?"SELECT name Name,phone Phone,address Address,balance_owed Balance FROM customers":"SELECT name Name,phone Phone,address Address FROM suppliers";$p=[];}
  elseif(isset($Q[$ty]))$sql=$Q[$ty];else out(['error'=>'Unknown export'],422);
  $st=db()->prepare($sql);$st->execute($p);$rows=$st->fetchAll();audit('export',$ty);
  header('Content-Type: text/csv; charset=utf-8');header("Content-Disposition: attachment; filename=\"$ty-$f-to-$t.csv\"");$o=fopen('php://output','w');
  fputcsv($o,$rows?array_keys($rows[0]):['(no data)']);foreach($rows as $r)fputcsv($o,array_map('csvSafe',$r));exit;
case 'settings_public':out(db()->query("SELECT k,v FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR));
case 'settings_save':$okk=['business_name','business_address','business_phone','receipt_footer','currency','receipt_width','loyalty_per_ghs','payment_methods','open_drawer','max_cashier_discount','points_value','hubtel_enabled'];$S=$in['settings']??[];
  foreach($okk as $k){if(!isset($S[$k]))continue;$v=substr(trim((string)$S[$k]),0,255);
    if($k==='receipt_width'&&!in_array($v,['58','80','a4']))$v='80';
    if($k==='payment_methods')$v=implode(',',array_values(array_intersect(explode(',',$v),['cash','momo','bank','card','other'])))?:'cash';
    if($k==='loyalty_per_ghs'&&(!is_numeric($v)||$v<0))$v='0';
    if($k==='open_drawer')$v=$v==='1'?'1':'0';
    if(in_array($k,['max_cashier_discount','points_value'])&&(!is_numeric($v)||$v<0))$v='0';
    if($k==='hubtel_enabled')$v=$v==='1'?'1':'0';
    db()->prepare("REPLACE INTO settings(k,v) VALUES(?,?)")->execute([$k,$v]);}
  audit('settings_save');out(['ok'=>1]);
case 'customers':$q=trim($in['q']??'');
  if($q===''){$st=db()->query("SELECT id,name,phone,address,loyalty_points,balance_owed FROM customers ORDER BY name LIMIT 50");}
  else{$st=db()->prepare("SELECT id,name,phone,address,loyalty_points,balance_owed FROM customers WHERE name LIKE ? OR phone LIKE ? ORDER BY name LIMIT 20");$st->execute(["%$q%","%$q%"]);}out($st->fetchAll());
case 'customer_save':$n=trim($in['name']??'');if($n==='')out(['error'=>'Name required'],422);
  try{db()->prepare("INSERT INTO customers(name,phone,address) VALUES(?,?,?)")->execute([$n,trim($in['phone']??'')?:null,substr($in['address']??'',0,255)]);}catch(PDOException $e){out(['error'=>'Phone number already registered'],409);}
  audit('customer_add',$n);out(['ok'=>1,'id'=>(int)db()->lastInsertId()]);
case 'customer_pay':$cid=(int)($in['id']??0);$m=$in['amount']??null;$bal=(float)q1("SELECT balance_owed FROM customers WHERE id=?",[$cid]);
  if(!is_numeric($m)||$m<=0||$bal<=0)out(['error'=>'Nothing to pay or invalid amount'],422);$m=min((float)$m,$bal);$meth=in_array($in['method']??'',['cash','momo','bank','card','other'])?$in['method']:'cash';
  $pdo=db();$pdo->beginTransaction();$pdo->prepare("INSERT INTO customer_payments(customer_id,amount,method,user_id,created_at) VALUES(?,?,?,?,?)")->execute([$cid,$m,$meth,$_SESSION['uid'],date('Y-m-d H:i:s')]);
  $pdo->prepare("UPDATE customers SET balance_owed=balance_owed-? WHERE id=?")->execute([$m,$cid]);$pdo->commit();audit('customer_pay',"c$cid $m");out(['paid'=>$m]);
case 'customer_statement':if(!$mgr)out(['error'=>'Forbidden'],403);$cid=(int)($in['id']??0);
  $c=db()->prepare("SELECT id,name,phone,loyalty_points,balance_owed FROM customers WHERE id=?");$c->execute([$cid]);$cu=$c->fetch();if(!$cu)out(['error'=>'Not found'],404);
  $s=db()->prepare("SELECT s.sold_at,s.receipt_no,s.total,(SELECT COALESCE(SUM(amount),0) FROM payments WHERE sale_id=s.id) paid FROM sales s WHERE s.customer_id=? ORDER BY s.id DESC LIMIT 100");$s->execute([$cid]);
  $p=db()->prepare("SELECT created_at,amount,method FROM customer_payments WHERE customer_id=? ORDER BY id DESC LIMIT 100");$p->execute([$cid]);out(['customer'=>$cu,'sales'=>$s->fetchAll(),'payments'=>$p->fetchAll()]);
case 'audit_list':out(db()->query("SELECT a.created_at,u.username,a.action,a.detail,a.ip FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 200")->fetchAll());
case 'permissions_get':$d=[];foreach(db()->query("SELECT role_id,module FROM role_denied")->fetchAll() as $r)$d[$r['role_id']][]=$r['module'];out(['roles'=>db()->query("SELECT id,name FROM roles")->fetchAll(),'modules'=>$MODS,'denied'=>(object)$d]);
case 'permissions_save':$rid=(int)($in['role_id']??0);$rn=q1("SELECT name FROM roles WHERE id=?",[$rid]);if(!$rn||$rn==='Super Administrator')out(['error'=>'Invalid role'],422);
  $den=array_values(array_intersect($in['denied']??[],$MODS));$pdo=db();$pdo->beginTransaction();$pdo->prepare("DELETE FROM role_denied WHERE role_id=?")->execute([$rid]);
  foreach($den as $m)$pdo->prepare("INSERT INTO role_denied(role_id,module) VALUES(?,?)")->execute([$rid,$m]);$pdo->commit();audit('permissions',"$rn: ".implode(',',$den));out(['ok'=>1]);
case 'employees':out(db()->query("SELECT e.id,e.full_name,e.position,e.phone,e.hire_date,e.salary,e.active,b.name branch FROM employees e LEFT JOIN branches b ON b.id=e.branch_id ORDER BY e.active DESC,e.full_name")->fetchAll());
case 'employee_save':
  if(!empty($in['id'])&&!isset($in['full_name'])){db()->prepare("UPDATE employees SET active=? WHERE id=?")->execute([empty($in['active'])?0:1,(int)$in['id']]);audit('employee_status',(string)$in['id']);out(['ok'=>1]);}
  $n=trim($in['full_name']??'');$sal=$in['salary']??0;if($n===''||($sal!==''&&(!is_numeric($sal)||$sal<0)))out(['error'=>'Name and a valid salary are required'],422);
  $hd=trim($in['hire_date']??'')!==''&&strtotime($in['hire_date'])?date('Y-m-d',strtotime($in['hire_date'])):null;
  db()->prepare("INSERT INTO employees(full_name,position,phone,branch_id,hire_date,salary) VALUES(?,?,?,?,?,?)")->execute([$n,substr($in['position']??'',0,80),substr($in['phone']??'',0,30),(int)($in['branch_id']??0)?:null,$hd,$sal===''?0:$sal]);audit('employee_add',$n);out(['ok'=>1]);
case 'hubtel_info':out(['enabled'=>hubtel_ready()&&q1("SELECT v FROM settings WHERE k='hubtel_enabled'")==='1','channels'=>HUBTEL_CHANNELS]);
case 'hubtel_charge':
  if(!hubtel_ready()||q1("SELECT v FROM settings WHERE k='hubtel_enabled'")!=='1')out(['error'=>'Hubtel is not enabled'],409);
  $amt=$in['amount']??null;$ph=hubtel_msisdn((string)($in['phone']??''));$chn=$in['channel']??'';
  if(!is_numeric($amt)||$amt<=0||!$ph||!isset(HUBTEL_CHANNELS[$chn]))out(['error'=>'Enter a valid amount, Mobile Money number and network'],422);
  $amt=round((float)$amt,2);$ref='P'.bin2hex(random_bytes(10));
  db()->prepare("INSERT INTO hubtel_payments(client_reference,branch_id,user_id,amount,phone,channel,created_at) VALUES(?,?,?,?,?,?,?)")->execute([$ref,$B,$_SESSION['uid'],$amt,$ph,$chn,date('Y-m-d H:i:s')]);
  $r=(new HubtelGateway)->charge($amt,'GHS',['phone'=>$ph,'channel'=>$chn,'name'=>(string)($in['name']??''),'reference'=>$ref]);
  if($r['status']==='failed'){db()->prepare("UPDATE hubtel_payments SET status='failed',message=? WHERE client_reference=?")->execute([$r['message'],$ref]);out(['error'=>$r['message']],502);}
  audit('hubtel_charge',"$ref $amt");out(['reference'=>$ref,'status'=>'pending']);
case 'hubtel_status':$ref=(string)($in['reference']??'');$hs=db()->prepare("SELECT status,message,created_at,last_checked,branch_id FROM hubtel_payments WHERE client_reference=?");$hs->execute([$ref]);$h=$hs->fetch();
  if(!$h||(!$adm&&(int)$h['branch_id']!==(int)$B))out(['error'=>'Unknown payment'],404);
  if(!in_array($h['status'],['paid','refunded'],true)){$age=time()-strtotime($h['created_at']);$since=$h['last_checked']?time()-strtotime($h['last_checked']):999;
    if((!empty($in['force'])||$age>=60)&&$since>=20){hubtel_apply($ref);$hs->execute([$ref]);$h=$hs->fetch();}}
  out(['status'=>$h['status'],'message'=>$h['message']]);
case 'hubtel_list':if(!$mgr)out(['error'=>'Forbidden'],403);
  $hl=db()->prepare("SELECT created_at,client_reference,CONCAT('xxxxxx',RIGHT(phone,4)) phone,amount,status,message,(sale_id IS NOT NULL) used FROM hubtel_payments WHERE (?=0 OR branch_id=?) ORDER BY id DESC LIMIT 100");$hl->execute([$all,$B]);out($hl->fetchAll());
case 'branches':out(db()->query("SELECT id,code,name,address,phone,active FROM branches ORDER BY id")->fetchAll());
case 'branch_save':
  $c=strtoupper(trim($in['code']??''));$n=trim($in['name']??'');if($c===''||$n==='')out(['error'=>'Code and name required'],422);
  try{
    if(!empty($in['id']))db()->prepare("UPDATE branches SET code=?,name=?,address=?,phone=?,active=? WHERE id=?")->execute([$c,$n,$in['address']??'',$in['phone']??'',empty($in['active'])&&isset($in['active'])?0:1,(int)$in['id']]);
    else{db()->prepare("INSERT INTO branches(code,name,address,phone) VALUES(?,?,?,?)")->execute([$c,$n,$in['address']??'',$in['phone']??'']);
      db()->prepare("INSERT INTO terminals(branch_id,code) VALUES(?,?)")->execute([db()->lastInsertId(),$c.'-T1']);}
  }catch(PDOException $e){out(['error'=>'Branch code already exists'],409);}
  audit('branch_save',$c);out(['ok'=>1]);
case 'roles':out(db()->query("SELECT id,name FROM roles")->fetchAll());
case 'users':out(db()->query("SELECT u.id,u.username,u.full_name,u.role_id,r.name role,u.branch_id,u.active FROM users u JOIN roles r ON r.id=u.role_id ORDER BY u.id")->fetchAll());
case 'user_save':
  $un=trim($in['username']??'');$pw=$in['password']??'';$new=empty($in['id']);
  if($un===''||(int)($in['role_id']??0)<1||($new&&strlen($pw)<8)||($pw!==''&&strlen($pw)<8))out(['error'=>'Username, role and an 8+ character password are required'],422);
  $br=(int)($in['branch_id']??0)?:null;
  try{
    if($new)db()->prepare("INSERT INTO users(username,password_hash,full_name,role_id,branch_id) VALUES(?,?,?,?,?)")->execute([$un,password_hash($pw,PASSWORD_DEFAULT),$in['full_name']??'',(int)$in['role_id'],$br]);
    else{db()->prepare("UPDATE users SET username=?,full_name=?,role_id=?,branch_id=?,active=? WHERE id=?")->execute([$un,$in['full_name']??'',(int)$in['role_id'],$br,empty($in['active'])&&isset($in['active'])?0:1,(int)$in['id']]);
      if($pw!=='')db()->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash($pw,PASSWORD_DEFAULT),(int)$in['id']]);}
  }catch(PDOException $e){out(['error'=>'Username already exists'],409);}
  audit($new?'user_add':'user_edit',$un);out(['ok'=>1]);
case 'products':
  $st=db()->prepare("SELECT p.id,p.sku,p.barcode,p.name,p.price,p.tax_rate,COALESCE(i.qty,0) qty FROM products p LEFT JOIN inventory i ON i.product_id=p.id AND i.branch_id=? WHERE p.active=1");
  $st->execute([$_SESSION['branch']]);out($st->fetchAll());
case 'sync_sales': // idempotent: the UUID is generated on the terminal, so a retry never duplicates a sale
  $ok=[];$dup=0;$pdo=db();
  foreach($in['sales']??[] as $s){
    $pdo->beginTransaction();
    try{
      $x=$pdo->prepare("SELECT id FROM sales WHERE uuid=?");$x->execute([$s['uuid']]);
      if($x->fetch()){$dup++;$ok[]=$s['uuid'];$pdo->rollBack();continue;}
      $sub=0;$tax=0;$rows=[];
      foreach($s['items'] as $it){ // prices come from the server, never trusted from the client
        $q=$pdo->prepare("SELECT id,price,tax_rate FROM products WHERE id=?");$q->execute([$it['product_id']]);$p=$q->fetch();
        $n=max(1,(int)$it['qty']);$dp=min(100,max(0,(float)($it['disc_pct']??0)));if($_SESSION['role']==='Cashier')$dp=min($dp,(float)q1("SELECT v FROM settings WHERE k='max_cashier_discount'"));$line=$p['price']*$n*(1-$dp/100);$sub+=$line;$tax+=$line*$p['tax_rate']/100;$rows[]=[$p,$n,$dp];}
      $cid=(int)($s['customer_id']??0)?:null;$disc=min(max(0,(float)($s['discount']??0)),$sub);
      if($_SESSION['role']==='Cashier')$disc=min($disc,$sub*(float)q1("SELECT v FROM settings WHERE k='max_cashier_discount'")/100);
      $pr=0;$pv=(float)q1("SELECT v FROM settings WHERE k='points_value'");
      if($cid&&$pv>0&&(int)($s['points_redeemed']??0)>0){$have=(int)q1("SELECT loyalty_points FROM customers WHERE id=? FOR UPDATE",[$cid]);$pr=max(0,min((int)$s['points_redeemed'],$have,(int)floor(($sub-$disc)/$pv+1e-9)));$disc+=$pr*$pv;}
      $total=round($sub-$disc+$tax,2);
      $paid=array_sum(array_column($s['payments'],'amount'));
      $cid=(int)($s['customer_id']??0)?:null;$debt=round($total-$paid,2);if($debt<0.011)$debt=0;if($debt>0&&!$cid)throw new Exception('Underpaid');
      $pdo->prepare("INSERT INTO sales(uuid,branch_id,user_id,customer_id,subtotal,discount,tax,total,sold_at) VALUES(?,?,?,?,?,?,?,?,?)")
          ->execute([$s['uuid'],$_SESSION['branch'],$_SESSION['uid'],$s['customer_id']??null,round($sub,2),$disc,round($tax,2),$total,date('Y-m-d H:i:s',strtotime($s['sold_at']))]);
      $id=$pdo->lastInsertId();
      $pdo->prepare("UPDATE sales SET receipt_no=? WHERE id=?")->execute([sprintf('%d-%s-%06d',$_SESSION['branch'],date('ymd'),$id),$id]);
      foreach($rows as [$p,$n,$dp]){
        $pdo->prepare("INSERT INTO sale_items(sale_id,product_id,qty,unit_price,tax_rate,disc_pct) VALUES(?,?,?,?,?,?)")->execute([$id,$p['id'],$n,$p['price'],$p['tax_rate'],$dp]);
        $pdo->prepare("INSERT INTO inventory(branch_id,product_id,qty) VALUES(?,?,?) ON DUPLICATE KEY UPDATE qty=qty-?")->execute([$_SESSION['branch'],$p['id'],-$n,$n]);
        $pdo->prepare("INSERT INTO stock_movements(branch_id,product_id,change_qty,reason,ref,user_id) VALUES(?,?,?,'sale',?,?)")->execute([$_SESSION['branch'],$p['id'],-$n,$s['uuid'],$_SESSION['uid']]);}
      foreach($s['payments'] as $py)$pdo->prepare("INSERT INTO payments(sale_id,method,amount,reference) VALUES(?,?,?,?)")->execute([$id,$py['method'],$py['amount'],substr($py['reference']??'',0,60)?:null]);
      foreach($s['payments'] as $py){if(($py['method']??'')==='momo'&&!empty($py['reference'])){ // link a Hubtel payment to this sale (each paid reference can be used once)
        $hh=$pdo->prepare("UPDATE hubtel_payments SET sale_id=? WHERE client_reference=? AND status='paid' AND sale_id IS NULL");$hh->execute([$id,$py['reference']]);
        if(!$hh->rowCount()&&q1("SELECT COUNT(*) FROM settings WHERE k='hubtel_enabled' AND v='1'"))audit('unverified_momo',substr($py['reference'],0,40));}}
      if($cid){if($pr>0){$pdo->prepare("UPDATE customers SET loyalty_points=loyalty_points-? WHERE id=?")->execute([$pr,$cid]);$pdo->prepare("UPDATE sales SET points_redeemed=? WHERE id=?")->execute([$pr,$id]);}if($debt>0)$pdo->prepare("UPDATE customers SET balance_owed=balance_owed+? WHERE id=?")->execute([$debt,$cid]);
        $lr=(float)q1("SELECT v FROM settings WHERE k='loyalty_per_ghs'");if($lr>0)$pdo->prepare("UPDATE customers SET loyalty_points=loyalty_points+? WHERE id=?")->execute([(int)floor($total*$lr),$cid]);}
      $pdo->commit();$ok[]=$s['uuid'];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();}
  }
  $pdo->prepare("INSERT INTO sync_logs(branch_id,received,accepted,duplicates) VALUES(?,?,?,?)")->execute([$_SESSION['branch'],count($in['sales']??[]),count($ok),$dup]);
  out(['synced'=>$ok]);
case 'report_daily':
  if(!$mgr)out(['error'=>'Forbidden'],403);
  $all=$_SESSION['role']==='Super Administrator';
  $st=db()->prepare("SELECT DATE(sold_at) day,branch_id,COUNT(*) sales,SUM(total) revenue FROM sales WHERE (?=1 OR branch_id=?) AND sold_at>=CURDATE()-INTERVAL 30 DAY GROUP BY day,branch_id ORDER BY day DESC");
  $st->execute([$all?1:0,$_SESSION['branch']]);out($st->fetchAll());
case 'low_stock':
  $st=db()->prepare("SELECT p.name,i.qty,p.min_stock FROM inventory i JOIN products p ON p.id=i.product_id WHERE i.branch_id=? AND i.qty<=p.min_stock");$st->execute([$_SESSION['branch']]);out($st->fetchAll());
case 'logout':audit('logout');session_destroy();out(['ok'=>1]);
default:out(['error'=>'Unknown action'],404);}
}catch(Throwable $e){out(['error'=>'Server error'],500);}
