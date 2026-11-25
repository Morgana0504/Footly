# Imagen base: PHP 8.2 con el servidor web Apache ya configurado.
FROM php:8.2-apache

# Zona horaria de México para fechas de pedidos y pagos.
ENV TZ=America/Mexico_City

# Herramientas del sistema que necesitan las extensiones de PHP
# y Composer (unzip para descomprimir las librerías).
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libpng-dev libjpeg62-turbo-dev libfreetype6-dev unzip \
    && rm -rf /var/lib/apt/lists/*

# Extensiones de PHP: pdo_mysql para conectarse a MySQL
# y gd para procesar imágenes en los comprobantes PDF.
RUN docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install pdo_mysql gd

# Configuración de PHP para la aplicación:
# - zona horaria de México;
# - búfer de salida, igual que en XAMPP;
# - los errores no se muestran al usuario, se guardan en el registro.
RUN { \
        echo "date.timezone=America/Mexico_City"; \
        echo "output_buffering=4096"; \
        echo "display_errors=Off"; \
        echo "log_errors=On"; \
    } > /usr/local/etc/php/conf.d/footly.ini

# Composer, copiado desde su imagen oficial.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Carpeta donde Apache publica el sitio.
WORKDIR /var/www/html

# Primero solo las dependencias: si no cambian, Docker reutiliza
# esta capa y la construcción es más rápida.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Después, el código de la aplicación (.dockerignore excluye
# las credenciales locales, vendor y archivos temporales).
COPY . .

# Apache (usuario www-data) debe poder escribir los comprobantes PDF.
RUN mkdir -p storage/comprobantes \
    && chown -R www-data:www-data storage

# Puerto en el que Apache atiende dentro del contenedor.
EXPOSE 80
