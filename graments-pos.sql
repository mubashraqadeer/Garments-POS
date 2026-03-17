-- phpMyAdmin SQL Dump
-- version 5.2.0
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Feb 13, 2026 at 09:30 AM
-- Server version: 8.0.30
-- PHP Version: 8.1.10

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `graments-pos`
--

-- --------------------------------------------------------

--
-- Table structure for table `audit_log`
--

CREATE TABLE `audit_log` (
  `id` int NOT NULL,
  `user_id` int DEFAULT NULL,
  `action` varchar(100) DEFAULT NULL,
  `details` text,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `audit_log`
--

INSERT INTO `audit_log` (`id`, `user_id`, `action`, `details`, `ip_address`, `user_agent`, `created_at`) VALUES
(104, 1, 'login', 'User logged in successfully', '::1', NULL, '2026-01-12 05:45:08'),
(105, 1, 'Category added: Rice (ID: 11)', NULL, '::1', NULL, '2026-01-12 05:46:11'),
(106, 1, 'Product added: super (ID: 21) with barcode: 08900111', NULL, '::1', NULL, '2026-01-12 05:48:05'),
(107, 1, 'Product added: Shoe shine (ID: 22) with barcode: 6068357302387', NULL, '::1', NULL, '2026-01-12 06:01:07'),
(108, 1, 'Product added: mmm (ID: 23) with scanned barcode: 3585229424480', NULL, '::1', NULL, '2026-01-12 07:06:30'),
(109, 1, 'Product updated: mmm (ID: 23) with barcode: 3585229424480', NULL, '::1', NULL, '2026-01-12 07:06:53'),
(110, 1, 'Category added: biscuits (ID: 12)', NULL, '::1', NULL, '2026-01-12 09:25:39'),
(111, 1, 'Product added: party (ID: 24) with scanned barcode: 8964002527496', NULL, '::1', NULL, '2026-01-12 09:26:54'),
(112, 1, 'login', 'User logged in successfully', '::1', NULL, '2026-01-13 04:57:15'),
(113, 1, 'login', 'User logged in successfully', '::1', NULL, '2026-01-14 04:51:51'),
(114, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 04:51:42'),
(115, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 05:58:26'),
(116, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 06:00:46'),
(117, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 08:59:16'),
(118, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 08:59:59'),
(119, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 09:02:22'),
(120, 1, 'Product added: www (ID: 25) with scanned barcode: 9876543246781', NULL, '127.0.0.1', NULL, '2026-01-15 09:03:09'),
(121, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 09:09:37'),
(122, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 09:09:56'),
(123, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 09:16:28'),
(124, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 09:19:48'),
(125, 1, 'Product updated: xyz (ID: 25) with barcode: 9876543246781', NULL, '127.0.0.1', NULL, '2026-01-15 09:20:10'),
(126, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 09:22:39'),
(127, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 09:56:45'),
(128, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 11:00:07'),
(129, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-15 11:24:08'),
(130, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-16 04:44:23'),
(131, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-16 07:19:36'),
(132, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-16 08:51:18'),
(133, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-16 08:52:07'),
(134, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-16 08:54:19'),
(135, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-16 08:54:52'),
(136, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 05:37:56'),
(137, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:24:39'),
(138, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:30:46'),
(139, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:32:21'),
(140, 2, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:34:56'),
(141, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:36:16'),
(142, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:36:28'),
(143, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:36:40'),
(144, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:37:03'),
(145, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:40:05'),
(146, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:48:11'),
(147, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:50:24'),
(148, 1, 'Product updated: xyz111 (ID: 25) with barcode: 9876543246781', NULL, '127.0.0.1', NULL, '2026-01-19 07:50:41'),
(149, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:51:44'),
(150, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:52:57'),
(151, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:54:29'),
(152, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:54:41'),
(153, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 07:55:15'),
(154, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 08:14:19'),
(155, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 08:21:59'),
(156, 1, 'login', 'User logged in successfully', '127.0.0.1', NULL, '2026-01-19 08:25:33'),
(157, 1, 'login', 'User logged in successfully', '::1', NULL, '2026-01-27 05:33:05'),
(158, 1, 'login', 'User logged in successfully', '::1', NULL, '2026-01-27 06:56:05'),
(159, 1, 'login', 'User logged in successfully', '::1', NULL, '2026-01-27 07:54:29'),
(160, 1, 'login', 'User logged in successfully', '::1', NULL, '2026-01-27 08:18:46'),
(161, 2, 'login', 'User logged in successfully', '::1', NULL, '2026-01-27 10:53:34'),
(162, 1, 'login', 'User logged in successfully', '::1', NULL, '2026-01-27 10:53:53'),
(163, 1, 'login', 'User logged in successfully', '::1', NULL, '2026-01-28 04:49:02'),
(164, 1, 'login', 'User logged in successfully', '::1', NULL, '2026-01-28 07:53:39'),
(165, 1, 'Product updated: party (ID: 24) with barcode: 8964002527496', NULL, '::1', NULL, '2026-01-28 08:50:34'),
(166, 2, 'login', 'User logged in successfully', '::1', NULL, '2026-01-28 10:13:06'),
(167, 1, 'login', 'User logged in successfully', '::1', NULL, '2026-01-28 10:36:28'),
(168, 1, 'Product updated: xyz (ID: 26) with barcode: 1768974530036', NULL, '::1', NULL, '2026-01-28 11:20:13');

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` int NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `invoice_items`
--

CREATE TABLE `invoice_items` (
  `id` int NOT NULL,
  `invoice_id` int NOT NULL,
  `product_id` int NOT NULL,
  `quantity` int NOT NULL,
  `cost` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int NOT NULL,
  `product_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `brand` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supplier_id` int DEFAULT NULL,
  `purchase_price` decimal(10,2) NOT NULL,
  `sale_price` decimal(10,2) NOT NULL,
  `quantity` int DEFAULT '0',
  `min_stock_alert` int DEFAULT '10',
  `low_stock_warning` tinyint(1) DEFAULT '0',
  `barcode` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `category_id` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `purchase_orders`
--

CREATE TABLE `purchase_orders` (
  `id` int NOT NULL,
  `po_number` varchar(50) DEFAULT NULL,
  `supplier_id` int NOT NULL,
  `order_number` varchar(50) NOT NULL,
  `order_date` date NOT NULL,
  `expected_delivery_date` date DEFAULT NULL,
  `total_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `discount` decimal(15,2) DEFAULT '0.00',
  `tax` decimal(15,2) DEFAULT '0.00',
  `shipping_charges` decimal(15,2) DEFAULT '0.00',
  `final_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `items` text,
  `notes` text,
  `created_by` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `status` varchar(20) DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `returns`
--

CREATE TABLE `returns` (
  `id` int NOT NULL,
  `invoice_no` varchar(100) NOT NULL,
  `product_id` int DEFAULT NULL,
  `returned_quantity` int NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `action` varchar(100) DEFAULT 'refund',
  `exchanged_with_product_id` int DEFAULT NULL,
  `processed_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sales`
--

CREATE TABLE `sales` (
  `id` int NOT NULL,
  `invoice_no` varchar(100) NOT NULL,
  `user_id` int DEFAULT NULL,
  `subtotal` decimal(10,2) DEFAULT NULL,
  `discount` decimal(10,2) DEFAULT '0.00',
  `tax` decimal(10,2) DEFAULT '0.00',
  `grand_total` decimal(10,2) NOT NULL,
  `payment_method` enum('cash','card','online','split') DEFAULT 'cash',
  `sale_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sale_items`
--

CREATE TABLE `sale_items` (
  `id` int NOT NULL,
  `sale_id` int DEFAULT NULL,
  `product_id` int DEFAULT NULL,
  `quantity` int NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` int NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `updated_at`) VALUES
(1, 'tax_rate', '5', '2026-01-23 08:31:41'),
(2, 'currency_symbol', 'PKR', '2026-01-22 10:26:59'),
(3, 'site_name', 'Garments Store POS', '2026-01-22 10:26:59'),
(4, 'barcode_type', 'Code128', '2026-02-12 10:58:26'),
(5, 'barcode_width', '2', '2026-01-22 10:28:09'),
(6, 'barcode_height', '50', '2026-01-22 10:28:09'),
(7, 'show_barcode_text', '0', '2026-01-22 10:28:09'),
(12, 'invoice_prefix', 'INV', '2026-01-22 10:31:51'),
(13, 'company_name', 'modern garments', '2026-01-22 10:31:51'),
(14, 'company_address', 'Gujranwala ,pakistan', '2026-01-22 10:37:51'),
(15, 'company_phone', '09234567892', '2026-01-22 10:31:51'),
(16, 'company_email', 'moderngarments@gmail.com', '2026-01-22 10:31:51'),
(30, 'invoice_logo', 'uploads/invoice_logo_1769078289.png', '2026-01-22 10:38:09');

-- --------------------------------------------------------

--
-- Table structure for table `suppliers`
--

CREATE TABLE `suppliers` (
  `id` int NOT NULL,
  `name` varchar(255) NOT NULL,
  `company` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(50) NOT NULL,
  `address` text,
  `balance` decimal(15,2) DEFAULT '0.00',
  `city` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','cashier') DEFAULT 'cashier',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `role`, `created_at`) VALUES
(1, 'admin', '$2y$10$Do9Aw2FMWbUnZpmDTgPnqurkTv1v3hWD8NK4bhnFlISF.NhTQEaIC', 'admin', '2026-01-20 06:34:32'),
(2, 'cashier', '$2y$10$gTmjwISvwZdha.9klYGf3u.t0vSOycKVLKnAlK/eFNYsvnq4re61a', 'cashier', '2026-01-20 06:35:22');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `invoice_items`
--
ALTER TABLE `invoice_items`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `barcode` (`barcode`),
  ADD KEY `category_id` (`category_id`),
  ADD KEY `supplier_id` (`supplier_id`);

--
-- Indexes for table `purchase_orders`
--
ALTER TABLE `purchase_orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_number` (`order_number`),
  ADD UNIQUE KEY `po_number` (`po_number`),
  ADD KEY `supplier_id` (`supplier_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `returns`
--
ALTER TABLE `returns`
  ADD PRIMARY KEY (`id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indexes for table `sales`
--
ALTER TABLE `sales`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `invoice_no` (`invoice_no`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `sale_items`
--
ALTER TABLE `sale_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sale_id` (`sale_id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `suppliers`
--
ALTER TABLE `suppliers`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `invoice_items`
--
ALTER TABLE `invoice_items`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `purchase_orders`
--
ALTER TABLE `purchase_orders`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `returns`
--
ALTER TABLE `returns`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `sales`
--
ALTER TABLE `sales`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=50;

--
-- AUTO_INCREMENT for table `sale_items`
--
ALTER TABLE `sale_items`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=41;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=81;

--
-- AUTO_INCREMENT for table `suppliers`
--
ALTER TABLE `suppliers`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `products`
--
ALTER TABLE `products`
  ADD CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `products_ibfk_2` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `purchase_orders`
--
ALTER TABLE `purchase_orders`
  ADD CONSTRAINT `purchase_orders_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `purchase_orders_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `returns`
--
ALTER TABLE `returns`
  ADD CONSTRAINT `returns_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);

--
-- Constraints for table `sales`
--
ALTER TABLE `sales`
  ADD CONSTRAINT `sales_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `sale_items`
--
ALTER TABLE `sale_items`
  ADD CONSTRAINT `sale_items_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `sale_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
