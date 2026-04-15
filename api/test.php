<?php
// Test de ventas
require_once __DIR__ . '/../config.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

echo "Method: $method\n";
echo "Input: ";
print_r($input);

if ($method === 'POST' && $input && isset($input['items'])) {
    echo "\nProcesando venta...";
    
    $items = $input['items'];
    $pagos = $input['pagos'] ?? [];
    $fecha = getToday();
    
    // Cargar productos
    $productosFile = DATA_DIR . '/productos.json';
    $productosContent = file_get_contents($productosFile);
    $productos = json_decode($productosContent, true);
    
    echo "\nProductos cargados: " . count($productos['productos'] ?? []);
    
    // Actualizar stock
    foreach ($items as $item) {
        $productoId = intval($item['id']);
        $cantidad = intval($item['cantidad'] ?? 1);
        
        foreach ($productos['productos'] as &$p) {
            if (intval($p['id']) == $productoId) {
                $p['stock'] = max(0, intval($p['stock']) - $cantidad);
                echo "\nStock actualizado: producto " . $p['id'] . " ahora tiene " . $p['stock'];
            }
        }
    }
    
    // Guardar productos
    file_put_contents($productosFile, json_encode($productos, JSON_PRETTY_PRINT));
    echo "\nProductos guardados!";
}
?>