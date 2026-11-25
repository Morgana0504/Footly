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

    $variantId = filter_var(
        $datos['variant_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$variantId || $variantId < 1) {
        throw new InvalidArgumentException('El identificador de la variante no es válido.');
    }

    $conexion->beginTransaction();

    // Bloquear la variante y su producto.
    $consulta = $conexion->prepare("
        SELECT
            v.id AS variant_id,
            v.product_id,
            v.is_active AS variant_active,
            p.is_active AS product_active
        FROM product_variants v
        INNER JOIN products p ON p.id = v.product_id
        WHERE v.id = :variant_id
        FOR UPDATE
    ");

    $consulta->execute([
        ':variant_id' => $variantId
    ]);

    $variante = $consulta->fetch(PDO::FETCH_ASSOC);

    if (!$variante) {
        throw new RuntimeException('La variante seleccionada no existe.');
    }

    if ((int)$variante['variant_active'] !== 1) {
        throw new RuntimeException('Esta variante ya está desactivada.');
    }

    $productId = (int)$variante['product_id'];

    // Desactivar únicamente la variante seleccionada.
    $desactivarVariante = $conexion->prepare("
        UPDATE product_variants
        SET is_active = 0
        WHERE id = :variant_id
    ");

    $desactivarVariante->execute([
        ':variant_id' => $variantId
    ]);

    // Comprobar si quedan otras variantes activas.
    $consultaActivas = $conexion->prepare("
        SELECT COUNT(*)
        FROM product_variants
        WHERE product_id = :product_id
          AND is_active = 1
    ");

    $consultaActivas->execute([
        ':product_id' => $productId
    ]);

    $variantesActivas = (int)$consultaActivas->fetchColumn();

    $productoDesactivado = false;

    // Si ya no quedan variantes activas, desactivar el producto.
    if ($variantesActivas === 0) {
        $desactivarProducto = $conexion->prepare("
            UPDATE products
            SET is_active = 0
            WHERE id = :product_id
        ");

        $desactivarProducto->execute([
            ':product_id' => $productId
        ]);

        $productoDesactivado = true;
    }

    $conexion->commit();

    echo json_encode([
        'success' => true,
        'product_deactivated' => $productoDesactivado,
        'message' => $productoDesactivado
            ? 'La variante se desactivó y, como era la última activa, también se desactivó el producto.'
            : 'La variante se desactivó correctamente.'
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log('Error al desactivar inventario: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error' => 'Error de base de datos al desactivar la variante.'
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

    error_log('Error inesperado al desactivar inventario: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error' => 'Ocurrió un error inesperado al desactivar la variante.'
    ], JSON_UNESCAPED_UNICODE);
}
