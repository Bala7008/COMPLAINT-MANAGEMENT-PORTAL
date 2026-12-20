<?php
/**
 * Admin Dashboard — Live MySQL KPIs & 5 Chart.js Analytics Charts
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

require_role(['admin']);
$pdo = get_db();

// 1. Core KPIs
$kpi = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'Submitted' THEN 1 ELSE 0 END) AS new_count,
        SUM(CASE WHEN status IN ('Under Review','Assigned','In Progress','Reopened') THEN 1 ELSE 0 END) AS pending_count,
        SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) AS resolved_count,
        SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) AS rejected_count,
        AVG(CASE WHEN status = 'Resolved' AND resolved_at IS NOT NULL
                 THEN TIMESTAMPDIFF(HOUR, created_at, resolved_at) END) AS avg_res_hours
     FROM complaints"
)->fetch();

$totalComplaints = (int)($kpi['total'] ?? 0);
$newCount        = (int)($kpi['new_count'] ?? 0);
$pendingCount    = (int)($kpi['pending_count'] ?? 0);
$resolvedCount   = (int)($kpi['resolved_count'] ?? 0);
$rejectedCount   = (int)($kpi['rejected_count'] ?? 0);
$avgResHours     = $kpi['avg_res_hours'] !== null ? round((float)$kpi['avg_res_hours'], 1) : 0.0;
$resolutionRate  = $totalComplaints > 0 ? round(($resolvedCount / $totalComplaints) * 100, 1) : 0.0;

// 2. Chart 1: Complaints by Category
$byCatRows = $pdo->query(
    "SELECT cat.name, COUNT(c.id) AS total
     FROM complaint_categories cat
     LEFT JOIN complaints c ON c.category_id = cat.id
     GROUP BY cat.id, cat.name
     ORDER BY total DESC, cat.name ASC"
)->fetchAll();

// 3. Chart 2: Complaints by Status
$byStatusRows = $pdo->query(
    "SELECT status, COUNT(*) AS total FROM complaints GROUP BY status"
)->fetchAll();
$statusMap = array_fill_keys(COMPLAINT_STATUSES, 0);
foreach ($byStatusRows as $row) {
    $statusMap[$row['status']] = (int)$row['total'];
}

// 4. Chart 3: Monthly Complaint Trends (last 6 months with data or calendar)
$monthlyRows = $pdo->query(
    "SELECT
        DATE_FORMAT(created_at, '%Y-%m') AS ym,
        DATE_FORMAT(created_at, '%b %Y') AS label,
        COUNT(*) AS submitted,
        SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) AS resolved
     FROM complaints
     GROUP BY ym, label
     ORDER BY ym ASC
     LIMIT 12"
)->fetchAll();

// 5. Chart 4: Staff-wise Complaint Allocation
$staffAllocRows = $pdo->query(
    "SELECT
        u.full_name,
        SUM(CASE WHEN c.status IN ('Assigned','In Progress','Reopened') THEN 1 ELSE 0 END) AS active_count,
        SUM(CASE WHEN c.status = 'Resolved' THEN 1 ELSE 0 END) AS resolved_count
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     LEFT JOIN complaint_assignments ca ON ca.staff_id = u.id AND ca.is_current = 1
     LEFT JOIN complaints c ON c.id = ca.complaint_id
     WHERE r.name = 'staff' AND u.is_active = 1
     GROUP BY u.id, u.full_name
     ORDER BY u.full_name ASC"
)->fetchAll();

// 6. Chart 5: Resolution Performance by Category (% resolved & avg hours)
$perfRows = $pdo->query(
    "SELECT
        cat.name,
        COUNT(c.id) AS total,
        SUM(CASE WHEN c.status = 'Resolved' THEN 1 ELSE 0 END) AS resolved,
        ROUND(AVG(CASE WHEN c.status = 'Resolved' AND c.resolved_at IS NOT NULL
                       THEN TIMESTAMPDIFF(HOUR, c.created_at, c.resolved_at) END), 1) AS avg_hours
     FROM complaint_categories cat
     LEFT JOIN complaints c ON c.category_id = cat.id
     GROUP BY cat.id, cat.name
     HAVING total > 0
     ORDER BY (SUM(CASE WHEN c.status = 'Resolved' THEN 1 ELSE 0 END) / COUNT(c.id)) DESC, cat.name ASC"
)->fetchAll();

// Recent 8 Complaints
$recentComplaints = $pdo->query(
    "SELECT c.id, c.reference_number, c.subject, c.status, c.priority, c.created_at,
            cat.name AS category_name, s.full_name AS student_name,
            st.full_name AS staff_name
     FROM complaints c
     INNER JOIN complaint_categories cat ON cat.id = c.category_id
     INNER JOIN users s ON s.id = c.student_id
     LEFT JOIN complaint_assignments ca ON ca.complaint_id = c.id AND ca.is_current = 1
     LEFT JOIN users st ON st.id = ca.staff_id
     ORDER BY c.created_at DESC, c.id DESC
     LIMIT 8"
)->fetchAll();

// Prepare JSON payloads safely
$chartData = [
    'catLabels'      => array_column($byCatRows, 'name'),
    'catValues'      => array_map('intval', array_column($byCatRows, 'total')),
    'statusLabels'   => array_keys($statusMap),
    'statusValues'   => array_values($statusMap),
    'monthLabels'    => array_column($monthlyRows, 'label'),
    'monthSubmitted' => array_map('intval', array_column($monthlyRows, 'submitted')),
    'monthResolved'  => array_map('intval', array_column($monthlyRows, 'resolved')),
    'staffLabels'    => array_column($staffAllocRows, 'full_name'),
    'staffActive'    => array_map('intval', array_column($staffAllocRows, 'active_count')),
    'staffResolved'  => array_map('intval', array_column($staffAllocRows, 'resolved_count')),
    'perfLabels'     => array_column($perfRows, 'name'),
    'perfRate'       => array_map(
        static fn($r) => $r['total'] > 0 ? round(((int)$r['resolved'] / (int)$r['total']) * 100, 1) : 0,
        $perfRows
    ),
    'perfHours'      => array_map(static fn($r) => (float)($r['avg_hours'] ?? 0), $perfRows),
];

$pageTitle  = 'Admin Dashboard';
$activeNav  = 'dashboard';
$loadCharts = true;
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- KPI Row (6 required cards) -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="kpi-label">Total</span>
                    <span class="kpi-mini-icon bg-primary-subtle text-primary"><i class="bi bi-collection"></i></span>
                </div>
                <div class="kpi-value text-navy mt-1"><?= $totalComplaints ?></div>
                <div class="extra-small text-muted"><?= $resolutionRate ?>% resolved</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="kpi-label">New</span>
                    <span class="kpi-mini-icon bg-info-subtle text-info-emphasis"><i class="bi bi-sparkles"></i></span>
                </div>
                <div class="kpi-value text-info-emphasis mt-1"><?= $newCount ?></div>
                <div class="extra-small text-muted">Awaiting triage</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="kpi-label">Pending</span>
                    <span class="kpi-mini-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-hourglass-split"></i></span>
                </div>
                <div class="kpi-value text-warning-emphasis mt-1"><?= $pendingCount ?></div>
                <div class="extra-small text-muted">Active workflow</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="kpi-label">Resolved</span>
                    <span class="kpi-mini-icon bg-success-subtle text-success"><i class="bi bi-check-circle-fill"></i></span>
                </div>
                <div class="kpi-value text-success mt-1"><?= $resolvedCount ?></div>
                <div class="extra-small text-muted">Completed cases</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="kpi-label">Rejected</span>
                    <span class="kpi-mini-icon bg-danger-subtle text-danger"><i class="bi bi-x-circle-fill"></i></span>
                </div>
                <div class="kpi-value text-danger mt-1"><?= $rejectedCount ?></div>
                <div class="extra-small text-muted">Closed invalid</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm kpi-card h-100">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="kpi-label">Avg. Resolution</span>
                    <span class="kpi-mini-icon bg-secondary-subtle text-secondary-emphasis"><i class="bi bi-stopwatch"></i></span>
                </div>
                <div class="kpi-value text-navy mt-1"><?= $avgResHours ?><span class="fs-6 fw-semibold">h</span></div>
                <div class="extra-small text-muted">Mean turnaround</div>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row 1: Trends + Status -->
<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold text-navy mb-0">Monthly Complaint Trends</h6>
                <span class="badge bg-light text-muted border extra-small">Submitted vs Resolved</span>
            </div>
            <div class="card-body">
                <div class="chart-container"><canvas id="monthlyTrendsChart"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold text-navy mb-0">Complaints by Status</h6>
            </div>
            <div class="card-body d-flex align-items-center justify-content-center">
                <div class="chart-container chart-container-sm"><canvas id="statusChart"></canvas></div>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row 2: Category + Staff Allocation -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold text-navy mb-0">Complaints by Category</h6>
            </div>
            <div class="card-body">
                <div class="chart-container"><canvas id="categoryChart"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold text-navy mb-0">Staff-wise Complaint Allocation</h6>
            </div>
            <div class="card-body">
                <div class="chart-container"><canvas id="staffChart"></canvas></div>
            </div>
        </div>
    </div>
</div>

<!-- Chart Row 3: Resolution Performance -->
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold text-navy mb-0">Resolution Performance by Category</h6>
                <span class="badge bg-light text-muted border extra-small">Resolution Rate (%) &amp; Avg. Hours</span>
            </div>
            <div class="card-body">
                <div class="chart-container"><canvas id="performanceChart"></canvas></div>
            </div>
        </div>
    </div>
</div>

<!-- Recent Complaints Table -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h6 class="fw-bold text-navy mb-0">Recent Complaints</h6>
        <div class="d-flex gap-2 no-print">
            <a href="<?= e(url('admin/reports.php')) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download me-1"></i>Reports</a>
            <a href="<?= e(url('admin/complaints.php')) ?>" class="btn btn-sm btn-primary">Manage All</a>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Reference</th>
                        <th>Subject</th>
                        <th>Student</th>
                        <th>Category</th>
                        <th>Assigned To</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th class="text-end pe-3 no-print">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentComplaints as $c): ?>
                        <tr>
                            <td class="ps-3 font-monospace small fw-semibold text-primary"><?= e($c['reference_number']) ?></td>
                            <td><div class="fw-semibold small text-navy text-truncate" style="max-width: 220px;"><?= e($c['subject']) ?></div></td>
                            <td class="small"><?= e($c['student_name']) ?></td>
                            <td class="small text-muted text-nowrap"><?= e($c['category_name']) ?></td>
                            <td class="small"><?= $c['staff_name'] ? e($c['staff_name']) : '<span class="text-muted fst-italic">Unassigned</span>' ?></td>
                            <td><?= render_priority_badge((string)$c['priority']) ?></td>
                            <td><?= render_status_badge((string)$c['status']) ?></td>
                            <td class="text-end pe-3 no-print">
                                <a href="<?= e(url('admin/view_complaint.php?id=' . (int)$c['id'])) ?>" class="btn btn-sm btn-outline-primary">Manage</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
$chartJson = json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$inlineScripts = <<<HTML
<script>
document.addEventListener('DOMContentLoaded', () => {
    const D = {$chartJson};
    if (typeof Chart === 'undefined') return;

    Chart.defaults.font.family = "'Inter', system-ui, sans-serif";
    Chart.defaults.color = '#475569';

    // 1. Monthly Complaint Trends
    new Chart(document.getElementById('monthlyTrendsChart'), {
        type: 'line',
        data: {
            labels: D.monthLabels,
            datasets: [
                {
                    label: 'Submitted',
                    data: D.monthSubmitted,
                    borderColor: '#1d5fa7',
                    backgroundColor: 'rgba(29,95,167,0.12)',
                    borderWidth: 2.5,
                    tension: 0.35,
                    fill: true,
                    pointRadius: 4
                },
                {
                    label: 'Resolved',
                    data: D.monthResolved,
                    borderColor: '#198754',
                    backgroundColor: 'rgba(25,135,84,0.08)',
                    borderWidth: 2.5,
                    tension: 0.35,
                    fill: true,
                    pointRadius: 4
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { position: 'top' } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
        }
    });

    // 2. Complaints by Status
    new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: {
            labels: D.statusLabels,
            datasets: [{
                data: D.statusValues,
                backgroundColor: ['#64748b','#0ea5e9','#6366f1','#f59e0b','#198754','#dc3545','#d946ef'],
                borderWidth: 2,
                borderColor: '#ffffff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } }
        }
    });

    // 3. Complaints by Category
    new Chart(document.getElementById('categoryChart'), {
        type: 'bar',
        data: {
            labels: D.catLabels,
            datasets: [{
                label: 'Complaints',
                data: D.catValues,
                backgroundColor: '#1d5fa7',
                borderRadius: 6
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { x: { beginAtZero: true, ticks: { precision: 0 } } }
        }
    });

    // 4. Staff Allocation
    new Chart(document.getElementById('staffChart'), {
        type: 'bar',
        data: {
            labels: D.staffLabels,
            datasets: [
                { label: 'Active', data: D.staffActive, backgroundColor: '#f59e0b', borderRadius: 4 },
                { label: 'Resolved', data: D.staffResolved, backgroundColor: '#198754', borderRadius: 4 }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'top' } },
            scales: {
                x: { stacked: true },
                y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } }
            }
        }
    });

    // 5. Resolution Performance
    new Chart(document.getElementById('performanceChart'), {
        type: 'bar',
        data: {
            labels: D.perfLabels,
            datasets: [
                {
                    label: 'Resolution Rate (%)',
                    data: D.perfRate,
                    backgroundColor: 'rgba(15,41,66,0.85)',
                    borderRadius: 5,
                    yAxisID: 'y'
                },
                {
                    type: 'line',
                    label: 'Avg. Resolution Time (hrs)',
                    data: D.perfHours,
                    borderColor: '#d99b26',
                    backgroundColor: '#d99b26',
                    borderWidth: 2.5,
                    tension: 0.3,
                    pointRadius: 4,
                    yAxisID: 'y1'
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            scales: {
                y: {
                    beginAtZero: true,
                    max: 100,
                    title: { display: true, text: 'Rate (%)' }
                },
                y1: {
                    beginAtZero: true,
                    position: 'right',
                    grid: { drawOnChartArea: false },
                    title: { display: true, text: 'Avg. Hours' }
                }
            }
        }
    });
});
</script>
HTML;
require_once dirname(__DIR__) . '/includes/footer.php';
?>
