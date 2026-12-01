<?php
declare(strict_types=1);

/**
 * Manoj Pareek - Research Analyst MITC Acceptance
 * Stage 1: Email OTP, service-specific consent and PDF print facility.
 * PHP 8+ and mbstring required.
 * File: public_html/mitc-accept.php
 */

const MITC_VERSION = 'MP-RA-MITC-2026-11-27';
const MITC_FROM = 'support@manojpareek.in';
const MITC_ADMIN = 'support@manojpareek.in';
const MITC_URL = 'https://manojpareek.in/mitc.html';
const TERMS_URL = 'https://manojpareek.in/terms.html';
const OTP_TTL = 600;

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');

if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    $local = in_array(
        $_SERVER['SERVER_NAME'] ?? '',
        ['localhost', '127.0.0.1'],
        true
    );

    if (!$local) {
        header('Location: https://manojpareek.in/mitc-accept.php', true, 302);
        exit;
    }
}

ini_set('session.use_strict_mode', '1');
session_name('mpmitc');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_start();

$_SESSION['csrf'] ??= bin2hex(random_bytes(24));

function h($s): string
{
    return htmlspecialchars(
        (string)$s,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function send_mail(string $to, string $subject, string $body): bool
{
    if (
        !filter_var($to, FILTER_VALIDATE_EMAIL) ||
        preg_match('/[\r\n]/', $to)
    ) {
        return false;
    }

    $headers = 'From: Dr. Manoj Pareek <' . MITC_FROM . ">\r\n"
        . 'Reply-To: ' . MITC_FROM . "\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n";

    try {
        return function_exists('mail')
            && @mail(
                $to,
                '=?UTF-8?B?' . base64_encode($subject) . '?=',
                $body,
                $headers,
                '-f' . MITC_FROM
            );
    } catch (Throwable $e) {
        error_log('MITC mail exception');
        return false;
    }
}

function storage_dir(): string
{
    $root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));

    if (!$root || $root === '/') {
        throw new RuntimeException('Storage unavailable');
    }

    $dir = dirname($root) . '/private_mitc_acceptances';

    if (is_link($dir)) {
        throw new RuntimeException('Unsafe storage');
    }

    if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
        throw new RuntimeException('Cannot create private storage');
    }

    $real = realpath($dir);

    if (
        !$real ||
        str_starts_with($real . '/', rtrim($root, '/') . '/')
    ) {
        throw new RuntimeException('Storage must be private');
    }

    @chmod($real, 0700);

    return $real;
}

function clean(string $key, int $max): string
{
    if (isset($_POST[$key]) && !is_string($_POST[$key])) {
        return '';
    }

    $value = trim((string)($_POST[$key] ?? ''));

    return mb_strlen($value, 'UTF-8') <= $max ? $value : '';
}

function csrf_ok(): bool
{
    return isset($_POST['csrf'])
        && is_string($_POST['csrf'])
        && hash_equals((string)$_SESSION['csrf'], $_POST['csrf']);
}

function service_label(string $service): string
{
    return match ($service) {
        'stock_research' => 'Individual Stock Research',
        'qvt_model_portfolio' => 'QVT Model Portfolio',
        default => 'Unselected'
    };
}

function payment_label(string $frequency): string
{
    return match ($frequency) {
        'quarterly' => 'Quarterly (3 months)',
        'annual' => 'Annual (12 months)',
        default => 'Unselected'
    };
}

/* ---------------------------------------------------------
   INITIAL STATE
--------------------------------------------------------- */

$errors = [];
$success = null;
$phase = 'request';

if (
    !empty($_SESSION['pending_mitc']) &&
    (($_SESSION['pending_mitc']['created'] ?? 0) + OTP_TTL >= time())
) {
    $phase = 'verify';
}

