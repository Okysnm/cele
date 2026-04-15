<?php
require_once __DIR__ . '/../config.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);
$id = $_GET['id'] ?? null;
$search = $_GET['search'] ?? null;
$codigo = $_GET['codigo'] ?? null;

$data = getDataFile('productos.json');

if (!$data || !isset($data['productos'])) {
    $data = ['productos' => [], 'proximoid' => 1];
}

switch ($method) {
    case 'GET':
        $productos = $data['productos'];
        
        if ($id) {
            foreach ($productos as $p) {
                if ($p['id'] == $id) {
                    response($p);
                }
            }
            response(['error' => 'Producto no encontrado'], 404);
        }
        
        if ($codigo) {
            foreach ($productos as $p) {
                if ($p['codigo'] == $codigo) {
                    response($p);
                }
            }
            response(['error' => 'Producto no encontrado'], 404);
        }
        
        if ($search) {
            $search = strtolower($search);
            $resultados = array_filter($productos, function($p) use ($search) {
                return strpos(strtolower($p['nombre']), $search) !== false 
                    || strpos(strtolower($p['codigo'] ?? ''), $search) !== false;
            });
            response(array_values($resultados));
        }
        
        response($productos);
        break;
        
    case 'POST':
        $nombre = $input['nombre'] ?? null;
        $precio = $input['precio'] ?? 0;
        
        if (!$nombre || !$precio) {
            response(['error' => 'Nombre y precio requeridos'], 400);
        }
        
        $nuevo = [
            'id' => $data['proximoid'] ?? 1,
            'codigo' => $input['codigo'] ?? (string)(1000000000000 + $data['proximoid']),
            'nombre' => $nombre,
            'precio' => (float)$precio,
            'stock' => (int)($input['stock'] ?? 0),
            'stockminimo' => (int)($input['stockminimo'] ?? 5),
            'vencimiento' => $input['vencimiento'] ?? null,
            'categoria' => $input['categoria'] ?? 'general',
            'created_at' => getToday()
        ];
        
        $data['productos'][] = $nuevo;
        $data['proximoid'] = ($data['proximoid'] ?? 1) + 1;
        
        saveDataFile('productos.json', $data);
        response($nuevo, 201);
        break;
        
    case 'PUT':
        if (!$id) {
            response(['error' => 'ID requerido'], 400);
        }
        
        foreach ($data['productos'] as &$p) {
            if ($p['id'] == $id) {
                if (isset($input['nombre'])) $p['nombre'] = $input['nombre'];
                if (isset($input['precio'])) $p['precio'] = (float)$input['precio'];
                if (isset($input['stock'])) $p['stock'] = (int)$input['stock'];
                if (isset($input['stockminimo'])) $p['stockminimo'] = (int)$input['stockminimo'];
                if (isset($input['vencimiento'])) $p['vencimiento'] = $input['vencimiento'];
                if (isset($input['codigo'])) $p['codigo'] = $input['codigo'];
                if (isset($input['categoria'])) $p['categoria'] = $input['categoria'];
                
                saveDataFile('productos.json', $data);
                response($p);
            }
        }
        response(['error' => 'Producto no encontrado'], 404);
        break;
        
    case 'DELETE':
        if (!$id) {
            response(['error' => 'ID requerido'], 400);
        }
        
        foreach ($data['productos'] as $i => $p) {
            if ($p['id'] == $id) {
                unset($data['productos'][$i]);
                $data['productos'] = array_values($data['productos']);
                saveDataFile('productos.json', $data);
                response(['success' => true]);
            }
        }
        response(['error' => 'Producto no encontrado'], 404);
        break;
        
    default:
        response(['error' => 'Método no permitido'], 405);
}