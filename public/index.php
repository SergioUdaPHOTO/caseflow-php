<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$flow = new Flow($db);

if ($path === '/logout') {
    if ($token) $db->exec('DELETE FROM sessions WHERE token = ?', [$token]);
    setcookie('cf', '', time() - 3600, '/');
    header('Location: /');
    exit;
}

$user = $token ? $flow->session($token) : null;
if ($user) $flow->maintain();

if ($path === '/' && $method === 'POST') {
    $result = $flow->login((string) ($_POST['location_id'] ?? ''), (string) ($_POST['user_id'] ?? ''), (string) ($_POST['password'] ?? ''));
    if ($result['ok']) {
        setcookie('cf', $result['token'], ['path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        header('Location: /app');
        exit;
    }
    $error = $result['error'];
}

if (str_starts_with($path, '/app') && !$user) {
    header('Location: /?closed=1');
    exit;
}

$closeRow = $db->one("SELECT value FROM settings WHERE key_name = 'shop_close'");
$closeAt = is_array($closeRow) ? (string) ($closeRow['value'] ?? '19:05') : '19:05';
if ($user && Rules::shopClosed($user['role'], null, $closeAt)) {
    header('Location: /logout');
    exit;
}

if ($path === '/app/cases' && $method === 'POST' && $user) {
    $result = $flow->createCase($user, $_POST, $_FILES['overname'] ?? null);
    if ($result['ok']) { header('Location: /app/cases/' . $result['id']); exit; }
    $error = $result['error'];
    $path = '/app/new';
}

if (preg_match('#^/app/cases/([a-f0-9]+)$#', $path, $m) && $method === 'POST' && $user) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'resolve') $result = $flow->resolve($user, $m[1], $_POST);
    elseif ($action === 'close') $result = $flow->close($user, $m[1], (string) ($_POST['reason'] ?? ''));
    elseif ($action === 'link') $result = $flow->linkService($user, $m[1], (string) ($_POST['service_case'] ?? ''));
    elseif ($action === 'delete') {
        $result = $flow->deleteCase($user, $m[1], (string) ($_POST['reason'] ?? ''));
        if ($result['ok']) { header('Location: /app/search?removed=' . rawurlencode($result['message'])); exit; }
    } else $result = $flow->contact($user, $m[1], $action, (string) ($_POST['comment'] ?? ''), isset($_POST['close']), (string) ($_POST['reason'] ?? ''));
    if (!$result['ok']) $error = $result['error'];
    header('Location: /app/cases/' . $m[1] . (isset($error) ? '?error=' . rawurlencode($error) : ''));
    exit;
}

