<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type');

function respond(array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$token = str_starts_with($authorization, 'Bearer ') ? substr($authorization, 7) : '';
if ($token === '') respond(['error' => ['message' => 'Unauthorized']], 401);
if (empty($_FILES['file'])) respond(['error' => ['message' => 'No file uploaded']], 400);

$file = $_FILES['file'];
if ($file['error'] !== UPLOAD_ERR_OK) respond(['error' => ['message' => 'Upload failed']], 400);
if ($file['size'] > 50 * 1024 * 1024) respond(['error' => ['message' => 'File is larger than 50MB']], 400);

$safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string)$file['name']));
$parts = explode('.', $safeName);
$ext = strtolower((string)array_pop($parts));
$allowed = ['jpg','jpeg','png','gif','webp','mp4','webm','mov','pdf'];
if (!in_array($ext, $allowed, true)) respond(['error' => ['message' => 'File type not allowed']], 400);

$uploadDir = dirname(__DIR__) . '/uploads';
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) respond(['error' => ['message' => 'Could not create upload directory']], 500);
$requestedName = basename((string)($safeName));
$name = preg_match('/^[0-9a-f-]{36}\.[a-z0-9]+$/i', $requestedName)
    ? $requestedName
    : bin2hex(random_bytes(16)) . '.' . $ext;
$path = $uploadDir . DIRECTORY_SEPARATOR . $name;
if (!move_uploaded_file($file['tmp_name'], $path)) respond(['error' => ['message' => 'Could not save uploaded file']], 500);

$origin = rtrim((string)($_SERVER['HTTP_ORIGIN'] ?? 'http://localhost:8080'), '/');
$url = 'http://localhost/sac-app/backend/uploads/' . rawurlencode($name);
respond(['data' => ['url' => $url]]);
