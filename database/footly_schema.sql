-- ============================================================
-- Footly: estructura de la base de datos y catálogo inicial
-- ============================================================
-- Script de inicialización para Docker (y para XAMPP).
-- Incluye todas las tablas, sus relaciones y el catálogo de
-- productos y variantes. NO incluye usuarios, clientes, pedidos
-- ni pagos, porque son datos personales que no deben publicarse.
-- El primer administrador se crea desde crear_admin.php.
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `footly`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `customers`
--

CREATE TABLE `customers` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `customer_type` enum('particular','business') NOT NULL,
  `phone` varchar(25) DEFAULT NULL,
  `company_name` varchar(150) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `inventory_movements`
--

CREATE TABLE `inventory_movements` (
  `id` int(10) UNSIGNED NOT NULL,
  `variant_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `order_id` int(10) UNSIGNED DEFAULT NULL,
  `movement_type` enum('in','out','adjustment') NOT NULL,
  `quantity` int(11) NOT NULL,
  `stock_before` int(10) UNSIGNED DEFAULT NULL,
  `stock_after` int(10) UNSIGNED DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `orders`
--

CREATE TABLE `orders` (
  `id` int(10) UNSIGNED NOT NULL,
  `order_number` varchar(30) NOT NULL,
  `customer_id` int(10) UNSIGNED NOT NULL,
  `order_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` enum('pending','confirmed','preparing','ready','delivered','cancelled','completed') NOT NULL DEFAULT 'pending',
  `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `delivery_method` varchar(20) DEFAULT NULL,
  `delivery_address` varchar(255) DEFAULT NULL,
  `delivery_date` date DEFAULT NULL,
  `delivery_time` time DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `order_items`
--

CREATE TABLE `order_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `variant_id` int(10) UNSIGNED NOT NULL,
  `product_name` varchar(150) NOT NULL,
  `variant_description` varchar(80) DEFAULT NULL,
  `quantity` int(10) UNSIGNED NOT NULL,
  `unit_price` decimal(10,2) NOT NULL,
  `subtotal` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `payments`
--

CREATE TABLE `payments` (
  `id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `method` enum('cash','transfer','card','other') NOT NULL DEFAULT 'other',
  `status` enum('pending','paid','refunded','cancelled') NOT NULL DEFAULT 'pending',
  `payment_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `notes` varchar(255) DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `products`
--

CREATE TABLE `products` (
  `id` int(10) UNSIGNED NOT NULL,
  `code` varchar(30) NOT NULL,
  `model` varchar(120) NOT NULL,
  `brand` varchar(80) NOT NULL,
  `category` varchar(80) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `image_url` varchar(500) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `products`
--

INSERT INTO `products` (`id`, `code`, `model`, `brand`, `category`, `description`, `image_url`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'NR-001', 'Air Red', 'Footly', 'deportivo', 'Si hay medio numeros', NULL, 1, '2026-11-12 16:55:15', '2026-11-16 18:38:19'),
(2, 'NR-002', 'Classic White', 'Footly', 'casual', 'Diseño versátil y sencillo.', 'https://images.unsplash.com/photo-1552346154-21d32810aba3?auto=format&fit=crop&w=700&q=80', 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(3, 'NR-003', 'Street Black', 'Footly', 'urbano', 'Calzado de estilo urbano.', 'https://images.unsplash.com/photo-1495555961986-6d4c1ecb7be3?auto=format&fit=crop&w=700&q=80', 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(4, 'NR-004', 'Run Active', 'Footly', 'running', 'Modelo deportivo para actividades.', 'https://images.unsplash.com/photo-1460353581641-37baddab0fa2?auto=format&fit=crop&w=700&q=80', 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(5, 'NR-005', 'Urban Light', 'Footly', 'casual', 'Diseño moderno y minimalista.', 'https://images.unsplash.com/photo-1551107696-a4b0c5a0d9a2?auto=format&fit=crop&w=700&q=80', 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(6, 'NR-006', 'Sport Flex', 'Footly', 'deportivo', 'Calzado cómodo y deportivo.', 'https://images.unsplash.com/photo-1539185441755-769473a23570?auto=format&fit=crop&w=700&q=80', 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `product_favorites`
--

CREATE TABLE `product_favorites` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `product_id` int(10) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `product_variants`
--

CREATE TABLE `product_variants` (
  `id` int(10) UNSIGNED NOT NULL,
  `product_id` int(10) UNSIGNED NOT NULL,
  `sku` varchar(50) NOT NULL,
  `size` varchar(15) NOT NULL,
  `color` varchar(40) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `stock` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `min_stock` int(10) UNSIGNED NOT NULL DEFAULT 5,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `product_variants`
--

INSERT INTO `product_variants` (`id`, `product_id`, `sku`, `size`, `color`, `price`, `stock`, `min_stock`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 1, 'NR-001-28', '28', 'Rojo', 1899.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(2, 1, 'NR-001-27', '27', 'Rojo', 1899.00, 3, 5, 1, '2026-11-12 16:55:15', '2026-11-15 04:27:34'),
(3, 1, 'NR-001-26', '26', 'Rojo', 1899.00, 4, 5, 1, '2026-11-12 16:55:15', '2026-11-15 03:42:32'),
(4, 1, 'NR-001-25', '25', 'Rojo', 1899.00, 4, 5, 1, '2026-11-12 16:55:15', '2026-11-16 23:07:42'),
(5, 1, 'NR-001-24', '24', 'Rojo', 1899.00, 7, 5, 1, '2026-11-12 16:55:15', '2026-11-16 05:20:37'),
(6, 1, 'NR-001-23', '23', 'Rojo', 1899.00, 5, 5, 1, '2026-11-12 16:55:15', '2026-11-16 05:02:33'),
(7, 2, 'NR-002-28', '28', 'Blanco', 1499.00, 1, 5, 1, '2026-11-12 16:55:15', '2026-11-16 06:37:38'),
(8, 2, 'NR-002-27', '27', 'Blanco', 1499.00, 3, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(9, 2, 'NR-002-26', '26', 'Blanco', 1499.00, 5, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(10, 2, 'NR-002-25', '25', 'Blanco', 1499.00, 8, 5, 1, '2026-11-12 16:55:15', '2026-11-17 00:24:00'),
(11, 2, 'NR-002-24', '24', 'Blanco', 1499.00, 2, 5, 1, '2026-11-12 16:55:15', '2026-11-17 16:34:08'),
(12, 2, 'NR-002-23', '23', 'Blanco', 1499.00, 4, 5, 1, '2026-11-12 16:55:15', '2026-11-16 04:44:24'),
(13, 3, 'NR-003-28', '28', 'Negro', 1699.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(14, 3, 'NR-003-27', '27', 'Negro', 1699.00, 2, 5, 1, '2026-11-12 16:55:15', '2026-11-16 04:44:07'),
(15, 3, 'NR-003-26', '26', 'Negro', 1699.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(16, 3, 'NR-003-25', '25', 'Negro', 1699.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(17, 3, 'NR-003-24', '24', 'Negro', 1699.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-16 05:07:31'),
(18, 3, 'NR-003-23', '23', 'Negro', 1699.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(19, 4, 'NR-004-28', '28', 'Multicolor', 1799.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(20, 4, 'NR-004-27', '27', 'Multicolor', 1799.00, 2, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(21, 4, 'NR-004-26', '26', 'Multicolor', 1799.00, 4, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(22, 4, 'NR-004-25', '25', 'Multicolor', 1799.00, 6, 5, 1, '2026-11-12 16:55:15', '2026-11-16 05:43:08'),
(23, 4, 'NR-004-24', '24', 'Multicolor', 1799.00, 3, 5, 1, '2026-11-12 16:55:15', '2026-11-17 02:02:00'),
(24, 4, 'NR-004-23', '23', 'Multicolor', 1799.00, 3, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(25, 5, 'NR-005-28', '28', 'Claro', 1599.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(26, 5, 'NR-005-27', '27', 'Claro', 1599.00, 3, 5, 1, '2026-11-12 16:55:15', '2026-11-17 01:55:09'),
(27, 5, 'NR-005-26', '26', 'Claro', 1599.00, 0, 5, 0, '2026-11-12 16:55:15', '2026-11-16 18:43:58'),
(28, 5, 'NR-005-25', '25', 'Claro', 1599.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(29, 5, 'NR-005-24', '24', 'Claro', 1599.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(30, 5, 'NR-005-23', '23', 'Claro', 1599.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(31, 6, 'NR-006-28', '28', 'Varios', 1899.00, 0, 5, 0, '2026-11-12 16:55:15', '2026-11-16 18:44:22'),
(32, 6, 'NR-006-27', '27', 'Varios', 1899.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(33, 6, 'NR-006-26', '26', 'Varios', 1899.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-12 16:55:15'),
(34, 6, 'NR-006-25', '25', 'Varios', 1899.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-17 02:35:59'),
(35, 6, 'NR-006-24', '24', 'Varios', 1899.00, 2, 5, 1, '2026-11-12 16:55:15', '2026-11-16 06:06:46'),
(36, 6, 'NR-006-23', '23', 'Varios', 1899.00, 0, 5, 1, '2026-11-12 16:55:15', '2026-11-17 02:41:26');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(25) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','customer') NOT NULL DEFAULT 'customer',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `customers`
--
ALTER TABLE `customers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`);

--
-- Indices de la tabla `inventory_movements`
--
ALTER TABLE `inventory_movements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_movements_user` (`user_id`),
  ADD KEY `fk_movements_order` (`order_id`),
  ADD KEY `idx_movements_variant` (`variant_id`),
  ADD KEY `idx_movements_date` (`created_at`);

--
-- Indices de la tabla `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_number` (`order_number`),
  ADD KEY `idx_orders_customer` (`customer_id`),
  ADD KEY `idx_orders_status` (`status`),
  ADD KEY `idx_orders_date` (`order_date`);

--
-- Indices de la tabla `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_order_items_order` (`order_id`),
  ADD KEY `idx_order_items_variant` (`variant_id`);

--
-- Indices de la tabla `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_payments_order` (`order_id`),
  ADD KEY `idx_payments_status` (`status`);

--
-- Indices de la tabla `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`),
  ADD KEY `idx_products_active` (`is_active`),
  ADD KEY `idx_products_category` (`category`);

--
-- Indices de la tabla `product_favorites`
--
ALTER TABLE `product_favorites`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_user_product` (`user_id`,`product_id`),
  ADD KEY `fk_favorites_product` (`product_id`);

--
-- Indices de la tabla `product_variants`
--
ALTER TABLE `product_variants`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `sku` (`sku`),
  ADD UNIQUE KEY `uq_product_size_color` (`product_id`,`size`,`color`),
  ADD KEY `idx_variants_active` (`is_active`),
  ADD KEY `idx_variants_stock` (`stock`);

--
-- Indices de la tabla `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `uq_users_username` (`username`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `customers`
--
ALTER TABLE `customers`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `inventory_movements`
--
ALTER TABLE `inventory_movements`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `order_items`
--
ALTER TABLE `order_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `products`
--
ALTER TABLE `products`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT de la tabla `product_favorites`
--
ALTER TABLE `product_favorites`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `product_variants`
--
ALTER TABLE `product_variants`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=37;

--
-- AUTO_INCREMENT de la tabla `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `customers`
--
ALTER TABLE `customers`
  ADD CONSTRAINT `fk_customers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Filtros para la tabla `inventory_movements`
--
ALTER TABLE `inventory_movements`
  ADD CONSTRAINT `fk_movements_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_movements_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_movements_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `fk_orders_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_order_items_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_payments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `product_favorites`
--
ALTER TABLE `product_favorites`
  ADD CONSTRAINT `fk_favorites_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_favorites_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Filtros para la tabla `product_variants`
--
ALTER TABLE `product_variants`
  ADD CONSTRAINT `fk_variants_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON UPDATE CASCADE;
-- ------------------------------------------------------------
-- Soporte para pagos con Mercado Pago
-- ------------------------------------------------------------
ALTER TABLE `payments`
  MODIFY `method` ENUM('cash','transfer','card','other','mercadopago')
    NOT NULL DEFAULT 'other',
  ADD COLUMN `mp_preference_id` VARCHAR(100) DEFAULT NULL AFTER `notes`,
  ADD COLUMN `mp_payment_id` VARCHAR(50) DEFAULT NULL AFTER `mp_preference_id`,
  ADD COLUMN `mp_status` VARCHAR(30) DEFAULT NULL AFTER `mp_payment_id`;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
