<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function respond(array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function error(string $message, int $status = 400, ?string $code = null): never {
    respond(['error' => ['message' => $message, 'code' => $code]], $status);
}

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASSWORD,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $e) {
    error('Database unavailable. Import backend/mysql/schema.sql in phpMyAdmin.', 500, 'db_unavailable');
}

function uuid(): string {
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);
    return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
}

$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) $body = [];
$action = $_GET['action'] ?? $body['action'] ?? '';
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$token = str_starts_with($authorization, 'Bearer ') ? substr($authorization, 7) : '';

function currentUser(PDO $pdo, string $token): ?array {
    if ($token === '') return null;
    $stmt = $pdo->prepare(
        'SELECT u.*, s.id session_id FROM sessions s JOIN users u ON u.id = s.user_id
         WHERE s.id = ? AND s.expires_at > NOW()'
    );
    $stmt->execute([$token]);
    $user = $stmt->fetch();
    return $user ?: null;
}

$user = currentUser($pdo, $token);

if ($action === 'signup') {
    $email = strtolower(trim((string)($body['email'] ?? '')));
    $password = (string)($body['password'] ?? '');
    $data = $body['data'] ?? [];
    $username = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($data['username'] ?? explode('@', $email)[0]));
    $displayName = trim((string)($data['display_name'] ?? $username));
    $accountType = ($data['account_type'] ?? 'personal') === 'business' ? 'business' : 'personal';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) error('Enter a valid email address');
    if (strlen($password) < 6) error('Password must be at least 6 characters');
    if (!preg_match('/^[a-zA-Z0-9_]{3,24}$/', $username)) error('Username must be 3-24 letters, numbers or underscores');
    $id = uuid();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO users (id,email,password_hash,email_verified_at) VALUES (?,?,?,NOW())');
        $stmt->execute([$id, $email, password_hash($password, PASSWORD_DEFAULT)]);
        $stmt = $pdo->prepare('INSERT INTO profiles (id,username,display_name,account_type) VALUES (?,?,?,?)');
        $stmt->execute([$id, $username, $displayName, $accountType]);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ((int)($e->errorInfo[1] ?? 0) === 1062) error('Email or username is already in use', 409, 'duplicate');
        error('Could not create account', 500, 'signup_failed');
    }
    $sessionToken = bin2hex(random_bytes(32));
    $stmt = $pdo->prepare('INSERT INTO sessions (id,user_id,expires_at) VALUES (?,?,DATE_ADD(NOW(), INTERVAL ? DAY))');
    $stmt->execute([$sessionToken, $id, SESSION_DAYS]);
    $profile = $pdo->prepare('SELECT * FROM profiles WHERE id=?');
    $profile->execute([$id]);
    respond(['data' => ['session' => ['access_token' => $sessionToken, 'user' => ['id' => $id, 'email' => $email]], 'user' => ['id' => $id, 'email' => $email]], 'profile' => $profile->fetch()]);
}

if ($action === 'login') {
    $email = strtolower(trim((string)($body['email'] ?? '')));
    $password = (string)($body['password'] ?? '');
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email=?');
    $stmt->execute([$email]);
    $found = $stmt->fetch();
    if (!$found || !password_verify($password, $found['password_hash'])) error('Invalid email or password', 401, 'invalid_credentials');
    $sessionToken = bin2hex(random_bytes(32));
    $stmt = $pdo->prepare('INSERT INTO sessions (id,user_id,expires_at) VALUES (?,?,DATE_ADD(NOW(), INTERVAL ? DAY))');
    $stmt->execute([$sessionToken, $found['id'], SESSION_DAYS]);
    respond(['data' => ['session' => ['access_token' => $sessionToken, 'user' => ['id' => $found['id'], 'email' => $found['email']]], 'user' => ['id' => $found['id'], 'email' => $found['email']]]]);
}

if ($action === 'logout') {
    if ($token !== '') {
        $stmt = $pdo->prepare('DELETE FROM sessions WHERE id=?');
        $stmt->execute([$token]);
    }
    respond(['data' => null]);
}

if ($action === 'me') {
    if (!$user) respond(['data' => ['session' => null]]);
    respond(['data' => ['session' => ['access_token' => $token, 'user' => ['id' => $user['id'], 'email' => $user['email']]]]]);
}

if ($action === 'password') {
    if (!$user) error('Unauthorized', 401, 'unauthorized');
    $password = (string)($body['password'] ?? '');
    if (strlen($password) < 6) error('Password must be at least 6 characters');
    $stmt = $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?');
    $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    respond(['data' => ['user' => ['id' => $user['id'], 'email' => $user['email']]]]);
}

