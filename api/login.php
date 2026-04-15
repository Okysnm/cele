<?php
require_once __DIR__ . '/../config.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

if ($method !== 'POST') {
    response(['error' => 'Método no permitido'], 405);
}

$password = $input['password'] ?? '';

if ($password === ADMIN_PASSWORD) {
    $token = bin2hex(random_bytes(32));
    response(['success' => true, 'token' => $token]);
} else {
    response(['error' => 'Contraseña incorrecta'], 401);
}