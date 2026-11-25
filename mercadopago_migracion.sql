-- ==========================================================
-- Footly: soporte para pagos con Mercado Pago
-- ==========================================================
-- Ejecutar una sola vez sobre la base de datos `footly`.
--
-- 1. Agrega "mercadopago" a los métodos de pago permitidos.
-- 2. Agrega columnas para guardar la referencia de Mercado Pago:
--    - mp_preference_id: identificador del link de pago generado.
--    - mp_payment_id:    identificador del pago realizado.
--    - mp_status:        estado reportado por Mercado Pago
--                        (approved, pending, rejected, etc.).
-- ==========================================================

ALTER TABLE `payments`
  MODIFY `method` ENUM('cash','transfer','card','other','mercadopago')
    NOT NULL DEFAULT 'other',
  ADD COLUMN `mp_preference_id` VARCHAR(100) DEFAULT NULL AFTER `notes`,
  ADD COLUMN `mp_payment_id` VARCHAR(50) DEFAULT NULL AFTER `mp_preference_id`,
  ADD COLUMN `mp_status` VARCHAR(30) DEFAULT NULL AFTER `mp_payment_id`;
