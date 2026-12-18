<?php
/**
 * ROVA Foundation: donation details form.
 *
 * Receives the form from the Donate page, checks it, and emails the details and the receipt to the
 * Foundation. Nothing is saved on the server. Change the email addresses below if needed.
 */
declare(strict_types=1);

const TO_EMAILS     = ['admin@therovafoundation.org', 'rovafoundation17@gmail.com'];   // every address here gets a copy
const FROM_EMAIL    = 'noreply@therovafoundation.org'; // must be an address on this domain
const MAX_BYTES     = 5 * 1024 * 1024;                 // receipt size limit: 5 MB
const MAX_PER_HOUR  = 5;                               // submissions allowed per visitor per hour
const WHATSAPP      = '+44 7383 362268';
const ALLOWED_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
const CURRENCIES    = ['NGN', 'GBP', 'USD', 'EUR', 'Other'];
const ACCOUNTS      = ['Nigeria account (Zenith Bank)', 'Foreign account'];

$wantsJson = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;

/** Sends the answer (JSON for the Donate page, a plain page otherwise) and stops. */
function respond(bool $ok, string $message, int $status = 200)
{
    global $wantsJson;
    http_response_code($status);
    header('Cache-Control: no-store');
    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'message' => $message]);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        $safe = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>ROVA Foundation</title><body style="font-family:system-ui,sans-serif;max-width:32rem;margin:15vh auto;padding:0 1.5rem;line-height:1.6">'
            . "<p>{$safe}</p><p><a href=\"/#donate\">Back to the Donate page</a></p></body>";
    }
    exit;
}

/** Shortens text to a number of characters (works with or without the mbstring extension). */
function limit(string $value, int $max): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max);
    }
    return preg_match('/^.{0,' . $max . '}/us', $value, $found) === 1 ? $found[0] : substr($value, 0, $max);
}

/** Works out what kind of file the receipt is, from its contents (not its name). */
function detectMime(string $path): string
{
    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (is_string($mime)) {
            return $mime;
        }
    }
    if (str_starts_with((string)file_get_contents($path, false, null, 0, 8), '%PDF-')) {
        return 'application/pdf';
    }
    $info = @getimagesize($path);
    return is_array($info) ? (string)($info['mime'] ?? '') : '';
}

/** A submitted text field with control characters removed and its length limited. */
function clean(string $key, int $max = 200): string
{
    $value = (string)($_POST[$key] ?? '');
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    return limit(trim($value), $max);
}

/** Same, but squeezed onto one line (no line breaks can reach the email headers). */
function oneLine(string $key, int $max = 200): string
{
    return trim(preg_replace('/\s+/u', ' ', clean($key, $max)) ?? '');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(false, 'This address only accepts the donation form.', 405);
}

// 1. Spam traps: a hidden field that people never see, and a minimum time to fill in the form.
if (oneLine('website') !== '') {
    respond(true, 'Thank you.');
}
if ((int)($_POST['elapsed'] ?? 0) < 3000) {
    respond(false, 'Please take a moment to fill in the form, then send it again.', 400);
}

// 2. Limit how often one visitor can send the form.
$rateFile = sys_get_temp_dir() . '/rova_donate_' . md5($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '.log';
$now = time();
$recent = [];
if (is_file($rateFile)) {
    foreach ((array)file($rateFile, FILE_IGNORE_NEW_LINES) as $stamp) {
        if ((int)$stamp > $now - 3600) {
            $recent[] = (int)$stamp;
        }
    }
}
if (count($recent) >= MAX_PER_HOUR) {
    respond(false, 'Too many submissions from this device. Please try again later or message us on WhatsApp ' . WHATSAPP . '.', 429);
}

// 3. Check the answers.
$name      = oneLine('name', 120);
$email     = oneLine('email', 160);
$phone     = oneLine('phone', 40);
$country   = oneLine('country', 80);
$currency  = oneLine('currency', 10);
$account   = oneLine('account', 60);
$fromBank  = oneLine('from_bank', 80);
$reference = oneLine('reference', 80);
$message   = clean('message', 1000);
$amount    = filter_var(oneLine('amount', 20), FILTER_VALIDATE_FLOAT);
$dateRaw   = oneLine('date', 10);

$date = DateTime::createFromFormat('!Y-m-d', $dateRaw);
$dateProblems = DateTime::getLastErrors();
$dateBad = !$date
    || ($dateProblems !== false && ($dateProblems['warning_count'] > 0 || $dateProblems['error_count'] > 0))
    || $date > new DateTime('+1 day')
    || $date < new DateTime('-2 years');

$problems = [];
if ($name === '') { $problems[] = 'your name'; }
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $problems[] = 'a valid email address'; }
if ($country === '') { $problems[] = 'your country'; }
if ($amount === false || $amount <= 0 || $amount > 1e10) { $problems[] = 'the amount'; }
if (!in_array($currency, CURRENCIES, true)) { $problems[] = 'the currency'; }
if (!in_array($account, ACCOUNTS, true)) { $problems[] = 'the account you paid into'; }
if ($dateBad) { $problems[] = 'the date of transfer'; }
if (($_POST['consent'] ?? '') !== 'yes') { $problems[] = 'the consent box'; }
if ($problems) {
    respond(false, 'Please check ' . implode(', ', $problems) . '.', 400);
}