/* ---------------------------------------------------------
   FORM PROCESSING
--------------------------------------------------------- */

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {

    if (!csrf_ok()) {

        $errors[] = 'Your form session has expired. Please reload and try again.';

    } elseif (!empty($_POST['website'])) {

        $errors[] = 'Submission could not be processed.';

    } else {

        $action = clean('action', 30);

        /* -------------------------------------------------
           STEP 1: SEND EMAIL OTP
        ------------------------------------------------- */

        if ($action === 'send_otp') {

            $name = clean('name', 120);
            $email = strtolower(clean('email', 254));
            $phone = clean('mobile', 20);
            $requestRef = clean('request_ref', 60);
            $service = clean('service', 40);
            $plan = clean('plan', 100);
            $feeRaw = clean('fee_amount', 12);
            $frequency = clean('payment_frequency', 20);

            if (
                mb_strlen($name, 'UTF-8') < 2 ||
                preg_match('/[\x00-\x1f\x7f]/u', $name)
            ) {
                $errors[] = 'Please enter your full name.';
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email address.';
            }

            if (
                $phone !== '' &&
                !preg_match('/^\+?[0-9 ()-]{8,20}$/', $phone)
            ) {
                $errors[] = 'Please enter a valid phone number or leave it blank.';
            }

            if (
                $requestRef !== '' &&
                !preg_match('/^REQ-[0-9]{8}-[A-Fa-f0-9]{16}$/', $requestRef)
            ) {
                $errors[] = 'Check your request reference or leave it blank.';
            }

            if (!in_array(
                $service,
                ['stock_research', 'qvt_model_portfolio'],
                true
            )) {
                $errors[] = 'Please select one research service. Each service has a separate subscription and consent record.';
            }

            if ($plan === '' || mb_strlen($plan, 'UTF-8') > 100) {
                $errors[] = 'Please enter the agreed plan or package name.';
            }

            if (
                !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $feeRaw) ||
                (float)$feeRaw <= 0
            ) {
                $errors[] = 'Enter the agreed service fee in INR as a positive amount.';
            }

            if (!in_array($frequency, ['quarterly', 'annual'], true)) {
                $errors[] = 'Please select quarterly or annual payment.';
            }

            if (empty($_POST['privacy_ack'])) {
                $errors[] = 'Please acknowledge the privacy notice.';
            }

            $now = time();

            if (($now - ($_SESSION['last_send'] ?? 0)) < 90) {
                $errors[] = 'Please wait at least 90 seconds before requesting another code.';
            }

            if (($_SESSION['otp_sent_count'] ?? 0) >= 5) {
                $errors[] = 'Too many verification requests in this session. Please contact support.';
            }

            if (!$errors) {

                $code = (string)random_int(100000, 999999);

                $body = "Your MITC acceptance verification code is: $code\n\n"
                    . "It expires in 10 minutes.\n"
                    . "This code verifies your email address for the research-service consent form at "
                    . "https://manojpareek.in/mitc-accept.php.\n"
                    . "Do not share this code. If you did not request it, ignore this message.\n\n"
                    . "Dr. Manoj Pareek\n"
                    . "SEBI Registered Research Analyst (INH000031213)";

                $_SESSION['last_send'] = $now;
                $_SESSION['otp_sent_count'] =
                    ($_SESSION['otp_sent_count'] ?? 0) + 1;

                if (send_mail(
                    $email,
                    'Email verification code - Manoj Pareek',
                    $body
                )) {

                    $_SESSION['pending_mitc'] = [
                        'name' => $name,
                        'email' => $email,
                        'mobile' => $phone,
                        'request_ref' => $requestRef,
                        'service' => $service,
                        'plan' => $plan,
                        'fee_amount' => number_format(
                            (float)$feeRaw,
                            2,
                            '.',
                            ''
                        ),
                        'currency' => 'INR',
                        'payment_frequency' => $frequency,
                        'code_hash' => password_hash(
                            $code,
                            PASSWORD_DEFAULT
                        ),
                        'created' => $now,
                        'attempts' => 0
                    ];

                    $phase = 'verify';

                } else {

                    $errors[] = 'The verification email could not be submitted for sending. Please contact support@manojpareek.in. No acceptance has been recorded.';
                }
            }

        /* -------------------------------------------------
           STEP 2: VERIFY OTP AND RECORD CONSENT
        ------------------------------------------------- */

        } elseif ($action === 'accept') {

            $pending = $_SESSION['pending_mitc'] ?? null;

            if (
                !is_array($pending) ||
                (($pending['created'] ?? 0) + OTP_TTL < time())
            ) {

                unset($_SESSION['pending_mitc']);
                $phase = 'request';
                $errors[] = 'Your verification code has expired. Please start again.';

            } elseif (($pending['attempts'] ?? 0) >= 5) {

                unset($_SESSION['pending_mitc']);
                $phase = 'request';
                $errors[] = 'Too many incorrect codes. Please start again.';

            } else {

                $otp = clean('otp', 6);

                if (
                    !preg_match('/^[0-9]{6}$/', $otp) ||
                    !password_verify($otp, $pending['code_hash'])
                ) {

                    $_SESSION['pending_mitc']['attempts']++;
                    $errors[] = 'Incorrect verification code. Please try again.';

                }

                if (empty($_POST['accept_mitc']) ||
                    empty($_POST['accept_terms']) ||
                    empty($_POST['confirm_service_fee'])) {

                    $errors[] = 'Please expressly accept the MITC, Terms of Use and the selected service/fee arrangement.';
                }

                if (
                    ($pending['service'] ?? '') === 'qvt_model_portfolio' &&
                    empty($_POST['confirm_model_portfolio'])
                ) {
                    $errors[] = 'Please acknowledge the QVT Model Portfolio-specific declaration.';
                }

                if (!$errors) {

                    try {

                        $reference = 'MITC-' . date('Ymd') . '-'
                            . strtoupper(bin2hex(random_bytes(6)));

                        $now = (new DateTimeImmutable(
                            'now',
                            new DateTimeZone('Asia/Kolkata')
                        ))->format(DateTimeInterface::ATOM);

                        $record = [

                            'reference' => $reference,
                            'accepted_at_ist' => $now,

                            'name' => $pending['name'],
                            'email' => $pending['email'],
                            'mobile' => $pending['mobile'],

                            'subscription_request_ref' => $pending['request_ref'],

                            'service_code' => $pending['service'],
                            'service_name' => service_label($pending['service']),

                            'plan_or_package' => $pending['plan'],
                            'agreed_fee_amount' => $pending['fee_amount'],
                            'currency' => 'INR',

                            'fee_tax_note' =>
                                'Fee entered excludes applicable taxes/statutory charges.',

                            'payment_frequency' => $pending['payment_frequency'],
                            'payment_period' => payment_label(
                                $pending['payment_frequency']
                            ),

                            'advance_fee_agreement' => true,
                            'email_verified' => true,
                            'verification_method' => 'six-digit email OTP',

                            'mitc_url' => MITC_URL,
                            'terms_url' => TERMS_URL,
                            'mitc_version' => MITC_VERSION,

                            'mitc_sha256' => is_file(__DIR__ . '/mitc.html')
                                ? hash_file('sha256', __DIR__ . '/mitc.html')
                                : null,

                            'terms_sha256' => is_file(__DIR__ . '/terms.html')
                                ? hash_file('sha256', __DIR__ . '/terms.html')
                                : null,

                            'acceptance_statement' =>
                                'I have read, understood and agree to the Research Analyst MITC, the applicable website/research-service Terms of Use, and the selected service, plan/package, fee and payment period recorded above. I expressly agree to the selected advance-fee arrangement. I understand this acknowledgement does not activate a subscription, confirm KYC clearance or waive statutory rights.',

                            'accepted_mitc' => true,
                            'accepted_terms' => true,
                            'accepted_service_and_fee' => true,

                            'accepted_model_portfolio_declaration' =>
                                ($pending['service'] === 'qvt_model_portfolio')
                        ];

                        /* SAVE PRIVATE JSON RECORD */

                        $dir = storage_dir();
                        $file = $dir . '/' . $reference . '.json';

                        $json = json_encode(
                            $record,
                            JSON_PRETTY_PRINT |
                            JSON_UNESCAPED_UNICODE |
                            JSON_THROW_ON_ERROR
                        );

                        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';

                        if (
                            file_put_contents($tmp, $json, LOCK_EX) === false ||
                            !rename($tmp, $file)
                        ) {
                            @unlink($tmp);
                            throw new RuntimeException('Write failure');
                        }

                        @chmod($file, 0600);

                        /* RESET SESSION AFTER ACCEPTANCE */

                        unset($_SESSION['pending_mitc']);

                        session_regenerate_id(true);

                        $_SESSION['csrf'] = bin2hex(random_bytes(24));

                        /* ADMIN NOTIFICATION */

                        $adminBody =
                            "A visitor has accepted the Research Analyst MITC and selected service terms.\n\n"
                            . "Acknowledgement: $reference\n"
                            . "Name: {$record['name']}\n"
                            . "Email: {$record['email']}\n"
                            . "Mobile: " . ($record['mobile'] ?: 'Not provided') . "\n"
                            . "Request reference: " . ($record['subscription_request_ref'] ?: 'Not provided') . "\n"
                            . "Service: {$record['service_name']}\n"
                            . "Plan/package: {$record['plan_or_package']}\n"
                            . "Agreed fee: INR {$record['agreed_fee_amount']} (excluding applicable taxes/statutory charges)\n"
                            . "Payment period: {$record['payment_period']}\n"
                            . "Date/time (IST): $now\n"
                            . "Verified by: six-digit email OTP\n"
                            . "MITC: " . MITC_URL . "\n"
                            . "Terms: " . TERMS_URL . "\n"
                            . "Declaration version: " . MITC_VERSION . "\n\n"
                            . "Stored in private_mitc_acceptances outside public_html. Acceptance is not KYC clearance or service activation.\n";

                        $adminAccepted = send_mail(
                            MITC_ADMIN,
                            'Research service consent accepted - ' . $reference,
                            $adminBody
                        );

                        /* SUBSCRIBER EMAIL */

                        $userBody =
                            "Dear {$record['name']},\n\n"
                            . "Your acknowledgement has been recorded.\n\n"
                            . "Reference: $reference\n"
                            . "Date/time (IST): $now\n"
                            . "Service: {$record['service_name']}\n"
                            . "Plan/package: {$record['plan_or_package']}\n"
                            . "Agreed fee: INR {$record['agreed_fee_amount']} (excluding applicable taxes/statutory charges)\n"
                            . "Payment period: {$record['payment_period']}\n\n"
                            . "MITC: " . MITC_URL . "\n"
                            . "Terms: " . TERMS_URL . "\n\n"
                            . "This is an acknowledgement only. It does not confirm payment, KYC approval or activation of research access.\n\n"
                            . "Dr. Manoj Pareek\n"
                            . "SEBI Registered Research Analyst INH000031213\n"
                            . "support@manojpareek.in";

                        $clientAccepted = send_mail(
                            $record['email'],
                            'Your research-service consent - ' . $reference,
                            $userBody
                        );

                        /* SAVE EMAIL STATUS */

                        $status = [
                            'admin_mail_accepted' => $adminAccepted,
                            'applicant_mail_accepted' => $clientAccepted,
                            'noted_at' => $now
                        ];

                        @file_put_contents(
                            $dir . '/' . $reference . '.mail-status.json',
                            json_encode($status, JSON_PRETTY_PRINT),
                            LOCK_EX
                        );

                        @chmod(
                            $dir . '/' . $reference . '.mail-status.json',
                            0600
                        );

                        /* KEEP RECORD FOR SUCCESS / PDF PAGE */

                        $success = [
                            'ref' => $reference,
                            'admin' => $adminAccepted,
                            'applicant' => $clientAccepted,
                            'record' => $record
                        ];

                    } catch (Throwable $e) {

                        error_log(
                            'MITC acceptance storage failure: ' .
                            $e->getMessage()
                        );

                        $errors[] = 'Your acceptance could not be saved. Please contact support; do not assume it was recorded.';
                    }
                }
            }

        /* -------------------------------------------------
           RESTART
        ------------------------------------------------- */

        } elseif ($action === 'restart') {

            unset($_SESSION['pending_mitc']);
            $phase = 'request';

        } else {

            $errors[] = 'Unrecognized action.';
        }
    }
}

