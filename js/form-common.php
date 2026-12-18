<?php
/**
 * Shared by the two form handlers: js/submit.php (donations) and js/volunteer.php (volunteers).
 * The email addresses that receive the forms are set here, in one place.
 */
declare(strict_types=1);

const TO_EMAILS    = ['admin@therovafoundation.org', 'rovafoundation17@gmail.com']; // every address here gets a copy
const FROM_EMAIL   = 'noreply@therovafoundation.org'; // must be an address on this domain
const MAX_PER_HOUR = 5;                               // submissions allowed per visitor per hour
const WHATSAPP     = '+234 803 207 8912 (Nigeria) or +44 7383 362268 (international)';

$wantsJson = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;

/** Sends the answer (JSON for our pages, a plain page otherwise) and stops. */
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
            . "<p>{$safe}</p><p><a href=\"/\">Back to the ROVA Foundation website</a></p></body>";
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

/** The ticked boxes of a checkbox group, keeping only values we offered. */
function listOf(string $key, array $allowed): array
{
    $values = $_POST[$key] ?? [];
    return is_array($values) ? array_values(array_intersect($allowed, array_map('strval', $values))) : [];
}

function rateFile(): string
{
    return sys_get_temp_dir() . '/rova_form_' . md5($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '.log';
}

/**
 * The checks every form goes through first: it must be a POST, the hidden trap field must be empty,
 * it must not be sent instantly, and one visitor may only send a few per hour.
 * Returns the visitor's recent submission times (pass them to rememberSubmission() after sending).
 */
function guardForm(): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        respond(false, 'This address only accepts the forms on our website.', 405);
    }
    if (oneLine('website') !== '') {
        respond(true, 'Thank you.');            // only robots fill the hidden field
    }
    if ((int)($_POST['elapsed'] ?? 0) < 3000) {
        respond(false, 'Please take a moment to fill in the form, then send it again.', 400);
    }
    $recent = [];
    if (is_file(rateFile())) {
        foreach ((array)file(rateFile(), FILE_IGNORE_NEW_LINES) as $stamp) {
            if ((int)$stamp > time() - 3600) {
                $recent[] = (int)$stamp;
            }
        }
    }
    if (count($recent) >= MAX_PER_HOUR) {
        respond(false, 'Too many submissions from this device. Please try again later or message us on WhatsApp ' . WHATSAPP . '.', 429);
    }
    return $recent;
}

function rememberSubmission(array $recent): void
{
    file_put_contents(rateFile(), implode("\n", array_merge($recent, [time()])), LOCK_EX);
}

/** Emails the text (and an optional attachment: name, mime, data) to every address in TO_EMAILS. */
function sendToFoundation(string $subject, string $text, string $replyTo, ?array $attachment = null): bool
{
    $text = implode("\r\n", preg_split('/\r\n|\r|\n/', $text));
    $boundary = 'rova_' . bin2hex(random_bytes(8));
    $body = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text));
    if ($attachment !== null) {
        $body .= "--{$boundary}\r\nContent-Type: {$attachment['mime']}; name=\"{$attachment['name']}\"\r\n"
            . "Content-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"{$attachment['name']}\"\r\n\r\n"
            . chunk_split(base64_encode($attachment['data']));
    }
    $body .= "--{$boundary}--\r\n";
    $headers = implode("\r\n", [
        'From: ROVA Foundation <' . FROM_EMAIL . '>',
        'Reply-To: ' . $replyTo,
        'MIME-Version: 1.0',
        "Content-Type: multipart/mixed; boundary=\"{$boundary}\"",
    ]);
    return @mail(implode(', ', TO_EMAILS), '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-f' . FROM_EMAIL);
}
