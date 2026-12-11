-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Хост: 127.0.0.1
-- Час створення: Гру 11 2026 р., 15:49
-- Версія сервера: 10.4.32-MariaDB
-- Версія PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- База даних: `cyberfix_db`
--

-- --------------------------------------------------------

--
-- Структура таблиці `admins`
--

CREATE TABLE `admins` (
  `admin_id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('Operator','Engineer','Superadmin','Accountant') NOT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп даних таблиці `admins`
--

INSERT INTO `admins` (`admin_id`, `employee_id`, `username`, `password`, `role`, `created_at`) VALUES
(1, 8, 'alex.admin', '$2y$10$KMNBhPOaCFe4BjXqR1JJ7OT2YxVjYZhNyFEpcU2Snu.lMVOGXY/Ea', 'Superadmin', '2026-11-11 11:17:34'),
(2, 6, 'olena.op', '$2y$10$/Sv4Bkc6ql9tbnKDIIZcE.HxxOBdgs5ixgJ1su8/PLRJ/8JwgGna2', 'Operator', '2026-11-14 10:57:50'),
(4, 2, 'Mark.eng', '$2y$10$15DCPeVPIu5Pj1gIv1n5IOTPcUOcjcTtUyWu8kQJINCFamxvb9Hbu', 'Engineer', '2026-11-14 15:51:45'),
(7, 13, 'iryna.op', '$2y$10$HMMiRGhsCVtnTYnxFn1kQ..bx.HDMcj1G.1FFrIxQi0WUPY9vPMPu', 'Operator', '2026-11-14 15:58:19'),
(8, 15, 'Natali.acc', '$2y$10$Y3BdjTpuXOY3OEQUmDsMtuzaRwtboxj9/sbYE09pylPbmumAvMHkK', 'Accountant', '2026-11-24 19:48:53'),
(9, 10, 'taras.eng', '$2y$10$MQ5VNBuOsTMsnCPuVZLqveA66V2Z1J34qTon9qELwAVHUraXr3aDq', 'Engineer', '2026-12-09 16:27:10');

-- --------------------------------------------------------

--
-- Структура таблиці `applied_services`
--

CREATE TABLE `applied_services` (
  `applied_service_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `device_id` int(11) NOT NULL,
  `issue_id` int(11) DEFAULT NULL,
  `service_id` int(11) NOT NULL,
  `start_date` datetime DEFAULT current_timestamp(),
  `result_status` enum('Successful','Failed_Needs_Another_Service','In_Testing') NOT NULL DEFAULT 'In_Testing',
  `completion_date` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп даних таблиці `applied_services`
--

INSERT INTO `applied_services` (`applied_service_id`, `order_id`, `device_id`, `issue_id`, `service_id`, `start_date`, `result_status`, `completion_date`) VALUES
(1, 1, 1, 1, 1, '2026-11-10 10:59:49', 'In_Testing', NULL),
(2, 51, 2, 2, 2, '2026-11-10 10:59:49', 'In_Testing', NULL),
(3, 61, 3, 3, 3, '2026-11-10 10:59:49', 'In_Testing', NULL),
(4, 70, 4, 4, 6, '2026-11-10 10:59:49', 'Successful', NULL),
(5, 5, 5, 5, 4, '2026-11-10 10:59:49', 'Successful', NULL),
(7, 60, 1, 8, 2, '2026-11-14 12:55:25', 'In_Testing', NULL),
(8, 10, 14, 9, 10, '2026-10-04 13:00:00', 'Successful', '2026-10-04 15:00:00'),
(9, 11, 15, 10, 14, '2026-10-07 09:00:00', 'Successful', '2026-10-08 17:30:00'),
(10, 13, 17, 11, 13, '2026-10-20 10:00:00', 'Successful', '2026-10-22 16:00:00'),
(11, 55, 18, 12, 15, '2026-11-03 11:00:00', 'Successful', '2026-11-03 14:00:00'),
(12, 56, 20, 13, 6, '2026-11-11 14:00:00', 'In_Testing', NULL),
(13, 18, 22, 14, 14, '2026-08-05 09:00:00', 'Successful', '2026-08-07 16:00:00'),
(14, 18, 22, 14, 13, '2026-08-07 10:00:00', 'Successful', '2026-08-07 16:00:00'),
(15, 19, 23, 15, 11, '2026-08-21 11:00:00', 'Successful', '2026-08-21 15:30:00'),
(16, 20, 24, 16, 13, '2026-09-12 10:00:00', 'Successful', '2026-09-14 15:00:00'),
(17, 20, 24, 16, 10, '2026-09-14 11:00:00', 'Successful', '2026-09-14 15:00:00'),
(18, 21, 28, 17, 10, '2026-09-16 11:00:00', 'Successful', '2026-09-16 13:30:00'),
(19, 22, 25, 18, 15, '2026-09-26 12:00:00', 'Successful', '2026-09-27 17:30:00'),
(20, 22, 25, 18, 10, '2026-09-27 14:00:00', 'Successful', '2026-09-27 17:30:00'),
(21, 59, 26, 19, 12, '2026-11-20 12:00:00', 'Successful', '2026-11-20 16:00:00'),
(22, 68, 27, 20, 13, '2026-11-22 10:00:00', 'In_Testing', NULL),
(23, 3, 3, NULL, 10, '2026-12-11 16:01:03', 'Failed_Needs_Another_Service', NULL),
(24, 3, 3, NULL, 5, '2026-12-11 16:03:04', 'In_Testing', NULL);

-- --------------------------------------------------------

--
-- Структура таблиці `clients`
--

CREATE TABLE `clients` (
  `client_id` int(11) NOT NULL,
  `client_type` enum('Individual','Corporate') NOT NULL DEFAULT 'Individual',
  `name` varchar(255) NOT NULL,
  `phone_number` varchar(30) NOT NULL,
  `email` varchar(100) NOT NULL,
  `registration_date` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп даних таблиці `clients`
--

INSERT INTO `clients` (`client_id`, `client_type`, `name`, `phone_number`, `email`, `registration_date`) VALUES
(1, 'Individual', 'Alex Morgan', '+380971112233', 'alex.morgan@gmail.com', '2026-11-10 10:58:16'),
(2, 'Corporate', 'CyberSoft LLC', '+380322223344', 'contact@cybersoft.com', '2026-11-10 10:58:16'),
(3, 'Individual', 'Emily Stone', '+380633334455', 'emily.stone@outlook.com', '2026-11-10 10:58:16'),
(4, 'Corporate', 'IT Academy Lviv', '+380504445566', 'info@it-lviv.com', '2026-11-10 10:58:16'),
(5, 'Individual', 'Michael Brown', '+380985556677', 'misha.brown@gmail.com', '2026-11-10 10:58:16'),
(10, 'Individual', 'Sara Maile', '+ 380 98 6543 432', 'Sara@gmail.com', '2026-11-11 12:21:52'),
(11, 'Individual', 'Mia Salma', '+380967632976', 'vvkte98n.20@gmail.com', '2026-11-14 15:20:22'),
(12, 'Individual', 'Olena Kovalenko', '+380972345601', 'olena.kovalenko@gmail.com', '2026-10-02 10:15:00'),
(13, 'Corporate', 'SoftServe Lviv Hub LLC', '+380322409002', 'it-support@softserve-demo.ua', '2026-10-05 14:20:00'),
(14, 'Individual', 'Dmytro Shevchenko', '+380632345603', 'd.shevchenko@ukr.net', '2026-10-11 09:40:00'),
(15, 'Corporate', 'PixelCraft Design Studio', '+380502345604', 'office@pixelcraft.io', '2026-10-18 16:05:00'),
(16, 'Individual', 'Kateryna Boyko', '+380982345605', 'katya.boyko@gmail.com', '2026-10-25 11:30:00'),
(17, 'Corporate', 'NovaTech Logistics Group', '+380672345606', 'sysadmin@novatech.com.ua', '2026-11-01 13:10:00'),
(18, 'Individual', 'Bohdan Lysenko', '+380932345607', 'bohdan.lysenko@icloud.com', '2026-11-06 17:45:00'),
(19, 'Individual', 'Marta Kravchuk', '+380662345608', 'marta.kravchuk@gmail.com', '2026-11-10 12:00:00'),
(20, 'Corporate', 'Genesis Tech Lviv LLC', '+380322901101', 'admin@genesistech.ua', '2026-08-03 10:00:00'),
(21, 'Individual', 'Andriy Savchuk', '+380673001102', 'andriy.savchuk@gmail.com', '2026-08-19 14:30:00'),
(22, 'Corporate', 'MedCenter West Clinic', '+380503001103', 'it@medcenter-west.ua', '2026-09-10 09:15:00'),
(23, 'Individual', 'Viktoriia Moroz', '+380933001104', 'v.moroz@ukr.net', '2026-09-24 16:40:00'),
(24, 'Individual', 'Roman Petrenko', '+380973001105', 'roman.petrenko@gmail.com', '2026-11-19 11:20:00'),
(25, 'Corporate', 'Aether Game Studio', '+380633001106', 'ops@aethergames.io', '2026-11-21 15:50:00');

-- --------------------------------------------------------

--
-- Структура таблиці `devices`
--

CREATE TABLE `devices` (
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `type_id` int(11) NOT NULL,
  `brand` varchar(50) NOT NULL,
  `model` varchar(100) NOT NULL,
  `serial_number` varchar(100) NOT NULL,
  `first_service_date` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп даних таблиці `devices`
--

INSERT INTO `devices` (`device_id`, `client_id`, `type_id`, `brand`, `model`, `serial_number`, `first_service_date`) VALUES
(1, 1, 1, 'ASUS', 'ROG Strix G15', 'SN-ASUS-2023-001', '2026-11-10 10:59:34'),
(2, 2, 2, 'DELL', 'OptiPlex 7080', 'SN-DELL-2022-882', '2026-11-10 10:59:34'),
(3, 3, 1, 'Apple', 'MacBook Pro 16', 'SN-AAPL-2021-993', '2026-11-10 10:59:34'),
(4, 4, 3, 'Custom PC', 'Intel i9 / RTX 4080', 'SN-CUST-2024-004', '2026-11-10 10:59:34'),
(5, 5, 4, 'HP', 'ProLiant DL380', 'SN-HPE-2020-552', '2026-11-10 10:59:34'),
(11, 2, 1, 'HP', 'ProLiant DL380', 'SN-HPE-2021-981', '2026-11-11 12:22:47'),
(13, 11, 1, 'HP', 'ProLiant DL380', 'SN-HPE-2021-989', '2026-11-14 15:20:22'),
(14, 12, 1, 'ASUS', 'ROG Zephyrus G14', 'SN-ASUS-9011', '2026-10-02 10:20:00'),
(15, 13, 4, 'Dell', 'PowerEdge R740', 'SN-DELL-7402', '2026-10-05 14:30:00'),
(16, 14, 2, 'MSI', 'Infinite RS 13th', 'SN-MSI-3303', '2026-10-11 09:50:00'),
(17, 15, 3, 'Apple', 'Mac Studio M2 Ultra', 'SN-APPL-4404', '2026-10-18 16:15:00'),
(18, 16, 1, 'Lenovo', 'ThinkPad X1 Carbon', 'SN-LNV-5505', '2026-10-25 11:40:00'),
(19, 17, 4, 'HP', 'ProLiant DL360 Gen10', 'SN-HP-6606', '2026-11-01 13:20:00'),
(20, 18, 1, 'Acer', 'Predator Helios 300', 'SN-ACER-7707', '2026-11-06 17:50:00'),
(21, 19, 2, 'Custom', 'Ryzen 9 Render Rig', 'SN-CUST-8808', '2026-11-10 12:10:00'),
(22, 20, 4, 'Dell', 'PowerEdge R750xs', 'SN-DELL-7501', '2026-08-03 10:15:00'),
(23, 21, 1, 'Lenovo', 'Legion Pro 7i', 'SN-LNV-7701', '2026-08-19 14:40:00'),
(24, 22, 3, 'HP', 'Z4 G5 Workstation', 'SN-HP-4501', '2026-09-10 09:30:00'),
(25, 23, 1, 'Apple', 'MacBook Air M3 15', 'SN-APPL-3301', '2026-09-24 16:50:00'),
(26, 24, 2, 'ASUS', 'ROG Strix G35DX', 'SN-ASUS-3501', '2026-11-19 11:30:00'),
(27, 25, 3, 'Custom', 'Threadripper Pro 5975WX', 'SN-CUST-5975', '2026-11-21 16:00:00'),
(28, 1, 1, 'Apple', 'MacBook Pro 14 M2', 'SN-APPL-1402', '2026-09-15 12:00:00'),
(30, 4, 7, 'Custom PC Intel i9', 'RTX 4080', 'SN-CUST-2024-023', '2026-11-25 11:16:44'),
(32, 2, 1, 'Apple', 'MacBook Pro 16 M3', 'SN-CSOFT-L01', '2026-11-18 09:30:00'),
(33, 2, 1, 'Apple', 'MacBook Pro 16 M3', 'SN-CSOFT-L02', '2026-11-18 09:32:00'),
(34, 2, 1, 'Lenovo', 'ThinkPad P16 Gen 2', 'SN-CSOFT-L03', '2026-11-18 09:35:00'),
(35, 2, 1, 'ASUS', 'ZenBook Pro 14 OLED', 'SN-CSOFT-L04', '2026-11-18 09:38:00'),
(36, 13, 4, 'Dell', 'PowerEdge R750', 'SN-SSERV-S01', '2026-11-22 10:00:00'),
(37, 13, 3, 'Apple', 'Mac Studio M2 Max', 'SN-SSERV-W02', '2026-11-22 10:05:00'),
(38, 13, 3, 'Apple', 'Mac Studio M2 Max', 'SN-SSERV-W03', '2026-11-22 10:08:00'),
(39, 13, 1, 'Dell', 'XPS 15 9530', 'SN-SSERV-L04', '2026-11-22 10:12:00'),
(40, 13, 1, 'Dell', 'XPS 15 9530', 'SN-SSERV-L05', '2026-11-22 10:15:00'),
(41, 4, 2, 'Custom PC', 'Ryzen 7 / RTX 4070 Lab-01', 'SN-ITAC-PC01', '2026-11-26 11:00:00'),
(42, 4, 2, 'Custom PC', 'Ryzen 7 / RTX 4070 Lab-02', 'SN-ITAC-PC02', '2026-11-26 11:03:00'),
(43, 4, 2, 'Custom PC', 'Ryzen 7 / RTX 4070 Lab-03', 'SN-ITAC-PC03', '2026-11-26 11:06:00'),
(44, 4, 2, 'Custom PC', 'Ryzen 7 / RTX 4070 Lab-04', 'SN-ITAC-PC04', '2026-11-26 11:09:00');

-- --------------------------------------------------------

--
-- Структура таблиці `device_issues`
--

CREATE TABLE `device_issues` (
  `issue_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `device_id` int(11) NOT NULL,
  `issue_type_id` int(11) NOT NULL,
  `registration_date` datetime DEFAULT current_timestamp(),
  `issue_description` text NOT NULL,
  `employee_id` int(11) DEFAULT NULL,
  `status` enum('Diagnosing','In_Progress','Resolved','Unresolvable') NOT NULL DEFAULT 'Diagnosing',
  `resolution_date` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп даних таблиці `device_issues`
--

INSERT INTO `device_issues` (`issue_id`, `order_id`, `device_id`, `issue_type_id`, `registration_date`, `issue_description`, `employee_id`, `status`, `resolution_date`) VALUES
(1, 1, 1, 1, '2026-11-10 10:59:42', 'Laptop temperature reaches 95C during gaming sessions', 1, 'In_Progress', NULL),
(2, 51, 2, 2, '2026-11-10 10:59:42', 'Desktop shuts down unexpectedly after 5 minutes of work', 2, 'Diagnosing', NULL),
(3, 61, 3, 3, '2026-11-10 10:59:42', 'System freezes at boot screen with critical error', 1, 'Diagnosing', NULL),
(4, 70, 4, 1, '2026-11-10 10:59:42', 'Cooling fan noise and high CPU throttling under load', 1, 'Resolved', '2026-11-14 18:00:00'),
(5, 5, 5, 5, '2026-11-10 10:59:42', 'RAID storage volume is corrupted and unavailable', 4, 'Resolved', '2026-09-07 17:00:00'),
(8, 60, 1, 2, '2026-11-14 12:55:09', 'Intermittent USB-C charging port disconnect and battery drain', 5, 'In_Progress', NULL),
(9, 10, 14, 1, '2026-10-03 12:00:00', 'CPU reaching 98C under load due to dried factory paste', 1, 'Resolved', '2026-10-04 15:00:00'),
(10, 11, 15, 3, '2026-10-06 11:30:00', 'Degraded RAID-5 volume after controller battery failure', 1, 'Resolved', '2026-10-08 17:30:00'),
(11, 13, 17, 2, '2026-10-19 14:00:00', 'Short circuit on main 12V power rail', 10, 'Resolved', '2026-10-22 16:00:00'),
(12, 55, 18, 4, '2026-11-02 10:15:00', 'Cracked 14-inch matrix screen after accidental drop', 1, 'Resolved', '2026-11-03 14:00:00'),
(13, 56, 20, 1, '2026-11-11 12:00:00', 'GPU thermal throttling in games, clogged heatsink fins', 10, 'In_Progress', NULL),
(14, 18, 22, 3, '2026-08-04 10:30:00', 'Critical RAID-10 array desync and corrupted database blocks', 4, 'Resolved', '2026-08-07 16:00:00'),
(15, 19, 23, 1, '2026-08-20 12:00:00', 'Pump-out effect on factory thermal paste, CPU hitting 100C', 5, 'Resolved', '2026-08-21 15:30:00'),
(16, 20, 24, 2, '2026-09-11 11:20:00', 'Burned VRM phase MOSFETs on workstation motherboard', 4, 'Resolved', '2026-09-14 15:00:00'),
(17, 21, 28, 1, '2026-09-15 13:00:00', 'Dust buildup in cooling fans causing acoustic noise', 2, 'Resolved', '2026-09-16 13:30:00'),
(18, 22, 25, 4, '2026-09-25 14:30:00', 'Damaged Liquid Retina display flex cable and cracked glass', 1, 'Resolved', '2026-09-27 17:30:00'),
(19, 59, 26, 3, '2026-11-19 13:15:00', 'Corrupted Windows bootloader and driver IRQ conflicts', 1, 'Resolved', '2026-11-20 16:00:00'),
(20, 68, 27, 2, '2026-11-21 17:15:00', 'Unstable 12VHPWR rail under full GPU rendering load', 5, 'In_Progress', NULL);

-- --------------------------------------------------------

--
-- Структура таблиці `device_types`
--

CREATE TABLE `device_types` (
  `type_id` int(11) NOT NULL,
  `device_kind` enum('Laptop','Desktop PC','Workstation','Server') NOT NULL,
  `service_category` enum('Hardware Repair','Preventive Care','Software Tuning','Data Recovery') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп даних таблиці `device_types`
--

INSERT INTO `device_types` (`type_id`, `device_kind`, `service_category`) VALUES
(1, 'Laptop', 'Preventive Care'),
(2, 'Desktop PC', 'Hardware Repair'),
(3, 'Workstation', 'Software Tuning'),
(4, 'Server', 'Data Recovery'),
(5, 'Laptop', 'Hardware Repair'),
(6, 'Desktop PC', 'Software Tuning'),
(7, 'Workstation', 'Hardware Repair');

-- --------------------------------------------------------

--
-- Структура таблиці `employees`
--

CREATE TABLE `employees` (
  `employee_id` int(11) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `middle_name` varchar(50) DEFAULT NULL,
  `staff_type` enum('Engineer','Operator','Admin','Support','Accountant') NOT NULL,
  `position` varchar(100) NOT NULL,
  `phone_number` varchar(30) NOT NULL,
  `work_status` enum('Active','On_Leave','Sick_Leave') NOT NULL DEFAULT 'Active',
  `salary` decimal(10,2) NOT NULL DEFAULT 0.00,
  `birth_date` date NOT NULL,
  `hire_date` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп даних таблиці `employees`
--

INSERT INTO `employees` (`employee_id`, `first_name`, `last_name`, `middle_name`, `staff_type`, `position`, `phone_number`, `work_status`, `salary`, `birth_date`, `hire_date`) VALUES
(1, 'John', 'Smith', 'Robert', 'Engineer', 'Universal Service Engineer', '+380970001111', 'Active', 500.00, '1990-05-14', '2020-03-01'),
(2, 'Mark', 'Vance', 'David', 'Engineer', 'Universal Service Engineer', '+380970002222', 'Active', 500.00, '1993-08-22', '2021-06-15'),
(4, 'David', 'Miller', 'James', 'Engineer', 'Universal Service Engineer', '+380970004444', 'Active', 500.00, '1991-02-18', '2019-11-01'),
(5, 'Andrew', 'Wilson', 'Paul', 'Engineer', 'Universal Service Engineer', '+380970005555', 'Active', 500.00, '1988-12-30', '2018-01-15'),
(6, 'Olena', 'Kovalenko', 'Petrivna', 'Operator', 'Service Desk Operator', '+380971112233', 'Active', 650.00, '1998-05-14', '2024-02-01'),
(7, 'Iryna', 'Melnyk', 'Ivanivna', 'Support', 'Office & Lab Cleaner', '+380974445566', 'Active', 450.00, '1985-09-22', '2023-11-10'),
(8, 'Alex', 'Administrator', 'Olegovych', 'Admin', 'System Administrator', '+380970001122', 'Active', 950.00, '1995-03-10', '2023-01-15'),
(10, 'Taras', 'Koval', 'Olehovych', 'Engineer', 'Universal Service Engineer', '+380671112201', 'Active', 500.00, '1994-05-12', '2022-03-15'),
(13, 'Iryna', 'Danylko', 'Vasylivna', 'Operator', 'Service Desk Specialist', '+380671112204', 'Active', 650.00, '1999-02-18', '2024-02-10'),
(15, 'Nataliia', 'Kravets', 'Mykolaivna', 'Accountant', 'Chief Accountant', '+380979998877', 'Active', 1000.00, '1992-04-19', '2023-05-10');

-- --------------------------------------------------------

--
-- Структура таблиці `issue_types`
--

CREATE TABLE `issue_types` (
  `issue_type_id` int(11) NOT NULL,
  `type_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп даних таблиці `issue_types`
--

INSERT INTO `issue_types` (`issue_type_id`, `type_name`, `description`) VALUES
(1, 'Overheating', 'High temperature of CPU or GPU under high workload'),
(2, 'Power Failure', 'Device does not power on, no LED light indication'),
(3, 'Software Crash', 'System freezes, blue screen errors (BSOD), system bugs'),
(4, 'Physical Damage', 'Broken screen, damaged ports, or cracked body case'),
(5, 'Data Loss', 'Corrupted drive partitions, deleted files, or RAID array error');

-- --------------------------------------------------------

--
-- Структура таблиці `orders`
--

CREATE TABLE `orders` (
  `order_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `device_id` int(11) NOT NULL,
  `initial_service_id` int(11) DEFAULT NULL,
  `lead_employee_id` int(11) DEFAULT NULL,
  `order_date` datetime DEFAULT current_timestamp(),
  `order_status` enum('Accepted','Diagnostics','In_Progress','Ready','Completed') NOT NULL DEFAULT 'Accepted',
  `estimated_hours` decimal(5,2) DEFAULT 0.00,
  `deadline` datetime DEFAULT NULL,
  `completion_date` datetime DEFAULT NULL,
  `total_cost` decimal(10,2) DEFAULT 0.00,
  `payment_status` enum('Unpaid','Paid') NOT NULL DEFAULT 'Unpaid',
  `payment_method` enum('Cash','Card','Bank_Transfer') DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп даних таблиці `orders`
--

INSERT INTO `orders` (`order_id`, `client_id`, `device_id`, `initial_service_id`, `lead_employee_id`, `order_date`, `order_status`, `estimated_hours`, `deadline`, `completion_date`, `total_cost`, `payment_status`, `payment_method`) VALUES
(1, 1, 1, 1, 1, '2026-09-02 09:25:00', 'Completed', 5.00, '2026-09-04 18:00:00', '2026-09-04 14:10:00', 1120.00, 'Paid', 'Cash'),
(2, 2, 2, 2, 2, '2026-12-05 10:00:00', 'In_Progress', 2.00, '2026-12-10 18:00:00', NULL, 50.00, 'Unpaid', NULL),
(3, 3, 3, 3, 10, '2026-12-09 09:30:00', 'In_Progress', 3.50, '2026-12-12 18:00:00', NULL, 115.00, 'Unpaid', NULL),
(4, 4, 4, 6, 4, '2026-12-09 11:15:00', 'Accepted', 2.00, '2026-12-13 18:00:00', NULL, 60.00, 'Paid', 'Card'),
(5, 5, 5, 4, 4, '2026-09-05 13:20:00', 'Completed', 5.00, '2026-09-08 18:00:00', '2026-09-07 17:45:00', 1120.00, 'Paid', 'Bank_Transfer'),
(9, 11, 13, NULL, 5, '2026-12-06 10:00:00', 'In_Progress', 1.00, '2026-12-15 18:00:00', NULL, 45.00, 'Unpaid', NULL),
(10, 12, 14, 10, 1, '2026-10-03 11:00:00', 'Completed', 1.50, '2026-10-04 18:00:00', '2026-10-04 15:30:00', 945.00, 'Paid', 'Card'),
(11, 13, 15, 14, 1, '2026-10-06 10:00:00', 'Completed', 5.00, '2026-10-08 18:00:00', '2026-10-08 17:00:00', 1020.00, 'Paid', 'Card'),
(12, 14, 16, 12, 10, '2026-10-12 14:15:00', 'Completed', 2.00, '2026-10-13 18:00:00', '2026-10-13 17:00:00', 860.00, 'Paid', 'Card'),
(13, 15, 17, 13, 10, '2026-10-19 12:30:00', 'Completed', 4.00, '2026-10-22 18:00:00', '2026-10-22 16:45:00', 940.00, 'Paid', 'Card'),
(14, 16, 18, 15, 1, '2026-12-05 10:00:00', 'Ready', 1.50, '2026-12-10 18:00:00', NULL, 110.00, 'Unpaid', NULL),
(15, 17, 19, 14, 1, '2026-12-06 10:00:00', 'In_Progress', 5.00, '2026-12-11 18:00:00', NULL, 220.00, 'Unpaid', NULL),
(16, 18, 20, 6, 10, '2026-12-07 10:00:00', 'Ready', 2.00, '2026-12-11 18:00:00', '2026-12-11 15:42:19', 60.00, 'Unpaid', NULL),
(17, 19, 21, NULL, 1, '2026-12-08 10:00:00', 'Diagnostics', 1.00, '2026-12-11 18:00:00', NULL, 35.00, 'Unpaid', NULL),
(18, 20, 22, 14, 4, '2026-09-04 09:30:00', 'Completed', 6.50, '2026-09-07 18:00:00', '2026-09-07 17:00:00', 1360.00, 'Paid', 'Bank_Transfer'),
(19, 21, 23, 11, 5, '2026-09-06 11:15:00', 'Completed', 2.00, '2026-09-08 18:00:00', '2026-09-08 16:20:00', 1075.00, 'Paid', 'Card'),
(20, 22, 24, 13, 4, '2026-09-11 10:00:00', 'Completed', 4.50, '2026-09-14 18:00:00', '2026-09-14 15:40:00', 1285.00, 'Paid', 'Bank_Transfer'),
(21, 1, 28, 10, 2, '2026-09-15 12:30:00', 'Completed', 1.50, '2026-09-16 18:00:00', '2026-09-16 14:00:00', 1145.00, 'Paid', 'Cash'),
(22, 23, 25, 15, 1, '2026-09-25 13:45:00', 'Completed', 2.50, '2026-09-27 18:00:00', '2026-09-27 18:00:00', 1255.00, 'Paid', 'Card'),
(23, 24, 26, 12, 10, '2026-12-08 10:00:00', 'Completed', 2.00, '2026-12-11 18:00:00', '2026-12-11 15:42:10', 60.00, 'Paid', 'Cash'),
(24, 25, 27, 13, 5, '2026-12-03 10:00:00', 'In_Progress', 4.00, '2026-12-07 18:00:00', NULL, 140.00, 'Unpaid', NULL),
(25, 20, 22, 10, 2, '2026-12-04 10:00:00', 'Ready', 1.50, '2026-12-08 18:00:00', '2026-12-11 16:22:08', 45.00, 'Unpaid', NULL),
(26, 4, 30, 4, 4, '2026-12-08 14:00:00', 'Accepted', 5.00, '2026-12-12 18:00:00', NULL, 120.00, 'Unpaid', NULL),
(28, 21, 23, NULL, 2, '2026-12-09 13:20:00', 'Accepted', 1.00, '2026-12-13 18:00:00', NULL, 10.00, 'Unpaid', NULL),
(29, 2, 32, 11, 1, '2026-11-18 09:40:00', 'Completed', 3.50, '2026-11-20 18:00:00', '2026-11-20 16:00:00', 120.00, 'Paid', 'Bank_Transfer'),
(30, 2, 33, 11, 1, '2026-11-18 09:42:00', 'Completed', 3.50, '2026-11-20 18:15:00', '2026-11-20 16:15:00', 120.00, 'Paid', 'Bank_Transfer'),
(31, 2, 34, 13, 1, '2026-11-18 09:45:00', 'Completed', 5.50, '2026-11-21 16:30:00', '2026-11-21 14:30:00', 185.00, 'Paid', 'Bank_Transfer'),
(32, 2, 35, 15, 10, '2026-11-18 09:48:00', 'Completed', 3.00, '2026-11-21 17:00:00', '2026-11-21 15:00:00', 155.00, 'Paid', 'Bank_Transfer'),
(33, 13, 36, 14, 4, '2026-11-22 10:20:00', 'Completed', 7.00, '2026-11-25 19:00:00', '2026-11-25 17:00:00', 360.00, 'Paid', 'Bank_Transfer'),
(34, 13, 37, 13, 4, '2026-11-22 10:22:00', 'Completed', 5.50, '2026-11-25 19:30:00', '2026-11-25 17:30:00', 185.00, 'Paid', 'Bank_Transfer'),
(35, 13, 38, 13, 4, '2026-11-22 10:25:00', 'Completed', 5.50, '2026-11-26 14:00:00', '2026-11-26 12:00:00', 185.00, 'Paid', 'Bank_Transfer'),
(36, 13, 39, 11, 2, '2026-11-22 10:28:00', 'Completed', 3.50, '2026-11-26 16:00:00', '2026-11-26 14:00:00', 120.00, 'Paid', 'Bank_Transfer'),
(37, 13, 40, 15, 2, '2026-12-04 10:00:00', 'Ready', 3.00, '2026-12-09 18:00:00', NULL, 155.00, 'Unpaid', 'Bank_Transfer'),
(38, 4, 41, 12, 5, '2026-12-05 10:00:00', 'Ready', 3.00, '2026-12-09 18:00:00', NULL, 90.00, 'Unpaid', 'Bank_Transfer'),
(39, 4, 42, 12, 5, '2026-12-06 10:00:00', 'Ready', 3.00, '2026-12-10 18:00:00', NULL, 90.00, 'Unpaid', 'Bank_Transfer'),
(40, 4, 43, 2, 4, '2026-12-07 10:00:00', 'In_Progress', 3.50, '2026-12-11 18:00:00', NULL, 95.00, 'Unpaid', 'Bank_Transfer'),
(41, 4, 44, 13, 4, '2026-12-08 10:00:00', 'In_Progress', 4.00, '2026-12-12 18:00:00', NULL, 140.00, 'Unpaid', 'Bank_Transfer'),
(42, 17, 19, 14, 4, '2026-11-28 09:00:00', 'Completed', 7.00, '2026-12-01 18:00:00', '2026-12-01 16:00:00', 360.00, 'Paid', 'Bank_Transfer'),
(43, 20, 22, 13, 2, '2026-11-29 10:30:00', 'Completed', 6.00, '2026-12-02 20:00:00', '2026-12-02 18:00:00', 280.00, 'Paid', 'Bank_Transfer'),
(44, 25, 27, 13, 5, '2026-12-01 11:00:00', 'Completed', 5.50, '2026-12-04 17:30:00', '2026-12-04 15:30:00', 215.00, 'Paid', 'Card'),
(45, 15, 17, 13, 10, '2026-12-02 14:00:00', 'Completed', 4.00, '2026-12-05 19:00:00', '2026-12-05 17:00:00', 185.00, 'Paid', 'Bank_Transfer'),
(46, 22, 24, 14, 4, '2026-12-03 09:30:00', 'Completed', 5.00, '2026-12-06 18:45:00', '2026-12-06 16:45:00', 220.00, 'Paid', 'Bank_Transfer'),
(47, 16, 18, 15, 2, '2026-12-04 12:00:00', 'Completed', 3.00, '2026-12-07 16:20:00', '2026-12-07 14:20:00', 155.00, 'Paid', 'Card'),
(48, 13, 15, 14, 4, '2026-10-15 09:30:00', 'Completed', 6.00, '2026-10-18 18:00:00', '2026-10-18 16:00:00', 980.00, 'Paid', 'Bank_Transfer'),
(49, 20, 22, 14, 1, '2026-10-18 10:15:00', 'Completed', 5.50, '2026-10-21 18:00:00', '2026-10-21 15:30:00', 860.00, 'Paid', 'Bank_Transfer'),
(50, 17, 19, 13, 1, '2026-10-20 11:00:00', 'Completed', 4.50, '2026-10-23 18:00:00', '2026-10-23 14:00:00', 895.00, 'Paid', 'Bank_Transfer'),
(51, 2, 2, 13, 5, '2026-10-22 14:00:00', 'Completed', 4.00, '2026-10-25 18:00:00', '2026-10-25 17:00:00', 880.00, 'Paid', 'Bank_Transfer'),
(52, 25, 27, 13, 1, '2026-10-25 09:45:00', 'Completed', 5.00, '2026-10-28 18:00:00', '2026-10-28 16:20:00', 920.00, 'Paid', 'Card'),
(53, 15, 17, 15, 2, '2026-10-28 12:30:00', 'Completed', 3.50, '2026-10-30 18:00:00', '2026-10-30 18:00:00', 865.00, 'Paid', 'Bank_Transfer'),
(54, 22, 24, 14, 4, '2026-11-01 10:00:00', 'Completed', 6.00, '2026-11-04 17:00:00', '2026-11-04 15:00:00', 290.00, 'Paid', 'Bank_Transfer'),
(55, 16, 18, 15, 10, '2026-11-03 11:20:00', 'Completed', 3.00, '2026-11-05 16:40:00', '2026-11-05 14:40:00', 145.00, 'Paid', 'Card'),
(56, 18, 20, 11, 2, '2026-11-05 13:10:00', 'Completed', 3.50, '2026-11-07 18:00:00', '2026-11-07 16:00:00', 135.00, 'Paid', 'Cash'),
(57, 19, 21, 13, 5, '2026-11-07 09:15:00', 'Completed', 4.50, '2026-11-10 19:30:00', '2026-11-10 17:30:00', 210.00, 'Paid', 'Card'),
(58, 23, 25, 15, 10, '2026-11-09 15:00:00', 'Completed', 3.00, '2026-11-11 20:00:00', '2026-11-11 18:00:00', 155.00, 'Paid', 'Card'),
(59, 24, 26, 12, 2, '2026-11-11 10:40:00', 'Completed', 3.50, '2026-11-13 17:10:00', '2026-11-13 15:10:00', 140.00, 'Paid', 'Cash'),
(60, 1, 1, 11, 1, '2026-11-12 11:30:00', 'Completed', 3.00, '2026-11-14 16:20:00', '2026-11-14 14:20:00', 125.00, 'Paid', 'Card'),
(61, 3, 3, 15, 10, '2026-11-14 12:00:00', 'Completed', 3.50, '2026-11-16 18:45:00', '2026-11-16 16:45:00', 175.00, 'Paid', 'Card'),
(62, 5, 5, 14, 1, '2026-11-15 09:20:00', 'Completed', 6.50, '2026-11-18 19:00:00', '2026-11-18 17:00:00', 310.00, 'Paid', 'Bank_Transfer'),
(63, 14, 16, 13, 5, '2026-11-16 14:15:00', 'Completed', 4.00, '2026-11-19 17:30:00', '2026-11-19 15:30:00', 185.00, 'Paid', 'Card'),
(64, 13, 15, 14, 1, '2026-11-03 09:30:00', 'Completed', 7.00, '2026-11-06 18:00:00', '2026-11-06 15:20:00', 680.00, 'Paid', 'Bank_Transfer'),
(65, 20, 22, 14, 2, '2026-11-07 10:15:00', 'Completed', 6.50, '2026-11-10 18:00:00', '2026-11-10 16:40:00', 640.00, 'Paid', 'Bank_Transfer'),
(66, 17, 19, 13, 4, '2026-11-11 11:00:00', 'Completed', 6.00, '2026-11-14 18:00:00', '2026-11-14 14:15:00', 590.00, 'Paid', 'Bank_Transfer'),
(67, 2, 2, 14, 5, '2026-11-15 09:45:00', 'Completed', 7.00, '2026-11-18 18:00:00', '2026-11-18 17:10:00', 710.00, 'Paid', 'Bank_Transfer'),
(68, 25, 27, 13, 10, '2026-11-19 14:20:00', 'Completed', 5.50, '2026-11-22 18:00:00', '2026-11-22 16:00:00', 560.00, 'Paid', 'Card'),
(69, 22, 24, 14, 1, '2026-11-23 10:00:00', 'Completed', 6.50, '2026-11-26 18:00:00', '2026-11-26 15:30:00', 650.00, 'Paid', 'Bank_Transfer'),
(70, 4, 4, 13, 4, '2026-11-25 12:30:00', 'Completed', 5.00, '2026-11-28 18:00:00', '2026-11-28 17:00:00', 520.00, 'Paid', 'Bank_Transfer'),
(71, 15, 17, 15, 2, '2026-11-26 11:10:00', 'Completed', 5.00, '2026-11-29 18:00:00', '2026-11-29 16:20:00', 490.00, 'Paid', 'Bank_Transfer'),
(72, 13, 15, 14, 4, '2026-12-01 09:15:00', 'Completed', 7.00, '2026-12-04 18:00:00', '2026-12-04 16:10:00', 720.00, 'Paid', 'Bank_Transfer'),
(73, 20, 22, 14, 1, '2026-12-02 10:30:00', 'Completed', 6.50, '2026-12-05 18:00:00', '2026-12-05 15:45:00', 660.00, 'Paid', 'Bank_Transfer'),
(74, 2, 2, 13, 5, '2026-12-03 11:20:00', 'Completed', 5.50, '2026-12-06 18:00:00', '2026-12-06 17:30:00', 580.00, 'Paid', 'Bank_Transfer'),
(75, 17, 19, 14, 2, '2026-12-04 09:50:00', 'Completed', 6.00, '2026-12-07 18:00:00', '2026-12-07 14:40:00', 610.00, 'Paid', 'Bank_Transfer'),
(76, 25, 27, 13, 10, '2026-12-05 13:00:00', 'Completed', 5.50, '2026-12-08 18:00:00', '2026-12-08 16:50:00', 550.00, 'Paid', 'Card'),
(77, 22, 24, 14, 4, '2026-12-06 10:15:00', 'Completed', 6.50, '2026-12-09 14:00:00', '2026-12-09 13:20:00', 690.00, 'Paid', 'Bank_Transfer'),
(78, 19, 21, 4, 2, '2026-12-09 15:52:32', 'Accepted', 5.00, '2026-12-12 18:00:00', NULL, 120.00, 'Unpaid', NULL);

-- --------------------------------------------------------

--
-- Структура таблиці `services`
--

CREATE TABLE `services` (
  `service_id` int(11) NOT NULL,
  `type_id` int(11) NOT NULL,
  `service_name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `base_price` decimal(10,2) NOT NULL,
  `estimated_hours` decimal(4,2) NOT NULL,
  `is_visible_on_website` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп даних таблиці `services`
--

INSERT INTO `services` (`service_id`, `type_id`, `service_name`, `description`, `base_price`, `estimated_hours`, `is_visible_on_website`) VALUES
(1, 1, 'System Cleaning & Thermal Care', 'Full dust cleaning and thermal paste replacement', 35.00, 1.50, 1),
(2, 2, 'Power Supply Unit Replacement', 'Diagnostic and replacement of faulty PSU', 50.00, 2.00, 1),
(3, 3, 'OS Optimization & Drivers Setup', 'Operating system tuning, virus cleanup, and driver update', 30.00, 1.00, 1),
(4, 4, 'RAID & SSD Data Recovery', 'Professional file recovery from damaged storage drives', 120.00, 5.00, 1),
(5, 1, 'Laptop Screen Replacement', 'Replacement of broken display panel with original screen', 85.00, 2.50, 1),
(6, 2, 'Liquid Metal Repasting', 'High-end thermal liquid metal service for gaming laptops', 60.00, 2.00, 1),
(7, 3, 'RAM & Storage Upgrade', 'Installation of new high-speed SSD drive or RAM modules', 25.00, 1.00, 1),
(8, 5, 'Internal Express Diagnostic', 'Quick internal diagnostic routine for special corporate promos', 0.00, 0.50, 0),
(10, 1, 'Deep Ultrasonic Dust Cleaning & Thermal Paste', 'Full disassembly, radiator cleaning and Arctic MX-6 thermal paste replacement', 45.00, 1.50, 1),
(11, 1, 'Liquid Metal Cooling Upgrade', 'Application of Thermal Grizzly Conductonaut with protective dielectric coating', 75.00, 2.00, 1),
(12, 2, 'Custom Gaming PC Cable Management & Tuning', 'Airflow optimization, BIOS fan curve setup and Windows OS debloating', 60.00, 2.00, 1),
(13, 3, 'Motherboard BGA & Power Rail Microsoldering', 'Component-level diagnostics and replacement of burnt MOSFETs or controllers', 140.00, 4.00, 0),
(14, 4, 'RAID Array Reconstruction & Data Recovery', 'Sector-by-sector recovery from degraded RAID-5/RAID-10 storage arrays', 220.00, 5.00, 1),
(15, 1, 'IPS/OLED Matrix Display Replacement', 'Installation of original display panel with color calibration test', 110.00, 1.50, 0);

--
-- Індекси збережених таблиць
--

--
-- Індекси таблиці `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `uq_admin_employee` (`employee_id`);

--
-- Індекси таблиці `applied_services`
--
ALTER TABLE `applied_services`
  ADD PRIMARY KEY (`applied_service_id`),
  ADD KEY `device_id` (`device_id`),
  ADD KEY `issue_id` (`issue_id`),
  ADD KEY `service_id` (`service_id`),
  ADD KEY `idx_applied_order` (`order_id`);

--
-- Індекси таблиці `clients`
--
ALTER TABLE `clients`
  ADD PRIMARY KEY (`client_id`);

--
-- Індекси таблиці `devices`
--
ALTER TABLE `devices`
  ADD PRIMARY KEY (`device_id`),
  ADD UNIQUE KEY `serial_number` (`serial_number`),
  ADD KEY `client_id` (`client_id`),
  ADD KEY `type_id` (`type_id`);

--
-- Індекси таблиці `device_issues`
--
ALTER TABLE `device_issues`
  ADD PRIMARY KEY (`issue_id`),
  ADD KEY `device_id` (`device_id`),
  ADD KEY `issue_type_id` (`issue_type_id`),
  ADD KEY `engineer_id` (`employee_id`),
  ADD KEY `idx_issue_order` (`order_id`);

--
-- Індекси таблиці `device_types`
--
ALTER TABLE `device_types`
  ADD PRIMARY KEY (`type_id`);

--
-- Індекси таблиці `employees`
--
ALTER TABLE `employees`
  ADD PRIMARY KEY (`employee_id`);

--
-- Індекси таблиці `issue_types`
--
ALTER TABLE `issue_types`
  ADD PRIMARY KEY (`issue_type_id`);

--
-- Індекси таблиці `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`order_id`),
  ADD KEY `client_id` (`client_id`),
  ADD KEY `device_id` (`device_id`),
  ADD KEY `initial_service_id` (`initial_service_id`),
  ADD KEY `lead_engineer_id` (`lead_employee_id`);

--
-- Індекси таблиці `services`
--
ALTER TABLE `services`
  ADD PRIMARY KEY (`service_id`),
  ADD KEY `type_id` (`type_id`);

--
-- AUTO_INCREMENT для збережених таблиць
--

--
-- AUTO_INCREMENT для таблиці `admins`
--
ALTER TABLE `admins`
  MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT для таблиці `applied_services`
--
ALTER TABLE `applied_services`
  MODIFY `applied_service_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT для таблиці `clients`
--
ALTER TABLE `clients`
  MODIFY `client_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT для таблиці `devices`
--
ALTER TABLE `devices`
  MODIFY `device_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=45;

--
-- AUTO_INCREMENT для таблиці `device_issues`
--
ALTER TABLE `device_issues`
  MODIFY `issue_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT для таблиці `device_types`
--
ALTER TABLE `device_types`
  MODIFY `type_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT для таблиці `employees`
--
ALTER TABLE `employees`
  MODIFY `employee_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT для таблиці `issue_types`
--
ALTER TABLE `issue_types`
  MODIFY `issue_type_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT для таблиці `orders`
--
ALTER TABLE `orders`
  MODIFY `order_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=79;

--
-- AUTO_INCREMENT для таблиці `services`
--
ALTER TABLE `services`
  MODIFY `service_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- Обмеження зовнішнього ключа збережених таблиць
--

--
-- Обмеження зовнішнього ключа таблиці `admins`
--
ALTER TABLE `admins`
  ADD CONSTRAINT `fk_admin_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Обмеження зовнішнього ключа таблиці `applied_services`
--
ALTER TABLE `applied_services`
  ADD CONSTRAINT `applied_services_ibfk_1` FOREIGN KEY (`device_id`) REFERENCES `devices` (`device_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `applied_services_ibfk_2` FOREIGN KEY (`issue_id`) REFERENCES `device_issues` (`issue_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `applied_services_ibfk_3` FOREIGN KEY (`service_id`) REFERENCES `services` (`service_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_applied_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE;

--
-- Обмеження зовнішнього ключа таблиці `devices`
--
ALTER TABLE `devices`
  ADD CONSTRAINT `devices_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `clients` (`client_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `devices_ibfk_2` FOREIGN KEY (`type_id`) REFERENCES `device_types` (`type_id`) ON DELETE CASCADE;

--
-- Обмеження зовнішнього ключа таблиці `device_issues`
--
ALTER TABLE `device_issues`
  ADD CONSTRAINT `device_issues_ibfk_1` FOREIGN KEY (`device_id`) REFERENCES `devices` (`device_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `device_issues_ibfk_2` FOREIGN KEY (`issue_type_id`) REFERENCES `issue_types` (`issue_type_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `device_issues_ibfk_3` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_issue_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE;

--
-- Обмеження зовнішнього ключа таблиці `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `clients` (`client_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`device_id`) REFERENCES `devices` (`device_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `orders_ibfk_3` FOREIGN KEY (`initial_service_id`) REFERENCES `services` (`service_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `orders_ibfk_4` FOREIGN KEY (`lead_employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE CASCADE;

--
-- Обмеження зовнішнього ключа таблиці `services`
--
ALTER TABLE `services`
  ADD CONSTRAINT `services_ibfk_1` FOREIGN KEY (`type_id`) REFERENCES `device_types` (`type_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
