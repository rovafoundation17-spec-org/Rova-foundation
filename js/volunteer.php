<?php
/**
 * ROVA Foundation: volunteer application form (Volunteer page).
 *
 * Checks the form and emails the application to the Foundation (addresses are set in form-common.php).
 * Nothing is saved on the server.
 */
declare(strict_types=1);

require __DIR__ . '/form-common.php';

const ROLES = [
    'On-the-Ground Outreach & Event Support',
    'Educational / Youth Mentorship',
    'Logistics, Packing & Distribution',
    'Photography / Communications / Social Media',
    'Administration / Fundraising Support',
];
const ON_SITE_ROLES = [                                   // these roles need an emergency contact
    'On-the-Ground Outreach & Event Support',
    'Educational / Youth Mentorship',
    'Logistics, Packing & Distribution',
];
const AVAILABILITY = ['Weekdays', 'Weekends', 'School Holidays / Special Outreach Dates', 'Remote / Online Support'];

$recent = guardForm();

$name           = oneLine('name', 120);
$email          = oneLine('email', 160);
$phone          = oneLine('phone', 40);
$location       = oneLine('location', 160);
$inspiration    = clean('inspiration', 1500);
$experience     = clean('experience', 1500);
$emergencyName  = oneLine('emergency_name', 120);
$emergencyPhone = oneLine('emergency_phone', 40);
$roles          = listOf('roles', ROLES);
$availability   = listOf('availability', AVAILABILITY);
$onSite         = array_intersect($roles, ON_SITE_ROLES) !== [];

$looksLikePhone = static fn(string $value): bool => strlen((string)preg_replace('/\D/', '', $value)) >= 7;

$problems = [];
if ($name === '') { $problems[] = 'your name'; }
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $problems[] = 'a valid email address'; }
if (!$looksLikePhone($phone)) { $problems[] = 'your phone number'; }
if ($location === '') { $problems[] = 'your location'; }
if (!$roles) { $problems[] = 'how you would like to volunteer'; }
if ($inspiration === '') { $problems[] = 'what inspires you to volunteer'; }
if ($onSite && ($emergencyName === '' || !$looksLikePhone($emergencyPhone))) {
    $problems[] = 'your emergency contact name and phone number (needed for on-site volunteering)';
}
if (($_POST['conduct'] ?? '') !== 'yes') { $problems[] = 'the commitment box'; }
if ($problems) {
    respond(false, 'Please check ' . implode(', ', $problems) . '.', 400);
}

$text = implode("\n", [
    'A new volunteer application has been sent.',
    '',
    'Name: ' . $name,
    'Email: ' . $email,
    'Phone / WhatsApp: ' . $phone,
    'Current location: ' . $location,
    '',
    'Would like to volunteer for:',
    '- ' . implode("\n- ", $roles),
    '',
    'Available: ' . ($availability ? implode(', ', $availability) : '(not given)'),
    '',
    'What inspires them to volunteer:',
    $inspiration,
    '',
    'Skills, experience and languages:',
    $experience !== '' ? $experience : '(not given)',
    '',
    'Emergency contact: ' . ($emergencyName !== '' || $emergencyPhone !== '' ? $emergencyName . ', ' . $emergencyPhone : '(not given)'),
    '',
    'Has agreed to the commitment to compassion, respect, integrity, and child and community safety.',
]);

if (!sendToFoundation('Volunteer application from ' . $name, $text, $email)) {
    respond(false, 'We could not send your application just now. Please message us on WhatsApp ' . WHATSAPP . '.', 500);
}

rememberSubmission($recent);
respond(true, 'Thank you for applying to volunteer. We have received your application and will be in touch.');
