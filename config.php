<?php

define('ADMIN_PASSWORD', 'admin123');
define('DATA_DIR', __DIR__ . '/data');
define('VENTAS_DIR', DATA_DIR . '/ventas');
define('CAJA_DIR', DATA_DIR . '/caja');

function response($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit;
}

function getDataFile($filename) {
    $path = DATA_DIR . '/' . $filename;
    if (!file_exists($path)) {
        return null;
    }
    $content = file_get_contents($path);
    return json_decode($content, true) ?: [];
}

function saveDataFile($filename, $data) {
    $path = DATA_DIR . '/' . $filename;
    return file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT));
}

function getVentaFile($fecha) {
    $path = VENTAS_DIR . '/' . $fecha . '.json';
    if (!file_exists($path)) {
        return [
            'fecha' => $fecha,
            'ventas' => [],
            'resumen' => [
                'efectivo' => 0,
                'tarjeta' => 0,
                'transferencia' => 0,
                'anotado' => 0,
                'anotadopagado' => 0,
                'total' => 0
            ]
        ];
    }
    $content = file_get_contents($path);
    return json_decode($content, true) ?: [];
}

function saveVentaFile($fecha, $data) {
    $path = VENTAS_DIR . '/' . $fecha . '.json';
    return file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT));
}

function getCajaFile($fecha) {
    $path = CAJA_DIR . '/' . $fecha . '.json';
    if (!file_exists($path)) {
        return [
            'fecha' => $fecha,
            'apertura' => 0,
            'cierre' => 0,
            'movimientos' => []
        ];
    }
    $content = file_get_contents($path);
    return json_decode($content, true) ?: [];
}

function saveCajaFile($fecha, $data) {
    $path = CAJA_DIR . '/' . $fecha . '.json';
    return file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT));
}

function getToday() {
    return date('Y-m-d');
}

function getHora() {
    return date('H:i:s');
}

function generateId($prefix = 'V') {
    return $prefix . date('YmdHis') . rand(100, 999);
}