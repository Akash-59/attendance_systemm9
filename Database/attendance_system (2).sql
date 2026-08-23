-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jul 21, 2026 at 10:49 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `attendance_system`
--

-- --------------------------------------------------------

--
-- Table structure for table `active_sessions`
--

CREATE TABLE `active_sessions` (
  `session_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `device_id` int(11) NOT NULL,
  `session_token` varchar(255) NOT NULL,
  `login_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_activity` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `admin_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`admin_id`, `username`, `email`, `password`, `full_name`, `created_at`) VALUES
(1, 'admin', 'admin@university.edu', 'admin123', 'System Admin', '2026-07-19 09:09:59');

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `attendance_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `attendance_time` time NOT NULL,
  `status` enum('Present','Absent','Late') DEFAULT 'Present',
  `device_id` int(11) DEFAULT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL,
  `marked_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `attendance`
--

INSERT INTO `attendance` (`attendance_id`, `student_id`, `session_id`, `teacher_id`, `attendance_date`, `attendance_time`, `status`, `device_id`, `latitude`, `longitude`, `marked_at`) VALUES
(10, 35, 5, 1, '2026-07-20', '21:28:36', 'Present', NULL, NULL, NULL, '2026-07-20 16:28:36');

-- --------------------------------------------------------

--
-- Table structure for table `attendance_sessions`
--

