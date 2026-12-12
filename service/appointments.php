<?php
/**
 * Dizoora ERP - Appointments & Scheduling
 *
 * Month calendar, team assignment and visit planning. An appointment can
 * link to a job order, and a linked job gets the same visit date and member.
 */

require_once __DIR__ . '/../auth/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/service_schema.php';
requireBusinessType('service');

$pdo = getDBConnection('service');
svc_ensure_schema($pdo);
$businessId = (int)$businessId;
$userId = (int)($_SESSION['user_id'] ?? 0);
$csrfToken = generateCSRFToken();
$today = date('Y-m-d');

$statusList = ['Scheduled', 'Confirmed', 'Completed', 'Cancelled'];

/** Normal value for a datetime-local input. */
function appt_input_date(string $value): string
{
    return date('Y-m-d\TH:i', strtotime($value));
}

/** Return the first appointment that overlaps the requested slot for a member. */
function appt_conflict(PDO $pdo, int $businessId, int $staffId, string $start, int $duration, int $excludeId = 0): ?array
{
    if ($staffId <= 0) {
        return null;
    }
    $startTs = strtotime($start);
    $endTs = $startTs + $duration * 60;
    $stmt = $pdo->prepare("SELECT a.*, c.name AS customer_name FROM appointments a
        JOIN customers c ON c.id = a.customer_id
        WHERE a.business_id = ? AND a.staff_id = ? AND a.status <> 'Cancelled'
          AND DATE(a.appointment_date) = ? AND a.id <> ?");
    $stmt->execute([$businessId, $staffId, date('Y-m-d', $startTs), $excludeId]);
    foreach ($stmt->fetchAll() as $other) {
        $oStart = strtotime($other['appointment_date']);
        $oEnd = $oStart + max(5, (int)($other['duration_minutes'] ?? 60)) * 60;
        if ($startTs < $oEnd && $endTs > $oStart) {
            return $other;
        }
    }
    return null;
}

/** Keep the linked job in step with its appointment. */
function appt_sync_order(PDO $pdo, int $businessId, int $orderId, int $staffId, string $start, int $userId): void
{
    if ($orderId <= 0) {
        return;
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM service_orders WHERE id = ? AND business_id = ?');
    $stmt->execute([$orderId, $businessId]);
    if ((int)$stmt->fetchColumn() !== 1) {
        return;
    }
    $pdo->prepare('UPDATE service_orders SET scheduled_date = ?, staff_id = ? WHERE id = ? AND business_id = ?')
        ->execute([date('Y-m-d H:i:s', strtotime($start)), $staffId > 0 ? $staffId : null, $orderId, $businessId]);
    svc_log_event($pdo, $businessId, $orderId, 'Scheduled', 'Visit scheduled for ' . date('M d, Y H:i', strtotime($start)), $userId);
}

$prefill = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security check failed. Try again.');
        header('Location: appointments.php');
        exit();
    }

    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $returnMonth = preg_match('/^\d{4}-\d{2}$/', $_POST['return_month'] ?? '') ? $_POST['return_month'] : date('Y-m');

    try {
        if ($action === 'add' || $action === 'edit') {
            $customerId = (int)($_POST['customer_id'] ?? 0);
            $serviceId = (int)($_POST['service_id'] ?? 0);
            $staffId = (int)($_POST['staff_id'] ?? 0);
            $orderId = (int)($_POST['order_id'] ?? 0);
            $when = trim($_POST['appointment_date'] ?? '');
            $duration = (int)($_POST['duration_minutes'] ?? 60);
            $location = trim($_POST['location'] ?? '');
            $status = $_POST['status'] ?? 'Scheduled';
            $notes = trim($_POST['notes'] ?? '');

            if ($customerId <= 0 || $serviceId <= 0) {
                throw new RuntimeException('Select a client and a service.');
            }
            if ($when === '' || !strtotime($when)) {
                throw new RuntimeException('Enter a valid date and time.');
            }
            if ($duration < 5 || $duration > 720) {
                throw new RuntimeException('Duration must be between 5 and 720 minutes.');
            }
            if (!in_array($status, $statusList, true)) {
                throw new RuntimeException('Choose a valid status.');
            }

            $stmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE id = ? AND business_id = ?');
            $stmt->execute([$customerId, $businessId]);
            if ((int)$stmt->fetchColumn() !== 1) {
                throw new RuntimeException('The selected client is not in this business.');
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM services WHERE id = ? AND business_id = ?');
            $stmt->execute([$serviceId, $businessId]);
            if ((int)$stmt->fetchColumn() !== 1) {
                throw new RuntimeException('The selected service is not in this business.');
            }
            if ($staffId > 0) {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM service_staff WHERE id = ? AND business_id = ?');
                $stmt->execute([$staffId, $businessId]);
                if ((int)$stmt->fetchColumn() !== 1) {
                    throw new RuntimeException('The selected team member is not in this business.');
                }
            }
            if ($orderId > 0) {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM service_orders WHERE id = ? AND business_id = ?');
                $stmt->execute([$orderId, $businessId]);
                if ((int)$stmt->fetchColumn() !== 1) {
                    throw new RuntimeException('The linked job is not in this business.');
                }
            }

            $start = date('Y-m-d H:i:s', strtotime($when));
            if ($status !== 'Cancelled') {
                $clash = appt_conflict($pdo, $businessId, $staffId, $start, $duration, $action === 'edit' ? $id : 0);
                if ($clash) {
                    throw new RuntimeException('This team member is already booked at that time (' . $clash['appointment_no'] . ', ' . $clash['customer_name'] . ').');
                }
            }

            $pdo->beginTransaction();
            if ($action === 'add') {
                $apptNo = svc_unique_doc_no($pdo, 'appointments', 'appointment_no', 'APT');
                $pdo->prepare('INSERT INTO appointments
                    (business_id, appointment_no, customer_id, service_id, staff_id, appointment_date,
                     duration_minutes, location, order_id, status, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([
                        $businessId, $apptNo, $customerId, $serviceId, $staffId > 0 ? $staffId : null,
                        $start, $duration, $location !== '' ? $location : null, $orderId > 0 ? $orderId : null,
                        $status, $notes !== '' ? $notes : null,
                    ]);
                setFlash('success', 'Appointment ' . $apptNo . ' scheduled.');
            } else {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE id = ? AND business_id = ?');
                $stmt->execute([$id, $businessId]);
                if ((int)$stmt->fetchColumn() !== 1) {
                    throw new RuntimeException('Appointment not found.');
                }
                $pdo->prepare('UPDATE appointments SET
                    customer_id = ?, service_id = ?, staff_id = ?, appointment_date = ?, duration_minutes = ?,
                    location = ?, order_id = ?, status = ?, notes = ?
                    WHERE id = ? AND business_id = ?')
                    ->execute([
                        $customerId, $serviceId, $staffId > 0 ? $staffId : null, $start, $duration,
                        $location !== '' ? $location : null, $orderId > 0 ? $orderId : null,
                        $status, $notes !== '' ? $notes : null, $id, $businessId,
                    ]);
                setFlash('success', 'Appointment updated.');
            }
            if ($status !== 'Cancelled') {
                appt_sync_order($pdo, $businessId, $orderId, $staffId, $start, $userId);
            }
            $pdo->commit();
            $returnMonth = date('Y-m', strtotime($start));
        } elseif ($action === 'status') {
            $status = $_POST['status'] ?? '';
            if (!in_array($status, $statusList, true)) {
                throw new RuntimeException('Choose a valid status.');
            }
            $pdo->prepare('UPDATE appointments SET status = ? WHERE id = ? AND business_id = ?')
                ->execute([$status, $id, $businessId]);
            setFlash('success', 'Appointment marked as ' . $status . '.');
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('SELECT status FROM appointments WHERE id = ? AND business_id = ?');
            $stmt->execute([$id, $businessId]);
            $current = $stmt->fetchColumn();
            if ($current === false) {
                throw new RuntimeException('Appointment not found.');
            }
            if ($current !== 'Cancelled') {
                throw new RuntimeException('Cancel the appointment before you delete it.');
            }
            $pdo->prepare('DELETE FROM appointments WHERE id = ? AND business_id = ?')->execute([$id, $businessId]);
            setFlash('success', 'Appointment deleted.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }

    header('Location: appointments.php?month=' . urlencode($returnMonth));
    exit();
}

// Month and filters from the URL.
$monthParam = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $monthParam) || !strtotime($monthParam . '-01')) {
    $monthParam = date('Y-m');
}
$staffFilter = (int)($_GET['staff'] ?? 0);
$statusFilter = $_GET['status'] ?? '';
if ($statusFilter !== '' && !in_array($statusFilter, $statusList, true)) {
    $statusFilter = '';
}

$stmt = $pdo->prepare('SELECT id, name FROM customers WHERE business_id = ? ORDER BY name ASC');
$stmt->execute([$businessId]);
$customers = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT id, name, price FROM services WHERE business_id = ? ORDER BY name ASC');
$stmt->execute([$businessId]);
$services = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT id, name, role FROM service_staff WHERE business_id = ? AND is_active = 1 ORDER BY name ASC');
$stmt->execute([$businessId]);
$staffList = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT o.id, o.order_no, c.name AS customer_name FROM service_orders o
    JOIN customers c ON c.id = o.customer_id
    WHERE o.business_id = ? AND o.status <> ? ORDER BY o.id DESC LIMIT 300');
$stmt->execute([$businessId, 'Cancelled']);
$openJobs = $stmt->fetchAll();

// Optional prefill from a job page.
$prefillOrderId = (int)($_GET['order_id'] ?? 0);
if ($prefillOrderId > 0) {
    $stmt = $pdo->prepare('SELECT o.id, o.customer_id, o.scheduled_date, o.staff_id,
            (SELECT oi.service_id FROM order_items oi WHERE oi.order_id = o.id ORDER BY oi.id ASC LIMIT 1) AS first_service
        FROM service_orders o WHERE o.id = ? AND o.business_id = ?');
    $stmt->execute([$prefillOrderId, $businessId]);
    $job = $stmt->fetch();
    if ($job) {
        $when = trim($_GET['date'] ?? '');
        if ($when === '' || !strtotime($when)) {
            $when = !empty($job['scheduled_date']) ? date('Y-m-d\TH:i', strtotime($job['scheduled_date'])) : date('Y-m-d') . 'T09:00';
        } else {
            $when = date('Y-m-d\TH:i', strtotime($when));
        }
        $serviceForPrefill = (int)($_GET['service_id'] ?? 0);
        if ($serviceForPrefill <= 0) {
            $serviceForPrefill = (int)$job['first_service'];
        }
        $prefill = [
            'customer_id' => (int)$job['customer_id'],
            'service_id' => $serviceForPrefill,
            'staff_id' => (int)($job['staff_id'] ?? 0),
            'order_id' => (int)$job['id'],
            'appointment_date' => $when,
        ];
        if (!isset($_GET['month']) || !preg_match('/^\d{4}-\d{2}$/', $_GET['month'] ?? '')) {
            $monthParam = date('Y-m', strtotime($when));
        }
    }
}

// Calendar grid: six weeks from the Monday on or before the first of the month.
$firstOfMonth = new DateTimeImmutable($monthParam . '-01');
$gridStart = $firstOfMonth->modify('monday this week');
$gridEnd = $gridStart->modify('+41 days');
$gridQueryEnd = $gridEnd->modify('+1 day');

$calSql = "SELECT a.*, c.name AS customer_name, s.name AS service_name, st.name AS staff_name
    FROM appointments a
    JOIN customers c ON c.id = a.customer_id
    JOIN services s ON s.id = a.service_id
    LEFT JOIN service_staff st ON st.id = a.staff_id
    WHERE a.business_id = ? AND a.appointment_date >= ? AND a.appointment_date < ?";
$calParams = [$businessId, $gridStart->format('Y-m-d 00:00:00'), $gridQueryEnd->format('Y-m-d 00:00:00')];
if ($staffFilter > 0) {
    $calSql .= ' AND a.staff_id = ?';
    $calParams[] = $staffFilter;
}
if ($statusFilter !== '') {
    $calSql .= ' AND a.status = ?';
    $calParams[] = $statusFilter;
}
$calSql .= ' ORDER BY a.appointment_date ASC';
$stmt = $pdo->prepare($calSql);
$stmt->execute($calParams);
$calendarRows = $stmt->fetchAll();

$byDay = [];
foreach ($calendarRows as $row) {
    $byDay[date('Y-m-d', strtotime($row['appointment_date']))][] = $row;
}

// Headline numbers for the whole business.
$stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE business_id = ? AND DATE(appointment_date) = ? AND status <> 'Cancelled'");
$stmt->execute([$businessId, $today]);
$todayCount = (int)$stmt->fetchColumn();

$weekStart = date('Y-m-d', strtotime('monday this week'));
$weekEnd = date('Y-m-d', strtotime($weekStart . ' +7 days'));
$stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE business_id = ? AND DATE(appointment_date) >= ? AND DATE(appointment_date) < ? AND status <> 'Cancelled'");
$stmt->execute([$businessId, $weekStart, $weekEnd]);
$weekCount = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE business_id = ? AND appointment_date >= NOW() AND status IN ('Scheduled', 'Confirmed')");
$stmt->execute([$businessId]);
$upcomingCount = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE business_id = ? AND appointment_date >= NOW() AND staff_id IS NULL AND status IN ('Scheduled', 'Confirmed')");
$stmt->execute([$businessId]);
$unassignedCount = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT a.*, c.name AS customer_name, s.name AS service_name, st.name AS staff_name, o.order_no
    FROM appointments a
    JOIN customers c ON c.id = a.customer_id
    JOIN services s ON s.id = a.service_id
    LEFT JOIN service_staff st ON st.id = a.staff_id
    LEFT JOIN service_orders o ON o.id = a.order_id
    WHERE a.business_id = ? AND a.appointment_date >= NOW() AND a.status IN ('Scheduled', 'Confirmed')
    ORDER BY a.appointment_date ASC LIMIT 12");
$stmt->execute([$businessId]);
$upcoming = $stmt->fetchAll();

$badgeMap = ['Scheduled' => 'badge-info', 'Confirmed' => 'badge-success', 'Completed' => 'badge-secondary', 'Cancelled' => 'badge-danger'];
$baseQuery = ['month' => $monthParam, 'staff' => $staffFilter, 'status' => $statusFilter];
$prevMonth = $firstOfMonth->modify('-1 month')->format('Y-m');
$nextMonth = $firstOfMonth->modify('+1 month')->format('Y-m');
$filterLink = function (array $overrides) use ($baseQuery): string {
    return 'appointments.php?' . http_build_query(array_merge($baseQuery, $overrides));
};

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="service_ui.css?v=<?php echo filemtime(__DIR__ . '/service_ui.css'); ?>">

<div class="svc-page">

<div class="page-header">
    <div>
        <h1 class="page-title">Appointments &amp; Schedule</h1>
        <p class="page-subtitle">Plan client visits, assign team members and avoid double bookings</p>
    </div>
    <div class="page-actions">
        <a href="<?php echo htmlspecialchars($filterLink(['status' => '', 'staff' => 0])); ?>" class="btn btn-secondary">Clear Filters</a>
        <button type="button" class="btn btn-primary" onclick="openApptModal(null)">+ New Appointment</button>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card"><div><div class="stat-title">Today</div><div class="stat-value"><?php echo $todayCount; ?></div></div></div>
    <div class="stat-card"><div><div class="stat-title">This Week</div><div class="stat-value"><?php echo $weekCount; ?></div></div></div>
    <div class="stat-card"><div><div class="stat-title">Upcoming</div><div class="stat-value"><?php echo $upcomingCount; ?></div></div></div>
    <div class="stat-card"><div><div class="stat-title">No Team Member</div><div class="stat-value"><?php echo $unassignedCount; ?></div></div></div>
</div>

<div class="card" style="padding: 10px 12px; margin-bottom: 10px;">
    <form method="GET" action="appointments.php" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
        <input type="month" name="month" class="form-control" value="<?php echo sanitize($monthParam); ?>" style="max-width:170px;">
        <select name="staff" class="form-control" style="max-width:230px;">
            <option value="0">All team members</option>
            <?php foreach ($staffList as $s): ?>
                <option value="<?php echo (int)$s['id']; ?>" <?php echo $staffFilter === (int)$s['id'] ? 'selected' : ''; ?>><?php echo sanitize($s['name']); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="status" class="form-control" style="max-width:170px;">
            <option value="">All statuses</option>
            <?php foreach ($statusList as $s): ?>
                <option value="<?php echo $s; ?>" <?php echo $statusFilter === $s ? 'selected' : ''; ?>><?php echo $s; ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-secondary">Apply</button>
        <a href="<?php echo htmlspecialchars($filterLink(['month' => date('Y-m')])); ?>" class="btn btn-secondary">This Month</a>
    </form>
</div>

<div class="card" style="padding: 12px 14px; margin-bottom: 14px;">
    <div class="card-head">
        <div style="display:flex; align-items:center; gap:10px;">
            <a href="<?php echo htmlspecialchars($filterLink(['month' => $prevMonth])); ?>" class="btn btn-secondary btn-sm">&larr;</a>
            <h3 class="card-title" style="margin:0; font-size:1rem;"><?php echo date('F Y', strtotime($monthParam . '-01')); ?></h3>
            <a href="<?php echo htmlspecialchars($filterLink(['month' => $nextMonth])); ?>" class="btn btn-secondary btn-sm">&rarr;</a>
        </div>
        <span style="font-size:.76rem; color:#64748B;">Click an appointment to edit it</span>
    </div>

    <div class="svc-cal">
        <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dayName): ?>
            <div class="svc-cal-head"><?php echo $dayName; ?></div>
        <?php endforeach; ?>

        <?php for ($i = 0; $i < 42; $i++): ?>
            <?php
            $day = $gridStart->modify('+' . $i . ' days');
            $dayKey = $day->format('Y-m-d');
            $inMonth = $day->format('Y-m') === $monthParam;
            $rows = $byDay[$dayKey] ?? [];
            $classes = 'svc-cal-cell' . ($inMonth ? '' : ' out') . ($dayKey === $today ? ' today' : '');
            ?>
            <div class="<?php echo $classes; ?>">
                <div class="svc-cal-day"><?php echo $day->format('j'); ?></div>
                <?php foreach (array_slice($rows, 0, 2) as $appt): ?>
                    <?php
                    $payload = [
                        'id' => (int)$appt['id'],
                        'appointment_no' => $appt['appointment_no'],
                        'customer_id' => (int)$appt['customer_id'],
                        'service_id' => (int)$appt['service_id'],
                        'staff_id' => (int)($appt['staff_id'] ?? 0),
                        'appointment_date' => appt_input_date($appt['appointment_date']),
                        'duration_minutes' => (int)($appt['duration_minutes'] ?? 60),
                        'location' => $appt['location'] ?? '',
                        'order_id' => (int)($appt['order_id'] ?? 0),
                        'status' => $appt['status'],
                        'notes' => $appt['notes'] ?? '',
                    ];
                    ?>
                    <button type="button" class="svc-cal-chip st-<?php echo sanitize($appt['status']); ?>"
                        title="<?php echo sanitize(date('H:i', strtotime($appt['appointment_date'])) . ' ' . $appt['customer_name'] . ' - ' . $appt['service_name']); ?>"
                        onclick='openApptModal(<?php echo htmlspecialchars(json_encode($payload, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, "UTF-8"); ?>)'>
                        <?php echo date('H:i', strtotime($appt['appointment_date'])); ?> <?php echo sanitize($appt['customer_name']); ?>
                    </button>
                <?php endforeach; ?>
                <?php if (count($rows) > 2): ?>
                    <div class="svc-cal-more">+<?php echo count($rows) - 2; ?> more</div>
                <?php endif; ?>
            </div>
        <?php endfor; ?>
    </div>
</div>

<div class="card" style="padding: 0;">
    <div style="padding: 12px 14px; border-bottom: 1px solid #E2E8F0; display:flex; justify-content:space-between; align-items:center;">
        <h3 class="card-title" style="margin:0; font-size:1rem;">Upcoming Appointments</h3>
        <span style="font-size:.76rem; color:#64748B;">Next 12 scheduled or confirmed visits</span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Appt #</th>
                    <th>When</th>
                    <th>Client</th>
                    <th>Service</th>
                    <th>Team Member</th>
                    <th>Job</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($upcoming)): ?>
                    <tr><td colspan="8"><div class="empty-note">No upcoming appointments. Use New Appointment to plan a visit.</div></td></tr>
                <?php else: ?>
                    <?php foreach ($upcoming as $a): ?>
                        <?php
                        $payload = [
                            'id' => (int)$a['id'],
                            'appointment_no' => $a['appointment_no'],
                            'customer_id' => (int)$a['customer_id'],
                            'service_id' => (int)$a['service_id'],
                            'staff_id' => (int)($a['staff_id'] ?? 0),
                            'appointment_date' => appt_input_date($a['appointment_date']),
                            'duration_minutes' => (int)($a['duration_minutes'] ?? 60),
                            'location' => $a['location'] ?? '',
                            'order_id' => (int)($a['order_id'] ?? 0),
                            'status' => $a['status'],
                            'notes' => $a['notes'] ?? '',
                        ];
                        $endTime = date('H:i', strtotime($a['appointment_date']) + (int)($a['duration_minutes'] ?? 60) * 60);
                        ?>
                        <tr>
                            <td><code><?php echo sanitize($a['appointment_no']); ?></code></td>
                            <td>
                                <strong><?php echo date('M d, Y', strtotime($a['appointment_date'])); ?></strong>
                                <div style="font-size:.76rem; color:#64748B;"><?php echo date('H:i', strtotime($a['appointment_date'])); ?> - <?php echo $endTime; ?></div>
                            </td>
                            <td><strong><?php echo sanitize($a['customer_name']); ?></strong></td>
                            <td><?php echo sanitize($a['service_name']); ?></td>
                            <td>
                                <?php if (!empty($a['staff_name'])): ?>
                                    <?php echo sanitize($a['staff_name']); ?>
                                <?php else: ?>
                                    <span class="badge badge-warning">Unassigned</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo !empty($a['order_no']) ? '<a href="order_view.php?id=' . (int)$a['order_id'] . '" style="color:#0D9488;">' . sanitize($a['order_no']) . '</a>' : '—'; ?></td>
                            <td><span class="badge <?php echo $badgeMap[$a['status']] ?? 'badge-secondary'; ?>"><?php echo sanitize($a['status']); ?></span></td>
                            <td style="text-align: right; white-space: nowrap;">
                                <button type="button" class="btn btn-secondary btn-sm"
                                    onclick='openApptModal(<?php echo htmlspecialchars(json_encode($payload, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, "UTF-8"); ?>)'>Edit</button>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="status">
                                    <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                                    <input type="hidden" name="return_month" value="<?php echo sanitize($monthParam); ?>">
                                    <input type="hidden" name="status" value="Completed">
                                    <button type="submit" class="btn btn-primary btn-sm">Complete</button>
                                </form>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Cancel this appointment?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="status">
                                    <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                                    <input type="hidden" name="return_month" value="<?php echo sanitize($monthParam); ?>">
                                    <input type="hidden" name="status" value="Cancelled">
                                    <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="apptModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" id="apptModalTitle">New Appointment</h3>
            <button type="button" class="modal-close" onclick="closeApptModal()">&times;</button>
        </div>
        <form method="POST" action="appointments.php">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" id="apptAction" value="add">
                <input type="hidden" name="id" id="apptId" value="">
                <input type="hidden" name="return_month" value="<?php echo sanitize($monthParam); ?>">

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Client *</label>
                        <select name="customer_id" id="apptCustomer" class="form-control" required>
                            <option value="">Select client</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?php echo (int)$c['id']; ?>"><?php echo sanitize($c['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Service *</label>
                        <select name="service_id" id="apptService" class="form-control" required>
                            <option value="">Select service</option>
                            <?php foreach ($services as $s): ?>
                                <option value="<?php echo (int)$s['id']; ?>"><?php echo sanitize($s['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Date &amp; Time *</label>
                        <input type="datetime-local" name="appointment_date" id="apptWhen" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Duration</label>
                        <select name="duration_minutes" id="apptDuration" class="form-control">
                            <?php foreach ([15, 30, 45, 60, 90, 120, 180, 240] as $mins): ?>
                                <option value="<?php echo $mins; ?>" <?php echo $mins === 60 ? 'selected' : ''; ?>><?php echo $mins; ?> minutes</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Team Member</label>
                        <select name="staff_id" id="apptStaff" class="form-control">
                            <option value="0">— Unassigned —</option>
                            <?php foreach ($staffList as $s): ?>
                                <option value="<?php echo (int)$s['id']; ?>"><?php echo sanitize($s['name']); ?><?php echo $s['role'] ? ' (' . sanitize($s['role']) . ')' : ''; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Location</label>
                        <input type="text" name="location" id="apptLocation" class="form-control" maxlength="120" placeholder="e.g. Client office, online meeting">
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Link to Job</label>
                        <select name="order_id" id="apptOrder" class="form-control">
                            <option value="0">— No job —</option>
                            <?php foreach ($openJobs as $j): ?>
                                <option value="<?php echo (int)$j['id']; ?>"><?php echo sanitize($j['order_no'] . ' · ' . $j['customer_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select name="status" id="apptStatus" class="form-control">
                            <?php foreach ($statusList as $s): ?>
                                <option value="<?php echo $s; ?>"><?php echo $s; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Notes / Instructions</label>
                    <textarea name="notes" id="apptNotes" class="form-control" rows="2" placeholder="Visit scope, contact person or meeting link"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger" id="apptDeleteBtn" style="display:none; margin-right:auto;"
                    onclick="document.getElementById('apptDeleteForm').submit();">Delete</button>
                <button type="button" class="btn btn-secondary" onclick="closeApptModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Appointment</button>
            </div>
        </form>

        <form method="POST" id="apptDeleteForm" style="display:none;"
            onsubmit="return confirm('Delete this cancelled appointment?');">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" id="apptDeleteId" value="">
            <input type="hidden" name="return_month" value="<?php echo sanitize($monthParam); ?>">
        </form>
    </div>
</div>

</div><!-- /.svc-page -->

<script>
var APP_PREFILL = <?php echo json_encode($prefill); ?>;

function openApptModal(appt) {
    var isEdit = !!appt;
    document.getElementById('apptModalTitle').innerText = isEdit ? 'Edit Appointment ' + appt.appointment_no : 'New Appointment';
    document.getElementById('apptAction').value = isEdit ? 'edit' : 'add';
    document.getElementById('apptId').value = isEdit ? appt.id : '';
    document.getElementById('apptCustomer').value = isEdit ? appt.customer_id : (APP_PREFILL ? APP_PREFILL.customer_id : '');
    document.getElementById('apptService').value = isEdit ? appt.service_id : (APP_PREFILL ? APP_PREFILL.service_id : '');
    document.getElementById('apptStaff').value = isEdit ? appt.staff_id : (APP_PREFILL ? APP_PREFILL.staff_id : 0);
    document.getElementById('apptOrder').value = isEdit ? appt.order_id : (APP_PREFILL ? APP_PREFILL.order_id : 0);
    document.getElementById('apptWhen').value = isEdit ? appt.appointment_date : (APP_PREFILL ? APP_PREFILL.appointment_date : '');
    document.getElementById('apptDuration').value = isEdit ? appt.duration_minutes : 60;
    document.getElementById('apptLocation').value = isEdit ? (appt.location || '') : '';
    document.getElementById('apptStatus').value = isEdit ? appt.status : 'Scheduled';
    document.getElementById('apptNotes').value = isEdit ? (appt.notes || '') : '';

    document.getElementById('apptDeleteId').value = isEdit ? appt.id : '';
    document.getElementById('apptDeleteBtn').style.display = (isEdit && appt.status === 'Cancelled') ? '' : 'none';

    document.getElementById('apptModal').classList.add('show');
    document.getElementById('apptCustomer').focus();
}

function closeApptModal() {
    document.getElementById('apptModal').classList.remove('show');
}

if (APP_PREFILL) {
    openApptModal(null);
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
