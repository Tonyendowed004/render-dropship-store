<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';

function cj_request(string $method, string $path, array $payload=[]): array {
    $key=(string)getenv('CJ_API_KEY');
    if($key==='') throw new RuntimeException('CJ_API_KEY is not configured in Render.');
    static $token=null;
    if(!$token){
        $ch=curl_init('https://developers.cjdropshipping.com/api2.0/v1/authentication/getAccessToken');
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode(['apiKey'=>$key]),CURLOPT_TIMEOUT=>30]);
        $raw=curl_exec($ch);$err=curl_error($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
        if($raw===false) throw new RuntimeException('CJ authentication network error: '.$err);
        $auth=json_decode($raw,true);
        $token=$auth['data']['accessToken']??null;
        if($code>=400||!$token) throw new RuntimeException('CJ authentication failed: '.($auth['message']??'Check CJ API key and account permissions.'));
    }
    $url='https://developers.cjdropshipping.com/api2.0/v1/'.ltrim($path,'/');
    if(strtoupper($method)==='GET' && $payload) $url.='?'.http_build_query($payload);
    $headers=['CJ-Access-Token: '.$token,'Content-Type: application/json'];
    if(($pt=(string)getenv('CJ_PLATFORM_TOKEN'))!=='') $headers[]='platformToken: '.$pt;
    $ch=curl_init($url);$opts=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>strtoupper($method),CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>45];
    if(strtoupper($method)!=='GET') $opts[CURLOPT_POSTFIELDS]=json_encode($payload,JSON_UNESCAPED_SLASHES);
    curl_setopt_array($ch,$opts);$raw=curl_exec($ch);$err=curl_error($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if($raw===false) throw new RuntimeException('CJ request network error: '.$err);
    $data=json_decode($raw,true);
    if(!is_array($data)||$code>=400||(($data['result']??true)===false)||((int)($data['code']??200)>=400)) throw new RuntimeException('CJ API error: '.($data['message']??'Unexpected response'));
    return $data;
}

function cj_submit_paid_order(PDO $pdo,int $orderId,string $logisticName,string $fromCountryCode): void {
    $s=$pdo->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$s->execute([$orderId]);$o=$s->fetch();
    if(!$o) throw new RuntimeException('Order not found.');
    if($o['payment_status']!=='paid') throw new RuntimeException('Only verified paid orders can be sent to CJ.');
    if(!empty($o['cj_order_id'])) return;
    if($logisticName===''||!preg_match('/^[A-Z]{2}$/',$fromCountryCode)) throw new RuntimeException('Select a valid CJ logistics service and two-letter shipping-origin country code.');
    $q=$pdo->prepare('SELECT * FROM order_items WHERE order_id=?');$q->execute([$orderId]);$lines=[];
    foreach($q as $i)$lines[]=['vid'=>$i['cj_vid'],'quantity'=>(int)$i['quantity'],'storeLineItemId'=>(string)$i['id']];
    if(!$lines) throw new RuntimeException('Order has no line items.');
    $body=['orderNumber'=>$o['order_number'],'shippingZip'=>$o['postal_code']??'','shippingCountry'=>$o['country'],'shippingCountryCode'=>$o['country_code'],'shippingProvince'=>$o['province'],'shippingCity'=>$o['city'],'shippingPhone'=>$o['phone'],'shippingCustomerName'=>$o['customer_name'],'shippingAddress'=>$o['address1'],'shippingAddress2'=>$o['address2']??'','email'=>$o['email'],'payType'=>3,'logisticName'=>$logisticName,'fromCountryCode'=>$fromCountryCode,'platform'=>'api','orderFlow'=>1,'products'=>$lines];
    $r=cj_request('POST','shopping/order/createOrderV2',$body);$d=$r['data']??[];
    $cjId=(string)($d['orderId']??'');
    if($cjId==='') throw new RuntimeException('CJ did not return an order ID. Check CJ response in server logs.');
    $u=$pdo->prepare("UPDATE orders SET cj_order_id=?,cj_response=?,fulfilment_status='submitted' WHERE id=? AND payment_status='paid'");
    $u->execute([$cjId,json_encode($r,JSON_UNESCAPED_SLASHES),$orderId]);
}