if (!empty($errors) && $phase === 'verify' &&
    empty($_SESSION['pending_mitc'])) {
    $phase = 'request';
}
?>
<!doctype html>
<html lang="en">
<head>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">

<title>Research Service Consent | Dr. Manoj Pareek</title>

<style>

:root {
    --navy: #0a3058;
    --blue: #0a47a3;
    --line: #cbd5e1;
    --ink: #17253a;
    --bg: #f4f7fb;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font: 16px/1.65 Arial, sans-serif;
    background: var(--bg);
    color: var(--ink);
}

main {
    max-width: 820px;
    margin: 28px auto;
    padding: 0 18px 40px;
}

.panel {
    background: #fff;
    border: 1px solid var(--line);
    border-top: 4px solid var(--blue);
    border-radius: 10px;
    padding: 32px;
    box-shadow: 0 8px 28px rgba(16,40,72,.08);
}

h1 {
    font-size: clamp(25px,4vw,35px);
    line-height: 1.2;
    color: var(--navy);
    margin: 0 0 12px;
}

h2, h3 {
    color: var(--navy);
}

.sub {
    margin: 0 0 20px;
    color: #40546b;
}

.terms {
    background: #f8fafc;
    border: 1px solid var(--line);
    border-radius: 7px;
    padding: 16px;
    margin: 17px 0;
}

