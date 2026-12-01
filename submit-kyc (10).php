<?php
declare(strict_types=1);

// Place this file beside kyc.html. Set KYC_STORAGE_DIR to a private directory
// outside the website document root, or use the default parent-directory path.
const NOTIFY_TO = 'support@manojpareek.in';
const KYC_MAIL_FROM = 'support@manojpareek.in';
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
const MAX_FILE_BYTES = 10 * 1024 * 1024;
const MAX_POST_BYTES = 24 * 1024 * 1024;
const KYC_CONSENT_TEXT = 'I confirm that the information provided is accurate and complete to the best of my knowledge. I consent to the collection, verification, processing and retention of my information and any uploaded documents for KYC, subscriber onboarding, administration of research services and applicable legal and regulatory requirements, as described in the Privacy Policy. I understand that submitting this form does not constitute KYC approval or activation of a research subscription. Any additional verification and acceptance of applicable research-service terms and MITC will be completed separately before service activation. For assistance or data requests, contact support@manojpareek.in .';

function fail(int $status, string $message): never {
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    $safe = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>KYC submission</title><body style="font:16px/1.6 Arial,sans-serif;max-width:680px;margin:10vh auto;padding:24px;color:#172b4d"><main><h1>Submission not completed</h1><p>'.$safe.'</p><p><a href="kyc.html">Return to the KYC form</a></p></main></body></html>';
    exit;
}
function field(string $key, int $max = 500): string {
    if (isset($_POST[$key]) && !is_string($_POST[$key])) fail(400, 'Please check the form fields.');
    $value = trim((string)($_POST[$key] ?? ''));
    if ($value === '' || mb_strlen($value, 'UTF-8') > $max) fail(400, 'Please complete all required fields and check their length.');
    return $value;
}
function safeFile(array $upload, string $label, string $dir): array {
    if (!isset($upload['error']) || is_array($upload['error']) || $upload['error'] !== UPLOAD_ERR_OK) fail(400, 'The optional PAN upload failed. Please choose the file again or submit without it.');
    if ((int)$upload['size'] < 1 || (int)$upload['size'] > MAX_FILE_BYTES) fail(400, 'Each document must be no larger than 10 MB.');
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string)$upload['tmp_name']);
    $types = ['application/pdf'=>'pdf', 'image/jpeg'=>'jpg', 'image/png'=>'png'];
    if (!isset($types[$mime])) fail(400, 'Only PDF, JPG, and PNG files are accepted.');
    $filename = $label . '.' . $types[$mime];
    if (!move_uploaded_file((string)$upload['tmp_name'], $dir . DIRECTORY_SEPARATOR . $filename)) fail(500, 'The document could not be saved. Please contact support.');
    chmod($dir . DIRECTORY_SEPARATOR . $filename, 0600);
    return ['file' => $filename, 'mime' => $mime, 'bytes' => (int)$upload['size']];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail(405, 'Please submit the KYC form using the form page.');
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
if (!$isHttps) fail(400, 'Please submit KYC details using the secure HTTPS version of this website.');
if (!empty($_POST['website'])) fail(400, 'The submission could not be accepted.');
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_POST_BYTES) fail(413, 'The total submission is too large.');
if (empty($_POST['consent'])) fail(400, 'Please read and accept the data-use consent to submit the form.');

