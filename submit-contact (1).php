<?php
declare(strict_types=1);
// PHP 8.1+. Upload beside contact.html. Private records must stay outside public_html.
const CONTACT_EMAIL = 'support@manojpareek.in';
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
function contactResponse(int $status, bool $ok, string $message): never {
    http_response_code($status);
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok'=>$ok,'message'=>$message]);
    } else {
        header('Content-Type: text/html; charset=UTF-8');
        $heading=$ok?'Thank you for contacting us':'Message not submitted';
        $safe=htmlspecialchars($message, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$heading.' | Manoj Pareek</title><style>body{font:18px/1.6 Arial,sans-serif;color:#172b4d;background:#f1f2f4;margin:0;padding:24px}main{max-width:700px;margin:5vh auto;background:white;padding:24px;overflow-wrap:anywhere}h1{font-size:2rem;line-height:1.2}a{color:#0a47a3}a:focus-visible{outline:3px solid #0a47a3;outline-offset:3px}</style></head><body><main><h1>'.$heading.'</h1><p>'.$safe.'</p><p><a href="contact.html">Return to Contact</a> · <a href="index.html">Back to manojpareek.in</a></p><p>Need help? <a href="mailto:'.CONTACT_EMAIL.'">'.CONTACT_EMAIL.'</a></p></main></body></html>';
    }
    exit;
}
function contactValue(string $name, int $max): string {
    $v=$_POST[$name]??'';
    if(!is_string($v) || strlen($v)>$max || !preg_match('//u',$v)) contactResponse(422,false,'Please check the form fields and their length.');
    return trim($v);
}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');contactResponse(405,false,'Please use the contact form to send a message.');}
$secure=(!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS'])!=='off') || ($_SERVER['SERVER_PORT']??'')=='443';
$local=in_array($_SERVER['SERVER_NAME']??'', ['localhost','127.0.0.1'],true);
if(!$secure && !$local) contactResponse(400,false,'Please use the secure HTTPS version of the contact page.');
if((int)($_SERVER['CONTENT_LENGTH']??0)>12000) contactResponse(413,false,'The message is too large. Please shorten it.');
// Reject cross-site browser submissions; missing Origin is allowed for native clients.
$origin=$_SERVER['HTTP_ORIGIN']??'';
if($origin!=='' && !in_array($origin,['https://manojpareek.in','https://www.manojpareek.in'],true) && !$local) contactResponse(403,false,'Please submit from the contact page at manojpareek.in.');
if(contactValue('website',200)!=='') contactResponse(400,false,'Unable to accept this submission.');
$name=contactValue('name',320);$email=contactValue('email',120);$country=contactValue('country',2);$mobile=contactValue('mobile',15);$message=contactValue('message',4000);
if(strlen($name)<2 || preg_match('/[\x00-\x1f\x7f]/',$name)) contactResponse(422,false,'Please enter your name (at least 2 characters).');
if(!filter_var($email,FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/',$email)) contactResponse(422,false,'Please enter a valid email address.');
if(!preg_match('/^[A-Z]{2}$/',$country)) contactResponse(422,false,'Please select a country.');
if(!preg_match($country==='IN'?'/^[6-9][0-9]{9}$/':'/^[0-9]{6,15}$/',$mobile)) contactResponse(422,false,'Please enter a valid mobile number: 10 digits for India, or 6–15 digits for other countries.');
if(strlen($message)<5 || strpos($message,"\0")!==false) contactResponse(422,false,'Please enter a message of at least 5 characters.');
if(contactValue('consent',10)!=='yes') contactResponse(422,false,'Please tick the consent box to continue.');
ini_set('session.use_strict_mode','1');
session_name('mpcontact');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
session_start();
$fingerprint=hash('sha256',json_encode([$name,$email,$country,$mobile,$message]));
if(($_SESSION['last_fingerprint']??'')===$fingerprint && ($_SESSION['last_time']??0)>time()-3600) contactResponse(200,true,$_SESSION['last_message']);
try {
    $storage=getenv('CONTACT_STORAGE_DIR') ?: dirname(__DIR__).'/private_contact_submissions';
    if(!is_dir($storage) && !mkdir($storage,0700,true) && !is_dir($storage)) throw new RuntimeException('Private storage unavailable');
    $storage=realpath($storage);$root=realpath($_SERVER['DOCUMENT_ROOT']??__DIR__);
    if(!$storage || !$root || str_starts_with($storage.'/',rtrim($root,'/').'/')) throw new RuntimeException('Storage must be outside document root');
    $lock=fopen($storage.'/.lock','c');
    if(!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Cannot lock storage');
    chmod($storage.'/.lock',0600);
    $ratePath=$storage.'/.rates.json';
    $rates=is_file($ratePath)?json_decode(file_get_contents($ratePath),true,512,JSON_THROW_ON_ERROR):[];
    $now=time();$rates=array_filter($rates,fn($r)=>$r['until']>$now);
    $ip=hash('sha256','ip:'.($_SERVER['REMOTE_ADDR']??''));
    foreach([$ip=>10,'global'=>100] as $key=>$limit){if(($rates[$key]['count']??0)>=$limit)contactResponse(429,false,'Too many messages. Please wait one hour or email support@manojpareek.in.');}
    foreach([$ip,'global'] as $key)$rates[$key]=['count'=>($rates[$key]['count']??0)+1,'until'=>$rates[$key]['until']??$now+3600];
    if(file_put_contents($ratePath,json_encode($rates,JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('Cannot save rate limits');
    chmod($ratePath,0600);
    $reference='MSG-'.gmdate('Ymd').'-'.strtoupper(bin2hex(random_bytes(8)));
    $path=$storage.'/'.$reference.'.json';
    $record=['reference'=>$reference,'received_at_utc'=>gmdate(DATE_ATOM),'name'=>$name,'email'=>$email,'country'=>$country,'mobile'=>$mobile,'message'=>$message,'consent'=>true,'notification'=>'not_attempted'];
    if(file_put_contents($path,json_encode($record,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('Cannot save message');
    chmod($path,0600);
    flock($lock,LOCK_UN);fclose($lock);
} catch(Throwable $e){error_log('Contact storage error: '.$e->getMessage());contactResponse(503,false,'We could not save your message. Please try again or email support@manojpareek.in.');}
$accepted=false;
try {
    $headers='From: Manoj Pareek Website <'.CONTACT_EMAIL.">\r\nReply-To: ".$email."\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8";
    $body="Contact message: $reference\nName: $name\nEmail: $email\nCountry: $country\nMobile (national number): $mobile\n\n$message\n\nPlease respond within 48 hours.\n";
    $accepted=function_exists('mail') && @mail(CONTACT_EMAIL,'Website contact - '.$reference,$body,$headers,'-f'.CONTACT_EMAIL);
} catch(Throwable $e){error_log('Contact notification failed: '.$reference);}
$record['notification']=$accepted?'accepted_by_mail_system':'failed';
if(@file_put_contents($path,json_encode($record,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),LOCK_EX)===false)error_log('Contact mail status write failed: '.$reference);
$notice='Thank you for contacting us. We have received your message and will respond within 48 hours. Your reference number is '.$reference.'.';
if(!$accepted)$notice='Your message has been saved. Your reference number is '.$reference.'. The automatic notification to our support team could not be sent. Please email support@manojpareek.in quoting this reference so we can follow up. You do not need to submit the form again.';
$_SESSION['last_fingerprint']=$fingerprint;$_SESSION['last_time']=time();$_SESSION['last_message']=$notice;
session_write_close();
contactResponse(200,true,$notice);
