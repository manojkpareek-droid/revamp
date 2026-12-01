<?php
declare(strict_types=1);
require __DIR__.'/members/_requests.php';
date_default_timezone_set('Asia/Kolkata');
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
function respond(int $code, array $data): void { http_response_code($code); echo json_encode($data); exit; }
function value(string $key): string {
    if (!isset($_POST[$key]) || !is_string($_POST[$key])) return '';
    return trim($_POST[$key]);
}
$local = in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost','127.0.0.1'],true);
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') == '443';
if (!$secure && !$local) respond(400,['error'=>'Please open this form using https://manojpareek.in.']);
ini_set('session.use_strict_mode','1');
session_name('mprequest');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
session_start();
try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        respond(200,['token'=>$_SESSION['csrf']]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: GET, POST'); respond(405,['error'=>'Method not allowed.']); }
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>10000) respond(413,['error'=>'Request too large.']);
    if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], value('token'))) respond(403,['error'=>'Your session expired. Reload the page and try again.']);
    $name=value('name'); $mobile=value('mobile'); $email=strtolower(value('email')); $plan=value('period'); $key=value('request_key');
    if (value('website') !== '') respond(400,['error'=>'Unable to submit this request.']);
    if (strlen($name)<2 || strlen($name)>100 || preg_match('/[\x00-\x1F\x7F]/',$name) || !preg_match('//u',$name)) respond(422,['error'=>'Enter a valid full name (2–100 characters).']);
    if (!preg_match('/^[6-9][0-9]{9}$/',$mobile)) respond(422,['error'=>'Enter a valid 10-digit Indian mobile number.']);
    if (strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/',$email)) respond(422,['error'=>'Enter a valid email address.']);
    if (!isset(REQUEST_PLANS[$plan]) || value('consent')!=='yes') respond(422,['error'=>'Select a plan and accept the consent statement.']);
    if (!preg_match('/^[a-f0-9]{32}$/',$key)) respond(422,['error'=>'Reload the page and try again.']);
    $dir=request_dir();
    $lock=fopen($dir.'/.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Cannot lock storage');
    // A hashed browser key plus session binds retries to the same request.
    $id=hash('sha256',session_id().':'.$key);
    $fingerprint=hash('sha256',json_encode([$name,$mobile,$email,$plan]));
    $index=$dir.'/.id-'.$id;
    if (is_file($index)) {
        $ref=trim(file_get_contents($index));
        $r=json_decode(file_get_contents($dir.'/'.$ref.'.json'),true,512,JSON_THROW_ON_ERROR);
        if ($r['fingerprint']!==$fingerprint) respond(409,['error'=>'This form was already submitted with different details. Reload to start a new request.']);
    } else {
        $now=time(); $ratefile=$dir.'/.rate.json';
        $rates=is_file($ratefile) ? json_decode(file_get_contents($ratefile),true,512,JSON_THROW_ON_ERROR) : [];
        $rates=array_filter($rates,fn($v)=>$v['until']>$now);
        $ipkey=hash('sha256','ip:'.($_SERVER['REMOTE_ADDR'] ?? ''));
        $emailkey=hash('sha256','email:'.$email);
        foreach ([$ipkey=>10,$emailkey=>3,'global'=>100] as $k=>$limit) {
            if (($rates[$k]['count'] ?? 0)>=$limit) respond(429,['error'=>'Too many requests. Please wait one hour or contact support@manojpareek.in.']);
        }
        foreach ([$ipkey,$emailkey,'global'] as $k) $rates[$k]=['count'=>($rates[$k]['count'] ?? 0)+1,'until'=>$rates[$k]['until'] ?? $now+3600];
        if (file_put_contents($ratefile,json_encode($rates,JSON_THROW_ON_ERROR),LOCK_EX)===false) throw new RuntimeException('Cannot save limits');
        chmod($ratefile,0600);
        $ref='REQ-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(8)));
        $r=['reference'=>$ref,'created_at'=>date(DATE_ATOM),'name'=>$name,'mobile'=>$mobile,'email'=>$email,'plan'=>$plan,'plan_label'=>REQUEST_PLANS[$plan],'consent'=>true,'consent_text'=>REQUEST_CONSENT,'consent_version'=>'2026-11-17-v2','fingerprint'=>$fingerprint,'status'=>'awaiting_kyc','mail'=>[]];
        request_save($r);
        if (file_put_contents($index,$ref,LOCK_EX)===false) throw new RuntimeException('Cannot save retry index');
        chmod($index,0600);
        $_SESSION['pending_ref']=$ref;
    }
    // Session lock serialises repeated clicks from this browser.
    if (!$r['mail']) request_notify($r);
    flock($lock,LOCK_UN); fclose($lock);
    $_SESSION['confirmation'] = ['reference'=>$r['reference'], 'email_accepted'=>($r['mail']['client']['status'] ?? '')==='accepted'];
    respond(200,['reference'=>$r['reference'],'message'=>'Thank you. Your request has been saved. Your subscription has not started yet.','email_accepted'=>($r['mail']['client']['status'] ?? '')==='accepted','kyc_url'=>'https://manojpareek.in/kyc.html']);
} catch (Throwable $e) {
    error_log('Subscription request error: '.$e->getMessage());
    respond(503,['error'=>'We could not complete processing. Retry with this page, or contact support@manojpareek.in. Do not assume your request was completed.']);
}
