<?php
// =============================================================
// Brochure HTML template — output buffering version
// Avoids heredoc syntax issues on older PHP/XAMPP builds
// =============================================================

function render_brochure_html(array $data): string
{
    $project     = $data['project'];
    $tenant      = $data['tenant'];
    $template    = $data['template'];
    $plots       = $data['plots'];

    $brandColor  = htmlspecialchars($tenant['brand_color'] ?? '#1D9E75');
    $tenantName  = htmlspecialchars($tenant['name']);
    $projectName = htmlspecialchars($project['name']);
    $location    = htmlspecialchars($project['location']);
    $county      = htmlspecialchars($project['county'] ?? '');
    $description = htmlspecialchars($template['description'] ?? $project['description'] ?? '');
    $tagline     = htmlspecialchars($template['tagline'] ?? 'Your Dream Plot Awaits');
    $title       = htmlspecialchars($template['title']   ?? $projectName);
    $contactInfo = htmlspecialchars($template['contact_info'] ?? $tenant['email'] ?? '');
    $phone       = htmlspecialchars($tenant['phone'] ?? '');
    $priceFrom   = $data['price_from']  ?? 'N/A';
    $minDeposit  = $data['min_deposit'] ?? 'N/A';
    $genDate     = date('d M Y');

    $highlightsRaw = $template['highlights'] ?? $project['amenities'] ?? '[]';
    $highlights    = is_string($highlightsRaw)
        ? (json_decode($highlightsRaw, true) ?? [])
        : $highlightsRaw;

    $highlightHtml = '';
    foreach ($highlights as $h) {
        $highlightHtml .= '<li>&#10003; ' . htmlspecialchars($h) . '</li>';
    }

    $plotRows  = '';
    $available = 0;
    foreach ($plots as $plot) {
        if ($plot['status'] === 'available') $available++;
        $statusColor = '#888';
        if ($plot['status'] === 'available') $statusColor = '#1D9E75';
        if ($plot['status'] === 'reserved')  $statusColor = '#E8993A';
        if ($plot['status'] === 'sold')      $statusColor = '#CC3333';
        $deposit = $plot['min_deposit']
            ? number_format((float)$plot['min_deposit'])
            : number_format((float)$plot['price'] * 0.15);
        $plotRows .= '<tr>'
            . '<td>' . htmlspecialchars($plot['plot_number']) . '</td>'
            . '<td>' . number_format((float)$plot['size_sqm'], 0) . ' sqm</td>'
            . '<td>KES ' . number_format((float)$plot['price']) . '</td>'
            . '<td>KES ' . $deposit . '</td>'
            . '<td style="color:' . $statusColor . ';font-weight:600">' . ucfirst($plot['status']) . '</td>'
            . '</tr>';
    }

    $logoHtml = '';
    if (!empty($tenant['logo_path'])) {
        $logoFile = UPLOADS_DIR . 'logos/' . basename($tenant['logo_path']);
        if (file_exists($logoFile)) {
            $logoData = base64_encode(file_get_contents($logoFile));
            $logoHtml = '<img src="data:image/png;base64,' . $logoData . '" style="height:60px;">';
        }
    }

    $locationLine = $location . ($county ? ', ' . $county : '');

    ob_start(); ?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family: DejaVu Sans, sans-serif; font-size:12px; color:#2c2c2c; }
.header { background: <?php echo $brandColor; ?>; color:#fff; padding:28px 36px 20px; }
.company-name { font-size:11px; opacity:0.85; letter-spacing:1px; text-transform:uppercase; }
.project-title { font-size:26px; font-weight:700; margin:6px 0 4px; }
.tagline { font-size:13px; opacity:0.9; font-style:italic; }
.location-bar { background:#f7f7f2; border-left:4px solid <?php echo $brandColor; ?>; padding:10px 36px; font-size:11px; color:#555; }
.body { padding:24px 36px; }
.section-title { font-size:13px; font-weight:700; color:<?php echo $brandColor; ?>; text-transform:uppercase; letter-spacing:1px; border-bottom:1.5px solid <?php echo $brandColor; ?>; padding-bottom:4px; margin:20px 0 10px; }
.description { font-size:12px; line-height:1.7; color:#444; }
.highlights { list-style:none; padding:0; }
.highlights li { font-size:11px; padding:3px 0; color:#333; }
.stats-row { background:#f0faf5; border-radius:6px; padding:14px 20px; margin:16px 0; text-align:center; }
.stat-item { display:inline-block; width:30%; text-align:center; }
.stat-number { font-size:22px; font-weight:700; color:<?php echo $brandColor; ?>; }
.stat-label { font-size:10px; color:#666; text-transform:uppercase; }
table { width:100%; border-collapse:collapse; margin-top:8px; font-size:11px; }
th { background:<?php echo $brandColor; ?>; color:#fff; padding:7px 10px; text-align:left; font-weight:600; font-size:10px; text-transform:uppercase; }
td { padding:7px 10px; border-bottom:1px solid #eee; }
tr:nth-child(even) td { background:#f9f9f9; }
.footer { background:#2c2c2c; color:#ccc; padding:16px 36px; font-size:10px; margin-top:28px; }
.footer strong { color:#fff; }
.disclaimer { margin-top:10px; font-size:9px; color:#999; }
</style>
</head>
<body>
<div class="header">
    <?php echo $logoHtml; ?>
    <div class="company-name"><?php echo $tenantName; ?></div>
    <div class="project-title"><?php echo $title; ?></div>
    <div class="tagline"><?php echo $tagline; ?></div>
</div>
<div class="location-bar">
    &#128205; <?php echo $locationLine; ?> &nbsp;|&nbsp; Generated: <?php echo $genDate; ?> &nbsp;|&nbsp; <strong><?php echo $available; ?> plots available</strong>
</div>
<div class="body">
    <div class="section-title">About This Project</div>
    <p class="description"><?php echo $description; ?></p>
    <div class="stats-row">
        <div class="stat-item">
            <div class="stat-number"><?php echo $available; ?></div>
            <div class="stat-label">Available Plots</div>
        </div>
        <div class="stat-item">
            <div class="stat-number"><?php echo $priceFrom; ?></div>
            <div class="stat-label">Starting Price (KES)</div>
        </div>
        <div class="stat-item">
            <div class="stat-number"><?php echo $minDeposit; ?></div>
            <div class="stat-label">Min Deposit (KES)</div>
        </div>
    </div>
    <div class="section-title">Key Features</div>
    <ul class="highlights"><?php echo $highlightHtml; ?></ul>
    <div class="section-title">Plot Availability</div>
    <table>
        <thead>
            <tr><th>Plot No.</th><th>Size</th><th>Price (KES)</th><th>Min Deposit</th><th>Status</th></tr>
        </thead>
        <tbody><?php echo $plotRows; ?></tbody>
    </table>
</div>
<div class="footer">
    <strong><?php echo $tenantName; ?></strong> &nbsp; <?php echo $contactInfo; ?> &nbsp; <?php echo $phone; ?>
    <br><br>
    <strong>Interested?</strong> Call or WhatsApp us today to reserve your plot.
    <div class="disclaimer">Prices and availability subject to change. This brochure is for informational purposes only.</div>
</div>
</body>
</html>
<?php
    return ob_get_clean();
}