label {
    font-weight: 700;
    display: block;
    margin: 14px 0 5px;
}

input[type=text],
input[type=email],
input[type=tel],
input[type=number],
select {
    width: 100%;
    padding: 12px;
    border: 1px solid #8294aa;
    border-radius: 5px;
    font: inherit;
    background: #fff;
}

input:focus-visible,
select:focus-visible,
button:focus-visible,
a:focus-visible {
    outline: 3px solid #1b61d0;
    outline-offset: 3px;
}

.check {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    margin: 15px 0;
}

.check label {
    font-weight: 400;
    margin: 0;
}

.check input {
    margin-top: 7px;
    accent-color: var(--blue);
    width: 18px;
    height: 18px;
    flex-shrink: 0;
}

button {
    background: var(--blue);
    color: #fff;
    border: 0;
    border-radius: 5px;
    padding: 13px 24px;
    font: 700 16px Arial;
    cursor: pointer;
}

button:hover {
    background: #083877;
}

.notice {
    padding: 13px 16px;
    background: #e8f1fb;
    border-left: 4px solid var(--blue);
    margin-bottom: 16px;
}

.error {
    padding: 13px 16px;
    background: #fff1f0;
    border-left: 4px solid #bc2626;
    margin-bottom: 16px;
}

.small {
    font-size: 13px;
    color: #485d75;
}