if ($path === '/app/admin' && $method === 'POST' && $user) {
    $action = (string) ($_POST['do'] ?? '');
    if ($action === 'user') $result = $flow->saveUser($user, $_POST);
    elseif ($action === 'status') $result = $flow->setUserStatus($user, (string) $_POST['id'], (string) $_POST['status']);
    elseif ($action === 'password') $result = $flow->revealPassword($user, (string) $_POST['id']);
    elseif ($action === 'location') $result = $flow->saveNamed('locations', (string) ($_POST['name'] ?? ''));
    elseif ($action === 'category') $result = $flow->saveNamed('categories', (string) ($_POST['name'] ?? ''));
    elseif ($action === 'reason') $result = $flow->saveNamed('reasons', (string) ($_POST['name'] ?? ''));
    elseif ($action === 'department' && in_array($user['role'], ['admin', 'superuser'], true)) {
        $name = trim((string) ($_POST['name'] ?? ''));
        if (strlen($name) < 2) $result = ['ok' => false, 'error' => 'Enter a department.'];
        elseif ($db->one('SELECT id FROM departments WHERE lower(name) = lower(?)', [$name])) $result = ['ok' => false, 'error' => 'This department already exists.'];
        else { $db->exec('INSERT INTO departments (id, name, sort_order) VALUES (?, ?, ?)', [bin2hex(random_bytes(6)), $name, time()]); $result = ['ok' => true]; }
    } elseif ($action === 'website' && in_array($user['role'], ['admin', 'superuser'], true)) {
        $url = trim((string) ($_POST['url'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $result = str_starts_with($url, 'https://') && $name !== ''
            ? (function () use ($db, $name, $url) { $db->exec('INSERT INTO websites (id, name, url, sort_order) VALUES (?, ?, ?, ?)', [bin2hex(random_bytes(6)), $name, $url, time()]); return ['ok' => true]; })()
            : ['ok' => false, 'error' => 'Use an https address.'];
    } elseif ($action === 'hours' && in_array($user['role'], ['admin', 'superuser'], true)) {
        foreach (['tbo_hours', 'hours_48', 'hours_72'] as $key) {
            $value = (int) ($_POST[$key] ?? 0);
            if ($value >= 1 && $value <= 240) $db->exec('UPDATE settings SET value = ? WHERE key_name = ?', [(string) $value, $key]);
        }
        $close = trim((string) ($_POST['shop_close'] ?? ''));
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $close)) {
            $db->exec('UPDATE settings SET value = ? WHERE key_name = ?', [$close, 'shop_close']);
        }
        $result = ['ok' => true];
    } else $result = ['ok' => false, 'error' => 'Not saved.'];
    if (($action ?? '') === 'password' && !empty($result['ok'])) {
        header('Content-Type: application/json');
        echo json_encode(['password' => $result['password']]);
        exit;
    }
    header('Location: /app/admin?tab=' . rawurlencode((string) ($_POST['tab'] ?? 'users')) . (empty($result['ok']) ? '&error=' . rawurlencode($result['error'] ?? 'Not saved.') : ''));
    exit;
}

if ($path === '/app/password' && $method === 'POST' && $user) {
    $result = $flow->changePassword($user, (string) ($_POST['current'] ?? ''), (string) ($_POST['next'] ?? ''));
    header('Location: /app?notice=' . rawurlencode($result['ok'] ? 'Password changed.' : $result['error']));
    exit;
}

$closed = isset($_GET['closed']);
$title = 'CASEFLOW';
ob_start();
if ($path === '/') {
    $locations = $db->all('SELECT * FROM locations WHERE active = 1 ORDER BY is_hq DESC, name');
    $users = $db->all("SELECT id, display_name, first_name, last_name FROM users WHERE status = 'active' ORDER BY first_name, last_name");
    require dirname(__DIR__) . '/src/pages/login.php';
} elseif ($path === '/app') {
    $counts = $flow->counts($user);
    require dirname(__DIR__) . '/src/pages/dashboard.php';
} elseif (in_array($path, ['/app/work', '/app/urgent', '/app/closed', '/app/all'], true)) {
    if ($user['role'] === 'manager' && $path !== '/app/all') { header('Location: /app'); exit; }
    $basket = substr($path, 5);
    $rows = $flow->basket($user, $basket);
    $heading = ['work' => 'My Work', 'urgent' => 'My Urgent Work', 'closed' => 'Closed Cases', 'all' => 'All Service Cases'][$basket];
    require dirname(__DIR__) . '/src/pages/list.php';
} elseif ($path === '/app/new') {
    $categories = $db->all('SELECT * FROM categories WHERE active = 1 ORDER BY name');
    $reasons = $db->all('SELECT * FROM reasons WHERE active = 1 ORDER BY name');
    $departments = $db->all('SELECT * FROM departments WHERE active = 1 ORDER BY sort_order, name');
    require dirname(__DIR__) . '/src/pages/new.php';
} elseif (preg_match('#^/app/cases/([a-f0-9]+)$#', $path, $m)) {
    $item = $flow->visible($user, $m[1]);
    if (!$item) { http_response_code(404); echo 'Service Case not found.'; }
    else {
        $logs = $db->all('SELECT * FROM contact_logs WHERE case_id = ? ORDER BY created_at', [$item['id']]);
        $events = $db->all('SELECT * FROM case_events WHERE case_id = ? ORDER BY created_at', [$item['id']]);
        $error = $_GET['error'] ?? ($error ?? null);
        require dirname(__DIR__) . '/src/pages/case.php';
    }
} elseif ($path === '/app/search') {
    $q = trim((string) ($_GET['q'] ?? ''));
    $rows = strlen($q) >= 2 ? $flow->search($user, $q) : [];
    $removed = (string) ($_GET['removed'] ?? '');
    require dirname(__DIR__) . '/src/pages/search.php';
} elseif ($path === '/app/reports' && in_array($user['role'], ['manager', 'admin', 'superuser'], true)) {
    $filters = [
        'user_id' => (string) ($_GET['user_id'] ?? ''),
        'location_id' => (string) ($_GET['location_id'] ?? ''),
        'route' => (string) ($_GET['route'] ?? ''),
        'phase' => (string) ($_GET['phase'] ?? ''),
        'category_id' => (string) ($_GET['category_id'] ?? ''),
        'reason_id' => (string) ($_GET['reason_id'] ?? ''),
        'from' => (string) ($_GET['from'] ?? ''),
        'to' => (string) ($_GET['to'] ?? ''),
        'outcome' => (string) ($_GET['outcome'] ?? ''),
    ];
    $rows = isset($_GET['load']) ? $flow->report($filters) : [];
    $locations = $db->all('SELECT * FROM locations ORDER BY name');
    $people = $db->all("SELECT id, display_name FROM users WHERE status = 'active' ORDER BY first_name");
    $categories = $db->all('SELECT * FROM categories WHERE active = 1 ORDER BY name');
    $reasons = $db->all('SELECT * FROM reasons WHERE active = 1 ORDER BY name');
    require dirname(__DIR__) . '/src/pages/reports.php';
} elseif ($path === '/app/audit' && in_array($user['role'], ['manager', 'admin', 'superuser'], true)) {
    $rows = $db->all('SELECT * FROM audit_log ORDER BY created_at DESC LIMIT 200');
    require dirname(__DIR__) . '/src/pages/audit.php';
} elseif ($path === '/app/admin' && in_array($user['role'], ['manager', 'admin', 'superuser'], true)) {
    $tab = (string) ($_GET['tab'] ?? 'users');
    $people = $db->all("SELECT u.*, l.name AS location_name FROM users u JOIN locations l ON l.id = u.location_id WHERE u.status <> 'removed' ORDER BY u.first_name");
    $locations = $db->all('SELECT * FROM locations ORDER BY is_hq DESC, name');
    $categories = $db->all('SELECT * FROM categories ORDER BY name');
    $reasons = $db->all('SELECT * FROM reasons ORDER BY name');
    $departments = $db->all('SELECT * FROM departments ORDER BY sort_order, name');
    $websites = $db->all('SELECT * FROM websites ORDER BY sort_order, name');
    $hours = [
        'tbo_hours' => $db->one("SELECT value FROM settings WHERE key_name = 'tbo_hours'")['value'] ?? '48',
        'hours_48' => $db->one("SELECT value FROM settings WHERE key_name = 'hours_48'")['value'] ?? '48',
        'hours_72' => $db->one("SELECT value FROM settings WHERE key_name = 'hours_72'")['value'] ?? '72',
        'shop_close' => $db->one("SELECT value FROM settings WHERE key_name = 'shop_close'")['value'] ?? '19:05',
    ];
    $error = $_GET['error'] ?? null;
    require dirname(__DIR__) . '/src/pages/admin.php';
} else {
    http_response_code(404);
    echo 'Page not found.';
}
$body = ob_get_clean();
$sites = $user ? $db->all('SELECT url FROM websites WHERE active = 1 ORDER BY sort_order, name') : [];
require dirname(__DIR__) . '/src/pages/layout.php';
