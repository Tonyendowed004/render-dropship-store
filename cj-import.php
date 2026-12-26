<?php
require_once __DIR__.'/cj_api.php';
require_admin();
$error='';
$catalogue=$_SESSION['cj_import_catalogue']??[];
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
   if(!$catalogue)throw new RuntimeException('CJ returned no products. Try again or search by a product SKU.');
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
   $price=round($cost*(1+$markup/100),2);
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
 <p>Load the first 20 products from CJ's catalogue, then open a product to select its variant.</p>
 <form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="browse"><button>Load first 20 products</button></form>
</div>
<div class="panel">
 <h2>Search by PID or SKU</h2>
 <form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="search"><label>CJ product PID / product SKU / variant SKU</label><input name="term" required><button>Search CJ catalogue</button></form>
 <?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif?>
</div>
<?php if($catalogue):?>
 <h2>CJ catalogue results</h2>
 <div class="panel"><p>Showing up to 20 catalogue products. Each product must have a selected variant before it is imported.</p>
 <?php foreach($catalogue as $item):$pid=(string)($item['id']??$item['pid']??'');$name=(string)($item['nameEn']??$item['productNameEn']??'CJ product');$image=(string)($item['bigImage']??$item['productImage']??'');$cost=(string)($item['sellPrice']??'');$sku=(string)($item['sku']??$item['spu']??$item['productSku']??'');?>
  <div style="display:flex;gap:14px;align-items:center;padding:12px 0;border-bottom:1px solid #ddd">
   <?php if($image):?><img src="<?=e($image)?>" alt="" style="width:88px;height:88px;object-fit:contain"><?php endif?>
   <div style="flex:1"><strong><?=e($name)?></strong><br><small>SKU: <?=e($sku)?> · Supplier price: $<?=e($cost)?></small></div>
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
