<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../auth.php';
verificarRol("admin");

require_once __DIR__ . '/../conexion.php';

try {
    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        throw new InvalidArgumentException("Método no permitido.");
    }

    $datos = json_decode(file_get_contents("php://input"), true);

    if (!is_array($datos)) {
        throw new InvalidArgumentException("Los datos enviados no son válidos.");
    }

    $orderId = filter_var(
        $datos["order_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    $nuevoEstado = trim($datos["status"] ?? "");

    $estadosPermitidos = [
        "pending",
        "confirmed",
        "preparing",
        "ready",
        "delivered",
        "cancelled",
        "completed"
    ];

    if (!$orderId || $orderId < 1) {
        throw new InvalidArgumentException("El identificador del pedido no es válido.");
    }

    if (!in_array($nuevoEstado, $estadosPermitidos, true)) {
        throw new InvalidArgumentException("El estado seleccionado no es válido.");
    }

    $userId = (int) $_SESSION["user_id"];

    $conexion->beginTransaction();

    // Bloquear el pedido.
    $consulta = $conexion->prepare("
        SELECT id, status
        FROM orders
        WHERE id = :id
        FOR UPDATE
    ");

    $consulta->execute([
        "id" => $orderId
    ]);

    $pedido = $consulta->fetch(PDO::FETCH_ASSOC);

    if (!$pedido) {
        throw new RuntimeException("No se encontró el pedido.");
    }

    $estadoAnterior = $pedido["status"];

    // Consultar y bloquear el último pago del pedido.
$consultaPago = $conexion->prepare("
    SELECT status
    FROM payments
    WHERE order_id = :order_id
    ORDER BY id DESC
    LIMIT 1
    FOR UPDATE
");

$consultaPago->execute([
    "order_id" => $orderId
]);

$estadoPago = $consultaPago->fetchColumn();

// No permitir modificar pedidos con pagos cancelados o reembolsados.
if (
    in_array($estadoPago, ["cancelled", "refunded"], true) &&
    $nuevoEstado !== $estadoAnterior
) {
    throw new RuntimeException(
        $estadoPago === "refunded"
            ? "No se puede modificar un pedido cuyo pago fue reembolsado."
            : "No se puede modificar un pedido cuyo pago fue cancelado."
    );
}

    // Evitar reactivar pedidos cancelados.
    if (
        $estadoAnterior === "cancelled" &&
        $nuevoEstado !== "cancelled"
    ) {
        throw new RuntimeException(
            "Un pedido cancelado no puede reactivarse."
        );
    }

    // CANCELACIÓN DEL PEDIDO.
    if (
        $nuevoEstado === "cancelled" &&
        $estadoAnterior !== "cancelled"
    ) {

        // Buscar las salidas de inventario del pedido.
        $consultaSalidas = $conexion->prepare("
            SELECT
                variant_id,
                SUM(quantity) AS cantidad
            FROM inventory_movements
            WHERE order_id = :order_id
              AND movement_type = 'out'
            GROUP BY variant_id
        ");

        $consultaSalidas->execute([
            "order_id" => $orderId
        ]);

        $salidas = $consultaSalidas->fetchAll(PDO::FETCH_ASSOC);

        // Comprobar si ya existe una devolución automática.
        $consultaDevolucion = $conexion->prepare("
            SELECT COUNT(*)
            FROM inventory_movements
            WHERE order_id = :order_id
              AND movement_type = 'in'
              AND notes LIKE 'Devolución automática por cancelación del pedido%'
        ");

        $consultaDevolucion->execute([
            "order_id" => $orderId
        ]);

        $devolucionExistente = (int) $consultaDevolucion->fetchColumn();

        if ($devolucionExistente === 0) {

            foreach ($salidas as $salida) {

                $variantId = (int) $salida["variant_id"];
                $cantidad = (int) $salida["cantidad"];

                if ($cantidad <= 0) {
                    continue;
                }

                // Bloquear variante.
                $consultaVariante = $conexion->prepare("
                    SELECT stock
                    FROM product_variants
                    WHERE id = :id
                    FOR UPDATE
                ");

                $consultaVariante->execute([
                    "id" => $variantId
                ]);

                $variante = $consultaVariante->fetch(PDO::FETCH_ASSOC);

                if (!$variante) {
                    throw new RuntimeException(
                        "No se encontró una variante del pedido."
                    );
                }

                $stockAnterior = (int) $variante["stock"];
                $stockNuevo = $stockAnterior + $cantidad;

                // Restituir existencias.
                $actualizarStock = $conexion->prepare("
                    UPDATE product_variants
                    SET stock = :stock
                    WHERE id = :id
                ");

                $actualizarStock->execute([
                    "stock" => $stockNuevo,
                    "id" => $variantId
                ]);

                // Registrar movimiento de devolución.
                $registrarMovimiento = $conexion->prepare("
                    INSERT INTO inventory_movements (
                        variant_id,
                        user_id,
                        order_id,
                        movement_type,
                        quantity,
                        stock_before,
                        stock_after,
                        notes
                    )
                    VALUES (
                        :variant_id,
                        :user_id,
                        :order_id,
                        'in',
                        :quantity,
                        :stock_before,
                        :stock_after,
                        :notes
                    )
                ");

                $registrarMovimiento->execute([
                    "variant_id" => $variantId,
                    "user_id" => $userId,
                    "order_id" => $orderId,
                    "quantity" => $cantidad,
                    "stock_before" => $stockAnterior,
                    "stock_after" => $stockNuevo,
                    "notes" => "Devolución automática por cancelación del pedido " . $orderId
                ]);
            }
        }

        // Cancelar únicamente los pagos que siguen pendientes.
        $cancelarPago = $conexion->prepare("
            UPDATE payments
            SET status = 'cancelled'
            WHERE order_id = :order_id
              AND status = 'pending'
        ");

        $cancelarPago->execute([
            "order_id" => $orderId
        ]);
    }

    // Actualizar estado del pedido.
    $actualizarPedido = $conexion->prepare("
        UPDATE orders
        SET status = :status
        WHERE id = :id
    ");

    $actualizarPedido->execute([
        "status" => $nuevoEstado,
        "id" => $orderId
    ]);

    $conexion->commit();

    echo json_encode([
        "exito" => true,
        "mensaje" => "El estado del pedido se actualizó correctamente.",
        "order_id" => $orderId,
        "estado_anterior" => $estadoAnterior,
        "nuevo_estado" => $nuevoEstado
    ], JSON_UNESCAPED_UNICODE);

} catch (InvalidArgumentException $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    http_response_code(400);

    echo json_encode([
        "exito" => false,
        "mensaje" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);

} catch (RuntimeException $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    http_response_code(400);

    echo json_encode([
        "exito" => false,
        "mensaje" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log("Error al actualizar pedido: " . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        "exito" => false,
        "mensaje" => "Ocurrió un error al actualizar el pedido."
    ], JSON_UNESCAPED_UNICODE);
}