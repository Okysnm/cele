<?php
// Test POST
$input = json_decode(file_get_contents('php://input'), true);
echo "Input: ";
print_r($input);

if ($input && isset($input['items'])) {
    echo "\nProcesando...";
    // Load products
    $prodFile = __DIR__ . '/../data/productos.json';
    $productos = json_decode(file_get_contents($prodFile), true);
    
    // Update stock
    foreach ($input['items'] as $item) {
        $id = intval($item['id']);
        $cant = intval($item['cantidad'] ?? 1);
        
        foreach ($productos['productos'] as &$p) {
            if (intval($p['id']) === $id) {
                $oldStock = $p['stock'];
                $p['stock'] = max(0, intval($p['stock']) - $cant);
                echo "\nProducto $id: stock $oldStock -> " . $p['stock'];
            }
        }
    }
    
    file_put_contents($prodFile, json_encode($productos, JSON_PRETTY_PRINT));
    echo "\n¡Stock actualizado!";
}
?>