$data = [
    'client_name' => field('client_name', 120),
    'father_spouse_name' => field('father_spouse_name', 120),
    'date_of_birth' => field('date_of_birth', 10),
    'gender' => field('gender', 40),
    'pan_number' => strtoupper(field('pan_number', 10)),
    'mobile' => field('mobile', 15),
    'email' => field('email', 254),
    'occupation' => field('occupation', 80),
    'annual_income' => field('annual_income', 40),
    'full_address' => field('full_address', 500),
    'city' => field('city', 100),
    'state' => field('state', 100),
    'pincode' => field('pincode', 6),
];
// Optional attribution is recorded for manual enquiry tracking.
$source = $_POST['enquiry_source'] ?? '';
$allowedSources = ['LinkedIn', 'Google search', 'Referral', 'WhatsApp', 'YouTube', 'Other social media', 'Event / webinar', 'Direct website visit', 'Other', 'Prefer not to say'];
if (!is_string($source) || ($source !== '' && !in_array($source, $allowedSources, true))) fail(400, 'Please select a valid enquiry source or leave it blank.');
$data['enquiry_source'] = $source === '' ? 'Not recorded' : $source;
if (!in_array($data['gender'], ['Male', 'Female', 'Other', 'Prefer not to say'], true)) fail(400, 'Please select a valid gender option.');
if (!in_array($data['occupation'], ['Salaried', 'Self-Employed', 'Business', 'Professional', 'Retired', 'Student', 'Housewife', 'Others'], true)) fail(400, 'Please select a valid occupation.');
if (!in_array($data['annual_income'], ['Below 1 Lakh', '1-5 Lakhs', '5-10 Lakhs', '10-25 Lakhs', 'Above 25 Lakhs'], true)) fail(400, 'Please select a valid income bracket.');
if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $data['pan_number'])) fail(400, 'PAN must contain 5 letters, 4 numbers and 1 final letter (for example ABCDE1234F).');
if (!preg_match('/^[0-9]{6}$/', $data['pincode'])) fail(400, 'Please enter a six-digit pincode.');
if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) fail(400, 'Please enter a valid email address.');
if (!preg_match('/^[+0-9() .-]{8,15}$/', $data['mobile'])) fail(400, 'Please enter a valid mobile number.');
$dob = DateTime::createFromFormat('Y-m-d', $data['date_of_birth']);
if (!$dob || $dob->format('Y-m-d') !== $data['date_of_birth'] || $dob >= new DateTime('today')) fail(400, 'Please enter a valid date of birth.');

