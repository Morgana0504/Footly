<?php

/*
|--------------------------------------------------------------------------
| RETORNO DESDE MERCADO PAGO
|--------------------------------------------------------------------------
| Mercado Pago regresa al cliente a esta página después de pagar.
| También la usa el botón "Verificar pago" de Mis pedidos.
| Los datos que llegan en la URL NO se toman como prueba del pago:
| se consulta el pago directamente a Mercado Pago y se valida que
| corresponda al pedido, al cliente y al monto antes de marcarlo pagado.
*/

require_once __DIR__ . "/auth.php";
verificarRol("customer");

require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/includes/mercadopago/cliente.php";

use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\Net\MPSearchRequest;

function regresarAPedidos(string $resultado, ?array $pedido = null): void
{
    $parametros = ["mp" => $resultado];

    if ($pedido !== null) {
        $parametros["pedido"] = $pedido["order_number"];
        $parametros["order_id"] = $pedido["id"];
    }

    header("Location: pedido.php?" . http_build_query($parametros));
    exit;
}

$userId = (int) $_SESSION["user_id"];

$numeroPedido = trim((string) ($_GET["external_reference"] ?? ""));

$paymentIdMP = trim((string) (
    $_GET["payment_id"] ?? $_GET["collection_id"] ?? ""
));

if ($numeroPedido === "") {
    regresarAPedidos("error");
}

try {

    /*
    |--------------------------------------------------------------------------
    | BUSCAR EL PEDIDO DEL CLIENTE QUE INICIÓ SESIÓN
    |--------------------------------------------------------------------------
    */

    $stmtPedido = $conexion->prepare("
        SELECT
            o.id,
            o.order_number,
            o.total,
            p.id AS payment_id,
            p.status AS payment_status
        FROM orders o
        INNER JOIN customers c ON c.id = o.customer_id
        INNER JOIN payments p ON p.order_id = o.id
        WHERE o.order_number = :order_number
          AND c.user_id = :user_id
          AND p.method = 'mercadopago'
          AND p.deleted_at IS NULL
        ORDER BY p.id DESC
        LIMIT 1
    ");

    $stmtPedido->execute([
        "order_number" => $numeroPedido,
        "user_id" => $userId
    ]);

    $pedido = $stmtPedido->fetch(PDO::FETCH_ASSOC);

    if (!$pedido) {
        regresarAPedidos("error");
    }

    // Si ya estaba pagado (por ejemplo, al recargar la página), no repetir.
    if ($pedido["payment_status"] === "paid") {
        regresarAPedidos("aprobado", $pedido);
    }

    inicializarMercadoPago();

    /*
    |--------------------------------------------------------------------------
    | BUSCAR EL PAGO SI NO VIENE EN LA URL
    |--------------------------------------------------------------------------
    | Ocurre con el botón "Verificar pago" de Mis pedidos, o cuando el
    | cliente regresa sin pagar. Se buscan en Mercado Pago los pagos con el
    | número de pedido como referencia, dando prioridad a uno aprobado.
    */

    if (!ctype_digit($paymentIdMP)) {

        $busqueda = (new PaymentClient())->search(
            new MPSearchRequest(10, 0, [
                "external_reference" => $pedido["order_number"],
                "sort" => "date_created",
                "criteria" => "desc"
            ])
        );

        $paymentIdMP = "";

        foreach ((array) ($busqueda->results ?? []) as $resultado) {

            $resultado = (array) $resultado;

            $idEncontrado = (string) ($resultado["id"] ?? "");

            if ($idEncontrado === "") {
                continue;
            }

            if ($paymentIdMP === "") {
                $paymentIdMP = $idEncontrado;
            }

            if (($resultado["status"] ?? "") === "approved") {
                $paymentIdMP = $idEncontrado;
                break;
            }
        }

        if ($paymentIdMP === "") {
            regresarAPedidos("sin_pago", $pedido);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CONSULTAR EL PAGO DIRECTAMENTE A MERCADO PAGO
    |--------------------------------------------------------------------------
    */

    $pagoMP = (new PaymentClient())->get((int) $paymentIdMP);

    $montoCorrecto =
        abs((float) $pagoMP->transaction_amount - (float) $pedido["total"]) < 0.01;

    if (
        $pagoMP->external_reference !== $pedido["order_number"] ||
        $pagoMP->currency_id !== "MXN" ||
        !$montoCorrecto
    ) {
        error_log(
            "Pago de Mercado Pago " . $paymentIdMP .
            " no coincide con el pedido " . $pedido["order_number"]
        );

        regresarAPedidos("error", $pedido);
    }

    /*
    |--------------------------------------------------------------------------
    | ACTUALIZAR EL PAGO EN FOOTLY
    |--------------------------------------------------------------------------
    */

    $estadoMP = (string) $pagoMP->status;

    if ($estadoMP === "approved") {

        $stmtActualizar = $conexion->prepare("
            UPDATE payments
            SET status = 'paid',
                payment_date = NOW(),
                mp_payment_id = :mp_payment_id,
                mp_status = :mp_status
            WHERE id = :payment_id
              AND status <> 'paid'
        ");

    } else {

        $stmtActualizar = $conexion->prepare("
            UPDATE payments
            SET mp_payment_id = :mp_payment_id,
                mp_status = :mp_status
            WHERE id = :payment_id
              AND status <> 'paid'
        ");
    }

    $stmtActualizar->execute([
        "mp_payment_id" => (string) $pagoMP->id,
        "mp_status" => $estadoMP,
        "payment_id" => $pedido["payment_id"]
    ]);

    if ($estadoMP === "approved") {
        regresarAPedidos("aprobado", $pedido);
    }

    if (in_array($estadoMP, ["pending", "in_process", "authorized"], true)) {
        regresarAPedidos("pendiente", $pedido);
    }

    regresarAPedidos("rechazado", $pedido);

} catch (MPApiException $e) {

    error_log(
        "Error al consultar el pago en Mercado Pago: " .
        json_encode($e->getApiResponse()->getContent(), JSON_UNESCAPED_UNICODE)
    );

    regresarAPedidos("error", is_array($pedido ?? null) ? $pedido : null);

} catch (Throwable $e) {

    error_log("Error en el retorno de Mercado Pago: " . $e->getMessage());

    regresarAPedidos("error", is_array($pedido ?? null) ? $pedido : null);
}
