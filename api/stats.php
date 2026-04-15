<?php
require_once __DIR__ . '/../config.php';

$method = $_SERVER['REQUEST_METHOD'];
$tipo = $_GET['tipo'] ?? 'dia';
$fecha = $_GET['fecha'] ?? getToday();
$mes = $_GET['mes'] ?? null;

if ($method !== 'GET') {
    response(['error' => 'Método no permitido'], 405);
}

switch ($tipo) {
    case 'dia':
        $caja = getCajaFile($fecha);
        $ventas = getVentaFile($fecha);
        
        $productos = getDataFile('productos.json');
        $totalProductos = count($productos['productos'] ?? []);
        $stockBajo = 0;
        foreach ($productos['productos'] as $p) {
            if ($p['stock'] <= ($p['stockminimo'] ?? 5)) {
                $stockBajo++;
            }
        }
        
        $clientes = getDataFile('clientes.json');
        $clientesTotal = count($clientes['clientes'] ?? []);
        $clientesConDeuda = 0;
        $deudaTotal = 0;
        foreach ($clientes['clientes'] as $c) {
            if (($c['deudaactual'] ?? 0) > 0) {
                $clientesConDeuda++;
                $deudaTotal += $c['deudaactual'];
            }
        }
        
        $ventasHoy = $ventas['resumen']['total'] ?? 0;
        
        $response = [
            'fecha' => $fecha,
            'caja_apertura' => $caja['apertura'] ?? 0,
            'ventas_total' => $ventasHoy,
            'ventas_efectivo' => $ventas['resumen']['efectivo'] ?? 0,
            'ventas_tarjeta' => $ventas['resumen']['tarjeta'] ?? 0,
            'ventas_transferencia' => $ventas['resumen']['transferencia'] ?? 0,
            'ventas_anotado' => $ventas['resumen']['anotado'] ?? 0,
            'ventas_anotadopagado' => $ventas['resumen']['anotadopagado'] ?? 0,
            'ventas_anotadopagado_efectivo' => $ventas['resumen']['anotadopagado_efectivo'] ?? 0,
            'ventas_anotadopagado_tarjeta' => $ventas['resumen']['anotadopagado_tarjeta'] ?? 0,
            'ventas_anotadopagado_transferencia' => $ventas['resumen']['anotadopagado_transferencia'] ?? 0,
            'ventas_por_forma' => [
                'efectivo' => $ventas['resumen']['efectivo'] ?? 0,
                'tarjeta' => $ventas['resumen']['tarjeta'] ?? 0,
                'transferencia' => $ventas['resumen']['transferencia'] ?? 0,
                'anotado' => $ventas['resumen']['anotado'] ?? 0,
                'anotadopagado' => $ventas['resumen']['anotadopagado'] ?? 0,
                'anotadopagado_efectivo' => $ventas['resumen']['anotadopagado_efectivo'] ?? 0,
                'anotadopagado_tarjeta' => $ventas['resumen']['anotadopagado_tarjeta'] ?? 0,
                'anotadopagado_transferencia' => $ventas['resumen']['anotadopagado_transferencia'] ?? 0
            ],
            'productos_total' => $totalProductos,
            'productos_stock_bajo' => $stockBajo,
            'clientes_total' => $clientesTotal,
            'clientes_con_deuda' => $clientesConDeuda,
            'deuda_total' => $deudaTotal,
            'cantidad_ventas' => count($ventas['ventas'] ?? [])
        ];
        response($response);
        break;
        
    case 'mes':
        if (!$mes) {
            $mes = date('Y-m');
        }
        
        $dias = [];
        $ventasDia = [];
        $efectivoDia = [];
        $tarjetaDia = [];
        $transferenciaDia = [];
        $anotadoDia = [];
        $anotadoPagadoDia = [];
        
        for ($d = 1; $d <= 31; $d++) {
            $fechaDia = sprintf('%s-%02d', $mes, $d);
            $ventas = getVentaFile($fechaDia);
            
            $dias[] = $fechaDia;
            $ventasDia[] = (float)($ventas['resumen']['total'] ?? 0);
            $efectivoDia[] = (float)($ventas['resumen']['efectivo'] ?? 0);
            $tarjetaDia[] = (float)($ventas['resumen']['tarjeta'] ?? 0);
            $transferenciaDia[] = (float)($ventas['resumen']['transferencia'] ?? 0);
            $anotadoDia[] = (float)($ventas['resumen']['anotado'] ?? 0);
            $anotadoPagadoDia[] = (float)($ventas['resumen']['anotadopagado'] ?? 0);
        }
        
        $totalMes = array_sum($ventasDia);
        
        $response = [
            'mes' => $mes,
            'dias' => $dias,
            'ventas' => $ventasDia,
            'efectivo' => $efectivoDia,
            'tarjeta' => $tarjetaDia,
            'transferencia' => $transferenciaDia,
            'anotado' => $anotadoDia,
            'anotadopagado' => $anotadoPagadoDia,
            'total_mes' => $totalMes
        ];
        response($response);
        break;
        
    case 'productos':
        $productosData = getDataFile('productos.json');
        $productos = $productosData['productos'] ?? [];
        
        $ventasPorProducto = [];
        
        $archivosVentas = glob(VENTAS_DIR . '/*.json');
        foreach ($archivosVentas as $archivo) {
            $contenido = file_get_contents($archivo);
            $data = json_decode($contenido, true);
            if (!$data || !isset($data['ventas'])) continue;
            
            foreach ($data['ventas'] as $venta) {
                foreach ($venta['items'] as $item) {
                    $prodId = $item['productoid'];
                    if (!isset($ventasPorProducto[$prodId])) {
                        $ventasPorProducto[$prodId] = [
                            'id' => $prodId,
                            'nombre' => $item['nombre'],
                            'cantidad' => 0,
                            'total' => 0
                        ];
                    }
                    $ventasPorProducto[$prodId]['cantidad'] += $item['cantidad'];
                    $ventasPorProducto[$prodId]['total'] += $item['total'];
                }
            }
        }
        
        usort($ventasPorProducto, function($a, $b) {
            return $b['cantidad'] - $a['cantidad'];
        });
        
        $top10 = array_slice($ventasPorProducto, 0, 10);
        
        $labels = array_column($top10, 'nombre');
        $cantidades = array_column($top10, 'cantidad');
        $totales = array_column($top10, 'total');
        
        $totalVendido = array_sum(array_column($ventasPorProducto, 'cantidad'));
        $porcentajes = [];
        foreach ($cantidades as $c) {
            $porcentajes[] = $totalVendido > 0 ? round(($c / $totalVendido) * 100, 1) : 0;
        }
        
        $response = [
            'productos' => $ventasPorProducto,
            'top10' => $top10,
            'labels' => $labels,
            'cantidades' => $cantidades,
            'totales' => $totales,
            'porcentajes' => $porcentajes,
            'total_vendido' => $totalVendido
        ];
        response($response);
        break;
        
    case 'anotados':
        $fecha = $_GET['fecha'] ?? getToday();
        
        $pendientes = [];
        $pagados = [];
        
        $deudasDir = DATA_DIR . '/deudas';
        $archivosDeuda = glob($deudasDir . '/*.json');
        
        foreach ($archivosDeuda as $archivo) {
            $deudaData = json_decode(file_get_contents($archivo), true);
            if (!$deudaData || !isset($deudaData['ventas'])) continue;
            
            foreach ($deudaData['ventas'] as $venta) {
                if ($venta['pagado']) {
                    $pagados[] = [
                        'ventaid' => $venta['ventaid'],
                        'fecha' => $venta['fecha'],
                        'hora' => $venta['hora'],
                        'monto' => $venta['total'],
                        'cliente' => $deudaData['cliente']['id'],
                        'nombreCliente' => $deudaData['cliente']['nombre']
                    ];
                } else {
                    $montoPagado = $venta['monto_pagado'] ?? 0;
                    $pendientes[] = [
                        'ventaid' => $venta['ventaid'],
                        'fecha' => $venta['fecha'],
                        'hora' => $venta['hora'],
                        'monto' => $venta['total'] - $montoPagado,
                        'monto_total' => $venta['total'],
                        'monto_pagado' => $montoPagado,
                        'cliente' => $deudaData['cliente']['id'],
                        'nombreCliente' => $deudaData['cliente']['nombre']
                    ];
                }
            }
        }
        
        $response = [
            'fecha' => $fecha,
            'pendientes' => $pendientes,
            'pagados' => $pagados,
            'total_pendiente' => array_sum(array_column($pendientes, 'monto')),
            'total_pagado' => array_sum(array_column($pagados, 'monto'))
        ];
        response($response);
        break;
        
    default:
        response(['error' => 'Tipo no válido'], 400);
}