if ($action === 'resend') {
    respond(['data' => null]);
}

if ($action === 'reset') {
    respond(['data' => null]);
}

$table = $_GET['table'] ?? $body['table'] ?? '';
$method = strtoupper($_SERVER['REQUEST_METHOD']);
$operation = $body['operation'] ?? (in_array($method, ['POST','PATCH','DELETE']) ? strtolower($method === 'PATCH' ? 'update' : ($method === 'DELETE' ? 'delete' : 'insert')) : 'select');

$tables = ['profiles','public_profiles','connections','content','comments','likes','saves','story_views','bookings','notifications','messages'];
if ($table === 'public_profiles') $table = 'profiles';
if (!in_array($table, $tables, true)) error('Unknown table', 404, 'unknown_table');

function publicProfile(PDO $pdo, ?string $id): ?array {
    if (!$id) return null;
    $stmt = $pdo->prepare('SELECT id,username,display_name,avatar_url,bio,account_type,business_category,website,location,is_private,created_at FROM profiles WHERE id=?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function enrichRow(PDO $pdo, string $table, array $row): array {
    if ($table === 'profiles') {
        unset($row['contact_email'], $row['phone']);
    }
    if ($table === 'content') {
        $row['author'] = publicProfile($pdo, $row['author_id'] ?? null);
        $stmt = $pdo->prepare('SELECT COUNT(*) count FROM likes WHERE content_id=?');
        $stmt->execute([$row['id']]); $row['likes'] = [['count' => (int)$stmt->fetch()['count']]];
        $stmt = $pdo->prepare('SELECT COUNT(*) count FROM comments WHERE content_id=?');
        $stmt->execute([$row['id']]); $row['comments'] = [['count' => (int)$stmt->fetch()['count']]];
    }
    if ($table === 'comments') $row['author'] = publicProfile($pdo, $row['author_id'] ?? null);
    if ($table === 'messages') {
        $row['sender'] = publicProfile($pdo, $row['sender_id'] ?? null);
        $row['recipient'] = publicProfile($pdo, $row['recipient_id'] ?? null);
    }
    if ($table === 'notifications') $row['actor'] = publicProfile($pdo, $row['actor_id'] ?? null);
    if ($table === 'connections') {
        $row['requester'] = publicProfile($pdo, $row['requester_id'] ?? null);
        $row['addressee'] = publicProfile($pdo, $row['addressee_id'] ?? null);
    }
    if ($table === 'likes' || $table === 'bookings' || $table === 'bookings') {
        if (isset($row['content_id'])) {
            $stmt = $pdo->prepare('SELECT id,title,type,created_at,media_url,cover_url FROM content WHERE id=?');
            $stmt->execute([$row['content_id']]);
            $row['content'] = $stmt->fetch() ?: null;
        }
    }
    return $row;
}

if ($operation === 'select') {
    $filters = $body['filters'] ?? [];
    $or = $body['or'] ?? null;
    $order = $body['order'] ?? null;
    $limit = isset($body['limit']) ? max(0, min(500, (int)$body['limit'])) : null;
    $head = (bool)($body['head'] ?? false);
    $columns = ['id','username','display_name','avatar_url','bio','account_type','business_category','website','location','is_private','created_at','contact_email','phone',
        'requester_id','addressee_id','status','author_id','type','title','description','body','media_url','media_kind','cover_url','category','starts_at','online_link','price','quantity','registration_deadline','expires_at','music_title','music_artist','audience','alt_text','tagged','hide_likes','comments_off','filter','aspect','content_id','user_id','body','read_at','actor_id','kind','read','reference','payment_status','sender_id','recipient_id'];
    $selectColumns = $body['projection'] ?? '*';
    $sql = 'SELECT ' . ($head ? 'COUNT(*)' : '*') . ' FROM ' . $table;
    $params = [];
    $clauses = [];
    foreach ($filters as $filter) {
        $column = (string)($filter['column'] ?? '');
        if (!in_array($column, $columns, true)) continue;
        $op = (string)($filter['op'] ?? 'eq');
        $value = $filter['value'] ?? null;
        if ($op === 'in') {
            $values = is_array($value) ? $value : [];
            if (!$values) continue;
            $placeholders = implode(',', array_fill(0, count($values), '?'));
            $clauses[] = "`$column` IN ($placeholders)";
            array_push($params, ...$values);
        } elseif ($op === 'gte') {
            $clauses[] = "`$column` >= ?";
            $params[] = $value;
        } elseif ($op === 'ilike') {
            $clauses[] = "`$column` LIKE ?";
            $params[] = '%' . str_replace(['%','_'], ['\\%','\\_'], trim((string)$value, '%')) . '%';
        } else {
            $clauses[] = "`$column` = ?";
            $params[] = $value;
        }
    }
    if (is_string($or) && $table === 'connections') {
        $userId = $body['orUserId'] ?? null;
        if ($userId) $clauses[] = '(requester_id = ? OR addressee_id = ?)';
        if ($userId) array_push($params, $userId, $userId);
    }
    if ($clauses) $sql .= ' WHERE ' . implode(' AND ', $clauses);
    if (!$head && is_array($order) && isset($order['column']) && in_array((string)$order['column'], $columns, true)) {
        $direction = ($order['ascending'] ?? false) ? 'ASC' : 'DESC';
        $sql .= ' ORDER BY `' . $order['column'] . '` ' . $direction;
    }
    if ($limit !== null) $sql .= ' LIMIT ' . $limit;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    if ($head) {
        $count = (int)$stmt->fetchColumn();
        respond(['data' => null, 'count' => $count]);
    }
    $rows = $stmt->fetchAll();
    $sourceTable = $table;
    foreach ($rows as &$row) $row = enrichRow($pdo, $sourceTable, $row);
    unset($row);
    respond(['data' => $rows]);
}

$payload = $body['values'] ?? $body;
unset($payload['action'], $payload['operation'], $payload['table'], $payload['filters'], $payload['order'], $payload['limit'], $payload['head'], $payload['or'], $payload['orUserId'], $payload['projection'], $payload['values']);

if ($operation === 'insert') {
    if (!$user) error('Unauthorized', 401, 'unauthorized');
    $payload['id'] ??= uuid();
    if ($table === 'profiles') error('Profiles are created during signup', 403);
    $allowedOwner = ['connections' => 'requester_id','content' => 'author_id','comments' => 'author_id','likes' => 'user_id','saves' => 'user_id','story_views' => 'user_id','bookings' => 'user_id','messages' => 'sender_id'];
    if (isset($allowedOwner[$table]) && isset($payload[$allowedOwner[$table]]) && $payload[$allowedOwner[$table]] !== $user['id']) {
        error('Forbidden', 403, 'ownership');
    }
    $columns = array_keys($payload);
    foreach ($columns as $column) {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $column)) error('Invalid field');
    }
    $placeholders = implode(',', array_fill(0, count($columns), '?'));
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $columns) . '`) VALUES (' . $placeholders . ')';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_values($payload));
    $stmt = $pdo->prepare('SELECT * FROM `' . $table . '` WHERE id=?');
    $rowId = $payload['id'] ?? null;
    if ($rowId) $stmt->execute([$rowId]); else $stmt = null;
    $row = $stmt ? $stmt->fetch() : null;
    if ($row) $row = enrichRow($pdo, $table, $row);
    respond(['data' => $row ? [$row] : null]);
}

