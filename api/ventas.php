<?php
error_reporting(0);
ini_set('display_errors', 0);

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);
$fecha = date('Y-m-d');

header('Content-Type: application/json');

if ($method === 'GET') {
    $file = __DIR__ . '/../data/ventas/' . $fecha . '.json';
    if (file_exists($file)) {
        echo file_get_contents($file);
    } else {
        echo json_encode(['fecha' => $fecha, 'ventas' => [], 'resumen' => ['total' => 0]]);
    }
    exit;
}

if ($method === 'POST') {
    if (!$input || !isset($input['items'])) {
        echo json_encode(['error' => 'items required', 'received' => $input]);
        exit;
    }
    
    $items = $input['items'];
    $pagos = $input['pagos'] ?? [];
    $total = 0;
    $itemsSave = [];
    
    // Load products
    $prodFile = __DIR__ . '/../data/productos.json';
    $productos = @json_decode(file_get_contents($prodFile), true) ?: ['productos' => []];
    
    // Update stock
    foreach ($items as $item) {
        $id = intval($item['id']);
        $cant = intval($item['cantidad'] ?? 1);
        $price = floatval($item['precio'] ?? 0);
        
        $total += $price * $cant;
        $itemsSave[] = [
            'productoid' => $id,
            'nombre' => $item['nombre'] ?? 'Product',
            'cantidad' => $cant,
            'precio' => $price,
            'total' => $price * $cant
        ];
        
        foreach ($productos['productos'] as &$p) {
            if (intval($p['id']) === $id) {
                $p['stock'] = max(0, intval($p['stock']) - $cant);
            }
        }
    }
    
    // Save products
    file_put_contents($prodFile, json_encode($productos, JSON_PRETTY_PRINT));
    
    // Load/Create daily sales file
    $salesFile = __DIR__ . '/../data/ventas/' . $fecha . '.json';
    if (file_exists($salesFile)) {
        $ventas = json_decode(file_get_contents($salesFile), true);
    } else {
        $ventas = ['fecha' => $fecha, 'ventas' => [], 'resumen' => ['total' => 0, 'efectivo' => 0, 'tarjeta' => 0, 'transferencia' => 0]];
    }
    
    // Calculate payments
    $efectivo = 0; $tarjeta = 0; $transfer = 0; $anotado = 0; $anotadoPagado = 0; $clienteId = null;
    foreach ($pagos as $p) {
        $m = floatval($p['monto'] ?? 0);
        if ($p['forma'] === 'efectivo') $efectivo += $m;
        elseif ($p['forma'] === 'tarjeta') $tarjeta += $m;
        elseif ($p['forma'] === 'transferencia') $transfer += $m;
        elseif ($p['forma'] === 'anotado') {
            $anotado += $m;
            $clienteId = $p['cliente'] ?? null;
        }
        elseif ($p['forma'] === 'anotadopagado') {
            $anotadoPagado += $m;
        }
    }
    
    // Update client debt if anotado
    if ($clienteId && $anotado > 0) {
        $clientesFile = __DIR__ . '/../data/clientes.json';
        $clientesData = @json_decode(file_get_contents($clientesFile), true) ?: ['clientes' => []];
        $clienteNombre = 'Cliente';
        foreach ($clientesData['clientes'] as &$c) {
            if ($c['id'] == $clienteId) {
                $c['deudaactual'] = ($c['deudaactual'] ?? 0) + $anotado;
                $clienteNombre = $c['nombre'];
                $c['historial'][] = [
                    'fecha' => $fecha,
                    'tipo' => 'cargo',
                    'monto' => $anotado,
                    'venta' => 'V' . date('YmdHis')
                ];
                break;
            }
        }
        file_put_contents($clientesFile, json_encode($clientesData, JSON_PRETTY_PRINT));
        
        // Also save to data/deudas/{cliente_id}.json
        $deudasDir = __DIR__ . '/../data/deudas';
        $deudaFile = $deudasDir . '/' . $clienteId . '.json';
        $deudaData = @json_decode(file_get_contents($deudaFile), true);
        
        if (!$deudaData) {
            $deudaData = [
                'cliente' => ['id' => intval($clienteId), 'nombre' => $clienteNombre],
                'ventas' => [],
                'total' => 0,
                'pendiente' => 0,
                'pagado' => 0
            ];
        }
        
        $ventaId = 'V' . date('YmdHis') . rand(100,999);
        $deudaData['ventas'][] = [
            'ventaid' => $ventaId,
            'fecha' => $fecha,
            'hora' => date('H:i:s'),
            'total' => $anotado,
            'pagado' => false,
            'items' => $itemsSave,
            'fecha_pago' => null
        ];
        
        $deudaData['total'] += $anotado;
        $deudaData['pendiente'] = array_sum(array_map(function($v) { return $v['pagado'] ? 0 : $v['total']; }, $deudaData['ventas']));
        $deudaData['pagado'] = array_sum(array_map(function($v) { return $v['pagado'] ? $v['total'] : 0; }, $deudaData['ventas']));
        
        file_put_contents($deudaFile, json_encode($deudaData, JSON_PRETTY_PRINT));
    }
    
    // Generate sale ID once
    $ventaId = 'V' . date('YmdHis') . rand(100,999);
    
    $venta = [
        'id' => $ventaId,
        'fecha' => $fecha,
        'hora' => date('H:i:s'),
        'items' => $itemsSave,
        'pagos' => $pagos,
        'total' => $total,
        'estado' => 'completa',
        'efectivo' => $efectivo,
        'tarjeta' => $tarjeta,
        'transferencia' => $transfer,
        'anotado' => $anotado,
        'anotadopagado' => $anotadoPagado,
        'cliente' => $clienteId
    ];
    
    // Initialize resumen if needed
    if (!isset($ventas['resumen'])) {
        $ventas['resumen'] = ['total' => 0, 'efectivo' => 0, 'tarjeta' => 0, 'transferencia' => 0, 'anotado' => 0, 'anotadopagado' => 0];
    }
    
    $ventas['ventas'][] = $venta;
    $ventas['resumen']['total'] += $total;
    $ventas['resumen']['efectivo'] += $efectivo;
    $ventas['resumen']['tarjeta'] += $tarjeta;
    $ventas['resumen']['transferencia'] += $transfer;
    $ventas['resumen']['anotado'] += $anotado;
    $ventas['resumen']['anotadopagado'] += $anotadoPagado;
    
    file_put_contents($salesFile, json_encode($ventas, JSON_PRETTY_PRINT));
    
    echo json_encode(['success' => true, 'venta' => $venta, 'stock_updated' => true]);
    exit;
}

echo json_encode(['error' => 'Invalid method']);