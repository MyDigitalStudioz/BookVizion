<?php
// BookVizion Playbook — step-through delivery endpoint.
// Accepts the questionnaire answers as JSON and emails one compiled
// summary to the studio inbox. Recipient is fixed here on purpose:
// it is never taken from the request, so this can never be a relay.
// Defenses: POST-only, JSON-only, honeypot field, strict field list,
// length caps, plain-text body (no HTML, no user-controlled headers).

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
    'story'    => 'Starting point',
    'photos'   => 'Photos for likeness',
    'art'      => 'The artwork',
    'format'   => 'Format',
    'when'     => "When it's needed",
    'name'     => 'Name',
    'contact'  => 'Reach them at',
];

$clean = [];
foreach ($fields as $key => $label) {
    $v = isset($data['answers'][$key]) ? (string) $data['answers'][$key] : '';
    $v = trim(strip_tags($v));
    $v = preg_replace('/\s+/', ' ', $v);
    if (strlen($v) > 300) $v = substr($v, 0, 300);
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
if (filter_var($clean['contact'], FILTER_VALIDATE_EMAIL)) {
    $headers .= 'Reply-To: ' . $clean['contact'] . "\r\n";
}

$sent = @mail($to, $subject, $body, $headers);
echo json_encode(['ok' => $sent === true]);