if ($operation === 'update') {
    if (!$user) error('Unauthorized', 401, 'unauthorized');
    $filters = $body['filters'] ?? [];
    $sets = [];
    $params = [];
    foreach ($payload as $column => $value) {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $column)) continue;
        $sets[] = "`$column`=?";
        $params[] = $value;
    }
    $clauses = [];
    foreach ($filters as $filter) {
        $column = (string)($filter['column'] ?? '');
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $column)) continue;
        $clauses[] = "`$column`=?";
        $params[] = $filter['value'] ?? null;
    }
    if (!$sets || !$clauses) error('Invalid update');
    $sql = 'UPDATE `' . $table . '` SET ' . implode(',', $sets) . ' WHERE ' . implode(' AND ', $clauses);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    respond(['data' => null]);
}

if ($operation === 'delete') {
    if (!$user) error('Unauthorized', 401, 'unauthorized');
    $filters = $body['filters'] ?? [];
    $clauses = [];
    $params = [];
    foreach ($filters as $filter) {
        $column = (string)($filter['column'] ?? '');
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $column)) continue;
        $clauses[] = "`$column`=?";
        $params[] = $filter['value'] ?? null;
    }
    if (!$clauses) error('Invalid delete');
    $sql = 'DELETE FROM `' . $table . '` WHERE ' . implode(' AND ', $clauses);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    respond(['data' => null]);
}

error('Unknown operation', 400, 'unknown_operation');
