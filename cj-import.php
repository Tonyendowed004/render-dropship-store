<?php
require_once __DIR__.'/cj_api.php';
require_admin();
$error='';
$catalogue=$_SESSION['cj_import_catalogue']??[];
$bulkReport=$_SESSION['cj_bulk_import_report']??null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 $action=$_POST['action']??'';
 try{
  if($action==='browse'){
   $r=cj_request('GET','product/listV2',['page'=>1,'size'=>20]);
   $groups=$r['data']['content']??[];
   $items=[];
   foreach($groups as $group){
    foreach(($group['productList']??[]) as $item)$items[]=$item;
   }
   if(!$items && isset($r['data']['list']) && is_array($r['data']['list']))$items=$r['data']['list'];
   $_SESSION['cj_import_catalogue']=$items;
   $catalogue=$items;
   unset($_SESSION['cj_bulk_import_report']);
   $bulkReport=null;
   if(!$catalogue)throw new RuntimeException('CJ returned no products. Try again or search by a product SKU.');
  }elseif($action==='bulk_import'){
   $catalogue=$_SESSION['cj_import_catalogue']??[];
   if(!$catalogue)throw new RuntimeException('Load the first 20 CJ products before running the bulk importer.');
   $markup=max(0,(float)(getenv('DEFAULT_MARKUP_PERCENT')?:40));
   $insert=$pdo->prepare('INSERT INTO products(cj_pid,cj_vid,sku,title,description,image_url,supplier_cost,price,active) VALUES(?,?,?,?,?,?,?,?,1) ON DUPLICATE KEY UPDATE cj_pid=VALUES(cj_pid),sku=VALUES(sku),title=VALUES(title),description=VALUES(description),image_url=VALUES(image_url),supplier_cost=VALUES(supplier_cost),price=VALUES(price),active=1');
   $success=[];$failed=[];
   foreach($catalogue as $item){
    $pid=(string)($item['id']??$item['pid']??$item['productId']??'');
    $name=(string)($item['nameEn']??$item['productNameEn']??'CJ product');
    if($pid===''){$failed[]=$name.': missing product PID';continue;}
    try{
     $detail=cj_request('GET','product/query',['pid'=>$pid]);
     $product=$detail['data']??null;
     $variants=is_array($product)?($product['variants']??[]):[];
     if(!is_array($variants)||!$variants)throw new RuntimeException('No variants returned by CJ.');
     $chosen=null;
     foreach($variants as $variant){
      $vid=(string)($variant['vid']??'');
      $cost=(float)($variant['variantSellPrice']??$product['sellPrice']??0);
      if($vid!==''&&$cost>0){$chosen=$variant;break;}
     }
     if(!$chosen)throw new RuntimeException('No variant with a valid ID and supplier price.');
     $vid=(string)$chosen['vid'];
     $cost=(float)($chosen['variantSellPrice']??$product['sellPrice']??0);
     $title=mb_substr(trim((string)($product['productNameEn']??$name)),0,255);
     $sku=(string)($chosen['variantSku']??$product['productSku']??$item['sku']??'');
     $img=(string)($chosen['variantImage']??$product['bigImage']??$item['bigImage']??$item['productImage']??'');
     $description=(string)($product['description']??'');
     $price=ceil(($cost*(float)(getenv('USD_TO_NGN_RATE')?:'1500')*(1+$markup/100))/100)*100;
     $insert->execute([$pid,$vid,$sku,$title,$description,$img,$cost,$price]);
     $success[]=$title;
    }catch(Throwable $one){$failed[]=$name.': '.$one->getMessage();}
   }
   $_SESSION['cj_bulk_import_report']=['success'=>$success,'failed'=>$failed,'total'=>count($catalogue)];
   header('Location: cj-import.php');exit;
  }elseif($action==='search'||$action==='view'){
   $term=trim((string)($_POST['term']??$_POST['pid']??''));
   if($term==='')throw new RuntimeException('Enter a CJ product PID, product SKU or variant SKU.');
   if($action==='view'){
    $r=cj_request('GET','product/query',['pid'=>$term]);
    $p=$r['data']??null;
    if(!is_array($p)||empty($p['variants']))throw new RuntimeException('CJ returned no variants for this product.');
   }else{
    $p=null;$looksPid=(bool)preg_match('/^[0-9a-f-]{30,}$/i',$term);
    $keys=$looksPid?['pid','productSku','variantSku']:['productSku','variantSku','pid'];
    foreach($keys as $key){
     try{$r=cj_request('GET','product/query',[$key=>$term]);$candidate=$r['data']??null;if(is_array($candidate)&&!empty($candidate['variants'])){$p=$candidate;break;}}
     catch(Throwable $ignored){}
    }
    if(!$p)throw new RuntimeException('CJ returned no product detail with variants. Check the identifier and your CJ API access.');
   }
   $_SESSION['cj_import_product']=$p;
   header('Location: cj-import.php');exit;
  }elseif($action==='import'){
   $p=$_SESSION['cj_import_product']??null;
   $vid=trim((string)($_POST['vid']??''));
   if(!$p||$vid==='')throw new RuntimeException('Load a product and select a variant first.');
   $variant=null;
   foreach(($p['variants']??[]) as $v)if((string)($v['vid']??'')===$vid)$variant=$v;
   if(!$variant)throw new RuntimeException('Selected variant was not returned by CJ.');
   $title=mb_substr(trim((string)($p['productNameEn']??'CJ product')),0,255);
   $cost=(float)($variant['variantSellPrice']??$p['sellPrice']??0);
   $sku=(string)($variant['variantSku']??$p['productSku']??'');
   $img=(string)($variant['variantImage']??$p['bigImage']??'');
   $markup=max(0,(float)(getenv('DEFAULT_MARKUP_PERCENT')?:40));
   $price=ceil(($cost*(float)(getenv('USD_TO_NGN_RATE')?:'1500')*(1+$markup/100))/100)*100;
   $s=$pdo->prepare('INSERT INTO products(cj_pid,cj_vid,sku,title,description,image_url,supplier_cost,price,active) VALUES(?,?,?,?,?,?,?,?,1) ON DUPLICATE KEY UPDATE cj_pid=VALUES(cj_pid),sku=VALUES(sku),title=VALUES(title),description=VALUES(description),image_url=VALUES(image_url),supplier_cost=VALUES(supplier_cost),price=VALUES(price),active=1');
   $s->execute([(string)($p['pid']??''),$vid,$sku,$title,(string)($p['description']??''),$img,$cost,$price]);
   flash('CJ variant imported and made visible in the storefront. Review its retail price, shipping and stock before selling.');
   header('Location: admin.php');exit;
  }
 }catch(Throwable $e){$error=$e->getMessage();}
}
$p=$_SESSION['cj_import_product']??null;
page_start('Import CJ products');
?>
<h1>Import from CJdropshipping</h1>
<div class="panel">
 <h2>Browse 20 CJ products</h2>
 <p>Load the first 20 products from CJ's catalogue. The bulk importer will choose the first variant returned by CJ that has a variant ID and a supplier price, calculate your retail price using the configured markup, and publish it in your store.</p>
 <form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="browse"><button>Load first 20 products</button></form>
 <?php if($catalogue):?>
  <form method="post" style="margin-top:12px" onsubmit="return confirm('Import and publish all <?=count($catalogue)?> loaded catalogue products using the first valid CJ variant for each?');"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="bulk_import"><button type="submit">Automatically import and publish all <?=count($catalogue)?> products</button></form>
 <?php endif?>
