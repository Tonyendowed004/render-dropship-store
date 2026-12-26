<?php
require_once __DIR__.'/cj_api.php';require_admin();
$error='';$results=[];
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$action=$_POST['action']??'';
 try{
  if($action==='search'){
   $term=trim((string)($_POST['term']??''));if($term==='')throw new RuntimeException('Enter a CJ product PID, product SKU or variant SKU.');
   $r=cj_request('GET','product/query',['pid'=>$term]);$p=$r['data']??[];
   if(!$p){$r=cj_request('GET','product/query',['productSku'=>$term]);$p=$r['data']??[];}
   if(!$p){$r=cj_request('GET','product/query',['variantSku'=>$term]);$p=$r['data']??[];}
   if(!$p)throw new RuntimeException('CJ returned no product details for that identifier.');
   $_SESSION['cj_import_product']=$p;header('Location: cj-import.php');exit;
  }
  if($action==='import'){
   $p=$_SESSION['cj_import_product']??null;$vid=trim((string)($_POST['vid']??''));if(!$p||$vid==='')throw new RuntimeException('Search a product and select a variant first.');
   $variant=null;foreach(($p['variants']??[]) as $v)if((string)($v['vid']??'')===$vid)$variant=$v;
   if(!$variant)throw new RuntimeException('Selected variant was not returned by CJ.');
   $title=trim((string)($p['productNameEn']??$p['productName']??'CJ product'));$title=mb_substr($title,0,255);
   $cost=(float)($variant['variantSellPrice']??$variant['sellPrice']??$p['sellPrice']??0);$sku=(string)($variant['variantSku']??$p['productSku']??'');
   $img=(string)($p['bigImage']??$p['productImageSet'][0]??'');
   $markup=(float)(getenv('DEFAULT_MARKUP_PERCENT')?:40);$price=round($cost*(1+$markup/100),2);
   $s=$pdo->prepare('INSERT INTO products(cj_pid,cj_vid,sku,title,description,image_url,supplier_cost,price,active) VALUES(?,?,?,?,?,?,?,?,1) ON DUPLICATE KEY UPDATE cj_pid=VALUES(cj_pid),sku=VALUES(sku),title=VALUES(title),description=VALUES(description),image_url=VALUES(image_url),supplier_cost=VALUES(supplier_cost)');
   $s->execute([(string)($p['pid']??''),$vid,$sku,$title,(string)($p['description']??''),$img,$cost,$price]);flash('CJ variant imported. Review the retail price before publishing.');header('Location: admin.php');exit;
  }
 }catch(Throwable $e){$error=$e->getMessage();}
}
$p=$_SESSION['cj_import_product']??null;page_start('Import CJ products');?><h1>Import from CJdropshipping</h1><div class="panel"><p>Search by CJ product PID, product SKU or variant SKU. Choose the exact variant and review the supplier cost and retail price before making it visible.</p><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="search"><label>CJ product / SKU</label><input name="term" required><button>Search CJ catalogue</button></form></div>
<?php if($p):?><div class="panel"><h2><?=e((string)($p['productNameEn']??'CJ product'))?></h2><?php $image=(string)($p['bigImage']??'');if($image):?><img src="<?=e($image)?>" alt="" style="max-width:220px"><?php endif?><p>PID: <?=e((string)($p['pid']??''))?> · SKU: <?=e((string)($p['productSku']??''))?></p><table><thead><tr><th>Variant</th><th>SKU</th><th>VID</th><th>Cost (USD)</th><th></th></tr></thead><tbody><?php foreach(($p['variants']??[]) as $v):?><tr><td><?=e((string)($v['variantNameEn']??$v['variantKey']??''))?></td><td><?=e((string)($v['variantSku']??''))?></td><td><?=e((string)($v['vid']??''))?></td><td><?=e((string)($v['variantSellPrice']??$v['sellPrice']??$p['sellPrice']??''))?></td><td><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="import"><input type="hidden" name="vid" value="<?=e((string)($v['vid']??''))?>"><button>Import variant</button></form></td></tr><?php endforeach?></tbody></table></div><?php endif?><p><a href="admin.php">Back to admin</a></p><?php page_end();?>
