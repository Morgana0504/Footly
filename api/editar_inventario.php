<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../auth.php';
verificarRol("admin");

require_once __DIR__ . '/../conexion.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            'success' => false,
            'error' => 'Método no permitido.'
        ]);
        exit;
    }

    $datos = json_decode(file_get_contents('php://input'), true);

    if (!is_array($datos)) {
        throw new InvalidArgumentException('Los datos enviados no son válidos.');
    }

    $variantId = filter_var($datos['variant_id'] ?? null, FILTER_VALIDATE_INT);
    $productId = filter_var($datos['product_id'] ?? null, FILTER_VALIDATE_INT);

    if (!$variantId || $variantId < 1 || !$productId || $productId < 1) {
        throw new InvalidArgumentException('Los identificadores del producto no son válidos.');
    }

    $model = trim($datos['model'] ?? '');
    $brand = trim($datos['brand'] ?? '');
    $category = trim($datos['category'] ?? '');
    $description = trim($datos['description'] ?? '');
    $imageUrl = trim($datos['image_url'] ?? '');

    $sku = trim($datos['sku'] ?? '');
    $size = trim($datos['size'] ?? '');
    $color = trim($datos['color'] ?? '');

    $priceInput = $datos['price'] ?? null;
    $minimumInput = $datos['minimum'] ?? null;

    if ($model === '' || $brand === '' || $sku === '' || $size === '' || $color === '') {
        throw new InvalidArgumentException('Completa todos los campos obligatorios.');
    }

    if (
        mb_strlen($model) > 120 ||
        mb_strlen($brand) > 80 ||
        mb_strlen($category) > 80 ||
        mb_strlen($sku) > 50 ||
        mb_strlen($size) > 15 ||
        mb_strlen($color) > 40 ||
        mb_strlen($imageUrl) > 500
    ) {
        throw new InvalidArgumentException('Uno o más campos exceden la longitud permitida.');
    }

    if (!is_numeric($priceInput)) {
        throw new InvalidArgumentException('El precio no es válido.');
    }

    $price = (float) $priceInput;

    if (!is_finite($price) || $price < 0 || $price > 99999999.99) {
        throw new InvalidArgumentException('El precio está fuera del rango permitido.');
    }

    $minimum = filter_var($minimumInput, FILTER_VALIDATE_INT);

    if ($minimum === false || $minimum < 0) {
        throw new InvalidArgumentException('El stock mínimo no es válido.');
    }

    $conexion->beginTransaction();

    $consulta = $conexion->prepare("
        SELECT v.id, v.product_id
        FROM product_variants v
        INNER JOIN products p ON p.id = v.product_id
        WHERE v.id = :variant_id
          AND p.id = :product_id
          AND v.is_active = 1
          AND p.is_active = 1
        FOR UPDATE
    ");

    $consulta->execute([
        ':variant_id' => $variantId,
        ':product_id' => $productId
    ]);

    if (!$consulta->fetch(PDO::FETCH_ASSOC)) {
        throw new RuntimeException('No se encontró la variante activa que deseas editar.');
    }

    $consultaSku = $conexion->prepare("
        SELECT id
        FROM product_variants
        WHERE sku = :sku
          AND id <> :variant_id
        LIMIT 1
    ");

    $consultaSku->execute([
        ':sku' => $sku,
        ':variant_id' => $variantId
    ]);

    if ($consultaSku->fetch()) {
        throw new RuntimeException('Ese SKU ya está registrado en otra variante.');
    }

    $consultaVariante = $conexion->prepare("
        SELECT id
        FROM product_variants
        WHERE product_id = :product_id
          AND size = :size
          AND color = :color
          AND id <> :variant_id
        LIMIT 1
    ");

    $consultaVariante->execute([
        ':product_id' => $productId,
        ':size' => $size,
        ':color' => $color,
        ':variant_id' => $variantId
    ]);

    if ($consultaVariante->fetch()) {
        throw new RuntimeException('Ya existe una variante de este producto con esa talla y color.');
    }

    $actualizarProducto = $conexion->prepare("
        UPDATE products
        SET
            model = :model,
            brand = :brand,
            category = :category,
            description = :description,
            image_url = :image_url
        WHERE id = :product_id
    ");

    $actualizarProducto->execute([
        ':model' => $model,
        ':brand' => $brand,
        ':category' => $category !== '' ? $category : null,
        ':description' => $description !== '' ? $description : null,
        ':image_url' => $imageUrl !== '' ? $imageUrl : null,
        ':product_id' => $productId
    ]);

    $actualizarVariante = $conexion->prepare("
        UPDATE product_variants
        SET
            sku = :sku,
            size = :size,
            color = :color,
            price = :price,
            min_stock = :minimum
        WHERE id = :variant_id
          AND product_id = :product_id
    ");

    $actualizarVariante->execute([
        ':sku' => $sku,
        ':size' => $size,
        ':color' => $color,
        ':price' => $price,
        ':minimum' => $minimum,
        ':variant_id' => $variantId,
        ':product_id' => $productId
    ]);

    // El stock no se modifica desde este formulario.

    $conexion->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Los datos del producto y su variante se actualizaron correctamente.'
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log('Error al editar inventario: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error' => 'Error de base de datos al actualizar el inventario.'
    ], JSON_UNESCAPED_UNICODE);

} catch (InvalidArgumentException $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);

} catch (RuntimeException $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    http_response_code(409);

    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log('Error inesperado al editar inventario: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error' => 'Ocurrió un error inesperado al actualizar el inventario.'
    ], JSON_UNESCAPED_UNICODE);
}