// 4. Check the receipt.
$upload = $_FILES['receipt'] ?? null;
$uploadError = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
if ($uploadError === UPLOAD_ERR_NO_FILE) {
    respond(false, 'Please attach your transaction receipt.', 400);
}
if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE || ($upload['size'] ?? 0) > MAX_BYTES) {
    respond(false, 'The receipt file is too large. Please upload a smaller file (5 MB or less).', 400);
}
if ($uploadError !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
    respond(false, 'The receipt could not be uploaded. Please try again.', 400);
}
$mime = detectMime($upload['tmp_name']);
if (!isset(ALLOWED_TYPES[$mime])) {
    respond(false, 'The receipt must be a JPG, PNG or PDF file.', 400);
}
$receipt = (string)file_get_contents($upload['tmp_name']);
$looksRight = $mime === 'application/pdf' ? str_starts_with($receipt, '%PDF-') : @getimagesizefromstring($receipt) !== false;
if (!$looksRight) {
    respond(false, 'The receipt file looks damaged. Please upload it again.', 400);
}

// 5. Build the email: the details as text, the receipt attached.
$lines = [
    'A donor has sent their donation details.',
    '',
    'Name: ' . $name,
    'Email: ' . $email,
    'Phone / WhatsApp: ' . ($phone !== '' ? $phone : '(not given)'),
    'Country: ' . $country,
    '',
    'Amount: ' . number_format($amount, 2) . ' ' . $currency,
    'Date of transfer: ' . $date->format('d M Y'),
    'Paid into: ' . $account,
    'Sent from (bank or app): ' . ($fromBank !== '' ? $fromBank : '(not given)'),
    'Transaction reference: ' . ($reference !== '' ? $reference : '(not given)'),
    '',
    'Message:',
    $message !== '' ? $message : '(none)',
    '',
    'The receipt is attached.',
];
$text = implode("\r\n", str_replace(["\r\n", "\r", "\n"], "\r\n", $lines));
$slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
$fileName = 'receipt-' . $date->format('Y-m-d') . '-' . ($slug !== '' ? $slug : 'donor') . '.' . ALLOWED_TYPES[$mime];
$boundary = 'rova_' . bin2hex(random_bytes(8));

$body = "--{$boundary}\r\n"
    . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
    . chunk_split(base64_encode($text))
    . "--{$boundary}\r\n"
    . "Content-Type: {$mime}; name=\"{$fileName}\"\r\nContent-Transfer-Encoding: base64\r\n"
    . "Content-Disposition: attachment; filename=\"{$fileName}\"\r\n\r\n"
    . chunk_split(base64_encode($receipt))
    . "--{$boundary}--\r\n";
$headers = implode("\r\n", [
    'From: ROVA Foundation <' . FROM_EMAIL . '>',
    'Reply-To: ' . $email,
    'MIME-Version: 1.0',
    "Content-Type: multipart/mixed; boundary=\"{$boundary}\"",
]);
$subject = '=?UTF-8?B?' . base64_encode('Donation details from ' . $name) . '?=';

if (!@mail(implode(', ', TO_EMAILS), $subject, $body, $headers, '-f' . FROM_EMAIL)) {
    respond(false, 'We could not send your details just now. Please message us on WhatsApp ' . WHATSAPP . '.', 500);
}

file_put_contents($rateFile, implode("\n", array_merge($recent, [$now])), LOCK_EX);
respond(true, 'Thank you. We have received your details and will confirm your gift once the transfer is verified.');
