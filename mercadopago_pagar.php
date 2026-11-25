<?php

/*
|--------------------------------------------------------------------------
| CONTINUAR UN PAGO PENDIENTE CON MERCADO PAGO
|--------------------------------------------------------------------------
| Botón "Pagar con Mercado Pago" de Mis pedidos. Recupera el link de pago
| que se generó al registrar el pedido y lleva al cliente a pagarlo.
| Solo funciona con pedidos propios, de Mercado Pago, con pago pendiente
| y que no estén cancelados.
*/

require_once __DIR__ . "/auth.php";
verificarRol("customer");

require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/includes/mercadopago/cliente.php";

use MercadoPago\Client\Preference\PreferenceClient;
use MercadoPago\Exceptions\MPApiException;

function regresarConError(): void
{
    header("Location: pedido.php?mp=error_pago");
    exit;
}

$userId = (int) $_SESSION["user_id"];

$orderId = filter_input(INPUT_GET, "order_id", FILTER_VALIDATE_INT);

if (!$orderId || $orderId < 1) {
    regresarConError();
}

try {

    $stmtPedido = $conexion->prepare("
        SELECT
            o.order_number,
            p.status AS payment_status,
            p.mp_preference_id
        FROM orders o
        INNER JOIN customers c ON c.id = o.customer_id
        INNER JOIN payments p ON p.order_id = o.id
        WHERE o.id = :order_id
          AND c.user_id = :user_id
          AND o.status <> 'cancelled'
          AND p.method = 'mercadopago'
          AND p.deleted_at IS NULL
        ORDER BY p.id DESC
        LIMIT 1
    ");

    $stmtPedido->execute([
        "order_id" => $orderId,
        "user_id" => $userId
    ]);

    $pedido = $stmtPedido->fetch(PDO::FETCH_ASSOC);

    if (!$pedido || empty($pedido["mp_preference_id"])) {
        regresarConError();
    }

    // Si ya está pagado, mostrar el resultado en lugar de cobrar otra vez.
    if ($pedido["payment_status"] === "paid") {
        header(
            "Location: pedido.php?" . http_build_query([
                "mp" => "ya_pagado",
                "pedido" => $pedido["order_number"],
                "order_id" => $orderId
            ])
        );
        exit;
    }

    if ($pedido["payment_status"] !== "pending") {
        regresarConError();
    }

    inicializarMercadoPago();

    $preferencia = (new PreferenceClient())->get($pedido["mp_preference_id"]);

    if (empty($preferencia->init_point)) {
        regresarConError();
    }

    header("Location: " . $preferencia->init_point);
    exit;

} catch (MPApiException $e) {

    error_log(
        "Error al recuperar el link de Mercado Pago: " .
        json_encode($e->getApiResponse()->getContent(), JSON_UNESCAPED_UNICODE)
    );

    regresarConError();

} catch (Throwable $e) {

    error_log("Error al continuar el pago con Mercado Pago: " . $e->getMessage());

    regresarConError();
}
