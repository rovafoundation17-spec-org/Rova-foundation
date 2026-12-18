<?php
/**
 * ROVA Foundation: donation details form (Donate page).
 *
 * Checks the form and emails the details and the receipt to the Foundation (addresses are set in
 * form-common.php). Nothing is saved on the server.
 */
declare(strict_types=1);

require __DIR__ . '/form-common.php';

const MAX_BYTES     = 5 * 1024 * 1024;                 // receipt size limit: 5 MB
const ALLOWED_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
const CURRENCIES    = ['NGN', 'GBP', 'USD', 'EUR', 'Other'];
const ACCOUNTS      = ['Nigeria account (Zenith Bank)', 'Foreign account'];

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

$recent = guardForm();

// Check the answers.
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

// Check the receipt.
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

// Send the email: details as text, receipt attached.
$text = implode("\n", [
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
]);
$slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
$fileName = 'receipt-' . $date->format('Y-m-d') . '-' . ($slug !== '' ? $slug : 'donor') . '.' . ALLOWED_TYPES[$mime];

if (!sendToFoundation('Donation details from ' . $name, $text, $email, ['name' => $fileName, 'mime' => $mime, 'data' => $receipt])) {
    respond(false, 'We could not send your details just now. Please message us on WhatsApp ' . WHATSAPP . '.', 500);
}

rememberSubmission($recent);
respond(true, 'Thank you. We have received your details and will confirm your gift once the transfer is verified.');
