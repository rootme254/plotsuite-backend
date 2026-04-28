<?php
// =============================================================
// POST /api/leads/import.php
// Import leads from CSV upload
//
// Expected CSV columns (order flexible, header row required):
//   name, phone, email, source, notes
//
// Only name + phone are required per row
// Duplicates (same phone in same tenant) are skipped
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../middleware/auth.php';

require_role(['admin', 'manager']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Method not allowed', 405);

if (empty($_FILES['csv'])) {
    json_error('No CSV file uploaded. Send file as multipart field named "csv"', 422);
}

$file = $_FILES['csv'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    json_error('File upload error code: ' . $file['error'], 422);
}

// Validate it's a CSV
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['csv', 'txt'])) {
    json_error('File must be a CSV (.csv or .txt)', 422);
}

// Read file
$handle = fopen($file['tmp_name'], 'r');
if (!$handle) json_error('Could not read uploaded file', 500);

// Parse header row
$header = fgetcsv($handle);
if (!$header) {
    fclose($handle);
    json_error('CSV file is empty or has no header row', 422);
}

// Normalise header names (lowercase, trim spaces)
$header = array_map(fn($h) => strtolower(trim($h)), $header);

// Find column indexes
$colMap = [];
$aliases = [
    'name'   => ['name', 'full name', 'fullname', 'customer', 'client', 'contact'],
    'phone'  => ['phone', 'mobile', 'tel', 'telephone', 'number', 'phone number', 'mobile number'],
    'email'  => ['email', 'email address', 'mail'],
    'source' => ['source', 'lead source', 'channel'],
    'notes'  => ['notes', 'note', 'comment', 'comments', 'remarks'],
];

foreach ($aliases as $field => $possibleNames) {
    foreach ($header as $i => $col) {
        if (in_array($col, $possibleNames)) {
            $colMap[$field] = $i;
            break;
        }
    }
}

if (!isset($colMap['name']) || !isset($colMap['phone'])) {
    fclose($handle);
    json_error(
        'CSV must have columns named "name" and "phone". ' .
        'Found columns: ' . implode(', ', $header),
        422
    );
}

// Load existing phones for this tenant to detect duplicates
$existing = db()->prepare(
    'SELECT phone FROM leads WHERE tenant_id = ?'
);
$existing->execute([$TENANT_ID]);
$existingPhones = array_column($existing->fetchAll(), 'phone');
$existingPhones = array_flip(array_map(fn($p) => preg_replace('/\D/', '', $p), $existingPhones));

// Process rows
$imported  = 0;
$skipped   = 0;
$errors    = [];
$rowNumber = 1;

$defaultSource = trim($_POST['source'] ?? 'other');
$projectId     = (int)($_POST['project_id'] ?? 0) ?: null;

$insertStmt = db()->prepare(
    'INSERT INTO leads (tenant_id, assigned_to, name, phone, email, source, interest_project_id, notes, stage)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, "new")'
);

$interactionStmt = db()->prepare(
    'INSERT INTO lead_interactions (tenant_id, lead_id, user_id, type, direction, body)
     VALUES (?, ?, ?, "note", "internal", ?)'
);

while (($row = fgetcsv($handle)) !== false) {
    $rowNumber++;

    // Skip blank rows
    if (empty(array_filter($row))) continue;

    $name  = trim($row[$colMap['name']]  ?? '');
    $phone = trim($row[$colMap['phone']] ?? '');

    if (!$name || !$phone) {
        $errors[] = "Row $rowNumber: missing name or phone — skipped";
        $skipped++;
        continue;
    }

    // Normalise phone for duplicate check
    $phoneClean = preg_replace('/\D/', '', $phone);

    if (isset($existingPhones[$phoneClean])) {
        $errors[] = "Row $rowNumber: $name ($phone) — phone already exists, skipped";
        $skipped++;
        continue;
    }

    $email  = isset($colMap['email'])  ? trim($row[$colMap['email']]  ?? '') : '';
    $source = isset($colMap['source']) ? trim($row[$colMap['source']] ?? '') : $defaultSource;
    $notes  = isset($colMap['notes'])  ? trim($row[$colMap['notes']]  ?? '') : '';

    // Validate source
    $validSources = ['whatsapp','web_form','facebook','instagram','referral','walk_in','phone','other'];
    if (!in_array($source, $validSources)) $source = $defaultSource;

    try {
        $insertStmt->execute([
            $TENANT_ID,
            $USER_ID,
            $name,
            $phone,
            $email,
            $source,
            $projectId,
            $notes,
        ]);

        $newId = (int) db()->lastInsertId();

        $interactionStmt->execute([
            $TENANT_ID, $newId, $USER_ID,
            "Lead imported from CSV by {$AUTH_USER['name']}",
        ]);

        // Mark as known for future duplicate detection in this batch
        $existingPhones[$phoneClean] = 1;
        $imported++;

    } catch (Throwable $e) {
        $errors[] = "Row $rowNumber: $name — " . $e->getMessage();
        $skipped++;
    }
}

fclose($handle);

log_activity($TENANT_ID, $USER_ID, 'leads.csv_imported', 'lead', 0,
    "{$AUTH_USER['name']} imported $imported leads from CSV ($skipped skipped)");

json_success([
    'imported' => $imported,
    'skipped'  => $skipped,
    'errors'   => array_slice($errors, 0, 20), // cap error list
], "$imported lead(s) imported successfully" . ($skipped > 0 ? ", $skipped skipped" : ''));
