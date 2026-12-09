<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');

function respond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Seconds a help button must wait before resending after a collision (red LED).
const DEVICE_RETRY_AFTER = 5;

// Lab station id => [first PC number, last PC number]
const STATION_RANGES = [
    'LAB-201' => [1, 25],
    'LAB-204' => [26, 50],
    'LAB-208' => [51, 75],
    'LAB-211' => [76, 100],
    'LAB-216' => [101, 125],
];

// The lab's local time zone decides when "the end of the day" is (override with TIMBAL_TIMEZONE).
function lab_timezone(): DateTimeZone
{
    try {
        return new DateTimeZone(getenv('TIMBAL_TIMEZONE') ?: 'Asia/Manila');
    } catch (Exception $exception) {
        return new DateTimeZone('Asia/Manila');
    }
}

// End-of-day carry-over: any help request still open or being handled from an earlier day
// moves to the "Pending fix" list so it is not lost or mixed into the new day's queue.
function carry_over_unfinished(PDO $pdo): void
{
    $todayStartUtc = (new DateTimeImmutable('today', lab_timezone()))
        ->setTimezone(new DateTimeZone('UTC'))
        ->format('Y-m-d H:i:s');
    $statement = $pdo->prepare(
        "UPDATE requests
            SET status = 'pending_fix', pending_reason = 'carryover', pending_since = :today,
                fix_notes = COALESCE(fix_notes, 'Not resolved by the end of the day (carried over automatically).')
          WHERE status IN ('open', 'acknowledged') AND created_at < :today_start"
    );
    $statement->execute([':today' => $todayStartUtc, ':today_start' => $todayStartUtc]);
}

function clean_notes(mixed $value): ?string
{
    $notes = trim((string) ($value ?? ''));
    if ($notes === '') {
        return null;
    }
    return mb_substr($notes, 0, 500);
}

function pc_is_online(PDO $pdo, int $pcNumber): bool
{
    $statement = $pdo->prepare('SELECT is_online FROM workstations WHERE pc_number = :pc');
    $statement->execute([':pc' => $pcNumber]);
    $value = $statement->fetchColumn();
    return $value === false || (int) $value === 1; // no row yet = online by default
}

function respond_device(bool $success, string $message, string $computerId = '', int $status = 200, array $extra = []): void
{
    $payload = ['success' => $success, 'message' => $message, 'led' => $success ? 'green' : 'red'];
    if ($computerId !== '') {
        $payload['computer_id'] = $computerId;
    }
    respond($payload + $extra, $status);
}

function record_signal(PDO $pdo, int $pcNumber, string $signal): void
{
    $statement = $pdo->prepare(
        'INSERT INTO workstations (pc_number, last_signal, last_signal_at) VALUES (:pc, :signal, :at)
         ON DUPLICATE KEY UPDATE last_signal = VALUES(last_signal), last_signal_at = VALUES(last_signal_at)'
    );
    $statement->execute([':pc' => $pcNumber, ':signal' => $signal, ':at' => gmdate('Y-m-d H:i:s')]);
}

function workstation_payload(array $row): array
{
    return [
        'pcNumber' => (int) $row['pc_number'],
        'online' => (bool) $row['is_online'],
        'underRepair' => (bool) $row['under_repair'],
        'repairSince' => database_datetime($row['repair_since'] === null ? null : (string) $row['repair_since']),
        'lastSignal' => $row['last_signal'] === null ? null : (string) $row['last_signal'],
        'lastSignalAt' => database_datetime($row['last_signal_at'] === null ? null : (string) $row['last_signal_at']),
    ];
}