.cols {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.honey {
    position: absolute;
    left: -10000px;
    top: auto;
    width: 1px;
    height: 1px;
    overflow: hidden;
}

footer {
    max-width: 820px;
    margin: auto;
    padding: 0 18px 35px;
    font-size: 13px;
    color: #44576d;
}

footer a {
    color: var(--blue);
}

/* PRINT / SAVE AS PDF */

.print-actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin: 22px 0;
}

.print-btn {
    background: var(--blue);
    color: #fff;
    border: 0;
    border-radius: 5px;
    padding: 13px 22px;
    font: 700 15px Arial, sans-serif;
    cursor: pointer;
}

.print-btn.secondary {
    background: #52667d;
}

.ack-document {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 7px;
    padding: 25px;
    margin: 20px 0;
}

.ack-document h2 {
    color: var(--navy);
    font-size: 22px;
    margin: 0 0 8px;
}

.ack-document table {
    width: 100%;
    border-collapse: collapse;
    margin: 18px 0;
}

.ack-document td {
    padding: 9px;
    border: 1px solid #d7dee8;
    text-align: left;
    vertical-align: top;
    overflow-wrap: anywhere;
}

.ack-document td:first-child {
    width: 38%;
    font-weight: bold;
    background: #f5f7fa;
}

.ack-reference {
    font-size: 18px;
    font-weight: bold;
    color: var(--navy);
    overflow-wrap: anywhere;
}

@media(max-width:570px) {
    .panel {
        padding: 22px;
    }

    .cols {
        grid-template-columns: 1fr;
    }
}

@media(prefers-reduced-motion:reduce) {
    * {
        scroll-behavior: auto !important;
    }
}

@media print {

    @page {
        size: A4;
        margin: 16mm;
    }

    body {
        background: #fff !important;
        color: #111 !important;
        font-size: 11pt;
    }

    main {
        max-width: 100%;
        margin: 0;
        padding: 0;
    }

    .panel {
        border: none;
        box-shadow: none;
        padding: 0;
    }

    .no-print,
    footer {
        display: none !important;
    }

    .ack-document {
        border: none;
        padding: 0;
        margin: 0;
    }

    .ack-document table,
    .ack-document tr {
        page-break-inside: avoid;
    }

    a {
        color: #111 !important;
        text-decoration: none;
    }

    .ack-document td:first-child {
        background: #f0f0f0 !important;
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
    }
}

</style>
</head>

<body>

<main id="main">

<section class="panel" aria-labelledby="heading">

<h1 id="heading">
    Research Analyst MITC and service acknowledgement
</h1>

<p class="sub">
    For research services offered by Dr. Manoj Pareek,
    SEBI Registered Research Analyst (Individual),
    Registration No. INH000031213.
</p>

<p>
    Read the
    <a href="/mitc.html" target="_blank" rel="noopener">Research Analyst MITC</a>
    and
    <a href="/terms.html" target="_blank" rel="noopener">research-service Terms of Use</a>
    before proceeding. You may also review the
    <a href="https://www.sebi.gov.in/legal/circulars/feb-2025/most-important-terms-and-conditions-mitc-for-research-analysts_91965.html"
       target="_blank" rel="noopener">official SEBI MITC circular</a>.
</p>

<p class="small">
    Each service has a separate subscription and consent record.
    Complete this form once for each service you wish to subscribe to.
    The fee and plan details below must match the terms communicated
    to you by the Research Analyst.
</p>