$storage = getenv('KYC_STORAGE_DIR') ?: dirname(__DIR__) . DIRECTORY_SEPARATOR . 'private_kyc_submissions';
if (!is_dir($storage) && !mkdir($storage, 0700, true) && !is_dir($storage)) fail(500, 'Private storage is not available. Please contact support.');
$storageReal = realpath($storage);
$docRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
if ($storageReal === false || ($docRoot && str_starts_with($storageReal . DIRECTORY_SEPARATOR, rtrim($docRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR))) {
    fail(500, 'The website administrator must configure private storage outside the public website folder before accepting submissions.');
}
@chmod($storageReal, 0700);
$reference = 'KYC-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
$submissionDir = $storageReal . DIRECTORY_SEPARATOR . $reference;
if (!mkdir($submissionDir, 0700)) fail(500, 'A private submission folder could not be created. Please contact support.');

$files = [];
try {
    // A missing file is allowed; a supplied file must still pass all checks.
    if (isset($_FILES['pan_file'])) {
        $panUpload = $_FILES['pan_file'];
        if (!is_array($panUpload) || !isset($panUpload['error']) || !is_int($panUpload['error'])) {
            fail(400, 'Please check the optional PAN upload and try again.');
        }
        if ($panUpload['error'] !== UPLOAD_ERR_NO_FILE) {
            $files['pan'] = safeFile($panUpload, 'pan', $submissionDir);
        }
    }
    $record = ['reference' => $reference, 'received_at_utc' => gmdate(DATE_ATOM), 'data' => $data, 'documents' => $files, 'consent' => ['accepted' => true, 'text' => KYC_CONSENT_TEXT, 'version' => '2026-11-17-v2', 'accepted_at_utc' => gmdate(DATE_ATOM)]];
    $json = json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (file_put_contents($submissionDir . DIRECTORY_SEPARATOR . 'submission.json', $json, LOCK_EX) === false) throw new RuntimeException('write failed');
    chmod($submissionDir . DIRECTORY_SEPARATOR . 'submission.json', 0600);
} catch (Throwable $e) {
    foreach (glob($submissionDir . DIRECTORY_SEPARATOR . '*') ?: [] as $path) @unlink($path);
    @rmdir($submissionDir);
    fail(500, 'The submission could not be stored. Please contact support.');
}

// Both emails are attempted independently after the submission has been saved.
// Support receives the applicant name and email for request matching.
// PAN, address, date of birth and document attachments are not emailed.
// Status is kept separately so the original submission.json format is unchanged.
function kycMail(string $to, string $subject, string $body): bool {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to)) return false;
    $headers = "From: Dr. Manoj Pareek <" . KYC_MAIL_FROM . ">\r\n"
        . "Reply-To: " . KYC_MAIL_FROM . "\r\n"
        . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    try {
        return function_exists('mail') && @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-f' . KYC_MAIL_FROM);
    } catch (Throwable $e) {
        return false;
    }
}
function saveMailStatus(string $dir, array $status): void {
    $tmp = false;
    try {
        $tmp = tempnam($dir, '.email-');
        if ($tmp === false) throw new RuntimeException('temporary file unavailable');
        chmod($tmp, 0600);
        $bytes = json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($tmp, $bytes, LOCK_EX) === false || !rename($tmp, $dir . DIRECTORY_SEPARATOR . 'email-status.json')) {
            throw new RuntimeException('status write failed');
        }
    } catch (Throwable $e) {
        if ($tmp !== false) @unlink($tmp);
        error_log('KYC email status could not be saved for ' . $status['reference']);
    }
}
$signature = "Dr. Manoj Pareek\nSEBI Registered Research Analyst\nSEBI Registration No. INH000031213\nBSE Enlistment No. 7625\nWhatsApp: +91 9001953199\nEmail: support@manojpareek.in\nWebsite: https://manojpareek.in";
// Keep the submitted name on one line in the plain-text notification.
$notificationName = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $data['client_name']));
$notificationEmail = $data['email'];
$notificationSource = $data['enquiry_source'];
$panCopyStatus = isset($files['pan']) ? 'Provided (stored privately)' : 'Not provided (optional)';
$messages = [
    'support' => [NOTIFY_TO, 'KYC received - ' . $reference,
        "A KYC submission has been received and saved.\n\nApplicant name: {$notificationName}\nApplicant email: {$notificationEmail}\nHow they heard about us: {$notificationSource}\nKYC acknowledgment number: {$reference}\nPAN copy: {$panCopyStatus}\nReceived (UTC): {$record['received_at_utc']}\nStatus: Pending manual review.\n\nMATCH TO SUBSCRIPTION REQUEST\nSearch your subscription request emails for the applicant email shown above, or review requests after signing in:\nhttps://manojpareek.in/members/requests.php\nIf there are multiple requests for this email, confirm the intended plan before creating access. If the applicant used a different email for KYC, confirm the correct request with them. This email does not automatically link or approve a request.\n\nNEXT STEP\nReview the KYC documents in the private_kyc_submissions folder under this KYC acknowledgment number (or your configured KYC_STORAGE_DIR). Any uploaded PAN document, PAN number, address and other KYC details remain in private storage and are not included in this email.\n\nAfter KYC clearance, acceptance of applicable research-service terms and MITC, and payment confirmation for paid plans, sign in and create the member at:\nhttps://manojpareek.in/members/admin.php\nUse the confirmed applicant email and KYC acknowledgment number. No payment is required for the 60-day free trial. This notification confirms receipt only; it does not approve KYC or activate a subscription.\n\nAn acknowledgment email is also being attempted to the applicant. Both mail submission statuses are recorded in email-status.json inside the private submission folder.\n"],
    'applicant' => [$data['email'], 'Your KYC acknowledgment - ' . $reference,
        "Dear Applicant,\n\nThank you for submitting your KYC details for the One Stock a Month research service at manojpareek.in. Your submission has been received and saved.\n\nKYC acknowledgment number: {$reference}\nReceived (UTC): {$record['received_at_utc']}\n\nPlease retain this email for your records. This acknowledgment confirms receipt only; your KYC is pending review and your subscription has not been activated by this submission.\n\nWHAT HAPPENS NEXT\n1. We review your submission and match it to your subscription request using your email address.\n2. If any clarification or further verification is needed, we will contact you by email. You do not need to submit the form again.\n3. After KYC clearance, acceptance of applicable research-service terms and MITC, and payment confirmation for paid plans, we will create your membership and email your login details and confirmed service dates. Please wait for this separate activation email before trying to log in.\n\nIf you selected the 60-day free trial, no payment is required. The trial begins on the confirmed start date and ends without automatic paid conversion.\n\nFor assistance, reply to this email quoting your KYC acknowledgment number. Please do not email PAN or Aadhaar documents. If you did not make this submission, please contact support.\n\nKind regards,\n{$signature}"]
];
$mailStatus = ['reference' => $reference, 'meaning' => 'accepted means handed to the hosting mail system, not confirmed inbox delivery',
    'support' => ['status'=>'not_attempted'], 'applicant' => ['status'=>'not_attempted']];