function database_datetime(?string $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    return (new DateTimeImmutable($value, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('UTC'))
        ->format('Y-m-d\TH:i:s.v\Z'); // milliseconds, so same-second requests keep their order
}

function request_payload(array $row): array
{
    $payload = [
        'id' => (string) $row['id'],
        'stationId' => (string) $row['station_id'],
        'room' => (string) $row['room'],
        'message' => (string) $row['message'],
        'priority' => (string) $row['priority'],
        'status' => (string) $row['status'],
        'source' => (string) $row['source'],
        'createdAt' => database_datetime((string) $row['created_at']),
        'acknowledgedAt' => database_datetime($row['acknowledged_at'] === null ? null : (string) $row['acknowledged_at']),
        'pendingSince' => database_datetime(($row['pending_since'] ?? null) === null ? null : (string) $row['pending_since']),
        'pendingReason' => ($row['pending_reason'] ?? null) === null ? null : (string) $row['pending_reason'],
        'fixNotes' => ($row['fix_notes'] ?? null) === null ? null : (string) $row['fix_notes'],
        'resolvedAt' => database_datetime($row['resolved_at'] === null ? null : (string) $row['resolved_at']),
    ];
    if ($row['pc_number'] !== null) {
        $payload['pcNumber'] = (int) $row['pc_number'];
    }
    return $payload;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($method === 'GET') {
    if (admin_user() === null) {
        respond(['ok' => false, 'error' => 'Administrator login required.'], 401);
    }
    try {
        carry_over_unfinished(database());
        $rows = database()->query('SELECT * FROM requests ORDER BY created_at ASC, id ASC')->fetchAll();
        $workstations = database()->query('SELECT * FROM workstations ORDER BY pc_number')->fetchAll();
        respond([
            'ok' => true,
            'requests' => array_map('request_payload', $rows),
            'workstations' => array_map('workstation_payload', $workstations),
        ]);
    } catch (PDOException $exception) {
        error_log('ClickAssist request listing database error: ' . $exception->getMessage());
        respond(['ok' => false, 'error' => 'Database unavailable. Check MySQL and the database setup.'], 503);
    }
}

if ($method !== 'POST') {
    header('Allow: GET, POST, OPTIONS');
    respond(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$rawBody = file_get_contents('php://input') ?: '';
$jsonBody = json_decode($rawBody, true);
$input = is_array($jsonBody) ? $jsonBody : $_POST;

if (!is_array($input)) {
    respond(['ok' => false, 'error' => 'A valid request body is required.'], 400);
}

$deviceComputerId = '';
$isDeviceRequest = isset($input['computer_id']);

if ($isDeviceRequest) {
    $deviceComputerId = trim((string) ($input['computer_id'] ?? ''));
    if ($deviceComputerId === '') {
        respond_device(false, 'computer_id is required', '', 400);
    }
    if (!ctype_digit($deviceComputerId)) {
        respond_device(false, 'computer_id must be a PC number from 1 to 125', $deviceComputerId, 400);
    }
    $pcNumber = filter_var($deviceComputerId, FILTER_VALIDATE_INT);
    if ($pcNumber === false || $pcNumber < 1 || $pcNumber > 125) {
        respond_device(false, 'computer_id must be a PC number from 1 to 125', $deviceComputerId, 400);
    }

    $stationMappings = [
        ['first' => 1, 'last' => 25, 'station' => 'LAB-201', 'room' => 'Lab 2A · Row A'],
        ['first' => 26, 'last' => 50, 'station' => 'LAB-204', 'room' => 'Lab 2A · Row B'],
        ['first' => 51, 'last' => 75, 'station' => 'LAB-208', 'room' => 'Lab 2B · Row A'],
        ['first' => 76, 'last' => 100, 'station' => 'LAB-211', 'room' => 'Lab 2B · Row C'],
        ['first' => 101, 'last' => 125, 'station' => 'LAB-216', 'room' => 'Lab 2C · Row A'],
    ];
    foreach ($stationMappings as $mapping) {
        if ($pcNumber >= $mapping['first'] && $pcNumber <= $mapping['last']) {
            $input = [
                'action' => 'create',
                'stationId' => $mapping['station'],
                'pcNumber' => $pcNumber,
                'room' => $mapping['room'],
                'message' => 'Student needs help with this computer.',
                'source' => 'device',
            ];
            break;
        }
    }
}

$action = (string) ($input['action'] ?? '');
if ($action !== 'create') {
    if (admin_user() === null) {
        respond(['ok' => false, 'error' => 'Administrator login required.'], 401);
    }
    if (!valid_csrf_token($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        respond(['ok' => false, 'error' => 'Invalid security token. Refresh the dashboard and try again.'], 403);
    }
}

try {
    $pdo = database();
    carry_over_unfinished($pdo); // yesterday's unfinished requests must not block or mix with today's queue
    if ($action === 'create') {
        $stationId = strtoupper(trim((string) ($input['stationId'] ?? '')));
        $message = trim((string) ($input['message'] ?? 'Student needs help with this computer.'));
        $room = trim((string) ($input['room'] ?? 'Computer lab'));
        $pcNumber = null;
        if (!preg_match('/^[A-Z0-9-]{3,20}$/', $stationId)) {
            if ($deviceComputerId !== '') {
                respond_device(false, 'A valid stationId is required.', $deviceComputerId, 422);
            }
            respond(['ok' => false, 'error' => 'A valid stationId is required.'], 422);
        }
        if (array_key_exists('pcNumber', $input)) {
            $pcNumber = filter_var($input['pcNumber'], FILTER_VALIDATE_INT);
            $range = STATION_RANGES[$stationId] ?? null;
            if ($pcNumber === false || $range === null || $pcNumber < $range[0] || $pcNumber > $range[1]) {
                if ($deviceComputerId !== '') {
                    respond_device(false, 'A valid PC number for this lab is required.', $deviceComputerId, 422);
                }
                respond(['ok' => false, 'error' => 'A valid PC number for this lab is required.'], 422);
            }
        }
        if ($message === '' || strlen($message) > 240 || strlen($room) > 80) {
            if ($deviceComputerId !== '') {
                respond_device(false, 'Message or room value is invalid.', $deviceComputerId, 422);
            }
            respond(['ok' => false, 'error' => 'Message or room value is invalid.'], 422);
        }

        // PCs (or whole labs) that the admin switched offline cannot send help requests.
        if ($pcNumber !== null && !pc_is_online($pdo, (int) $pcNumber)) {
            $offlineMessage = 'This PC is offline. The administrator has turned off help requests for it.';
            if ($deviceComputerId !== '') {
                respond_device(false, $offlineMessage, $deviceComputerId, 423, ['offline' => true]);
            }
            respond(['ok' => false, 'error' => $offlineMessage], 423);
        }

        // Only one help request is processed at a time. If several buttons are pressed at the
        // same moment, the others are rejected so their red LED tells the student to retry.
        $lockAcquired = (int) $pdo->query("SELECT GET_LOCK('timbal_help_create', 0)")->fetchColumn() === 1;
        if (!$lockAcquired) {
            if ($pcNumber !== null) {
                record_signal($pdo, (int) $pcNumber, 'busy');
            }
            header('Retry-After: ' . DEVICE_RETRY_AFTER);
            $busyMessage = sprintf('Another help request is being processed. Press the button again after %d seconds.', DEVICE_RETRY_AFTER);
            if ($deviceComputerId !== '') {
                respond_device(false, $busyMessage, $deviceComputerId, 429, ['retry_after' => DEVICE_RETRY_AFTER]);
            }
            respond(['ok' => false, 'error' => $busyMessage, 'retryAfter' => DEVICE_RETRY_AFTER], 429);
        }

        // Debounce / deduplicate: check if an active ticket already exists for this PC
        if ($pcNumber !== null) {
            $existingStmt = $pdo->prepare(
                "SELECT * FROM requests WHERE pc_number = :pc AND status IN ('open', 'acknowledged') ORDER BY created_at DESC LIMIT 1"
            );
            $existingStmt->execute([':pc' => $pcNumber]);
            $existing = $existingStmt->fetch();
            if ($existing) {
                record_signal($pdo, (int) $pcNumber, 'relayed');
                $pdo->query("SELECT RELEASE_LOCK('timbal_help_create')");
                if ($deviceComputerId !== '') {
                    respond_device(true, 'Help request already queued for this PC', $deviceComputerId);
                }
                respond(['ok' => true, 'alreadyActive' => true, 'request' => request_payload($existing)]);
            }
        }

        $request = [
            'id' => bin2hex(random_bytes(16)),
            'station_id' => $stationId,
            'pc_number' => $pcNumber,
            'room' => $room,
            'message' => $message,
            'priority' => ($input['priority'] ?? '') === 'high' ? 'high' : 'normal',
            'status' => 'open',
            'source' => trim((string) ($input['source'] ?? 'device')) === 'dashboard-demo' ? 'dashboard-demo' : 'device',
            'created_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
            'acknowledged_at' => null,
            'resolved_at' => null,
        ];
        $statement = $pdo->prepare(
            'INSERT INTO requests
              (id, station_id, pc_number, room, message, priority, status, source, created_at, acknowledged_at, resolved_at)
             VALUES
              (:id, :station_id, :pc_number, :room, :message, :priority, :status, :source, :created_at, :acknowledged_at, :resolved_at)'
        );
        $statement->execute($request);
        if ($pcNumber !== null) {
            record_signal($pdo, (int) $pcNumber, 'relayed');
        }
        $pdo->query("SELECT RELEASE_LOCK('timbal_help_create')");
        if ($deviceComputerId !== '') {
            respond_device(true, 'Help request received', $deviceComputerId);
        }
        respond(['ok' => true, 'request' => request_payload($request)]);
    }

    if ($action === 'set_online') {
        // Either one PC (pcNumber) or a whole lab (stationId) is switched on or off.
        $online = filter_var($input['online'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (isset($input['stationId'])) {
            $range = STATION_RANGES[strtoupper((string) $input['stationId'])] ?? null;
            if ($range === null) {
                respond(['ok' => false, 'error' => 'Unknown laboratory.'], 422);
            }
            [$firstPc, $lastPc] = $range;
        } else {
            $firstPc = filter_var($input['pcNumber'] ?? null, FILTER_VALIDATE_INT);
            if ($firstPc === false || $firstPc < 1 || $firstPc > 125) {
                respond(['ok' => false, 'error' => 'A PC number from 1 to 125 is required.'], 422);
            }
            $lastPc = $firstPc;
        }
        $statement = $pdo->prepare(
            'INSERT INTO workstations (pc_number, is_online) VALUES (:pc, :online)
             ON DUPLICATE KEY UPDATE is_online = VALUES(is_online)'
        );
        $pdo->beginTransaction();
        for ($pc = $firstPc; $pc <= $lastPc; $pc++) {
            $statement->execute([':pc' => $pc, ':online' => $online ? 1 : 0]);
        }
        $pdo->commit();
        $statement = $pdo->prepare('SELECT * FROM workstations WHERE pc_number BETWEEN :first AND :last ORDER BY pc_number');
        $statement->execute([':first' => $firstPc, ':last' => $lastPc]);
        respond(['ok' => true, 'workstations' => array_map('workstation_payload', $statement->fetchAll())]);
    }

    if ($action === 'set_repair') {
        // Either one PC (pcNumber) or a whole lab (stationId) is flagged as under repair / repaired.
        if (isset($input['stationId'])) {
            $range = STATION_RANGES[strtoupper((string) $input['stationId'])] ?? null;
            if ($range === null) {
                respond(['ok' => false, 'error' => 'Unknown laboratory.'], 422);
            }
            [$firstPc, $lastPc] = $range;
        } else {
            $firstPc = filter_var($input['pcNumber'] ?? null, FILTER_VALIDATE_INT);
            if ($firstPc === false || $firstPc < 1 || $firstPc > 125) {
                respond(['ok' => false, 'error' => 'A PC number from 1 to 125 is required.'], 422);
            }
            $lastPc = $firstPc;
        }
        $underRepair = filter_var($input['underRepair'] ?? false, FILTER_VALIDATE_BOOLEAN);
        // A PC that is already under repair keeps its original "since" time.
        $statement = $pdo->prepare(
            'INSERT INTO workstations (pc_number, under_repair, repair_since) VALUES (:pc, :repair, :since)
             ON DUPLICATE KEY UPDATE
               repair_since = IF(VALUES(under_repair) = 1, IF(under_repair = 1, repair_since, VALUES(repair_since)), NULL),
               under_repair = VALUES(under_repair)'
        );
        $since = $underRepair ? gmdate('Y-m-d H:i:s') : null;
        $pdo->beginTransaction();
        for ($pc = $firstPc; $pc <= $lastPc; $pc++) {
            $statement->execute([':pc' => $pc, ':repair' => $underRepair ? 1 : 0, ':since' => $since]);
        }
        $pdo->commit();
        $statement = $pdo->prepare('SELECT * FROM workstations WHERE pc_number BETWEEN :first AND :last ORDER BY pc_number');
        $statement->execute([':first' => $firstPc, ':last' => $lastPc]);
        $rows = array_map('workstation_payload', $statement->fetchAll());
        respond(['ok' => true, 'workstation' => $rows[0], 'workstations' => $rows]);
    }

    if ($action === 'simulate_collision') {
        // Dashboard test: act as if this PC's button was pressed while another request was being
        // processed, so its red LED lights up and the student has to wait before pressing again.
        $collisionPc = filter_var($input['pcNumber'] ?? null, FILTER_VALIDATE_INT);
        if ($collisionPc === false || $collisionPc < 1 || $collisionPc > 125) {
            respond(['ok' => false, 'error' => 'A PC number from 1 to 125 is required.'], 422);
        }
        if (!pc_is_online($pdo, $collisionPc)) {
            respond(['ok' => false, 'error' => 'This PC is offline.'], 423);
        }
        record_signal($pdo, $collisionPc, 'busy');
        $statement = $pdo->prepare('SELECT * FROM workstations WHERE pc_number = :pc');
        $statement->execute([':pc' => $collisionPc]);
        respond(['ok' => true, 'retryAfter' => DEVICE_RETRY_AFTER, 'workstation' => workstation_payload($statement->fetch())]);
    }

    if (!in_array($action, ['acknowledge', 'resolve', 'mark_unresolved', 'save_fix_notes', 'mark_fixed'], true)) {
        respond(['ok' => false, 'error' => 'Unknown action.'], 400);
    }
    $id = (string) ($input['id'] ?? '');
    $now = gmdate('Y-m-d H:i:s');
    $params = [':updated_at' => $now, ':id' => $id];
    if ($action === 'acknowledge') {
        $statement = $pdo->prepare(
            "UPDATE requests SET status = 'acknowledged', acknowledged_at = :updated_at WHERE id = :id AND status = 'open'"
        );
    } elseif ($action === 'mark_unresolved') {
        // "Needs fix": the issue cannot be solved today, so it leaves the live queue for the Pending fix list.
        $statement = $pdo->prepare(
            "UPDATE requests SET status = 'pending_fix', pending_reason = 'manual', pending_since = :updated_at, fix_notes = :notes
              WHERE id = :id AND status IN ('open', 'acknowledged')"
        );
        $params[':notes'] = clean_notes($input['notes'] ?? null);
    } elseif ($action === 'save_fix_notes') {
        $statement = $pdo->prepare("UPDATE requests SET fix_notes = :notes WHERE id = :id AND status = 'pending_fix'");
        $params = [':id' => $id, ':notes' => clean_notes($input['notes'] ?? null)];
    } elseif ($action === 'mark_fixed') {
        // Fixed: the request is resolved (completion time goes to the Activity log), notes are kept,
        // and the PC's "Under repair" flag is cleared when no other pending fix remains for it.
        $statement = $pdo->prepare(
            "UPDATE requests SET status = 'resolved', resolved_at = :updated_at, fix_notes = COALESCE(:notes, fix_notes)
              WHERE id = :id AND status = 'pending_fix'"
        );
        $params[':notes'] = clean_notes($input['notes'] ?? null);
    } else {
        $statement = $pdo->prepare(
            "UPDATE requests SET status = 'resolved', resolved_at = :updated_at WHERE id = :id AND status <> 'resolved'"
        );
    }
    $statement->execute($params);
    if ($action === 'mark_fixed' && $statement->rowCount() === 1) {
        $pdo->prepare(
            "UPDATE workstations w
                JOIN requests r ON r.id = :id AND r.pc_number = w.pc_number
                 SET w.under_repair = 0, w.repair_since = NULL
               WHERE NOT EXISTS (SELECT 1 FROM requests p WHERE p.pc_number = w.pc_number AND p.status = 'pending_fix')"
        )->execute([':id' => $id]);
    }
    $statement = $pdo->prepare('SELECT * FROM requests WHERE id = :id LIMIT 1');
    $statement->execute([':id' => $id]);
    $row = $statement->fetch();
    if (!$row) {
        respond(['ok' => false, 'error' => 'Request not found.'], 404);
    }
    respond(['ok' => true, 'request' => request_payload($row)]);
} catch (PDOException $exception) {
    error_log('ClickAssist request API database error: ' . $exception->getMessage());
    if ($deviceComputerId !== '') {
        respond_device(false, 'Unable to save help request', $deviceComputerId, 503);
    }
    respond(['ok' => false, 'error' => 'Database unavailable. Check MySQL and the database setup.'], 503);
}