<?php foreach ($errors as $error): ?>
    <div class="error" role="alert"><?=h($error)?></div>
<?php endforeach; ?>

<?php if ($success): ?>

<?php $r = $success['record']; ?>

<!-- SUCCESS MESSAGE: NOT INCLUDED IN PDF -->

<div class="notice no-print" role="status">

    <strong>Your acknowledgement has been recorded successfully.</strong>

    <p>
        Reference:
        <strong><?=h($success['ref'])?></strong>
    </p>

    <p>
        Please save this reference.
        <?=$success['admin']
            ? 'An acknowledgement notification has been submitted to the administrator.'
            : 'The administrator email could not be submitted for sending; your acceptance remains securely recorded.'?>
    </p>

    <p>
        <?=$success['applicant']
            ? 'A copy of this acknowledgement has been submitted for delivery to your registered email address.'
            : 'The email receipt could not be submitted for sending. Please save your acknowledgement using the PDF facility below.'?>
    </p>

    <p>
        This acknowledgement does not confirm payment, KYC approval
        or service activation.
    </p>

</div>

<!-- PRINT AND WEBSITE BUTTONS -->

<div class="print-actions no-print">

    <button type="button"
            class="print-btn"
            onclick="window.print()">
        Print / Save as PDF
    </button>

    <button type="button"
            class="print-btn secondary"
            onclick="window.location.href='/'">
        Return to Website
    </button>

</div>

<!-- ACKNOWLEDGEMENT DOCUMENT -->

<div class="ack-document" id="acknowledgement">

    <div style="text-align:center;border-bottom:2px solid #0a3058;padding-bottom:15px;margin-bottom:20px;">

        <h2>Dr. Manoj Pareek</h2>

        <p style="margin:3px 0;">
            SEBI Registered Research Analyst (Individual)
        </p>

        <p style="margin:3px 0;">
            Registration No. INH000031213
        </p>

        <p style="margin:3px 0;">
            BSE Enlistment No. 7625
        </p>

        <p style="margin:3px 0;">
            https://manojpareek.in
        </p>

    </div>

    <h2 style="text-align:center;">
        Research Analyst MITC and Service Acknowledgement
    </h2>

    <p style="text-align:center;color:#52667d;">
        Acknowledgement of Research Service Consent
    </p>

    <p>
        <strong>Acknowledgement Reference:</strong><br>
        <span class="ack-reference"><?=h($r['reference'])?></span>
    </p>

    <p>
        <strong>Date and Time of Acceptance (IST):</strong><br>
        <?=h($r['accepted_at_ist'])?>
    </p>

    <table>

        <tr>
            <td>Subscriber Name</td>
            <td><?=h($r['name'])?></td>
        </tr>

        <tr>
            <td>Email Address</td>
            <td><?=h($r['email'])?></td>
        </tr>

        <tr>
            <td>Mobile Number</td>
            <td><?=h($r['mobile'] ?: 'Not provided')?></td>
        </tr>

        <tr>
            <td>Research Service</td>
            <td><?=h($r['service_name'])?></td>
        </tr>

        <tr>
            <td>Plan / Package</td>
            <td><?=h($r['plan_or_package'])?></td>
        </tr>

        <tr>
            <td>Agreed Service Fee</td>
            <td>
                INR <?=h($r['agreed_fee_amount'])?><br>
                <small>Excluding applicable taxes/statutory charges.</small>
            </td>
        </tr>

        <tr>
            <td>Payment Period</td>
            <td><?=h($r['payment_period'])?></td>
        </tr>

        <tr>
            <td>Email Verification</td>
            <td>Verified through six-digit email OTP</td>
        </tr>

        <tr>
            <td>MITC Version</td>
            <td><?=h($r['mitc_version'])?></td>
        </tr>

        <tr>
            <td>Subscription Request Reference</td>
            <td><?=h($r['subscription_request_ref'] ?: 'Not provided')?></td>
        </tr>

    </table>

    <h3>Consent Declaration</h3>

    <p>
        <?=h($r['acceptance_statement'])?>
    </p>

    <p>
        <strong>Acceptance status:</strong> Recorded
    </p>

    <p>
        <strong>MITC:</strong>
        <a href="<?=h($r['mitc_url'])?>">
            <?=h($r['mitc_url'])?>
        </a>
    </p>

    <p>
        <strong>Terms of Use:</strong>
        <a href="<?=h($r['terms_url'])?>">
            <?=h($r['terms_url'])?>
        </a>
    </p>

    <?php if ($r['accepted_model_portfolio_declaration']): ?>

        <h3>QVT Model Portfolio Declaration</h3>

        <p>
            The subscriber has acknowledged that the QVT Model
            Portfolio is a research service and not discretionary
            portfolio management. The subscriber remains responsible
            for investment decisions and for placing, modifying or
            cancelling orders through their own broker. The Research
            Analyst will not take custody of funds/securities or ask
            for trading or demat credentials.
        </p>

    <?php endif; ?>

    <div style="border-top:1px solid #cbd5e1;margin-top:25px;padding-top:15px;">

        <h3>Important Information</h3>

        <p>
            This document acknowledges the recording of the
            subscriber's consent. It does not constitute confirmation
            of payment, KYC approval or activation of research services.
        </p>

        <p>
            The subscriber should retain this acknowledgement
            and quote the reference number in future correspondence
            relating to this consent.
        </p>

        <p style="margin-top:25px;">

            <strong>Dr. Manoj Pareek</strong><br>

            SEBI Registered Research Analyst (Individual)<br>

            Registration No. INH000031213<br>

            BSE Enlistment No. 7625<br>

            Email: support@manojpareek.in<br>

            Website: https://manojpareek.in

        </p>

    </div>

    <p style="text-align:center;font-size:10px;color:#52667d;margin-top:25px;">
        Electronic acknowledgement generated by the
        Manoj Pareek Research Analyst consent system.
    </p>

