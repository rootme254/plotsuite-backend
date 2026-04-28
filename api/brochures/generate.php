<?php
// =============================================================
// POST /api/brochures/generate.php
// Generate a branded PDF brochure for a project
// Body: { "project_id": 1, "download": true }
//
// GET  /api/brochures/generate.php?project_id=1&download=1
// Returns the PDF as a download or a link to it
// =============================================================

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../config/dompdf.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/template.php';

$method    = $_SERVER['REQUEST_METHOD'];
$projectId = $method === 'GET' ? get_int('project_id') : (int)(body()['project_id'] ?? 0);
$download  = $method === 'GET' ? (bool)get_int('download') : (bool)(body()['download'] ?? false);

if (!$projectId) json_error('project_id is required', 422);

// ---- Load project ----------------------------------------
$project = db()->prepare(
    'SELECT p.*, t.name AS tenant_name, t.phone AS tenant_phone,
            t.email AS tenant_email, t.brand_color, t.logo_path
     FROM projects p
     JOIN tenants t ON t.id = p.tenant_id
     WHERE p.id = ? AND p.tenant_id = ?'
);
$project->execute([$projectId, $TENANT_ID]);
$project = $project->fetch();
if (!$project) json_error('Project not found', 404);

// ---- Load or create brochure template config -------------
$tmpl = db()->prepare(
    'SELECT * FROM brochure_templates WHERE project_id = ? AND tenant_id = ? LIMIT 1'
);
$tmpl->execute([$projectId, $TENANT_ID]);
$template = $tmpl->fetch();

if (!$template) {
    // Auto-create a template record using project defaults
    db()->prepare(
        'INSERT INTO brochure_templates (tenant_id, project_id, title, tagline, highlights)
         VALUES (?, ?, ?, ?, ?)'
    )->execute([
        $TENANT_ID, $projectId,
        $project['name'],
        'Your Dream Plot Awaits — ' . $project['location'],
        $project['amenities'] ?? '[]',
    ]);
    $templateId = (int) db()->lastInsertId();
    $tmpl->execute([$projectId, $TENANT_ID]);
    $template = $tmpl->fetch();
}

// ---- Load available plots --------------------------------
$plots = db()->prepare(
    'SELECT * FROM plots
     WHERE project_id = ? AND tenant_id = ?
     ORDER BY status ASC, plot_number ASC'
);
$plots->execute([$projectId, $TENANT_ID]);
$plots = $plots->fetchAll();

if (empty($plots)) json_error('No plots found for this project', 422);

// ---- Build stats for header ------------------------------
$prices   = array_column(array_filter($plots, fn($p) => $p['status'] === 'available'), 'price');
$deposits = array_column(array_filter($plots, fn($p) => $p['status'] === 'available'), 'min_deposit');

$priceFrom  = !empty($prices)   ? number_format(min($prices))   : 'N/A';
$minDeposit = !empty($deposits) ? number_format(min(array_filter($deposits))) : 'N/A';

// ---- Render HTML template --------------------------------
$tenant = [
    'name'        => $project['tenant_name'],
    'phone'       => $project['tenant_phone'],
    'email'       => $project['tenant_email'],
    'brand_color' => $project['brand_color'],
    'logo_path'   => $project['logo_path'],
];

$html = render_brochure_html([
    'project'     => $project,
    'tenant'      => $tenant,
    'template'    => $template,
    'plots'       => $plots,
    'price_from'  => $priceFrom,
    'min_deposit' => $minDeposit,
]);

// ---- Generate PDF ----------------------------------------
$filename = 'brochure_' . preg_replace('/[^a-z0-9]/i', '_', $project['name'])
          . '_' . date('Ymd_His') . '.pdf';

$outputPath = make_pdf($html, $filename);

// ---- Update template record with latest generation -------
db()->prepare(
    'UPDATE brochure_templates SET last_generated = NOW(), pdf_path = ? WHERE id = ?'
)->execute([$filename, $template['id']]);

log_activity($TENANT_ID, $USER_ID, 'brochure.generated', 'project', $projectId,
    "Brochure generated for project '{$project['name']}'");

// ---- Stream PDF or return download URL -------------------
if ($download) {
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($outputPath));
    readfile($outputPath);
    exit;
}

json_success([
    'filename'     => $filename,
    'download_url' => '/plotsuite/uploads/brochures/' . $filename,
    'generated_at' => date('Y-m-d H:i:s'),
    'plot_count'   => count($plots),
], 'Brochure generated');
