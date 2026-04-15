<?php
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . '/../config.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);
$id = $_GET['id'] ?? null;
$action = $_GET['action'] ?? null;

define('DEUDAS_DIR', DATA_DIR . '/deudas');

function getDeudaFile($clienteId) {
    $path = DEUDAS_DIR . '/' . $clienteId . '.json';
    if (!file_exists($path)) {
        return null;
    }
    $content = file_get_contents($path);
    return json_decode($content, true);
}

function saveDeudaFile($clienteId, $data) {
    $path = DEUDAS_DIR . '/' . $clienteId . '.json';
    return file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT));
}

function getCliente($clienteId) {
    $clientes = getDataFile('clientes.json');
    foreach ($clientes['clientes'] as $c) {
        if ($c['id'] == $clienteId) {
            return $c;
        }
    }
    return null;
}

switch ($method) {
    case 'GET':
        if ($action === 'condeuda') {
            $clientes = getDataFile('clientes.json');
            $condeuda = [];
            foreach ($clientes['clientes'] as $c) {
                if (($c['deudaactual'] ?? 0) > 0) {
                    $deudaFile = getDeudaFile($c['id']);
                    $condeuda[] = [
                        'id' => $c['id'],
                        'nombre' => $c['nombre'],
                        'telefono' => $c['telefono'],
                        'deudaactual' => $c['deudaactual'],
                        'credito' => $c['credito'],
                        'ventas_pendientes' => $deudaFile ? count(array_filter($deudaFile['ventas'], function($v) { return !$v['pagado']; })) : 0
                    ];
                }
            }
            response($condeuda);
            break;
        }
        
        if ($id) {
            $deuda = getDeudaFile($id);
            if (!$deuda) {
                $cliente = getCliente($id);
                if (!$cliente) {
                    response(['error' => 'Cliente no encontrado'], 404);
                }
                $deuda = [
                    'cliente' => ['id' => $cliente['id'], 'nombre' => $cliente['nombre']],
                    'ventas' => [],
                    'total' => 0,
                    'pendiente' => 0,
                    'pagado' => 0
                ];
            }
            response($deuda);
            break;
        }
        
        response(['error' => 'ID requerido'], 400);
        break;
        
    case 'POST':
        if ($action === 'pagar') {
            $clienteId = $input['cliente'] ?? null;
            $ventaId = $input['venta'] ?? null;
            $monto = floatval($input['monto'] ?? 0);
            
            if (!$clienteId || !$ventaId) {
                response(['error' => 'Cliente y venta requeridos'], 400);
            }
            
            $clientesData = getDataFile('clientes.json');
            $deuda = getDeudaFile($clienteId);
            
            if (!$deuda) {
                response(['error' => 'No hay deuda para este cliente'], 404);
            }
            
            $hoy = getToday();
            $pagadoTotal = 0;
            $actualizado = false;
            
            foreach ($deuda['ventas'] as &$v) {
                if ($v['ventaid'] === $ventaId && !$v['pagado']) {
                    $v['pagado'] = true;
                    $v['fecha_pago'] = $hoy;
                    $pagadoTotal = $v['total'];
                    $actualizado = true;
                    break;
                }
            }
            
            if (!$actualizado) {
                response(['error' => 'Venta no encontrada o ya pagada'], 404);
            }
            
            $deuda['pendiente'] = array_sum(array_map(function($v) { return $v['pagado'] ? 0 : $v['total']; }, $deuda['ventas']));
            $deuda['pagado'] = array_sum(array_map(function($v) { return $v['pagado'] ? $v['total'] : 0; }, $deuda['ventas']));
            $deuda['total'] = $deuda['pendiente'] + $deuda['pagado'];
            
            saveDeudaFile($clienteId, $deuda);
            
            foreach ($clientesData['clientes'] as &$c) {
                if ($c['id'] == $clienteId) {
                    $c['deudaactual'] = max(0, $c['deudaactual'] - $pagadoTotal);
                    $c['historial'][] = [
                        'fecha' => $hoy,
                        'tipo' => 'pago',
                        'monto' => $pagadoTotal,
                        'venta' => $ventaId
                    ];
                    break;
                }
            }
            saveDataFile('clientes.json', $clientesData);
            
            response(['success' => true, 'monto_pagado' => $pagadoTotal, 'deuda_restante' => $deuda['pendiente']]);
            break;
        }
        
        if ($action === 'pagartodo') {
            $clienteId = $input['cliente'] ?? null;
            $monto = floatval($input['monto'] ?? 0);
            
            if (!$clienteId) {
                response(['error' => 'Cliente requerido'], 400);
            }
            
            $clientesData = getDataFile('clientes.json');
            $deuda = getDeudaFile($clienteId);
            
            if (!$deuda) {
                response(['error' => 'No hay deuda'], 404);
            }
            
            $hoy = getToday();
            $totalPagado = 0;
            
            foreach ($deuda['ventas'] as &$v) {
                if (!$v['pagado']) {
                    $v['pagado'] = true;
                    $v['fecha_pago'] = $hoy;
                    $totalPagado += $v['total'];
                    
                    foreach ($clientesData['clientes'] as &$c) {
                        if ($c['id'] == $clienteId) {
                            $c['historial'][] = [
                                'fecha' => $hoy,
                                'tipo' => 'pago',
                                'monto' => $v['total'],
                                'venta' => $v['ventaid']
                            ];
                            break;
                        }
                    }
                }
            }
            
            $deuda['pendiente'] = 0;
            $deuda['pagado'] = $deuda['total'];
            
            saveDeudaFile($clienteId, $deuda);
            
            foreach ($clientesData['clientes'] as &$c) {
                if ($c['id'] == $clienteId) {
                    $c['deudaactual'] = 0;
                    break;
                }
            }
            saveDataFile('clientes.json', $clientesData);
            
            response(['success' => true, 'monto_pagado' => $totalPagado]);
            break;
        }
        
        if ($action === 'pagarparcial') {
            $clienteId = $input['cliente'] ?? null;
            $monto = floatval($input['monto'] ?? 0);
            $formaPago = $input['forma'] ?? 'efectivo';
            
            if (!$clienteId || $monto <= 0) {
                response(['error' => 'Cliente y monto requeridos'], 400);
            }
            
            $clientesData = getDataFile('clientes.json');
            $deuda = getDeudaFile($clienteId);
            
            if (!$deuda) {
                response(['error' => 'No hay deuda'], 404);
            }
            
            $hoy = getToday();
            $montoRestante = $monto;
            $totalPagadoEnVentas = 0;
            
            foreach ($deuda['ventas'] as &$v) {
                if ($v['pagado'] || $montoRestante <= 0) continue;
                
                $montoPagado = $v['monto_pagado'] ?? 0;
                $faltaPagar = $v['total'] - $montoPagado;
                
                if ($montoRestante >= $faltaPagar) {
                    $v['pagado'] = true;
                    $v['fecha_pago'] = $hoy;
                    $v['monto_pagado'] = $v['total'];
                    $v['pagos'][] = ['monto' => $faltaPagar, 'forma' => $formaPago, 'fecha' => $hoy];
                    $montoRestante -= $faltaPagar;
                    $totalPagadoEnVentas += $faltaPagar;
                } else {
                    $v['monto_pagado'] = $montoPagado + $montoRestante;
                    $v['pagos'][] = ['monto' => $montoRestante, 'forma' => $formaPago, 'fecha' => $hoy];
                    $totalPagadoEnVentas += $montoRestante;
                    $montoRestante = 0;
                }
            }
            
            $deuda['pendiente'] = array_sum(array_map(function($v) { return $v['pagado'] ? 0 : ($v['total'] - ($v['monto_pagado'] ?? 0)); }, $deuda['ventas']));
            $deuda['pagado'] = array_sum(array_map(function($v) { return $v['pagado'] ? $v['total'] : ($v['monto_pagado'] ?? 0); }, $deuda['ventas']));
            $deuda['total'] = $deuda['pendiente'] + $deuda['pagado'];
            
            saveDeudaFile($clienteId, $deuda);
            
            $nuevaDeuda = 0;
            foreach ($clientesData['clientes'] as &$c) {
                if ($c['id'] == $clienteId) {
                    $nuevaDeuda = max(0, ($c['deudaactual'] ?? 0) - $totalPagadoEnVentas);
                    $c['deudaactual'] = $nuevaDeuda;
                    $c['historial'][] = [
                        'fecha' => $hoy,
                        'tipo' => 'pago',
                        'monto' => $totalPagadoEnVentas,
                        'forma' => $formaPago,
                        'nota' => 'Pago parcial'
                    ];
                    break;
                }
            }
            saveDataFile('clientes.json', $clientesData);
            
            // Registrar en ventas.json
            $fecha = getToday();
            $ventasFile = DATA_DIR . '/ventas/' . $fecha . '.json';
            
            if (file_exists($ventasFile)) {
                $ventas = json_decode(file_get_contents($ventasFile), true);
            } else {
                $ventas = [
                    'fecha' => $fecha,
                    'ventas' => [],
                    'resumen' => ['total' => 0, 'efectivo' => 0, 'tarjeta' => 0, 'transferencia' => 0, 'anotado' => 0, 'anotadopagado' => 0]
                ];
            }
            
            if (!isset($ventas['resumen'])) {
                $ventas['resumen'] = ['total' => 0, 'efectivo' => 0, 'tarjeta' => 0, 'transferencia' => 0, 'anotado' => 0, 'anotadopagado' => 0];
            }
            
            $ventas['resumen']['anotadopagado'] = ($ventas['resumen']['anotadopagado'] ?? 0) + $totalPagadoEnVentas;
            
            $formaKey = 'anotadopagado_' . $formaPago;
            $ventas['resumen'][$formaKey] = ($ventas['resumen'][$formaKey] ?? 0) + $totalPagadoEnVentas;
            
            file_put_contents($ventasFile, json_encode($ventas, JSON_PRETTY_PRINT));
            
            response([
                'success' => true, 
                'monto_pagado' => $totalPagadoEnVentas, 
                'deuda_restante' => $nuevaDeuda
            ]);
            break;
        }
        
        response(['error' => 'Acción no válida'], 400);
        break;
        
    default:
        response(['error' => 'Método no permitido'], 405);
}