</div>

<?php elseif ($phase === 'verify'): ?>

<!-- OTP VERIFICATION PAGE -->

<div class="notice" role="status">

    A six-digit verification code was submitted for delivery to
    <strong><?=h($_SESSION['pending_mitc']['email'] ?? '')?></strong>.

    Check your inbox and junk folder. The code expires after 10 minutes.

</div>

<div class="terms">

    <strong>Selected service and payment arrangement</strong>

    <p>
        <strong>Service:</strong>
        <?=h(service_label($_SESSION['pending_mitc']['service'] ?? ''))?>
    </p>

    <p>
        <strong>Plan/package:</strong>
        <?=h($_SESSION['pending_mitc']['plan'] ?? '')?>
    </p>

    <p>
        <strong>Agreed fee:</strong>
        INR <?=h($_SESSION['pending_mitc']['fee_amount'] ?? '')?>
        <span class="small">
            (excluding applicable taxes/statutory charges)
        </span>
    </p>

    <p>
        <strong>Payment period:</strong>
        <?=h(payment_label($_SESSION['pending_mitc']['payment_frequency'] ?? ''))?>
    </p>

</div>

<form method="post" action="mitc-accept.php">

    <input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>">
    <input type="hidden" name="action" value="accept">

    <label for="otp">Email verification code *</label>

    <input
        type="text"
        id="otp"
        name="otp"
        inputmode="numeric"
        pattern="[0-9]{6}"
        maxlength="6"
        autocomplete="one-time-code"
        required
    >

    <div class="terms">

        <strong>Declaration and consent</strong>

        <p class="small">
            By accepting, you acknowledge the Research Analyst MITC,
            the Terms of Use and the specific service, plan/package,
            fee and payment period displayed above. This acknowledgement
            does not activate a subscription or replace KYC verification.
        </p>

        <div class="check">

            <input type="checkbox"
                   id="accept_mitc"
                   name="accept_mitc"
                   required
                   value="1">

            <label for="accept_mitc">
                I have read, understood and accept the
                <a href="/mitc.html" target="_blank" rel="noopener">
                    Research Analyst MITC
                </a>. *
            </label>

        </div>

        <div class="check">

            <input type="checkbox"
                   id="accept_terms"
                   name="accept_terms"
                   required
                   value="1">

            <label for="accept_terms">
                I have read, understood and accept the
                <a href="/terms.html" target="_blank" rel="noopener">
                    research-service Terms of Use
                </a>. *
            </label>

        </div>

        <div class="check">

            <input type="checkbox"
                   id="confirm_service_fee"
                   name="confirm_service_fee"
                   required
                   value="1">

            <label for="confirm_service_fee">
                I confirm that the selected service, plan/package,
                fee and payment period are correct, and I expressly
                agree to the stated advance-fee arrangement. I understand
                applicable taxes/statutory charges may be additional. *
            </label>

        </div>

        <?php if (
            ($_SESSION['pending_mitc']['service'] ?? '') === 'qvt_model_portfolio'
        ): ?>

            <div class="check">

                <input type="checkbox"
                       id="confirm_model_portfolio"
                       name="confirm_model_portfolio"
                       required
                       value="1">

                <label for="confirm_model_portfolio">
                    I understand that the QVT Model Portfolio is a
                    research service and not discretionary portfolio
                    management. I remain responsible for my investment
                    decisions and for placing, modifying or cancelling
                    orders through my own broker. The Research Analyst
                    will not take custody of my funds/securities or ask
                    for my trading or demat credentials. *
                </label>

            </div>

        <?php endif; ?>

    </div>

    <button type="submit">
        I accept and submit
    </button>

