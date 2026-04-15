<?php
require_once __DIR__ . '/../config.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);
$id = $_GET['id'] ?? null;
$action = $_GET['action'] ?? null;

$data = getDataFile('clientes.json');

if (!$data || !isset($data['clientes'])) {
    $data = ['clientes' => [], 'proximoid' => 1];
}

switch ($method) {
    case 'GET':
        $clientes = $data['clientes'];
        
        if ($id) {
            foreach ($clientes as $c) {
                if ($c['id'] == $id) {
                    response($c);
                }
            }
            response(['error' => 'Cliente no encontrado'], 404);
        }
        
        if ($action == 'condeuda') {
            $condeuda = array_filter($clientes, function($c) {
                return $c['deudaactual'] > 0;
            });
            response(array_values($condeuda));
        }
        
        if ($action == 'todos') {
            response($clientes);
        }
        
        response($clientes);
        break;
        
    case 'POST':
        $nombre = $input['nombre'] ?? null;
        
        if (!$nombre) {
            response(['error' => 'Nombre requerido'], 400);
        }
        
        $nuevo = [
            'id' => $data['proximoid'] ?? 1,
            'nombre' => $nombre,
            'telefono' => $input['telefono'] ?? '',
            'direccion' => $input['direccion'] ?? '',
            'deudaactual' => 0,
            'credito' => (float)($input['credito'] ?? 5000),
            'activo' => true,
            'created_at' => getToday(),
            'historial' => []
        ];
        
        $data['clientes'][] = $nuevo;
        $data['proximoid'] = ($data['proximoid'] ?? 1) + 1;
        
        saveDataFile('clientes.json', $data);
        response($nuevo, 201);
        break;
        
    case 'PUT':
        if (!$id) {
            response(['error' => 'ID requerido'], 400);
        }
        
        foreach ($data['clientes'] as &$c) {
            if ($c['id'] == $id) {
                if (isset($input['nombre'])) $c['nombre'] = $input['nombre'];
                if (isset($input['telefono'])) $c['telefono'] = $input['telefono'];
                if (isset($input['direccion'])) $c['direccion'] = $input['direccion'];
                if (isset($input['credito'])) $c['credito'] = (float)$input['credito'];
                if (isset($input['activo'])) $c['activo'] = (bool)$input['activo'];
                
                saveDataFile('clientes.json', $data);
                response($c);
            }
        }
        response(['error' => 'Cliente no encontrado'], 404);
        break;
        
    case 'DELETE':
        if (!$id) {
            response(['error' => 'ID requerido'], 400);
        }
        
        foreach ($data['clientes'] as $i => $c) {
            if ($c['id'] == $id) {
                unset($data['clientes'][$i]);
                $data['clientes'] = array_values($data['clientes']);
                saveDataFile('clientes.json', $data);
                response(['success' => true]);
            }
        }
        response(['error' => 'Cliente no encontrado'], 404);
        break;
        
    default:
        response(['error' => 'Método no permitido'], 405);
}