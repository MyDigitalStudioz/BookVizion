<?php
// BookVizion Playbook — step-through delivery endpoint.
// Accepts the questionnaire answers as JSON and emails one compiled
// summary to the studio inbox. Recipient is fixed here on purpose:
// it is never taken from the request, so this can never be a relay.
// When the visitor leaves an email address, it also sends them a
// confirmation copy of what they sent. Defenses: POST-only,
// JSON-only, honeypot field, strict field list, length caps,
// plain-text body (no HTML, no user-controlled headers).

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data) || !isset($data['answers']) || !is_array($data['answers'])) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'bad_payload']);
    exit;
}

// Honeypot: humans never see or fill this field.
if (!empty($data['website'])) {
    // Pretend success so bots learn nothing.
    echo json_encode(['ok' => true]);
    exit;
}

$fields = [
    'goal'     => 'The goal',
    'audience' => "Who it's for",
    'about'    => 'What the book is about',
    'story'    => 'Starting point',
    'photos'   => 'Photos for likeness',
    'art'      => 'The artwork',
    'style'    => 'A look they love',
    'format'   => 'Format',
    'copies'   => 'How many copies',
    'budget'   => 'Budget',
    'when'     => "When it's needed",
    'notes'    => 'Anything else',
    'name'     => 'Name',
    'contact'  => 'Reach them at',
];

// Longer caps for the free-writing fields.
$caps = ['about' => 1200, 'notes' => 1200];

$clean = [];
foreach ($fields as $key => $label) {
    $v = isset($data['answers'][$key]) ? (string) $data['answers'][$key] : '';
    $v = trim(strip_tags($v));
    $v = preg_replace('/\s+/', ' ', $v);
    $cap = isset($caps[$key]) ? $caps[$key] : 300;
    if (strlen($v) > $cap) $v = substr($v, 0, $cap);
    if ($v === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'missing_' . $key]);
        exit;
    }
    $clean[$key] = $v;
}

$to = 'digitalstudioz822@gmail.com';
$subject = 'BookVizion Playbook — new book inquiry from ' . $clean['name'];

$lines = ['A new book inquiry came in through the Playbook step-through:', ''];
foreach ($fields as $key => $label) {
    $lines[] = $label . ': ' . $clean[$key];
}
$lines[] = '';
$lines[] = '— Sent from bookvizion.com/playbook/';
$body = implode("\n", $lines) . "\n";

$headers = "Content-Type: text/plain; charset=UTF-8\r\n";
$headers .= "From: BookVizion Playbook <playbook@bookvizion.com>\r\n";
$contactIsEmail = filter_var($clean['contact'], FILTER_VALIDATE_EMAIL) !== false;
if ($contactIsEmail) {
    $headers .= 'Reply-To: ' . $clean['contact'] . "\r\n";
}

$sent = @mail($to, $subject, $body, $headers);

// Confirmation copy for the visitor — only when they left an email
// address (a phone number or an @handle gets no email, gracefully).
if ($sent && $contactIsEmail) {
    $cSubject = 'We got your book inquiry — BookVizion';
    $cLines = [
        'Hi ' . $clean['name'] . ',',
        '',
        "Thank you — your answers just reached us at BookVizion. Here's what you sent:",
        '',
    ];
    foreach ($fields as $key => $label) {
        if ($key === 'name' || $key === 'contact') continue;
        $cLines[] = $label . ': ' . $clean[$key];
    }
    $cLines[] = '';
    $cLines[] = "We'll write back at this address, usually within a day or two.";
    $cLines[] = '';
    $cLines[] = '— BookVizion';
    $cBody = implode("\n", $cLines) . "\n";
    $cHeaders = "Content-Type: text/plain; charset=UTF-8\r\n";
    $cHeaders .= "From: BookVizion Playbook <playbook@bookvizion.com>\r\n";
    @mail($clean['contact'], $cSubject, $cBody, $cHeaders);
}

echo json_encode(['ok' => $sent === true]);