</form>

<form method="post"
      action="mitc-accept.php"
      style="margin-top:14px">

    <input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>">
    <input type="hidden" name="action" value="restart">

    <button type="submit" style="background:#52667d">
        Start again
    </button>

</form>

<?php else: ?>

<!-- INITIAL SUBSCRIBER FORM -->

<form method="post" action="mitc-accept.php">

    <input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>">
    <input type="hidden" name="action" value="send_otp">

    <div class="honey" aria-hidden="true">

        <label for="website">Leave blank</label>

        <input type="text"
               id="website"
               name="website"
               tabindex="-1"
               autocomplete="off">

    </div>

    <div class="cols">

        <div>

            <label for="name">Full name *</label>

            <input id="name"
                   name="name"
                   type="text"
                   maxlength="120"
                   autocomplete="name"
                   required>

        </div>

        <div>

            <label for="email">Email address *</label>

            <input id="email"
                   name="email"
                   type="email"
                   maxlength="254"
                   autocomplete="email"
                   required>

        </div>

    </div>

    <div class="cols">

        <div>

            <label for="mobile">Mobile number (optional)</label>

            <input id="mobile"
                   name="mobile"
                   type="tel"
                   maxlength="20"
                   autocomplete="tel"
                   placeholder="Include country code if outside India">

        </div>

        <div>

            <label for="request_ref">
                Subscription request reference (optional)
            </label>

            <input id="request_ref"
                   name="request_ref"
                   type="text"
                   maxlength="60"
                   placeholder="REQ-… if available">

        </div>

    </div>

    <div class="terms">

        <strong>Choose one service for this consent record</strong>

        <label for="service">Research service *</label>

        <select id="service" name="service" required>

            <option value="">Select a service</option>

            <option value="stock_research">
                Individual Stock Research
            </option>

            <option value="qvt_model_portfolio">
                QVT Model Portfolio
            </option>

        </select>

        <label for="plan">Plan/package name *</label>

        <input id="plan"
               name="plan"
               type="text"
               maxlength="100"
               placeholder="Enter the plan/package communicated to you"
               required>

        <div class="cols">

            <div>

                <label for="fee_amount">Agreed fee (INR) *</label>

                <input id="fee_amount"
                       name="fee_amount"
                       type="number"
                       min="0.01"
                       max="99999999"
                       step="0.01"
                       placeholder="e.g. 5000"
                       required>

            </div>

            <div>

                <label for="payment_frequency">
                    Payment arrangement *
                </label>

                <select id="payment_frequency"
                        name="payment_frequency"
                        required>

                    <option value="">Select period</option>

                    <option value="quarterly">
                        Quarterly (3 months)
                    </option>

                    <option value="annual">
                        Annual (12 months)
                    </option>

                </select>

            </div>

        </div>

        <p class="small">
            Enter the fee agreed for this service and this payment period.
            Do not combine the fees for both services in one consent.
            Applicable taxes/statutory charges may be additional.
            The form records the agreement; it does not collect payment.
        </p>

    </div>

    <div class="check">

        <input type="checkbox"
               id="privacy_ack"
               name="privacy_ack"
               value="1"
               required>

        <label for="privacy_ack">
            I understand that my name, email and optional contact details
            will be processed to verify and document this acknowledgement,
            as described in the
            <a href="/privacy-policy.html"
               target="_blank"
               rel="noopener">
                Privacy Policy
            </a>. *
        </label>

    </div>

    <p class="small">
        A one-time code will be sent to your email address.
        This verifies access to that email address; it is not identity/KYC
        verification. No trading, demat, banking OTP or passwords are
        requested. Submitting this step does not record your acceptance yet.
    </p>

    <button type="submit">
        Send email verification code
    </button>

</form>

<?php endif; ?>

</section>
</main>

<footer>
    Dr. Manoj Pareek · SEBI Registered Research Analyst ·
    INH000031213 ·
    <a href="mailto:support@manojpareek.in">
        support@manojpareek.in
    </a>
</footer>

</body>
</html>