</div>
<?php if($bulkReport):?>
 <div class="panel">
  <h2>Bulk import results</h2>
  <p><strong><?=count($bulkReport['success'])?></strong> products imported and published out of <?= (int)$bulkReport['total']?> loaded.</p>
  <?php if($bulkReport['success']):?><h3>Published</h3><ul><?php foreach($bulkReport['success'] as $name):?><li><?=e($name)?></li><?php endforeach?></ul><?php endif?>
  <?php if($bulkReport['failed']):?><h3>Not imported</h3><ul><?php foreach($bulkReport['failed'] as $reason):?><li><?=e($reason)?></li><?php endforeach?></ul><?php endif?>
  <p>Check stock, shipping availability, product options and final retail prices in CJ and your admin dashboard before accepting orders.</p>
 </div>
<?php endif?>
<div class="panel">
 <h2>Search by PID or SKU</h2>
 <form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="search"><label>CJ product PID / product SKU / variant SKU</label><input name="term" required><button>Search CJ catalogue</button></form>
 <?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif?>
</div>
<?php if($catalogue):?>
 <h2>CJ catalogue results</h2>
 <div class="panel"><p>Showing up to 20 catalogue products.</p>
 <?php foreach($catalogue as $item):$pid=(string)($item['id']??$item['pid']??$item['productId']??'');$name=(string)($item['nameEn']??$item['productNameEn']??'CJ product');$image=(string)($item['bigImage']??$item['productImage']??'');$cost=(string)($item['sellPrice']??'');$sku=(string)($item['sku']??$item['spu']??$item['productSku']??'');?>
  <div style="display:flex;gap:14px;align-items:center;padding:12px 0;border-bottom:1px solid #ddd">
   <?php if($image):?><img src="<?=e($image)?>" alt="" style="width:88px;height:88px;object-fit:contain"><?php endif?>
   <div style="flex:1"><strong><?=e($name)?></strong><br><small>SKU: <?=e($sku)?> · Supplier cost: $<?=e($cost)?> · Estimated retail: <?=money(ceil(((float)$cost*(float)(getenv('USD_TO_NGN_RATE')?:'1500')*(1+(float)(getenv('DEFAULT_MARKUP_PERCENT')?:40)/100))/100)*100)?></small></div>
   <form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="view"><input type="hidden" name="pid" value="<?=e($pid)?>"><button type="submit" <?= $pid===''?'disabled':''?>>Choose variant</button></form>
  </div>
 <?php endforeach?>
 </div>
<?php endif?>
<?php if($p):?>
 <div class="panel">
  <h2><?=e((string)($p['productNameEn']??'CJ product'))?></h2>
  <?php $image=(string)($p['bigImage']??'');if($image):?><img src="<?=e($image)?>" alt="" style="max-width:220px"><?php endif?>
  <p>PID: <?=e((string)($p['pid']??''))?> · SKU: <?=e((string)($p['productSku']??''))?></p>
  <table><thead><tr><th>Variant</th><th>SKU</th><th>VID</th><th>Cost USD</th><th></th></tr></thead><tbody>
  <?php foreach(($p['variants']??[]) as $v):?><tr><td><?=e((string)($v['variantNameEn']??$v['variantKey']??''))?></td><td><?=e((string)($v['variantSku']??''))?></td><td><?=e((string)($v['vid']??''))?></td><td><?=e((string)($v['variantSellPrice']??''))?></td><td><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="import"><input type="hidden" name="vid" value="<?=e((string)($v['vid']??''))?>"><button>Import variant</button></form></td></tr><?php endforeach?>
  </tbody></table>
 </div>
<?php endif?>
<p><a href="admin.php">Back to admin</a></p>
<?php page_end();?>
