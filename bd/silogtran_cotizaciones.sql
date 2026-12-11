-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1:3307
-- Tiempo de generación: 11-12-2026 a las 10:23:00
-- Versión del servidor: 10.4.32-MariaDB
-- Versión de PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `plexa_core`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `silogtran_cotizaciones`
--

CREATE TABLE `silogtran_cotizaciones` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `radicado` varchar(30) NOT NULL,
  `nit_cliente` varchar(20) DEFAULT NULL,
  `empresa` varchar(150) NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `email` varchar(150) NOT NULL,
  `celular` varchar(30) NOT NULL,
  `origen` varchar(120) NOT NULL,
  `destino` varchar(120) NOT NULL,
  `ruta` varchar(255) NOT NULL,
  `observaciones` text DEFAULT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'Radicado',
  `respuesta` text DEFAULT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `silogtran_cotizaciones`
--
ALTER TABLE `silogtran_cotizaciones`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `silogtran_cotizaciones_radicado_unique` (`radicado`),
  ADD KEY `silogtran_cotizaciones_nit_cliente_index` (`nit_cliente`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `silogtran_cotizaciones`
--
ALTER TABLE `silogtran_cotizaciones`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
