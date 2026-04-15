<?php
require_once __DIR__ . '/../config.php';

$method = $_SERVER['REQUEST_METHOD'];
$fecha = $_GET['fecha'] ?? getToday();
$action = $_GET['action'] ?? null;

$dataCaja = getCajaFile($fecha);

switch ($method) {
    case 'GET':
        if ($action == 'resumen') {
            $ventas = getVentaFile($fecha);
            response([
                'caja' => $dataCaja,
                'ventas' => $ventas['resumen']
            ]);
        }
        response($dataCaja);
        break;
        
    case 'POST':
        $input = json_decode(file_get_contents('php://input'), true);
        
        if ($input['action'] == 'apertura') {
            $monto = (float)($input['monto'] ?? 0);
            $dataCaja['apertura'] = $monto;
            $dataCaja['movimientos'][] = [
                'tipo' => 'apertura',
                'monto' => $monto,
                'hora' => getHora()
            ];
            saveCajaFile($fecha, $dataCaja);
            response(['success' => true, 'apertura' => $monto]);
        }
        
        if ($input['action'] == 'movimiento') {
            $tipo = $input['tipo'] ?? 'entrada';
            $monto = (float)($input['monto'] ?? 0);
            $descripcion = $input['descripcion'] ?? '';
            
            $dataCaja['movimientos'][] = [
                'tipo' => $tipo,
                'monto' => $monto,
                'descripcion' => $descripcion,
                'hora' => getHora()
            ];
            saveCajaFile($fecha, $dataCaja);
            response(['success' => true]);
        }
        
        if ($input['action'] == 'cierre') {
            $ventas = getVentaFile($fecha);
            $totalVentas = $ventas['resumen']['total'] ?? 0;
            $efectivo = $ventas['resumen']['efectivo'] ?? 0;
            $anotadopagado = $ventas['resumen']['anotadopagado'] ?? 0;
            
            $dataCaja['cierre'] = $dataCaja['apertura'] + $efectivo + $anotadopagado;
            $dataCaja['total_ventas'] = $totalVentas;
            $dataCaja['cierre_hora'] = getHora();
            
            saveCajaFile($fecha, $dataCaja);
            response([
                'success' => true,
                'cierre' => $dataCaja['cierre'],
                'apertura' => $dataCaja['apertura'],
                'ventas_efectivo' => $efectivo,
                'ventas_anotadopagado' => $anotadopagado,
                'total' => $totalVentas
            ]);
        }
        
        response(['error' => 'Acción no válida'], 400);
        break;
        
    default:
        response(['error' => 'Método no permitido'], 405);
}