CREATE TABLE `attendance_sessions` (
  `session_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `semester_id` int(11) DEFAULT NULL,
  `section_id` int(11) DEFAULT NULL,
  `batch_id` int(11) DEFAULT NULL,
  `session_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `duration_minutes` int(11) DEFAULT 5,
  `qr_code` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `attendance_sessions`
--

INSERT INTO `attendance_sessions` (`session_id`, `teacher_id`, `subject_id`, `semester_id`, `section_id`, `batch_id`, `session_date`, `start_time`, `end_time`, `duration_minutes`, `qr_code`, `is_active`, `created_at`) VALUES
(1, 1, 1, 2, 1, 3, '2026-07-19', '14:13:00', '14:33:00', 20, '6a5c955f939dd_1784452447', 1, '2026-07-19 09:14:07'),
(2, 1, 3, 2, 1, 3, '2026-07-19', '17:04:00', '17:24:00', 20, '6a5cbd6b0f34e_1784462699', 1, '2026-07-19 12:04:59'),
(3, 1, 1, 2, 1, 3, '2026-07-19', '20:31:00', '20:51:00', 20, '6a5cedc700c9f_1784475079', 1, '2026-07-19 15:31:19'),
(4, 3, 1, 2, 1, 1, '2026-07-19', '22:00:00', '22:05:00', 5, '6a5d02e01cfe8_1784480480', 1, '2026-07-19 17:01:20'),
(5, 1, 3, 2, 1, 3, '2026-07-20', '01:58:00', '02:08:00', 10, '6a5d3a80d3e5f_1784494720', 1, '2026-07-19 20:58:40'),
(6, 1, 1, 2, 1, 2, '2026-07-21', '01:31:00', '01:36:00', 5, '6a5e85e9661fc_1784579561', 1, '2026-07-20 20:32:41');

-- --------------------------------------------------------

--
-- Table structure for table `batches`
--

CREATE TABLE `batches` (
  `batch_id` int(11) NOT NULL,
  `batch_year` varchar(10) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `batches`
--

INSERT INTO `batches` (`batch_id`, `batch_year`, `created_at`) VALUES
(1, '2023', '2026-07-19 09:09:59'),
(2, '2024', '2026-07-19 09:09:59'),
(3, '2025', '2026-07-19 09:09:59'),
(4, '2026', '2026-07-19 09:09:59');

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `department_id` int(11) NOT NULL,
  `department_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`department_id`, `department_name`, `created_at`) VALUES
(1, 'Software Engineering', '2026-07-19 09:09:59'),
(2, 'Computer Science', '2026-07-19 09:09:59'),
(3, 'Information Technology', '2026-07-19 09:09:59');

-- --------------------------------------------------------

--
-- Table structure for table `login_logs`
--

CREATE TABLE `login_logs` (
  `log_id` int(11) NOT NULL,
  `user_type` enum('student','teacher','admin') NOT NULL,
  `user_id` int(11) NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `login_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `device_id` varchar(255) DEFAULT NULL,
  `device_type` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `login_logs`
--

INSERT INTO `login_logs` (`log_id`, `user_type`, `user_id`, `ip_address`, `user_agent`, `login_time`, `device_id`, `device_type`) VALUES
(1, 'student', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 09:29:37', NULL, NULL),
(2, 'student', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 10:08:30', NULL, NULL),
(3, 'student', 2, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 10:09:39', NULL, NULL),
(4, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-19 10:26:47', NULL, NULL),
(5, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-19 10:28:35', NULL, NULL),
(6, 'student', 3, '192.168.18.49', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 10:37:20', NULL, NULL),
(7, 'student', 3, '192.168.18.49', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 10:37:45', NULL, NULL),
(8, 'student', 5, '192.168.18.49', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 10:50:21', NULL, NULL),
(9, 'student', 6, '192.168.18.49', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 10:52:29', NULL, NULL),
(10, 'student', 7, '192.168.2.185', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-19 11:59:33', NULL, NULL),
(11, 'student', 8, '192.168.2.229', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-19 12:00:06', NULL, NULL),
(12, 'student', 9, '192.168.2.192', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-19 12:00:49', NULL, NULL),
(13, 'student', 10, '192.168.100.65', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 12:01:20', NULL, NULL),
(14, 'student', 11, '192.168.2.234', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-19 12:01:21', NULL, NULL),
(15, 'student', 12, '192.168.100.54', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Mobile Safari/537.36', '2026-07-19 12:02:08', NULL, NULL),
(16, 'student', 9, '192.168.2.192', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-19 12:03:55', NULL, NULL),
(17, 'teacher', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-19 12:04:00', NULL, NULL),
(18, 'student', 13, '192.168.2.229', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-19 12:05:20', NULL, NULL),
(19, 'student', 14, '192.168.100.48', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 12:05:23', NULL, NULL),
(20, 'student', 15, '192.168.100.51', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 12:05:39', NULL, NULL),
(21, 'student', 11, '192.168.2.234', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-19 12:06:26', NULL, NULL),
(22, 'student', 17, '192.168.100.23', 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_5_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) GSA/429.1.942703598 Mobile/15E148 Safari/604.1', '2026-07-19 12:10:45', NULL, NULL),
(23, 'student', 16, '192.168.100.18', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 12:10:53', NULL, NULL),
(24, 'student', 18, '192.168.100.125', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 12:11:25', NULL, NULL),
(25, 'teacher', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-19 14:30:08', NULL, NULL),
(26, 'student', 5, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 14:33:46', NULL, NULL),
(27, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 14:37:37', NULL, NULL),
(28, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 14:42:09', NULL, NULL),
(29, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 14:42:43', NULL, NULL),
(30, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 14:46:00', NULL, NULL),
(31, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 14:48:31', NULL, NULL),
(32, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-19 15:04:05', NULL, NULL),
(33, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 15:11:45', NULL, NULL),
(34, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 15:17:43', NULL, NULL),
(35, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 15:23:57', NULL, NULL),
(36, 'student', 19, '192.168.18.49', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 15:40:20', NULL, NULL),
(37, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 15:52:21', NULL, NULL),
(38, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 16:09:46', NULL, NULL),
(39, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 16:11:41', NULL, NULL),
(40, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 16:12:36', NULL, NULL),
(41, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 16:14:25', NULL, NULL),
(42, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 16:21:34', NULL, NULL),
(43, 'teacher', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 16:23:57', NULL, NULL),
(44, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-19 16:34:53', NULL, NULL),
(45, 'teacher', 3, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 16:58:48', NULL, NULL),
(46, 'teacher', 3, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 17:00:46', NULL, NULL),
(47, 'teacher', 3, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 17:07:30', NULL, NULL),
(48, 'student', 23, '192.168.18.49', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 18:59:34', NULL, NULL),
(49, 'student', 24, '192.168.18.49', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 19:01:43', NULL, NULL),
(50, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 19:18:38', NULL, NULL),
(51, 'student', 19, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 19:23:13', NULL, NULL),
(52, 'student', 19, '192.168.18.49', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 19:28:21', NULL, NULL),
(53, 'student', 19, '192.168.18.49', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 19:32:16', NULL, NULL),
(54, 'student', 25, '192.168.18.49', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 19:33:08', NULL, NULL),
(55, 'student', 19, '192.168.18.49', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 19:33:33', NULL, NULL),
(56, 'student', 25, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 19:34:38', NULL, NULL),
(57, 'student', 26, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 19:41:41', NULL, NULL),
(58, 'student', 26, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 19:46:26', NULL, NULL),
(59, 'student', 25, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 19:49:47', NULL, NULL),
(60, 'student', 26, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 19:56:55', NULL, NULL),
(61, 'teacher', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-19 20:58:02', NULL, NULL),
(62, 'teacher', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-19 21:05:56', NULL, NULL),
(63, 'teacher', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 21:09:04', NULL, NULL),
(64, 'admin', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 21:10:09', NULL, NULL),
(65, 'admin', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 21:13:50', NULL, NULL),
(66, 'admin', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 21:21:10', NULL, NULL),
(67, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-19 21:28:09', NULL, NULL),
(68, 'teacher', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-19 21:33:19', NULL, NULL),
(69, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-19 21:36:44', NULL, NULL),
(70, 'teacher', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-19 22:26:35', NULL, NULL),
(71, 'teacher', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android; K) App1 AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36', '2026-07-19 22:29:06', NULL, NULL),
(72, 'teacher', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android; K) App1 AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36', '2026-07-19 22:33:35', NULL, NULL),
(73, 'admin', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android; K) App1 AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36', '2026-07-19 22:52:03', NULL, NULL),
(74, 'teacher', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-20 16:25:08', NULL, NULL),
(75, 'admin', 1, '192.168.18.20', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-20 16:30:20', NULL, NULL),
(76, 'teacher', 1, '192.168.18.20', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '2026-07-20 16:33:29', NULL, NULL),
(77, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-20 16:43:05', NULL, NULL),
(78, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-20 16:47:16', NULL, NULL),
(79, 'admin', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android; K) App1 AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36', '2026-07-20 16:54:24', NULL, NULL),
(80, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-20 19:24:04', NULL, NULL),
(81, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-20 19:26:13', NULL, NULL),
(82, 'teacher', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-20 19:26:53', NULL, NULL),
(83, 'teacher', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-20 19:49:44', NULL, NULL),
(84, 'teacher', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android; K) App1 AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36', '2026-07-20 20:31:26', NULL, NULL),
(85, 'admin', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android; K) App1 AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36', '2026-07-20 20:35:12', NULL, NULL),
(86, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-20 20:35:43', NULL, NULL),
(87, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-20 20:37:56', NULL, NULL),
(88, 'admin', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android; K) App1 AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36', '2026-07-20 21:08:15', NULL, NULL),
(89, 'admin', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36 OPR/133.0.0.0', '2026-07-20 21:15:10', NULL, NULL),
(90, 'admin', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android; K) App1 AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36', '2026-07-20 21:19:35', NULL, NULL),
(91, 'admin', 1, '192.168.18.3', 'Mozilla/5.0 (Linux; Android; K) App1 AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36', '2026-07-20 21:26:12', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `notification_id` int(11) NOT NULL,
  `user_type` enum('student','teacher','admin') NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`notification_id`, `user_type`, `user_id`, `title`, `message`, `is_read`, `created_at`) VALUES
(1, 'admin', 1, 'New Student Registration', 'A new student has registered: Jhangi Meghwar (Kumar). Please approve the account.', 0, '2026-07-19 10:29:53'),
(2, 'student', 3, 'Account Approved', 'Your account has been approved by admin. You can now login.', 0, '2026-07-19 10:30:05'),
(3, 'student', 3, 'Account Approved', 'Your account has been approved by admin. You can now login.', 0, '2026-07-19 10:30:08'),
(4, 'student', 3, 'Account Approved', 'Your account has been approved by admin. You can now login.', 0, '2026-07-19 10:30:09'),
(5, 'admin', 1, 'New Student Registration', 'A new student has registered: Jhangi Meghwar (Kumar).', 0, '2026-07-19 10:46:29'),
(6, 'admin', 1, 'New Student Registration', 'A new student has registered: Kumar (Abcd).', 0, '2026-07-19 10:50:09'),
(7, 'admin', 1, 'New Student Registration', 'A new student has registered: Abd (Makhan).', 0, '2026-07-19 10:52:07'),
(8, 'admin', 1, 'New Student Registration', 'A new student has registered: Wafabatool Shah (wafa shah).', 0, '2026-07-19 11:59:22'),
(9, 'admin', 1, 'New Student Registration', 'A new student has registered: Sayeda Haneen (Haneen).', 0, '2026-07-19 11:59:48'),
(10, 'admin', 1, 'New Student Registration', 'A new student has registered: Zara (zara).', 0, '2026-07-19 12:00:24'),
(11, 'admin', 1, 'New Student Registration', 'A new student has registered: Abdul Ahad (Abdul Ahad).', 0, '2026-07-19 12:01:02'),
(12, 'admin', 1, 'New Student Registration', 'A new student has registered: Amjad Ali Shah (Amjad).', 0, '2026-07-19 12:01:07'),
(13, 'admin', 1, 'New Student Registration', 'A new student has registered: Dahani (Zafar).', 0, '2026-07-19 12:01:33'),
(14, 'admin', 1, 'New Student Registration', 'A new student has registered: Sayeda Haneen (Haneen).', 0, '2026-07-19 12:05:03'),
(15, 'admin', 1, 'New Student Registration', 'A new student has registered: Hasnain (Hasnain78).', 0, '2026-07-19 12:05:16'),
(16, 'admin', 1, 'New Student Registration', 'A new student has registered: Agha Muhammad afzal (Agha Afzal).', 0, '2026-07-19 12:05:25'),
(17, 'admin', 1, 'New Student Registration', 'A new student has registered: Sayeda Haneen (Haneen_hussain).', 0, '2026-07-19 12:10:01'),
(18, 'admin', 1, 'New Student Registration', 'A new student has registered: Rida (Rida).', 0, '2026-07-19 12:10:21'),
(19, 'admin', 1, 'New Student Registration', 'A new student has registered: Muddasir Ali Shah (Sayed).', 0, '2026-07-19 12:11:14'),
(20, 'admin', 1, 'New Student Registration', 'A new student has registered: abcdd (abcdd).', 0, '2026-07-19 14:37:08'),
(21, 'admin', 1, 'New Student Registration', 'A new student has registered: Jhangi Meghwar (Kumar).', 0, '2026-07-19 18:58:05'),
(22, 'admin', 1, 'New Student Registration', 'A new student has registered: aaa (aaa).', 0, '2026-07-19 19:00:58'),
(23, 'admin', 1, 'New Student Registration', 'A new student has registered: Jhangi Meghwar (Kumar).', 0, '2026-07-19 19:32:53'),
(24, 'admin', 1, 'New Student Registration', 'A new student has registered: Kkk (kkk).', 0, '2026-07-19 19:35:27'),
(25, 'admin', 1, 'New Student Registration', 'A new student has registered: Akash Kumar (Aksss).', 0, '2026-07-19 20:00:48'),
(26, 'admin', 1, 'New Student Registration', 'A new student has registered: Jhangi Meghwar (Kumar).', 0, '2026-07-19 20:19:58');

-- --------------------------------------------------------

--
-- Table structure for table `sections`
--

CREATE TABLE `sections` (
  `section_id` int(11) NOT NULL,
  `section_name` varchar(10) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `sections`
--

INSERT INTO `sections` (`section_id`, `section_name`, `created_at`) VALUES
(1, 'A', '2026-07-19 09:09:59'),
(2, 'B', '2026-07-19 09:09:59'),
(3, 'C', '2026-07-19 09:09:59');

-- --------------------------------------------------------

--
-- Table structure for table `semesters`
--

CREATE TABLE `semesters` (
  `semester_id` int(11) NOT NULL,
  `semester_name` varchar(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `semesters`
--

INSERT INTO `semesters` (`semester_id`, `semester_name`, `created_at`) VALUES
(1, '1', '2026-07-19 09:09:59'),
(2, '2', '2026-07-19 09:09:59'),
(3, '3', '2026-07-19 09:09:59'),
(4, '4', '2026-07-19 09:09:59'),
(5, '5', '2026-07-19 09:09:59'),
(6, '6', '2026-07-19 09:09:59'),
(7, '7', '2026-07-19 09:09:59'),
(8, '8', '2026-07-19 09:09:59');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `student_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `roll_number` varchar(20) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `batch_id` int(11) DEFAULT NULL,
  `semester_id` int(11) DEFAULT NULL,
  `section_id` int(11) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `is_approved` tinyint(1) DEFAULT 0,
  `approved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`student_id`, `username`, `roll_number`, `full_name`, `email`, `password`, `department_id`, `batch_id`, `semester_id`, `section_id`, `phone`, `is_approved`, `approved_at`, `created_at`) VALUES
(34, 'abcdd', '55', 'Akash Kumar', 'khokher.akumarr@gmail.com', '123456', 1, 3, 2, 2, '03440371108', 1, NULL, '2026-07-19 22:40:55'),
(35, 'Noshad', '66', 'Qbc', 'nkheerani2018@gmail.com', '123456', 1, 3, 2, 1, '03408886798', 1, NULL, '2026-07-20 16:27:29'),
(37, 'Akash', '88', 'A', 'khokher.akumar@gmail.com', '123456', 1, 1, 2, 1, '03400087639', 1, NULL, '2026-07-20 21:28:46');

-- --------------------------------------------------------

--
-- Table structure for table `student_devices`
--

CREATE TABLE `student_devices` (
  `device_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `device_identifier` varchar(255) NOT NULL,
  `device_name` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `registered_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_used` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_locked` tinyint(1) DEFAULT 0,
  `locked_at` timestamp NULL DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `device_type` varchar(50) DEFAULT NULL,
  `cookie_exists` tinyint(1) DEFAULT 0,
  `last_login` timestamp NULL DEFAULT NULL,
  `device_code` varchar(4) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_devices`
--

INSERT INTO `student_devices` (`device_id`, `student_id`, `device_identifier`, `device_name`, `is_active`, `registered_at`, `last_used`, `is_locked`, `locked_at`, `ip_address`, `device_type`, `cookie_exists`, `last_login`, `device_code`) VALUES
(31, 34, 'TW96aWxsYS81LjAgKExpbnV4OyBBbmRy', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Sa', 1, '2026-07-19 22:40:55', '2026-07-19 22:41:23', 0, NULL, NULL, 'Unknown', 1, NULL, '7012'),
(32, 35, 'TW96aWxsYS81LjAgKExpbnV4OyBBbmRy', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Sa', 1, '2026-07-20 16:27:29', '2026-07-20 16:28:02', 0, NULL, NULL, 'Unknown', 1, NULL, '9705'),
(34, 37, 'TW96aWxsYS81LjAgKExpbnV4OyBBbmRy', 'Mozilla/5.0 (Linux; Android; K) App1 AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mo', 1, '2026-07-20 21:28:46', '2026-07-20 21:29:22', 0, NULL, NULL, 'Unknown', 1, NULL, '3641');

-- --------------------------------------------------------

--
-- Table structure for table `subjects`
--

CREATE TABLE `subjects` (
  `subject_id` int(11) NOT NULL,
  `subject_name` varchar(100) NOT NULL,
  `subject_code` varchar(20) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `semester_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `subjects`
--

INSERT INTO `subjects` (`subject_id`, `subject_name`, `subject_code`, `department_id`, `semester_id`, `created_at`) VALUES
(1, 'Database Systems', 'CS-301', 1, 3, '2026-07-19 09:09:59'),
(2, 'Web Development', 'CS-302', 1, 3, '2026-07-19 09:09:59'),
(3, 'Software Engineering', 'CS-303', 1, 3, '2026-07-19 09:09:59');

-- --------------------------------------------------------

--
-- Table structure for table `teachers`
--

CREATE TABLE `teachers` (
  `teacher_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `teachers`
--

INSERT INTO `teachers` (`teacher_id`, `username`, `email`, `password`, `full_name`, `department_id`, `phone`, `created_at`) VALUES
(1, 'teacher', 'teacher@university.edu', 'admin123', 'Mr. Ahmed', 1, '1234567890', '2026-07-19 09:09:59'),
(3, 'akash', 'khokher.akumar@gmail.com', '12345678', 'Akash Kumar', 1, '03440371108', '2026-07-19 16:58:35');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `active_sessions`
--
ALTER TABLE `active_sessions`
  ADD PRIMARY KEY (`session_id`),
  ADD UNIQUE KEY `unique_active_session` (`student_id`,`device_id`),
  ADD KEY `idx_active_sessions_student` (`student_id`),
  ADD KEY `idx_active_sessions_device` (`device_id`);

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`attendance_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `session_id` (`session_id`),
  ADD KEY `teacher_id` (`teacher_id`);

--
-- Indexes for table `attendance_sessions`
--
ALTER TABLE `attendance_sessions`
  ADD PRIMARY KEY (`session_id`),
  ADD UNIQUE KEY `qr_code` (`qr_code`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `subject_id` (`subject_id`),
  ADD KEY `semester_id` (`semester_id`),
  ADD KEY `section_id` (`section_id`),
  ADD KEY `batch_id` (`batch_id`);

--
-- Indexes for table `batches`
--
ALTER TABLE `batches`
  ADD PRIMARY KEY (`batch_id`),
  ADD UNIQUE KEY `batch_year` (`batch_year`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`department_id`),
  ADD UNIQUE KEY `department_name` (`department_name`);

--
-- Indexes for table `login_logs`
--
ALTER TABLE `login_logs`
  ADD PRIMARY KEY (`log_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`notification_id`);

--
-- Indexes for table `sections`
--
ALTER TABLE `sections`
  ADD PRIMARY KEY (`section_id`),
  ADD UNIQUE KEY `section_name` (`section_name`);

--
-- Indexes for table `semesters`
--
ALTER TABLE `semesters`
  ADD PRIMARY KEY (`semester_id`),
  ADD UNIQUE KEY `semester_name` (`semester_name`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`student_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `roll_number` (`roll_number`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `semester_id` (`semester_id`),
  ADD KEY `section_id` (`section_id`);

--
-- Indexes for table `student_devices`
--
ALTER TABLE `student_devices`
  ADD PRIMARY KEY (`device_id`),
  ADD UNIQUE KEY `unique_student_device` (`student_id`,`device_identifier`),
  ADD KEY `idx_device_code` (`device_code`);

--
-- Indexes for table `subjects`
--
ALTER TABLE `subjects`
  ADD PRIMARY KEY (`subject_id`),
  ADD UNIQUE KEY `subject_code` (`subject_code`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `semester_id` (`semester_id`);

--
-- Indexes for table `teachers`
--
ALTER TABLE `teachers`
  ADD PRIMARY KEY (`teacher_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `department_id` (`department_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `active_sessions`
--
ALTER TABLE `active_sessions`
  MODIFY `session_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `attendance_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `attendance_sessions`
--
ALTER TABLE `attendance_sessions`
  MODIFY `session_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `batches`
--
ALTER TABLE `batches`
  MODIFY `batch_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `department_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `login_logs`
--
ALTER TABLE `login_logs`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=92;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `notification_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `sections`
--
ALTER TABLE `sections`
  MODIFY `section_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `semesters`
--
ALTER TABLE `semesters`
  MODIFY `semester_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `student_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=38;

--
-- AUTO_INCREMENT for table `student_devices`
--
ALTER TABLE `student_devices`
  MODIFY `device_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT for table `subjects`
--
ALTER TABLE `subjects`
  MODIFY `subject_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `teachers`
--
ALTER TABLE `teachers`
  MODIFY `teacher_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `active_sessions`
--
ALTER TABLE `active_sessions`
  ADD CONSTRAINT `active_sessions_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `active_sessions_ibfk_2` FOREIGN KEY (`device_id`) REFERENCES `student_devices` (`device_id`) ON DELETE CASCADE;

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_ibfk_2` FOREIGN KEY (`session_id`) REFERENCES `attendance_sessions` (`session_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_ibfk_3` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`teacher_id`) ON DELETE CASCADE;

--
-- Constraints for table `attendance_sessions`
--
ALTER TABLE `attendance_sessions`
  ADD CONSTRAINT `attendance_sessions_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`teacher_id`),
  ADD CONSTRAINT `attendance_sessions_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`),
  ADD CONSTRAINT `attendance_sessions_ibfk_3` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`semester_id`),
  ADD CONSTRAINT `attendance_sessions_ibfk_4` FOREIGN KEY (`section_id`) REFERENCES `sections` (`section_id`),
  ADD CONSTRAINT `attendance_sessions_ibfk_5` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`batch_id`);

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `students_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`),
  ADD CONSTRAINT `students_ibfk_2` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`batch_id`),
  ADD CONSTRAINT `students_ibfk_3` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`semester_id`),
  ADD CONSTRAINT `students_ibfk_4` FOREIGN KEY (`section_id`) REFERENCES `sections` (`section_id`);

--
-- Constraints for table `student_devices`
--
ALTER TABLE `student_devices`
  ADD CONSTRAINT `student_devices_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE;

--
-- Constraints for table `subjects`
--
ALTER TABLE `subjects`
  ADD CONSTRAINT `subjects_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`),
  ADD CONSTRAINT `subjects_ibfk_2` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`semester_id`);

--
-- Constraints for table `teachers`
--
ALTER TABLE `teachers`
  ADD CONSTRAINT `teachers_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
