<?php
declare(strict_types=1);
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') == '443';
$local = in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost','127.0.0.1'],true);
if (!$secure && !$local) { header('Location: https://manojpareek.in/request-thank-you.php',true,302); exit; }
ini_set('session.use_strict_mode','1');
session_name('mprequest');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
session_start();
$confirmation = $_SESSION['confirmation'] ?? null;
$valid = is_array($confirmation) && preg_match('/^REQ-[0-9]{8}-[A-F0-9]{16}$/', $confirmation['reference'] ?? '');
session_write_close();
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?= $valid ? 'Thank you' : 'Request confirmation' ?> | Manoj Pareek</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f6f6f3;color:#202020;font:17px/1.65 Arial,Helvetica,sans-serif}header{background:#fff;border-bottom:1px solid #ddd;padding:20px 24px}header a{font-size:22px;font-weight:700;color:#202020;text-decoration:none}header span{color:#d71920}main{max-width:780px;margin:48px auto;padding:0 20px}.card{background:#fff;border:1px solid #ddd;border-top:5px solid #d71920;padding:40px;box-shadow:8px 8px 0 #eaeae6}.eyebrow{color:#595959;font-size:12px;font-weight:bold;letter-spacing:1.4px;margin:0}h1{font-size:44px;line-height:1.15;margin:12px 0 20px}h2{font-size:21px;margin:26px 0 10px}p{margin:0 0 16px}.reference{background:#f5f5f2;border-left:3px solid #d71920;padding:18px;margin:24px 0}.reference span{display:block;font-size:13px;color:#505050}.reference strong{display:block;overflow-wrap:anywhere;font-size:20px;margin:5px 0}.reference small{color:#505050}.button{display:inline-block;background:#d71920;color:#fff;text-decoration:none;padding:13px 26px;font-weight:bold;border-radius:3px;margin:8px 0 20px}a{color:#b20c13}a:focus-visible{outline:3px solid #202020;outline-offset:4px}.note{font-size:15px;color:#505050}footer{max-width:780px;margin:28px auto;padding:0 20px 32px;font-size:13px;color:#555}footer p{margin:0 0 8px}@media(max-width:600px){main{margin:24px auto}.card{padding:25px 20px;box-shadow:4px 4px 0 #eaeae6}h1{font-size:36px}.reference strong{font-size:17px}.button{display:block;text-align:center}}
</style></head><body>
<header><a href="/">manojpareek<span>.in</span></a></header>
<main><section class="card" aria-labelledby="confirmation-title">
<?php if ($valid): ?>
<p class="eyebrow">ONE STOCK A MONTH · RESEARCH SERVICE</p>
<h1 id="confirmation-title">Your request is received.</h1>
<p>Your subscription request has been received and saved.</p>
<div class="reference"><span>YOUR REQUEST REFERENCE</span><strong><?=htmlspecialchars($confirmation['reference'],ENT_QUOTES,'UTF-8')?></strong><small>Please save this number for future correspondence.</small></div>
<h2>Next step: complete your KYC</h2>
<?php if ($confirmation['email_accepted']): ?>
<p>A KYC invitation has been submitted for delivery to your email address. Please check your inbox and spam folder, or continue using the button below.</p>
<?php else: ?>
<p>Your request is saved, but we could not confirm that the invitation email was sent. You can still complete KYC using the button below. For assistance, contact support and quote your request reference.</p>
<?php endif; ?>
<a class="button" href="kyc.html">Complete KYC</a>
<p class="note">Use the same email address as your request. After you submit the form, save your separate KYC acknowledgment number. If you have already submitted KYC using this email, you do not need to submit it again.</p>
<p class="note">We will review your KYC and contact you by email if anything else is needed. After KYC clearance, acceptance of the applicable research-service terms and MITC, and payment confirmation for paid plans, we will create your membership and email your login details and confirmed service dates. Please wait for this activation email before trying to log in.</p>
<p class="note">If you selected the 60-day free trial, it starts from the confirmed date and ends without automatic conversion to a paid subscription.</p>
<?php else: ?>
<h1 id="confirmation-title">Request confirmation</h1>
<p>No request confirmation is available in this browser session. If you have already submitted a request, check your email or contact support before submitting again.</p>
<a class="button" href="subscription-plans.html#request">Go to request form</a>
<?php endif; ?>
<p class="note">Need help? <a href="mailto:support@manojpareek.in">support@manojpareek.in</a><br>WhatsApp: <a href="https://wa.me/919001953199">+91 9001953199</a></p>
</section></main>
<footer><p><strong>Dr. Manoj Pareek</strong> · SEBI Registered Research Analyst<br>SEBI Registration No. INH000031213 · BSE Enlistment No. 7625</p><p><a href="privacy-policy.html">Privacy Policy</a> · <a href="terms.html">Terms of Use</a> · <a href="/">Back to manojpareek.in</a></p></footer>
</body></html>
