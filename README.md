# FOOTLY
## Sistema de gestión y distribución de calzado

Footly es una plataforma web diseñada para administrar el catálogo de productos, clientes, pedidos, pagos e inventario de una distribuidora de calzado.

El sistema centraliza las operaciones comerciales, facilita el seguimiento de pedidos y permite consultar productos y gestionar las actividades administrativas desde una sola plataforma.

---

## 1. Tecnologías utilizadas

- PHP 8.2
- MySQL / MariaDB
- HTML5
- CSS3
- JavaScript
- PDO
- Composer
- Dompdf
- PHPMailer
- XAMPP
- Visual Studio Code

## 2. Requisitos de instalación

Antes de ejecutar Footly, es necesario contar con los siguientes programas:

1. XAMPP con PHP 8.2.x y MariaDB.
2. Composer.
3. Visual Studio Code (recomendado).

En XAMPP deben estar habilitados los servicios de Apache y MySQL.

### Extensiones PHP necesarias

- PDO
- pdo_mysql
- mbstring
- dom
- gd
- openssl
- fileinfo

## 3. Instalación en Windows

### Paso 1. Copiar el proyecto

Copiar la carpeta del proyecto dentro del directorio:

`C:\xampp\htdocs\`

La ruta final debe quedar así:

`C:\xampp\htdocs\Footly`

### Paso 2. Crear e importar la base de datos

1. Iniciar Apache y MySQL desde el panel de control de XAMPP.
2. Abrir `http://localhost/phpmyadmin/`.
3. Crear una base de datos llamada `footly`.
4. Seleccionar la codificación `utf8mb4`.
5. Entrar en la base de datos creada.
6. Seleccionar la opción **Importar**.
7. Elegir el archivo `footly.sql`, ubicado en la raíz del proyecto.
8. Ejecutar la importación.

**Nota:** El respaldo SQL incluye cuentas y registros de prueba para facilitar las pruebas del sistema. Las contraseñas se encuentran almacenadas mediante hashes. Estos datos están destinados exclusivamente al entorno de desarrollo y pruebas.

### Paso 3. Configurar la conexión a MySQL

Dentro de la carpeta `config`, copiar el archivo:

`database.example.php`

Crear una copia con el nombre:

`database.local.php`

Abrir `database.local.php` y configurar las credenciales de MySQL correspondientes a la computadora local.

Ejemplo de configuración:

```php
<?php

return [
    'host' => 'localhost',
    'dbname' => 'footly',
    'username' => 'root',
    'password' => ''
];
```

La contraseña debe corresponder a la configuración local de MySQL. Si se utiliza la configuración predeterminada de XAMPP, normalmente el usuario es `root` y la contraseña está vacía.

### Paso 4. Instalar las dependencias

Abrir una terminal en la carpeta raíz del proyecto y ejecutar:

`composer install`

Este comando instalará las dependencias registradas en `composer.lock`, incluyendo:

- Dompdf: generación de comprobantes en formato PDF.
- PHPMailer: envío de correos electrónicos.

### Paso 5. Ejecutar Footly

1. Comprobar que Apache y MySQL estén iniciados en XAMPP.
2. Abrir el navegador.
3. Ingresar a:

`http://localhost/Footly/`

El sistema estará disponible para su utilización.

---

## 4. Configuración del correo electrónico

El envío de comprobantes por correo electrónico requiere una cuenta SMTP configurada.

Para habilitar esta funcionalidad:

1. Copiar el archivo `config/mail.example.php`.
2. Crear una copia llamada `config/mail.local.php`.
3. Configurar el servidor SMTP, puerto, cifrado, correo electrónico y contraseña de aplicación.

Para Gmail se utiliza normalmente:

- Servidor: `smtp.gmail.com`
- Puerto: `587`
- Cifrado: `tls`

**Importante:** Cada integrante debe configurar sus propias credenciales SMTP. No se deben compartir contraseñas de correo ni archivos de configuración que contengan credenciales personales.

Sin esta configuración, el resto del sistema puede utilizarse, pero el envío de comprobantes por correo electrónico no estará disponible.

---

## 5. Módulos principales

Footly integra los siguientes módulos y funcionalidades:

- Inicio y autenticación de usuarios.
- Catálogo de productos.
- Gestión de clientes.
- Gestión de pedidos.
- Administración de pagos.
- Control de inventario.
- Gestión de variantes de productos.
- Productos favoritos.
- Generación y descarga de comprobantes PDF.
- Envío de comprobantes por correo electrónico.

## 6. Estructura del proyecto

- `api/`: operaciones y servicios del sistema.
- `CSS/`: hojas de estilos.
- `config/`: archivos de configuración y conexión.
- `includes/mail/`: servicios de correo electrónico.
- `includes/pdf/`: funciones para generar comprobantes.
- `storage/comprobantes/`: almacenamiento de comprobantes generados.
- `Documentación/`: documentación complementaria del proyecto.
- `vendor/`: dependencias instaladas mediante Composer.

## 7. Consideraciones para el equipo de desarrollo

- Cada integrante debe configurar sus propios datos de conexión a MySQL.
- No compartir archivos `database.local.php` ni `mail.local.php`.
- No incluir contraseñas, tokens o credenciales personales en el repositorio.
- Utilizar los registros incluidos en `footly.sql` exclusivamente para pruebas.
- Mantener actualizado el respaldo SQL cuando se realicen cambios estructurales en la base de datos.
- Si se modifica `composer.json`, actualizar también `composer.lock`.
- Los comprobantes PDF pueden generarse nuevamente desde el sistema.
- Cada integrante debe trabajar con una copia local del proyecto y su propia configuración.

---

**FOOTLY — Sistema de gestión y distribución de calzado.**