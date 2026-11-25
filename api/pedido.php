<?php

require_once "../auth.php";
verificarRol("customer");

require_once "../conexion.php";
require_once __DIR__ . "/../includes/mercadopago/cliente.php";

use MercadoPago\Client\Preference\PreferenceClient;
use MercadoPago\Exceptions\MPApiException;

header("Content-Type: application/json; charset=utf-8");

date_default_timezone_set("America/Mexico_City");

/*
|--------------------------------------------------------------------------
| RESPUESTA JSON
|--------------------------------------------------------------------------
*/

function responder($exito, $mensaje, $codigo = 200, $datos = []) {

    http_response_code($codigo);

    echo json_encode(
        array_merge([
            "exito" => $exito,
            "mensaje" => $mensaje
        ], $datos),
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| VALIDAR MÉTODO HTTP
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    responder(false, "Método no permitido.", 405);
}

/*
|--------------------------------------------------------------------------
| RECIBIR DATOS
|--------------------------------------------------------------------------
*/

$entrada = json_decode(file_get_contents("php://input"), true);

if (!is_array($entrada)) {
    responder(false, "Los datos recibidos no son válidos.", 400);
}

$userId = (int) $_SESSION["user_id"];

$items = $entrada["items"] ?? [];

$entrega = is_string($entrada["entrega"] ?? null)
    ? trim($entrada["entrega"])
    : "";

$pago = is_string($entrada["pago"] ?? null)
    ? trim($entrada["pago"])
    : "";

$destinoEntrega = is_string($entrada["destinoEntrega"] ?? null)
    ? trim($entrada["destinoEntrega"])
    : "";

$fechaEntrega = is_string($entrada["fechaEntrega"] ?? null)
    ? trim($entrada["fechaEntrega"])
    : "";

$horarioEntrega = is_string($entrada["horarioEntrega"] ?? null)
    ? trim($entrada["horarioEntrega"])
    : "";

$observaciones = is_string($entrada["observaciones"] ?? null)
    ? trim($entrada["observaciones"])
    : "";

/*
|--------------------------------------------------------------------------
| OPCIONES PERMITIDAS
|--------------------------------------------------------------------------
*/

$entregasPermitidas = [
    "Recoger en sucursal",
    "Entrega a domicilio"
];

$pagosPermitidos = [
    "Transferencia bancaria",
    "Pago en efectivo",
    "Mercado Pago"
];

$destinosPermitidos = [
    "distribuidora",
    "negocio"
];

$metodosPago = [
    "Transferencia bancaria" => "transfer",
    "Pago en efectivo" => "cash",
    "Mercado Pago" => "mercadopago"
];

$horariosPermitidos = [
    "09:00:00",
    "10:00:00",
    "11:00:00",
    "12:00:00",
    "13:00:00",
    "14:00:00",
    "15:00:00",
    "16:00:00"
];

$direccionDistribuidora =
    "Heroico Colegio Militar 3, Centro, Pinal de Amoles, Querétaro, México";

/*
|--------------------------------------------------------------------------
| VALIDAR PRODUCTOS
|--------------------------------------------------------------------------
*/

if (!is_array($items) || count($items) === 0) {
    responder(false, "El pedido debe contener al menos un producto.", 400);
}

if (count($items) > 100) {
    responder(false, "El pedido contiene demasiados productos.", 400);
}

/*
|--------------------------------------------------------------------------
| VALIDAR ENTREGA Y PAGO
|--------------------------------------------------------------------------
*/

if (!in_array($entrega, $entregasPermitidas, true)) {
    responder(false, "Selecciona un método de entrega válido.", 400);
}

if (!in_array($pago, $pagosPermitidos, true)) {
    responder(false, "Selecciona un método de pago válido.", 400);
}

if (!in_array($destinoEntrega, $destinosPermitidos, true)) {
    responder(false, "Selecciona una dirección de entrega válida.", 400);
}

if (mb_strlen($observaciones) > 500) {
    responder(false, "Las observaciones exceden la longitud permitida.", 400);
}

if ($fechaEntrega === "" || $horarioEntrega === "") {
    responder(false, "Debes seleccionar una fecha y un horario.", 400);
}

if (!in_array($horarioEntrega, $horariosPermitidos, true)) {
    responder(false, "Selecciona un horario disponible.", 400);
}

/*
|--------------------------------------------------------------------------
| VALIDAR FECHA
|--------------------------------------------------------------------------
*/

$fechaObjeto = DateTime::createFromFormat("!Y-m-d", $fechaEntrega);

$erroresFecha = DateTime::getLastErrors();

if (
    !$fechaObjeto ||
    (
        $erroresFecha !== false &&
        (
            $erroresFecha["warning_count"] > 0 ||
            $erroresFecha["error_count"] > 0
        )
    ) ||
    $fechaObjeto->format("Y-m-d") !== $fechaEntrega
) {
    responder(false, "La fecha seleccionada no es válida.", 400);
}

// No permitir fechas anteriores.
$hoy = new DateTime("today");

if ($fechaObjeto < $hoy) {
    responder(false, "No puedes seleccionar una fecha anterior a hoy.", 400);
}

// No permitir domingos.
if ((int) $fechaObjeto->format("N") === 7) {
    responder(
        false,
        "No se realizan entregas ni recolecciones los domingos.",
        400
    );
}

// Validar que el intervalo todavía no haya comenzado.
$fechaHoraSeleccionada = new DateTime(
    $fechaEntrega . " " . $horarioEntrega
);

$ahora = new DateTime();

if ($fechaHoraSeleccionada <= $ahora) {
    responder(
        false,
        "El intervalo seleccionado ya comenzó o no está disponible.",
        400
    );
}

/*
|--------------------------------------------------------------------------
| VALIDAR MÉTODO DE ENTREGA Y DESTINO
|--------------------------------------------------------------------------
*/

if (
    $entrega === "Recoger en sucursal" &&
    $destinoEntrega !== "distribuidora"
) {
    responder(
        false,
        "La recolección debe realizarse en la sucursal de la distribuidora.",
        400
    );
}

/*
|--------------------------------------------------------------------------
| CONVERTIR MÉTODO DE PAGO
|--------------------------------------------------------------------------
*/

$metodoPagoBD = $metodosPago[$pago];

/*
|--------------------------------------------------------------------------
| REGISTRAR PEDIDO
|--------------------------------------------------------------------------
*/

try {

    $conexion->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | OBTENER CLIENTE DESDE MYSQL
    |--------------------------------------------------------------------------
    */

    $stmtCliente = $conexion->prepare("
        SELECT
            c.id,
            c.customer_type,
            c.address
        FROM customers c
        INNER JOIN users u ON u.id = c.user_id
        WHERE c.user_id = :user_id
          AND u.role = 'customer'
          AND u.is_active = 1
        LIMIT 1
    ");

    $stmtCliente->execute([
        "user_id" => $userId
    ]);

    $cliente = $stmtCliente->fetch(PDO::FETCH_ASSOC);

    if (!$cliente) {
        throw new Exception("No se encontró un perfil de cliente activo.");
    }

    $customerId = (int) $cliente["id"];

    /*
    |--------------------------------------------------------------------------
    | RESOLVER DIRECCIÓN AUTORIZADA
    |--------------------------------------------------------------------------
    */

    if ($destinoEntrega === "negocio") {

        if (
            $entrega !== "Entrega a domicilio" ||
            $cliente["customer_type"] !== "business" ||
            empty($cliente["address"])
        ) {
            throw new Exception(
                "No tienes autorización para utilizar esa dirección."
            );
        }

        $direccionFinal = trim($cliente["address"]);

    } else {

        $direccionFinal = $direccionDistribuidora;

    }

    $metodoEntregaBD = (
        $entrega === "Recoger en sucursal"
    ) ? "pickup" : "delivery";

    /*
    |--------------------------------------------------------------------------
    | VALIDAR Y CONSULTAR VARIANTES
    |--------------------------------------------------------------------------
    */

    $total = 0;

    $detalles = [];

    $variantesProcesadas = [];

    foreach ($items as $item) {

        if (!is_array($item)) {
            throw new Exception("Uno de los productos contiene datos inválidos.");
        }

        $variantId = filter_var(
            $item["variant_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $quantity = filter_var(
            $item["quantity"] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$variantId || !$quantity || $quantity < 1) {
            throw new Exception("Uno de los productos contiene datos inválidos.");
        }

        // Evitar variantes duplicadas.
        if (isset($variantesProcesadas[$variantId])) {
            throw new Exception(
                "Una misma variante aparece más de una vez en el pedido."
            );
        }

        $variantesProcesadas[$variantId] = true;

        // Consultar variante y bloquear su registro.
        $stmtVariante = $conexion->prepare("
            SELECT
                pv.id,
                pv.sku,
                pv.size,
                pv.color,
                pv.price,
                pv.stock,
                p.model,
                p.is_active AS product_active,
                pv.is_active AS variant_active
            FROM product_variants pv
            INNER JOIN products p ON p.id = pv.product_id
            WHERE pv.id = :variant_id
            FOR UPDATE
        ");

        $stmtVariante->execute([
            "variant_id" => $variantId
        ]);

        $variante = $stmtVariante->fetch(PDO::FETCH_ASSOC);

        if (
            !$variante ||
            (int) $variante["product_active"] !== 1 ||
            (int) $variante["variant_active"] !== 1
        ) {
            throw new Exception("Uno de los productos ya no está disponible.");
        }

        $stock = (int) $variante["stock"];

        if ($quantity > $stock) {
            throw new Exception(
                "Existencias insuficientes para " .
                $variante["model"] .
                ", talla " . $variante["size"] .
                ", color " . $variante["color"] .
                ". Disponibles: " . $stock . " pares."
            );
        }

        $precio = (float) $variante["price"];

        $subtotal = $precio * $quantity;

        $total += $subtotal;

        $detalles[] = [
            "variant_id" => $variantId,
            "product_name" => $variante["model"],
            "variant_description" =>
                "SKU: " . $variante["sku"] .
                " | Talla: " . $variante["size"] .
                " | Color: " . $variante["color"],
            "quantity" => $quantity,
            "unit_price" => $precio,
            "subtotal" => $subtotal,
            "stock_before" => $stock
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | PREPARAR NOTAS DEL PEDIDO
    |--------------------------------------------------------------------------
    */

    $horaFinal = date(
        "H:i",
        strtotime($horarioEntrega) + 3600
    );

    $notas = "Método de entrega: " . $entrega .
        "\nDestino: " . $destinoEntrega .
        "\nDirección: " . $direccionFinal .
        "\nFecha programada: " . $fechaEntrega .
        "\nHorario: " . substr($horarioEntrega, 0, 5) .
        " - " . $horaFinal .
        "\nMétodo de pago: " . $pago .
        "\nObservaciones: " . $observaciones;

    /*
    |--------------------------------------------------------------------------
    | GENERAR NÚMERO DE PEDIDO
    |--------------------------------------------------------------------------
    */

    $orderNumber = "PED-" .
        date("Ymd") . "-" .
        strtoupper(bin2hex(random_bytes(3)));

    /*
    |--------------------------------------------------------------------------
    | INSERTAR PEDIDO
    |--------------------------------------------------------------------------
    */

    $stmtPedido = $conexion->prepare("
        INSERT INTO orders (
            order_number,
            customer_id,
            order_date,
            status,
            total,
            notes,
            delivery_method,
            delivery_address,
            delivery_date,
            delivery_time
        )
        VALUES (
            :order_number,
            :customer_id,
            NOW(),
            'pending',
            :total,
            :notes,
            :delivery_method,
            :delivery_address,
            :delivery_date,
            :delivery_time
        )
    ");

    $stmtPedido->execute([
        "order_number" => $orderNumber,
        "customer_id" => $customerId,
        "total" => $total,
        "notes" => $notas,
        "delivery_method" => $metodoEntregaBD,
        "delivery_address" => $direccionFinal,
        "delivery_date" => $fechaEntrega,
        "delivery_time" => $horarioEntrega
    ]);

    $orderId = (int) $conexion->lastInsertId();

    /*
    |--------------------------------------------------------------------------
    | INSERTAR DETALLES DEL PEDIDO
    |--------------------------------------------------------------------------
    */

    $stmtDetalle = $conexion->prepare("
        INSERT INTO order_items (
            order_id,
            variant_id,
            product_name,
            variant_description,
            quantity,
            unit_price,
            subtotal
        )
        VALUES (
            :order_id,
            :variant_id,
            :product_name,
            :variant_description,
            :quantity,
            :unit_price,
            :subtotal
        )
    ");

    /*
    |--------------------------------------------------------------------------
    | ACTUALIZAR INVENTARIO Y REGISTRAR MOVIMIENTOS
    |--------------------------------------------------------------------------
    */

    foreach ($detalles as $detalle) {

        // Registrar producto del pedido.
        $stmtDetalle->execute([
            "order_id" => $orderId,
            "variant_id" => $detalle["variant_id"],
            "product_name" => $detalle["product_name"],
            "variant_description" => $detalle["variant_description"],
            "quantity" => $detalle["quantity"],
            "unit_price" => $detalle["unit_price"],
            "subtotal" => $detalle["subtotal"]
        ]);

        $stockAnterior = (int) $detalle["stock_before"];

        $cantidad = (int) $detalle["quantity"];

        $stockNuevo = $stockAnterior - $cantidad;

        // Descontar existencias.
        $stmtDescontar = $conexion->prepare("
            UPDATE product_variants
            SET stock = stock - :quantity
            WHERE id = :variant_id
              AND stock >= :quantity
        ");

        $stmtDescontar->execute([
            "quantity" => $cantidad,
            "variant_id" => $detalle["variant_id"]
        ]);

        if ($stmtDescontar->rowCount() !== 1) {
            throw new Exception(
                "No fue posible actualizar las existencias de " .
                $detalle["product_name"] . "."
            );
        }

        // Registrar movimiento de inventario.
        $stmtMovimiento = $conexion->prepare("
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
                'out',
                :quantity,
                :stock_before,
                :stock_after,
                :notes
            )
        ");

        $stmtMovimiento->execute([
            "variant_id" => $detalle["variant_id"],
            "user_id" => $userId,
            "order_id" => $orderId,
            "quantity" => $cantidad,
            "stock_before" => $stockAnterior,
            "stock_after" => $stockNuevo,
            "notes" => "Salida automática por registro del pedido " . $orderNumber
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | REGISTRAR PAGO PENDIENTE
    |--------------------------------------------------------------------------
    */

    $stmtPago = $conexion->prepare("
        INSERT INTO payments (
            order_id,
            amount,
            method,
            status,
            notes
        )
        VALUES (
            :order_id,
            :amount,
            :method,
            'pending',
            :notes
        )
    ");

    $stmtPago->execute([
        "order_id" => $orderId,
        "amount" => $total,
        "method" => $metodoPagoBD,
        "notes" => "Método seleccionado por el cliente: " . $pago
    ]);

    $paymentId = (int) $conexion->lastInsertId();

    /*
    |--------------------------------------------------------------------------
    | GENERAR LINK DE PAGO EN MERCADO PAGO
    |--------------------------------------------------------------------------
    | Se genera antes de confirmar la transacción: si Mercado Pago no
    | responde, el pedido no se registra y el inventario no se descuenta.
    */

    $linkMercadoPago = null;

    if ($metodoPagoBD === "mercadopago") {

        try {

            $configMP = inicializarMercadoPago();

            $itemsMP = [];

            foreach ($detalles as $detalle) {
                $itemsMP[] = [
                    "id" => (string) $detalle["variant_id"],
                    "title" => mb_substr(
                        $detalle["product_name"] . " (" .
                        $detalle["variant_description"] . ")",
                        0,
                        250
                    ),
                    "quantity" => (int) $detalle["quantity"],
                    "unit_price" => round((float) $detalle["unit_price"], 2),
                    "currency_id" => "MXN"
                ];
            }

            $urlRetorno = $configMP["base_url"] . "/mercadopago_retorno.php";

            $preferencia = [
                "items" => $itemsMP,
                "external_reference" => $orderNumber,
                "statement_descriptor" => "FOOTLY",
                "back_urls" => [
                    "success" => $urlRetorno,
                    "pending" => $urlRetorno,
                    "failure" => $urlRetorno
                ]
            ];

            // El regreso automático solo funciona con direcciones HTTPS.
            // En localhost el cliente regresa con el botón "Volver al sitio".
            if (str_starts_with($configMP["base_url"], "https://")) {
                $preferencia["auto_return"] = "approved";
            }

            $respuestaMP = (new PreferenceClient())->create($preferencia);

            if (empty($respuestaMP->init_point)) {
                throw new RuntimeException("Mercado Pago no devolvió un link de pago.");
            }

            $stmtPreferencia = $conexion->prepare("
                UPDATE payments
                SET mp_preference_id = :preference_id
                WHERE id = :payment_id
            ");

            $stmtPreferencia->execute([
                "preference_id" => $respuestaMP->id,
                "payment_id" => $paymentId
            ]);

            $linkMercadoPago = $respuestaMP->init_point;

        } catch (MPApiException $e) {

            error_log(
                "Mercado Pago rechazó la preferencia: " .
                json_encode($e->getApiResponse()->getContent(), JSON_UNESCAPED_UNICODE)
            );

            throw new Exception(
                "No fue posible generar el pago con Mercado Pago. " .
                "Intenta de nuevo o elige otro método de pago."
            );

        } catch (PDOException $e) {

            throw $e;

        } catch (Throwable $e) {

            error_log("Error con Mercado Pago: " . $e->getMessage());

            throw new Exception(
                "No fue posible conectar con Mercado Pago. " .
                "Intenta de nuevo o elige otro método de pago."
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CONFIRMAR TRANSACCIÓN
    |--------------------------------------------------------------------------
    */

    $conexion->commit();

    responder(
        true,
        "El pedido se registró correctamente.",
        201,
        [
            "order_id" => $orderId,
            "order_number" => $orderNumber,
            "total" => $total,
            "status" => "pending",
            "payment_id" => $paymentId,
            "payment_method" => $metodoPagoBD,
            "payment_status" => "pending",
            "delivery_method" => $metodoEntregaBD,
            "delivery_address" => $direccionFinal,
            "delivery_date" => $fechaEntrega,
            "delivery_time" => $horarioEntrega,
            "mp_init_point" => $linkMercadoPago
        ]
    );

} catch (PDOException $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log("Error al registrar pedido: " . $e->getMessage());

    responder(
        false,
        "Ocurrió un error en la base de datos al registrar el pedido.",
        500
    );

} catch (Throwable $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log("Error al registrar pedido: " . $e->getMessage());

    responder(
        false,
        $e->getMessage(),
        400
    );
}