saveMailStatus($submissionDir, $mailStatus);
foreach ($messages as $recipient => $message) {
    $mailStatus[$recipient] = ['status'=>'sending', 'attempted_at_utc'=>gmdate(DATE_ATOM)];
    saveMailStatus($submissionDir, $mailStatus);
    $accepted = kycMail(...$message);
    $mailStatus[$recipient]['status'] = $accepted ? 'accepted' : 'failed';
    saveMailStatus($submissionDir, $mailStatus);
    if (!$accepted) error_log('KYC email failed: ' . $reference . ' recipient=' . $recipient);
}

http_response_code(200);
header('Content-Type: text/html; charset=UTF-8');
$clientNotice = $mailStatus['applicant']['status'] === 'accepted'
    ? 'An acknowledgment email has been submitted for delivery to your email address. Please check your inbox and spam folder.'
    : 'Your KYC is saved, but the acknowledgment email could not be sent automatically. Please save the number below or print this page. Contact support with this number; you do not need to submit KYC again.';
$supportNotice = $mailStatus['support']['status'] === 'accepted'
    ? 'A notification has also been submitted for delivery to the support team.'
    : 'The support email notification could not be sent automatically. Please contact support and quote this acknowledgment number so your saved submission can be reviewed.';
$ref = htmlspecialchars($reference, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>KYC received | Manoj Pareek</title>
<style>body{font:16px/1.65 Arial,sans-serif;max-width:720px;margin:6vh auto;padding:24px;color:#202020;background:#f6f6f3}main{background:#fff;border:1px solid #ddd;border-top:5px solid #d71920;padding:28px}h1{line-height:1.25}a{color:#b20c13}a:focus-visible{outline:3px solid #172b4d;outline-offset:3px}.ref{background:#f5f5f2;padding:18px;overflow-wrap:anywhere}.ref strong{display:block;font-size:20px}footer{font-size:13px;margin-top:24px;color:#555}@media(max-width:480px){body{padding:14px;margin:20px auto}main{padding:20px}.ref strong{font-size:17px}}</style></head><body><main>
<p><a href="https://manojpareek.in">manojpareek.in</a> / KYC acknowledgment</p><h1>Thank you. Your KYC details have been received.</h1>
<div class="ref">Your KYC acknowledgment number<strong><?=$ref?></strong>Please retain this number for your records.</div>
<p><?=htmlspecialchars($clientNotice, ENT_QUOTES, 'UTF-8')?></p>
<p><?=htmlspecialchars($supportNotice, ENT_QUOTES, 'UTF-8')?></p>
<h2>What happens next?</h2>
<p>Your KYC is pending review. This acknowledgment confirms receipt, not KYC approval or subscription activation.</p>
<ol><li><strong>We review your submission</strong> and match it to your subscription request using your email address.</li><li><strong>We contact you if anything else is needed.</strong> Please check your inbox and spam folder. You do not need to submit the form again.</li><li><strong>We create your membership</strong> after KYC clearance, acceptance of applicable research-service terms and MITC, and payment confirmation for paid plans. Your login details and confirmed service dates will arrive in a separate activation email.</li></ol><p><strong>Please wait for your activation email before trying to log in.</strong> No payment is required for the 60-day free trial. It starts on the confirmed date and ends without automatic paid conversion.</p>
<p>Need help? Email <a href="mailto:support@manojpareek.in">support@manojpareek.in</a> or WhatsApp <a href="https://wa.me/919001953199">+91 9001953199</a>, quoting your acknowledgment number.</p>
<p><a href="https://manojpareek.in">Back to manojpareek.in</a></p>
</main><footer>Dr. Manoj Pareek · SEBI Registered Research Analyst<br>SEBI Registration No. INH000031213 · BSE Enlistment No. 7625</footer></body></html>
