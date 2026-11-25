<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| CONFIGURACIÓN DE MERCADO PAGO
|--------------------------------------------------------------------------
| Las credenciales se leen primero de variables de entorno (útil para
| Docker) y, si no existen, del archivo local config/mercadopago.local.php,
| que no se sube al repositorio.
*/

require_once __DIR__ . '/../../vendor/autoload.php';

use MercadoPago\MercadoPagoConfig;

function obtenerConfiguracionMercadoPago(): array
{
    static $configuracion = null;

    if ($configuracion !== null) {
        return $configuracion;
    }

    $rutaLocal = __DIR__ . '/../../config/mercadopago.local.php';

    $local = file_exists($rutaLocal) ? require $rutaLocal : [];

    if (!is_array($local)) {
        $local = [];
    }

    $configuracion = [
        'access_token' => getenv('MP_ACCESS_TOKEN') ?: ($local['access_token'] ?? ''),
        'public_key' => getenv('MP_PUBLIC_KEY') ?: ($local['public_key'] ?? ''),
        'base_url' => rtrim(
            getenv('MP_BASE_URL') ?: ($local['base_url'] ?? 'http://localhost/Footly'),
            '/'
        )
    ];

    return $configuracion;
}

/**
 * Configura la librería con el Access Token y devuelve la configuración.
 * Lanza una excepción si las credenciales no están configuradas.
 */
function inicializarMercadoPago(): array
{
    $configuracion = obtenerConfiguracionMercadoPago();

    if ($configuracion['access_token'] === '') {
        throw new RuntimeException(
            'Mercado Pago no está configurado. Falta el Access Token en config/mercadopago.local.php.'
        );
    }

    MercadoPagoConfig::setAccessToken($configuracion['access_token']);

    return $configuracion;
}
