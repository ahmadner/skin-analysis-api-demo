<?php
/**
 * Skin Analysis REST API (demo).
 * Routes (prefix /api/v1/):
 *   POST auth/register   POST auth/login   POST auth/logout   GET me
 *   POST analyses (multipart: image)   GET analyses   GET analyses/{id}
 */
require_once __DIR__ . '/db.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept-Language');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$db     = skin_db();
$lang   = skin_lang();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$route  = trim((string) ($_GET['route'] ?? ''), '/');
$body   = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')
    ? (json_decode(file_get_contents('php://input') ?: '[]', true) ?: [])
    : $_POST;
header('Content-Language: ' . $lang);

// IP rate limit: 60 requests per minute per address.
$ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'local';
$db->prepare('DELETE FROM api_hits WHERE ts < ?')->execute([time() - 60]);
$hits = $db->prepare('SELECT COUNT(*) FROM api_hits WHERE ip = ?');
$hits->execute([$ip]);
if ((int) $hits->fetchColumn() >= 60) {
    header('Retry-After: 60');
    json_out(['message' => t('throttled', $lang)], 429);
}
$db->prepare('INSERT INTO api_hits (ip, ts) VALUES (?, ?)')->execute([$ip, time()]);

function fail(string $key, string $lang, int $status, array $errors = []): void
{
    json_out(['message' => t($key, $lang)] + ($errors ? ['errors' => $errors] : []), $status);
}

function auth_user(PDO $db, string $lang): array
{
    $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+([a-f0-9]{48})$/i', $hdr, $m)) {
        fail('unauth', $lang, 401);
    }
    $q = $db->prepare('SELECT u.id, u.name, u.email, u.provider, u.created_at, t.id token_id FROM tokens t JOIN users u ON u.id = t.user_id WHERE t.token_hash = ?');
    $q->execute([hash('sha256', strtolower($m[1]))]);
    $u = $q->fetch() ?: fail('unauth', $lang, 401);
    $db->prepare("UPDATE tokens SET last_used_at = datetime('now') WHERE id = ?")->execute([$u['token_id']]);
    return $u;
}

function issue_token(PDO $db, int $userId): string
{
    $plain = bin2hex(random_bytes(24));
    $db->prepare("INSERT INTO tokens (user_id, token_hash, created_at) VALUES (?, ?, datetime('now'))")->execute([$userId, hash('sha256', $plain)]);
    return $plain;
}

$user_out = fn (array $u) => ['id' => (int) $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'provider' => $u['provider'], 'created_at' => $u['created_at']];

switch (true) {
    case $method === 'GET' && $route === '':
        json_out(['name' => 'Skin Analysis API', 'version' => 'v1', 'docs' => './', 'locale' => $lang]);

    case $method === 'POST' && $route === 'auth/register':
        $errors = [];
        $name = trim((string) ($body['name'] ?? ''));
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $pass = (string) ($body['password'] ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 50) $errors['name'][] = 'Name must be 2 to 50 characters.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'][] = 'Email is not valid.';
        if (strlen($pass) < 8) $errors['password'][] = 'Password must be at least 8 characters.';
        if (!$errors) {
            $q = $db->prepare('SELECT 1 FROM users WHERE email = ?');
            $q->execute([$email]);
            if ($q->fetch()) $errors['email'][] = 'Email is already registered.';
        }
        if ($errors) fail('validation', $lang, 422, $errors);
        $db->prepare("INSERT INTO users (name, email, password, created_at) VALUES (?,?,?,datetime('now'))")->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
        $id = (int) $db->lastInsertId();
        json_out(['message' => t('registered', $lang), 'token_type' => 'Bearer', 'token' => issue_token($db, $id), 'user' => ['id' => $id, 'name' => $name, 'email' => $email]], 201);

    case $method === 'POST' && $route === 'auth/login':
        $q = $db->prepare('SELECT * FROM users WHERE email = ?');
        $q->execute([strtolower(trim((string) ($body['email'] ?? '')))]);
        $u = $q->fetch();
        if (!$u || !password_verify((string) ($body['password'] ?? ''), $u['password'])) {
            usleep(300000);
            fail('bad_login', $lang, 401);
        }
        json_out(['message' => t('logged_in', $lang), 'token_type' => 'Bearer', 'token' => issue_token($db, (int) $u['id']), 'user' => $user_out($u)]);

    case $method === 'POST' && $route === 'auth/logout':
        $u = auth_user($db, $lang);
        $db->prepare('DELETE FROM tokens WHERE id = ?')->execute([$u['token_id']]);
        json_out(['message' => t('logged_out', $lang)]);

    case $method === 'GET' && $route === 'me':
        $u = auth_user($db, $lang);
        $c = $db->prepare('SELECT COUNT(*) FROM analyses WHERE user_id = ?');
        $c->execute([$u['id']]);
        json_out(['user' => $user_out($u), 'analyses_count' => (int) $c->fetchColumn()]);

    case $method === 'POST' && $route === 'analyses':
        $u = auth_user($db, $lang);
        $f = $_FILES['image'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 4 * 1024 * 1024) {
            fail('validation', $lang, 422, ['image' => [t('image_required', $lang)]]);
        }
        $res = analyze_image($f['tmp_name']);
        @unlink($f['tmp_name']);
        if (!$res) {
            fail('validation', $lang, 422, ['image' => [t('image_required', $lang)]]);
        }
        $concerns = array_values(array_intersect((array) ($body['concerns'] ?? []), ['acne', 'dryness', 'shine', 'redness', 'dark_spots', 'wrinkles']));
        $db->prepare("INSERT INTO analyses (user_id, skin_type, scores, concerns, image_meta, created_at) VALUES (?,?,?,?,?,datetime('now'))")
           ->execute([$u['id'], $res['type'], json_encode($res['scores']), json_encode($concerns), json_encode($res['meta'])]);
        $row = $db->query('SELECT * FROM analyses WHERE id = ' . (int) $db->lastInsertId())->fetch();
        json_out(['data' => present_analysis($row, $lang)], 201);

    case $method === 'GET' && $route === 'analyses':
        $u = auth_user($db, $lang);
        $q = $db->prepare('SELECT * FROM analyses WHERE user_id = ? ORDER BY id DESC LIMIT 20');
        $q->execute([$u['id']]);
        json_out(['data' => array_map(fn ($r) => present_analysis($r, $lang), $q->fetchAll())]);

    case $method === 'GET' && (bool) preg_match('#^analyses/(\d+)$#', $route, $m):
        $u = auth_user($db, $lang);
        $q = $db->prepare('SELECT * FROM analyses WHERE id = ? AND user_id = ?');
        $q->execute([(int) $m[1], $u['id']]);
        $r = $q->fetch() ?: fail('not_found', $lang, 404);
        json_out(['data' => present_analysis($r, $lang)]);

    default:
        fail('not_found', $lang, 404);
}
