-- Backup (auto_midnight) of database `u847017593_gym_db12312312`
-- Generated: 2026-02-18 07:52:48 +08:00

SET FOREIGN_KEY_CHECKS=0;

DROP TABLE IF EXISTS `announcements`;
CREATE TABLE `announcements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1,
  `target_audience` enum('everyone','members_only','staff_only') DEFAULT 'everyone',
  PRIMARY KEY (`id`),
  KEY `created_by` (`created_by`),
  KEY `idx_active` (`is_active`),
  KEY `idx_created` (`created_at`),
  CONSTRAINT `announcements_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `attendance`;
CREATE TABLE `attendance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `member_id` int(11) NOT NULL,
  `check_in` datetime NOT NULL,
  `check_out` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `member_id` (`member_id`),
  KEY `idx_date` (`check_in`),
  CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `memberships` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `attendance` (`id`, `member_id`, `check_in`, `check_out`) VALUES ('1', '1', '2026-02-07 10:45:38', '2026-02-07 10:46:48');
INSERT INTO `attendance` (`id`, `member_id`, `check_in`, `check_out`) VALUES ('2', '1', '2026-02-09 20:07:34', '2026-02-09 20:08:12');

DROP TABLE IF EXISTS `class_bookings`;
CREATE TABLE `class_bookings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `payment_method` enum('cash','online') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` enum('pending','confirmed','cancelled') DEFAULT 'pending',
  `rejected_reason` text DEFAULT NULL,
  `paymongo_payment_id` varchar(100) DEFAULT NULL,
  `booked_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `attended` tinyint(1) DEFAULT 0,
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `cancelled_by` int(11) DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `refund_status` enum('none','requested','approved','rejected') DEFAULT 'none',
  `refund_amount` decimal(10,2) DEFAULT NULL,
  `refund_method` varchar(50) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `paymongo_session_id` varchar(255) DEFAULT NULL,
  `payment_status` varchar(50) DEFAULT 'unpaid',
  `payment_reference` varchar(255) DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `cancel_approved_at` datetime DEFAULT NULL,
  `cancel_approved_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_booking` (`user_id`,`class_id`,`booked_at`),
  KEY `class_id` (`class_id`),
  KEY `approved_by` (`approved_by`),
  KEY `idx_user_week` (`user_id`,`booked_at`),
  KEY `idx_status` (`status`),
  KEY `fk_cancel_approved_by` (`cancel_approved_by`),
  CONSTRAINT `class_bookings_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `class_bookings_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `gym_classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `class_bookings_ibfk_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_cancel_approved_by` FOREIGN KEY (`cancel_approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `class_bookings` (`id`, `user_id`, `class_id`, `payment_method`, `amount`, `status`, `rejected_reason`, `paymongo_payment_id`, `booked_at`, `attended`, `approved_by`, `approved_at`, `cancelled_by`, `cancelled_at`, `refund_status`, `refund_amount`, `refund_method`, `notes`, `paymongo_session_id`, `payment_status`, `payment_reference`, `paid_at`, `updated_at`, `cancel_approved_at`, `cancel_approved_by`) VALUES ('1', '35', '6', 'cash', '20.00', 'confirmed', NULL, NULL, '2026-02-07 04:06:04', '0', '25', '2026-02-07 14:38:07', NULL, NULL, 'none', NULL, NULL, NULL, NULL, 'unpaid', NULL, NULL, '2026-02-07 06:38:07', NULL, NULL);

DROP TABLE IF EXISTS `coaches`;
CREATE TABLE `coaches` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `role` varchar(100) NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `bio` text DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `specialty_image` varchar(255) DEFAULT NULL,
  `facebook` varchar(255) DEFAULT NULL,
  `instagram` varchar(100) DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 10,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `is_verified` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `coaches` (`id`, `name`, `role`, `full_name`, `bio`, `photo`, `specialty_image`, `facebook`, `instagram`, `image`, `sort_order`, `is_active`, `is_verified`, `created_at`, `updated_at`) VALUES ('2', 'Coach Hasser', 'Head Coach', '', 'Coach Hasser  leads Super Red Metallic Fitness Gym with passion, discipline, and a results‑driven approach. He specializes in strength training, functional fitness, and personalized programs that challenge members to exceed their limits', '/uploads/coaches/1770988872_avatar_f2f12f6c_ac00f34125c8e17f.png', '/uploads/coaches/1770988872_spec_445a76fb_ac00f34125c8e17f.png', '', '', NULL, '50', '1', '1', '2026-02-13 21:21:12', NULL);
INSERT INTO `coaches` (`id`, `name`, `role`, `full_name`, `bio`, `photo`, `specialty_image`, `facebook`, `instagram`, `image`, `sort_order`, `is_active`, `is_verified`, `created_at`, `updated_at`) VALUES ('3', 'Coach Maine', 'Empowerment Trainer', '', 'Passionate about helping women unlock their strongest, healthiest selves, Coach Maine is a certified fitness coach specializing in weight loss, core strength, and functional training.', '/uploads/coaches/1770989071_avatar_2ab6d094_ab7d6b644ec26d8c.png', '/uploads/coaches/1770989071_spec_39741397_ab7d6b644ec26d8c.png', '', '', NULL, '60', '1', '1', '2026-02-13 21:24:31', '2026-02-13 21:24:42');
INSERT INTO `coaches` (`id`, `name`, `role`, `full_name`, `bio`, `photo`, `specialty_image`, `facebook`, `instagram`, `image`, `sort_order`, `is_active`, `is_verified`, `created_at`, `updated_at`) VALUES ('4', 'Coach Jennard', 'Kids\' Fitness & Nutrition Mentor', '', 'Coach Jennard is a certified sports nutritionist and youth fitness trainer.\r\nHe specializes in helping kids build strength, confidence, and healthy habits.', '/uploads/coaches/1770989272_avatar_6105cb36_aad8b1c1e385291d.png', '/uploads/coaches/1770989272_spec_22a00246_aad8b1c1e385291d.png', '', '', NULL, '70', '1', '1', '2026-02-13 21:27:52', NULL);
INSERT INTO `coaches` (`id`, `name`, `role`, `full_name`, `bio`, `photo`, `specialty_image`, `facebook`, `instagram`, `image`, `sort_order`, `is_active`, `is_verified`, `created_at`, `updated_at`) VALUES ('5', 'Coach Ken', 'Youth Strength & Wellness Trainer', '', 'Coach Ken, Strength & Conditioning Specialist with a passion for youth fitness.', '/uploads/coaches/1770989550_avatar_b77f0d78_b06219c0f7042935.png', '/uploads/coaches/1770989550_spec_b34edd27_b06219c0f7042935.png', '', '', NULL, '80', '1', '1', '2026-02-13 21:32:30', NULL);

DROP TABLE IF EXISTS `contact_messages`;
CREATE TABLE `contact_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `submitted_at` datetime DEFAULT current_timestamp(),
  `replied_at` datetime DEFAULT NULL,
  `replied_by` int(10) unsigned DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `ip_address` varchar(45) DEFAULT NULL,
  `reply_subject` varchar(255) DEFAULT NULL,
  `reply_body` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_submitted_at` (`submitted_at` DESC),
  KEY `idx_is_read` (`is_read`),
  KEY `idx_email` (`email`(50)),
  KEY `idx_search` (`name`(50),`email`(50),`subject`(80))
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `contact_messages` (`id`, `name`, `email`, `subject`, `message`, `submitted_at`, `replied_at`, `replied_by`, `is_read`, `ip_address`, `reply_subject`, `reply_body`) VALUES ('2', 'Jeff Janier', 'jeffjanier.27@gmail.com', 'Recommendations', 'Spending at your gym is nice', '2026-02-11 16:48:58', NULL, NULL, '0', '49.151.183.70', NULL, NULL);
INSERT INTO `contact_messages` (`id`, `name`, `email`, `subject`, `message`, `submitted_at`, `replied_at`, `replied_by`, `is_read`, `ip_address`, `reply_subject`, `reply_body`) VALUES ('3', 'Jeff Janier', 'superredmetallic3@gmail.com', 'Recommendations', 'Super great', '2026-02-11 16:55:49', NULL, NULL, '0', '2001:4455:901f:c400:9150:3949:a245:8171', NULL, NULL);
INSERT INTO `contact_messages` (`id`, `name`, `email`, `subject`, `message`, `submitted_at`, `replied_at`, `replied_by`, `is_read`, `ip_address`, `reply_subject`, `reply_body`) VALUES ('4', 'Jeff Janier', 'superredmetallic3@gmail.com', 'Recommendations', 'Super great', '2026-02-11 17:10:24', NULL, NULL, '0', '2001:4455:901f:c400:9150:3949:a245:8171', NULL, NULL);
INSERT INTO `contact_messages` (`id`, `name`, `email`, `subject`, `message`, `submitted_at`, `replied_at`, `replied_by`, `is_read`, `ip_address`, `reply_subject`, `reply_body`) VALUES ('5', 'Jeff Janier', 'superredmetallic3@gmail.com', 'Recommendations', 'Super great', '2026-02-11 17:10:32', NULL, NULL, '0', '2001:4455:901f:c400:9150:3949:a245:8171', NULL, NULL);
INSERT INTO `contact_messages` (`id`, `name`, `email`, `subject`, `message`, `submitted_at`, `replied_at`, `replied_by`, `is_read`, `ip_address`, `reply_subject`, `reply_body`) VALUES ('6', 'Jeff Janier', 'superredmetallic3@gmail.com', 'Recommendations', 'nothing much well', '2026-02-11 20:39:40', NULL, NULL, '0', '2001:4455:901f:c400:9150:3949:a245:8171', NULL, NULL);
INSERT INTO `contact_messages` (`id`, `name`, `email`, `subject`, `message`, `submitted_at`, `replied_at`, `replied_by`, `is_read`, `ip_address`, `reply_subject`, `reply_body`) VALUES ('7', 'Jeff Janier', 'admin@gym.com', 'Welcome to web app', 'please use accordingly to the system', '2026-02-11 21:59:10', NULL, NULL, '1', '2001:4455:901f:c400:9150:3949:a245:8171', NULL, NULL);
INSERT INTO `contact_messages` (`id`, `name`, `email`, `subject`, `message`, `submitted_at`, `replied_at`, `replied_by`, `is_read`, `ip_address`, `reply_subject`, `reply_body`) VALUES ('8', 'alexis Buenaventura', 'jeffyname777@gmail.com', 'Welcome to web app', 'Good website let me teach you to improve', '2026-02-16 05:49:28', '2026-02-16 13:10:21', NULL, '1', '2001:4455:901f:c400:5dfe:5652:8005:cc62', 'Re: Welcome to web app', 'asdasdsadsadasdsadasdsadsa');

DROP TABLE IF EXISTS `contact_submissions`;
CREATE TABLE `contact_submissions` (
  `    id` int(11) NOT NULL AUTO_INCREMENT,
  `    name` varchar(100) NOT NULL,
  `    email` varchar(100) NOT NULL,
  `    subject` varchar(150) NOT NULL,
  `    message` text NOT NULL,
  `    ip_address` varchar(45) DEFAULT NULL,
  `    submitted_at` datetime DEFAULT current_timestamp(),
  `replied_at` datetime DEFAULT NULL,
  `replied_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`    id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `email_verification_codes`;
CREATE TABLE `email_verification_codes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `code` char(6) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `attempts` tinyint(4) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_code` (`code`),
  KEY `idx_email` (`email`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `email_verification_codes_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `email_verifications`;
CREATE TABLE `email_verifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `token` varchar(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_token` (`token`),
  KEY `idx_email` (`email`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `email_verifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `faqs`;
CREATE TABLE `faqs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `question` varchar(255) NOT NULL,
  `answer` text NOT NULL,
  `sort_order` int(11) DEFAULT 10,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `faqs` (`id`, `question`, `answer`, `sort_order`, `created_at`, `updated_at`, `is_active`) VALUES ('1', 'What are your gym hours?', 'We are open every day from 5:00 AM to 11:00 PM.', '10', '2026-01-26 08:09:02', '2026-02-03 20:45:19', '1');
INSERT INTO `faqs` (`id`, `question`, `answer`, `sort_order`, `created_at`, `updated_at`, `is_active`) VALUES ('2', 'Do you offer special training?', 'Yes, we have certified trainers available for personal training.', '20', '2026-01-26 08:10:00', '2026-02-03 20:45:59', '1');
INSERT INTO `faqs` (`id`, `question`, `answer`, `sort_order`, `created_at`, `updated_at`, `is_active`) VALUES ('3', 'Do you offer short-term passes/membership?', 'Day-pass: Enjoy full access to the gym for a single day, great for visitors or those trying us out.\r\nWeekly-pass: A one-week membership that allows unlimited workouts during the week, perfect for short-term stays or busy schedules.\r\nMonthly-pass: A flexible month-long membership with unlimited access, ideal for those who want commitment without a long-term contract.', '30', '2026-02-03 20:48:59', '2026-02-03 20:48:59', '1');
INSERT INTO `faqs` (`id`, `question`, `answer`, `sort_order`, `created_at`, `updated_at`, `is_active`) VALUES ('4', 'How does the Digital Pass work?', 'Members receive a unique digital pass that can be accessed via the web system or mobile device. This pass acts as your secure entry credential, eliminating the need for physical cards.', '40', '2026-02-03 20:51:09', '2026-02-03 20:51:09', '1');
INSERT INTO `faqs` (`id`, `question`, `answer`, `sort_order`, `created_at`, `updated_at`, `is_active`) VALUES ('5', 'is my membership informations safe?', 'Yes. All membership data is stored using encrypted protocols and multi-layer authentication to ensure your information remains private and secure.', '50', '2026-02-03 20:51:38', '2026-02-03 20:51:38', '1');
INSERT INTO `faqs` (`id`, `question`, `answer`, `sort_order`, `created_at`, `updated_at`, `is_active`) VALUES ('6', 'How do I access the system?', 'Simply log in through our secure web portal using your registered email and password. Premium members may also enable two-factor authentication for added protection.', '60', '2026-02-03 20:51:57', '2026-02-03 20:52:10', '1');
INSERT INTO `faqs` (`id`, `question`, `answer`, `sort_order`, `created_at`, `updated_at`, `is_active`) VALUES ('7', 'Can I upgrade my membership online?', 'Yes. Upgrades to day-pass, weekly-pass, or monthly-pass plans can be done directly through the web system, with instant activation of new features.', '70', '2026-02-03 20:52:59', '2026-02-03 20:52:59', '1');

DROP TABLE IF EXISTS `gym_classes`;
CREATE TABLE `gym_classes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `schedule_date` date NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) DEFAULT 0.00,
  `instructor` varchar(100) DEFAULT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `duration_minutes` int(11) DEFAULT 60,
  `capacity` int(11) DEFAULT 20,
  `recurring` enum('none','weekly','monthly') NOT NULL DEFAULT 'none',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `gym_classes` (`id`, `name`, `schedule_date`, `description`, `price`, `instructor`, `start_time`, `end_time`, `duration_minutes`, `capacity`, `recurring`, `is_active`, `created_at`, `updated_at`) VALUES ('1', 'HIIT Blast', '2026-02-17', 'High-intensity interval training for fat burn', '350.00', 'Coach Mike', '06:00:00', '10:00:00', '45', '15', 'none', '1', '2025-12-30 03:00:12', '2026-02-15 21:56:58');
INSERT INTO `gym_classes` (`id`, `name`, `schedule_date`, `description`, `price`, `instructor`, `start_time`, `end_time`, `duration_minutes`, `capacity`, `recurring`, `is_active`, `created_at`, `updated_at`) VALUES ('2', 'Yoga Flow', '2026-01-11', 'Relaxing vinyasa yoga for flexibility', '250.00', 'Sarah Yoga', '07:00:00', '10:00:00', '60', '25', 'none', '1', '2025-12-30 03:00:12', '2026-01-19 13:22:56');
INSERT INTO `gym_classes` (`id`, `name`, `schedule_date`, `description`, `price`, `instructor`, `start_time`, `end_time`, `duration_minutes`, `capacity`, `recurring`, `is_active`, `created_at`, `updated_at`) VALUES ('3', 'Zumba Party', '2026-02-24', 'Fun dance fitness class', '200.00', 'DJ Anna', '07:00:00', '10:00:00', '60', '30', 'none', '1', '2025-12-30 03:00:12', '2026-02-15 21:56:26');
INSERT INTO `gym_classes` (`id`, `name`, `schedule_date`, `description`, `price`, `instructor`, `start_time`, `end_time`, `duration_minutes`, `capacity`, `recurring`, `is_active`, `created_at`, `updated_at`) VALUES ('4', 'Strength Training', '2026-01-30', 'Weight lifting and muscle building', '300.00', 'Coach Rex', '05:30:00', '10:00:00', '90', '12', 'none', '1', '2025-12-30 03:00:12', '2026-01-27 04:50:23');
INSERT INTO `gym_classes` (`id`, `name`, `schedule_date`, `description`, `price`, `instructor`, `start_time`, `end_time`, `duration_minutes`, `capacity`, `recurring`, `is_active`, `created_at`, `updated_at`) VALUES ('5', 'sample YOPGA', '2026-01-21', 'dasdasdasdsadsadsadsa', '20.00', 'coach dean', '07:30:00', '10:30:00', '60', '20', 'none', '1', '2026-01-19 22:47:16', '2026-01-19 22:47:52');
INSERT INTO `gym_classes` (`id`, `name`, `schedule_date`, `description`, `price`, `instructor`, `start_time`, `end_time`, `duration_minutes`, `capacity`, `recurring`, `is_active`, `created_at`, `updated_at`) VALUES ('6', 'Zumba HIIT', '2026-02-07', '', '20.00', 'Coach Kenneth', '15:00:00', '16:00:00', '60', '20', 'none', '1', '2026-02-07 04:04:50', '2026-02-07 04:04:50');

DROP TABLE IF EXISTS `hero_carousel`;
CREATE TABLE `hero_carousel` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(150) NOT NULL,
  `subtitle` varchar(255) DEFAULT NULL,
  `image` varchar(255) NOT NULL,
  `button_text` varchar(60) DEFAULT NULL,
  `button_link` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 10,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `hero_carousel` (`id`, `title`, `subtitle`, `image`, `button_text`, `button_link`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES ('1', 'POWER. PROGRESS. PRIDE.', 'Elevate your training with our world-class gym facilities.', '/uploads/hero/1770084219_ea8d7fbfd32f3a27.jpg', '', '', '2', '1', '2026-01-22 07:41:28', '2026-02-03 10:05:52');
INSERT INTO `hero_carousel` (`id`, `title`, `subtitle`, `image`, `button_text`, `button_link`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES ('2', 'THE ULTIMATE TRAINING GROUND', 'Visit us at Dream Plaza Corner Subic and experience the most advanced gym floor in the city.', '/uploads/hero/1770084235_e3e7a9400a50838e.jpg', '', '', '3', '1', '2026-01-22 07:49:13', '2026-02-03 10:08:08');
INSERT INTO `hero_carousel` (`id`, `title`, `subtitle`, `image`, `button_text`, `button_link`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES ('3', 'UNLEASH YOUR INNER ATHLETE', 'Precision equipment and elite coaching to help you shatter your personal bests.', '/uploads/hero/1770084106_6cc1fd8e153dd240.jpg', '', '', '1', '1', '2026-01-22 08:05:41', '2026-02-03 10:05:09');

DROP TABLE IF EXISTS `landing_membership_plans`;
CREATE TABLE `landing_membership_plans` (
  `    id` int(11) NOT NULL AUTO_INCREMENT,
  `    plan_name` varchar(100) NOT NULL,
  `    price` decimal(10,2) NOT NULL,
  `    description` text DEFAULT NULL,
  `    features` text DEFAULT NULL,
  `    status` enum('active','inactive','archived') DEFAULT 'active',
  `    created_at` datetime DEFAULT current_timestamp(),
  `    updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `sort_order` int(11) DEFAULT 10,
  `status` enum('active','inactive','archived') NOT NULL DEFAULT 'active',
  PRIMARY KEY (`    id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `logs`;
CREATE TABLE `logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `action` varchar(100) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_action` (`action`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `logs` (`id`, `user_id`, `action`, `details`, `created_at`) VALUES ('1', '35', 'paymongo_attempt', 'Started PayMongo session: cs_5a82d32c4af1e3b98feba31a for plan 2', '2026-02-13 05:40:54');
INSERT INTO `logs` (`id`, `user_id`, `action`, `details`, `created_at`) VALUES ('2', '35', 'paymongo_attempt', 'Started PayMongo session: cs_2c4b3584e0a4ab78d84942ca for plan 2', '2026-02-13 05:41:38');
INSERT INTO `logs` (`id`, `user_id`, `action`, `details`, `created_at`) VALUES ('3', '35', 'paymongo_attempt', 'Started PayMongo session: cs_7dc1af323a18b577d56424bb for plan 2', '2026-02-13 05:42:07');
INSERT INTO `logs` (`id`, `user_id`, `action`, `details`, `created_at`) VALUES ('4', '35', 'paymongo_attempt', 'Started PayMongo session: cs_794dd912c12d30daa8d588d7 for plan 2', '2026-02-13 05:43:21');
INSERT INTO `logs` (`id`, `user_id`, `action`, `details`, `created_at`) VALUES ('5', '35', 'paymongo_checkout_started', 'Session cs_556883472a33ce2e30deec6b | Plan 2 | ₱56', '2026-02-13 05:49:56');
INSERT INTO `logs` (`id`, `user_id`, `action`, `details`, `created_at`) VALUES ('6', '35', 'paymongo_checkout_started', 'Session cs_2f19539ab3af87660f37fa97 | Plan 2 | ₱56', '2026-02-13 06:01:43');

DROP TABLE IF EXISTS `member_assigned_plans`;
CREATE TABLE `member_assigned_plans` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `plan_id` int(11) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_assignment` (`user_id`,`plan_id`),
  KEY `plan_id` (`plan_id`),
  CONSTRAINT `member_assigned_plans_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `member_assigned_plans_ibfk_2` FOREIGN KEY (`plan_id`) REFERENCES `workout_plans` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `member_progress`;
CREATE TABLE `member_progress` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `date` date NOT NULL,
  `weight` decimal(5,2) DEFAULT NULL,
  `height` decimal(5,2) DEFAULT NULL,
  `body_fat` decimal(4,2) DEFAULT NULL,
  `muscle_mass` decimal(5,2) DEFAULT NULL,
  `waist` decimal(5,2) DEFAULT NULL,
  `chest` decimal(5,2) DEFAULT NULL,
  `arms` decimal(5,2) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_user_date` (`user_id`,`date`),
  KEY `idx_user` (`user_id`),
  KEY `idx_date` (`date`),
  CONSTRAINT `member_progress_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `member_progress` (`id`, `user_id`, `date`, `weight`, `height`, `body_fat`, `muscle_mass`, `waist`, `chest`, `arms`, `notes`, `created_at`) VALUES ('1', '35', '2026-02-07', '95.00', NULL, NULL, NULL, '36.00', '50.00', '50.00', 'None', '2026-02-07 03:13:03');
INSERT INTO `member_progress` (`id`, `user_id`, `date`, `weight`, `height`, `body_fat`, `muscle_mass`, `waist`, `chest`, `arms`, `notes`, `created_at`) VALUES ('6', '35', '2026-02-06', '95.00', NULL, NULL, NULL, '45.00', '75.00', '65.00', 'Feeling Great', '2026-02-07 10:52:06');
INSERT INTO `member_progress` (`id`, `user_id`, `date`, `weight`, `height`, `body_fat`, `muscle_mass`, `waist`, `chest`, `arms`, `notes`, `created_at`) VALUES ('7', '35', '2026-02-04', '75.00', NULL, NULL, NULL, '55.00', '65.00', '62.00', 'Good', '2026-02-07 10:54:07');

DROP TABLE IF EXISTS `member_testimonies`;
CREATE TABLE `member_testimonies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `testimony` text NOT NULL,
  `rating` tinyint(4) NOT NULL CHECK (`rating` between 1 and 5),
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `is_hidden` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `admin_note` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_user_status` (`user_id`,`status`),
  KEY `idx_status_active` (`status`,`is_active`),
  CONSTRAINT `member_testimonies_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `member_testimonies` (`id`, `user_id`, `testimony`, `rating`, `status`, `is_hidden`, `is_active`, `admin_note`, `created_at`, `updated_at`) VALUES ('1', '3', 'Good and best gym ever', '5', 'approved', '0', '1', NULL, '2026-01-26 09:20:29', '2026-01-26 09:27:16');
INSERT INTO `member_testimonies` (`id`, `user_id`, `testimony`, `rating`, `status`, `is_hidden`, `is_active`, `admin_note`, `created_at`, `updated_at`) VALUES ('2', '35', 'I joined this community it was great and good ambiance', '5', 'approved', '0', '1', NULL, '2026-02-11 12:35:30', '2026-02-11 14:27:58');
INSERT INTO `member_testimonies` (`id`, `user_id`, `testimony`, `rating`, `status`, `is_hidden`, `is_active`, `admin_note`, `created_at`, `updated_at`) VALUES ('3', '37', 'Great gym experience', '5', 'approved', '0', '1', NULL, '2026-02-11 14:24:47', '2026-02-11 14:28:02');
INSERT INTO `member_testimonies` (`id`, `user_id`, `testimony`, `rating`, `status`, `is_hidden`, `is_active`, `admin_note`, `created_at`, `updated_at`) VALUES ('4', '38', '\"Training at Super Red Metallic Fitness Gym has been a game-changer for me. The energy of the place is unmatched—the vibrant atmosphere keeps me motivated, and the equipment is top-notch.', '5', 'approved', '0', '1', NULL, '2026-02-11 14:27:09', '2026-02-11 14:28:00');

DROP TABLE IF EXISTS `member_workout_plans`;
CREATE TABLE `member_workout_plans` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
  `exercise_name` varchar(255) NOT NULL,
  `sets` int(11) DEFAULT NULL,
  `reps` varchar(50) DEFAULT NULL,
  `weight` decimal(6,2) DEFAULT NULL,
  `rest_seconds` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_day_exercise` (`user_id`,`day_of_week`,`exercise_name`),
  CONSTRAINT `member_workout_plans_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `member_workout_plans` (`id`, `user_id`, `day_of_week`, `exercise_name`, `sets`, `reps`, `weight`, `rest_seconds`, `notes`, `created_at`, `updated_at`) VALUES ('1', '22', 'Wednesday', 'asd', '123', '123', '123.00', '123', '123123213', '2026-01-11 00:33:11', '2026-01-11 00:33:11');
INSERT INTO `member_workout_plans` (`id`, `user_id`, `day_of_week`, `exercise_name`, `sets`, `reps`, `weight`, `rest_seconds`, `notes`, `created_at`, `updated_at`) VALUES ('2', '35', 'Monday', 'Bench press', '10', '5', '20.00', '90', 'Focus on goal', '2026-02-07 02:23:13', '2026-02-07 02:23:13');
INSERT INTO `member_workout_plans` (`id`, `user_id`, `day_of_week`, `exercise_name`, `sets`, `reps`, `weight`, `rest_seconds`, `notes`, `created_at`, `updated_at`) VALUES ('4', '35', 'Wednesday', 'Pull ups', '24', '5', NULL, '40', 'Focus on upper', '2026-02-07 03:05:59', '2026-02-07 03:05:59');
INSERT INTO `member_workout_plans` (`id`, `user_id`, `day_of_week`, `exercise_name`, `sets`, `reps`, `weight`, `rest_seconds`, `notes`, `created_at`, `updated_at`) VALUES ('5', '35', 'Saturday', 'Bicycle', '1', '0', NULL, NULL, 'Burning fat', '2026-02-07 03:15:24', '2026-02-07 03:15:24');
INSERT INTO `member_workout_plans` (`id`, `user_id`, `day_of_week`, `exercise_name`, `sets`, `reps`, `weight`, `rest_seconds`, `notes`, `created_at`, `updated_at`) VALUES ('7', '35', 'Saturday', 'abdominal press', '4', 'AMRAP', '40.00', '90', 'Focus sa goal', '2026-02-07 10:42:22', '2026-02-07 10:42:22');

DROP TABLE IF EXISTS `membership_history`;
CREATE TABLE `membership_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `membership_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `plan_id` int(10) unsigned NOT NULL,
  `previous_plan_id` int(10) unsigned DEFAULT NULL,
  `action` varchar(50) NOT NULL COMMENT 'renewed, upgraded, extended, activated, expired, cancelled',
  `old_expires_at` datetime DEFAULT NULL,
  `new_expires_at` datetime DEFAULT NULL,
  `amount_paid` decimal(10,2) DEFAULT 0.00,
  `changed_by` int(10) unsigned DEFAULT NULL COMMENT 'admin/staff who made the change',
  `changed_at` datetime NOT NULL DEFAULT current_timestamp(),
  `notes` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_action` (`user_id`,`action`,`changed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `membership_plans`;
CREATE TABLE `membership_plans` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 10,
  `name` enum('day-pass','weekly-pass','monthly-pass') NOT NULL,
  `display_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `regular_price` decimal(10,2) NOT NULL,
  `student_discount_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `duration_days` int(11) NOT NULL,
  `color_class` varchar(50) DEFAULT 'bg-gradient-to-br from-blue-500 to-blue-700',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `plan_category` enum('base','extension') NOT NULL DEFAULT 'base',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `membership_plans` (`id`, `sort_order`, `name`, `display_name`, `description`, `regular_price`, `student_discount_percent`, `duration_days`, `color_class`, `created_at`, `plan_category`) VALUES ('1', '10', 'day-pass', 'Day Pass (until 11:59 PM)', '', '50.00', '20.00', '1', 'bg-gradient-to-br from-amber-500 to-orange-600', '2025-12-29 07:09:10', 'base');
INSERT INTO `membership_plans` (`id`, `sort_order`, `name`, `display_name`, `description`, `regular_price`, `student_discount_percent`, `duration_days`, `color_class`, `created_at`, `plan_category`) VALUES ('2', '10', 'weekly-pass', 'Weekly Pass', '', '70.00', '20.00', '7', 'bg-gradient-to-br from-emerald-500 to-teal-600', '2025-12-29 07:09:10', 'base');
INSERT INTO `membership_plans` (`id`, `sort_order`, `name`, `display_name`, `description`, `regular_price`, `student_discount_percent`, `duration_days`, `color_class`, `created_at`, `plan_category`) VALUES ('3', '10', 'monthly-pass', 'Monthly Pass', '', '100.00', '20.00', '30', 'bg-gradient-to-br from-indigo-500 to-purple-600', '2025-12-29 07:09:10', 'base');

DROP TABLE IF EXISTS `membership_requests`;
CREATE TABLE `membership_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `plan_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('paymongo','cash') NOT NULL,
  `paymongo_session_id` varchar(255) DEFAULT NULL,
  `paymongo_payment_id` varchar(100) DEFAULT NULL,
  `processed_successfully` tinyint(1) DEFAULT 0,
  `reference_number` varchar(50) DEFAULT NULL,
  `paymongo_checkout_url` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected','cancelled','expired','paymongo_initiated','paymongo_completed') DEFAULT 'pending',
  `start_date` datetime DEFAULT NULL COMMENT 'Optional: When membership should start (used for upgrades from day-pass)',
  `is_scheduled` tinyint(1) DEFAULT 0 COMMENT 'Flag if this request is scheduled to start later',
  `requested_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_paymongo_session` (`paymongo_session_id`),
  KEY `plan_id` (`plan_id`),
  KEY `approved_by` (`approved_by`),
  KEY `idx_user_status` (`user_id`,`status`),
  KEY `idx_paymongo_session` (`paymongo_session_id`),
  CONSTRAINT `membership_requests_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `membership_requests_ibfk_2` FOREIGN KEY (`plan_id`) REFERENCES `membership_plans` (`id`),
  CONSTRAINT `membership_requests_ibfk_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=49 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('1', '35', '1', '50.00', 'paymongo', 'cs_2013f70452c0bd01e3a8a946', NULL, '0', NULL, NULL, 'rejected', NULL, '0', '2026-02-06 13:56:51', '2026-02-06 13:58:47', '25', '2026-02-06 13:56:51', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('2', '35', '1', '50.00', 'paymongo', 'cs_33d01d674d38637285435b30', NULL, '0', NULL, NULL, 'rejected', NULL, '0', '2026-02-06 14:01:05', '2026-02-06 14:03:06', '25', '2026-02-06 14:01:05', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('3', '35', '1', '50.00', 'paymongo', 'cs_fabf5e84a95cd518fa752a75', NULL, '0', NULL, NULL, 'rejected', NULL, '0', '2026-02-06 14:05:06', '2026-02-06 14:08:39', '25', '2026-02-06 14:05:06', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('4', '35', '1', '50.00', 'paymongo', 'cs_f04e99e11e8ec7b0dd2829eb', NULL, '0', NULL, NULL, 'rejected', NULL, '0', '2026-02-06 14:09:09', '2026-02-06 14:12:14', '25', '2026-02-06 14:09:09', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('5', '35', '1', '50.00', 'paymongo', 'cs_db0e0f65ad1297e46b3928bd', NULL, '0', NULL, NULL, 'rejected', NULL, '0', '2026-02-06 14:14:09', '2026-02-06 14:17:15', '25', '2026-02-06 14:14:09', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('6', '35', '1', '50.00', 'paymongo', 'cs_ae6600eb0b20c41452a21b7c', NULL, '0', NULL, NULL, 'rejected', NULL, '0', '2026-02-06 14:24:48', '2026-02-06 14:30:10', '25', '2026-02-06 14:24:48', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('7', '35', '1', '50.00', 'paymongo', 'cs_9b6d54f2168444cae77203ab', NULL, '0', NULL, NULL, 'rejected', NULL, '0', '2026-02-06 23:07:20', '2026-02-06 23:08:32', '25', '2026-02-06 23:07:20', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('8', '35', '1', '50.00', 'paymongo', 'cs_ccf3d89036d17f2bde6071a7', NULL, '0', NULL, NULL, 'approved', NULL, '0', '2026-02-06 23:10:02', '2026-02-06 23:11:01', '25', '2026-02-06 23:10:02', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('9', '35', '2', '70.00', 'paymongo', 'cs_e1ef384575a60cbd862dd681', NULL, '0', NULL, NULL, 'rejected', '2026-02-08 00:00:00', '0', '2026-02-06 23:24:26', '2026-02-06 23:27:17', '25', '2026-02-06 23:24:26', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('10', '35', '2', '70.00', 'paymongo', 'cs_4a58c66eaa12e3f97bf395ca', NULL, '0', NULL, NULL, 'rejected', '2026-02-08 00:00:00', '0', '2026-02-06 23:27:44', '2026-02-06 23:34:14', '25', '2026-02-06 23:27:44', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('11', '35', '2', '70.00', 'paymongo', 'cs_49594e3b66265f99c2168666', NULL, '0', NULL, NULL, 'rejected', '2026-02-08 00:00:00', '0', '2026-02-06 23:35:22', '2026-02-06 23:36:06', '25', '2026-02-06 23:35:22', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('12', '35', '2', '70.00', 'paymongo', 'cs_99daf26177544061984b9a4d', NULL, '0', NULL, NULL, 'rejected', '2026-02-08 00:00:00', '0', '2026-02-06 23:36:25', '2026-02-06 23:37:58', '25', '2026-02-06 23:36:25', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('13', '35', '2', '70.00', 'paymongo', 'cs_2e6632c81cdb46d1b2b14ae0', NULL, '0', NULL, NULL, 'rejected', '2026-02-08 00:00:00', '0', '2026-02-06 23:40:26', '2026-02-06 23:40:49', '25', '2026-02-06 23:40:26', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('14', '35', '2', '56.00', 'cash', NULL, NULL, '0', NULL, NULL, 'approved', '2026-02-08 00:00:00', '0', '2026-02-07 03:54:00', '2026-02-07 03:56:13', '25', '2026-02-07 03:54:00', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('15', '35', '2', '56.00', 'paymongo', 'cs_92120beaacd376bda8129002', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-12 21:21:05', '2026-02-12 21:22:15', '25', '2026-02-12 21:21:05', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('16', '35', '2', '56.00', 'paymongo', 'cs_aa636dc5eb07e39a2dd1f5a6', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-12 21:22:29', '2026-02-12 21:22:46', '25', '2026-02-12 21:22:29', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('17', '35', '2', '56.00', 'paymongo', 'cs_de92d028562a87634af0888a', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-12 21:25:34', '2026-02-12 21:26:01', '25', '2026-02-12 21:25:34', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('18', '35', '2', '56.00', 'paymongo', 'cs_f3eafb96e31ae59cd85d940f', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-12 21:26:10', '2026-02-12 21:26:27', '25', '2026-02-12 21:26:10', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('19', '35', '2', '56.00', 'paymongo', 'cs_eaf4d388c7b1350d104ffb5e', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-12 21:26:42', '2026-02-12 21:29:35', '25', '2026-02-12 21:26:42', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('20', '35', '2', '56.00', 'paymongo', 'cs_6c3a8e3d2bdb2fb92bef33ef', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-12 21:29:49', '2026-02-12 21:30:34', '25', '2026-02-12 21:29:49', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('21', '35', '2', '56.00', 'paymongo', 'cs_4ae499eb19ea43b4a63e6b21', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-12 21:30:44', '2026-02-12 21:30:56', '25', '2026-02-12 21:30:44', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('22', '35', '2', '56.00', 'paymongo', 'cs_c1f46d7e7e874474d7410378', NULL, '0', NULL, NULL, '', '2026-02-15 00:00:00', '0', '2026-02-12 23:51:09', NULL, NULL, '2026-02-12 23:51:09', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('23', '35', '2', '56.00', 'paymongo', 'cs_f91b9fa740208517250facaa', NULL, '0', NULL, NULL, '', '2026-02-15 00:00:00', '0', '2026-02-12 23:53:07', NULL, NULL, '2026-02-12 23:53:07', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('24', '35', '2', '56.00', 'paymongo', 'cs_2d9fc2470032773096dbe287', NULL, '0', NULL, NULL, 'paymongo_initiated', '2026-02-15 00:00:00', '0', '2026-02-12 23:53:59', NULL, NULL, '2026-02-12 23:53:59', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('25', '35', '2', '56.00', 'paymongo', 'cs_08bc9af031847bfb73e25c84', NULL, '0', NULL, NULL, 'paymongo_initiated', '2026-02-15 00:00:00', '0', '2026-02-12 23:55:55', NULL, NULL, '2026-02-12 23:55:55', NULL);
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('26', '35', '2', '56.00', 'paymongo', 'cs_11d0daaa05c37b71f5e665f0', NULL, '0', NULL, NULL, 'paymongo_initiated', '2026-02-15 00:00:00', '0', '2026-02-12 23:57:51', NULL, NULL, '2026-02-12 23:57:51', '2026-02-13 07:57:51');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('27', '35', '2', '56.00', 'paymongo', 'cs_f497579f14ee41e0db3df0e5', NULL, '0', NULL, NULL, 'paymongo_initiated', '2026-02-15 00:00:00', '0', '2026-02-12 23:58:52', NULL, NULL, '2026-02-12 23:58:52', '2026-02-13 07:58:52');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('28', '35', '2', '56.00', 'paymongo', 'cs_bc728f42eaa3695fbee82ed9', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 00:00:09', '2026-02-13 00:00:54', '25', '2026-02-13 00:00:09', '2026-02-13 08:00:54');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('29', '35', '2', '56.00', 'paymongo', 'cs_73c092d0b67408f82808db26', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 00:01:03', '2026-02-13 00:01:25', '25', '2026-02-13 00:01:03', '2026-02-13 08:01:25');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('30', '35', '2', '56.00', 'paymongo', 'cs_fc072d633ec37b23ad1ef620', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 00:31:49', '2026-02-13 00:33:08', '25', '2026-02-13 00:31:49', '2026-02-13 08:33:08');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('31', '35', '2', '56.00', 'paymongo', 'cs_b6155b3c579077e547e15485', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 00:33:25', '2026-02-13 00:36:07', '25', '2026-02-13 00:33:25', '2026-02-13 08:36:07');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('32', '35', '2', '56.00', 'paymongo', 'cs_4a4ef86fe03326b2a84dd136', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 00:36:19', '2026-02-13 00:40:21', '25', '2026-02-13 00:36:19', '2026-02-13 08:40:21');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('33', '35', '2', '56.00', 'paymongo', 'cs_71f15cf3a818f72ee1939be7', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 00:40:49', '2026-02-13 00:55:11', '25', '2026-02-13 00:40:49', '2026-02-13 08:55:11');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('34', '35', '2', '56.00', 'paymongo', 'cs_fb41c92b473f02b06f4a394d', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 05:03:50', '2026-02-13 05:09:49', '25', '2026-02-13 05:03:50', '2026-02-13 13:09:49');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('35', '35', '2', '56.00', 'paymongo', 'cs_2f38b26ec75ccc497ee06ebb', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 05:21:58', '2026-02-13 05:22:16', '25', '2026-02-13 05:21:58', '2026-02-13 13:22:16');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('36', '35', '2', '56.00', 'paymongo', 'cs_8450c407d54f1107e1519272', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 05:43:20', '2026-02-13 05:49:06', '25', '2026-02-13 05:43:20', '2026-02-13 13:49:06');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('37', '35', '2', '56.00', 'paymongo', 'cs_47f76bf73b829260453fe9dc', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 05:49:23', '2026-02-13 06:52:50', '25', '2026-02-13 05:49:23', '2026-02-13 14:52:50');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('38', '35', '2', '56.00', 'paymongo', 'cs_df6addb8a6dab15f70f7dfc9', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 06:57:52', '2026-02-13 06:58:46', '25', '2026-02-13 06:57:52', '2026-02-13 14:58:46');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('39', '35', '2', '56.00', 'paymongo', 'cs_7f4ad0c9c738915f49da7e21', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 06:59:19', '2026-02-13 07:01:24', '25', '2026-02-13 06:59:19', '2026-02-13 15:01:24');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('40', '35', '2', '56.00', 'paymongo', 'cs_51b457393285f756e1ffb535', NULL, '0', NULL, NULL, 'cancelled', '2026-02-15 00:00:00', '0', '2026-02-13 07:01:40', NULL, NULL, '2026-02-13 07:01:40', '2026-02-13 15:01:43');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('41', '35', '3', '80.00', 'paymongo', 'cs_b942b44ab1d55eb2d4bcd61d', NULL, '0', NULL, NULL, 'cancelled', '2026-02-15 00:00:00', '0', '2026-02-13 07:02:11', NULL, NULL, '2026-02-13 07:02:11', '2026-02-13 15:02:14');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('42', '35', '2', '56.00', 'paymongo', 'cs_0e3fbd161689e75529afbef2', NULL, '0', NULL, NULL, 'cancelled', '2026-02-15 00:00:00', '0', '2026-02-13 07:10:50', NULL, NULL, '2026-02-13 07:10:50', '2026-02-13 15:10:53');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('43', '35', '2', '56.00', 'paymongo', 'cs_d1ad747852b9c714194f2c8d', NULL, '0', NULL, NULL, 'rejected', '2026-02-15 00:00:00', '0', '2026-02-13 08:13:54', '2026-02-13 08:18:02', '25', '2026-02-13 08:13:54', '2026-02-13 16:18:02');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('44', '35', '2', '56.00', 'paymongo', 'cs_24b339c766c217e4755ee8f0', NULL, '0', NULL, NULL, 'approved', '2026-02-15 00:00:00', '0', '2026-02-13 08:18:28', '2026-02-13 08:19:21', '25', '2026-02-13 08:18:28', '2026-02-13 16:19:21');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('45', '35', '1', '40.00', 'paymongo', 'cs_b3133cdf58a22fbcd7168bf7', NULL, '0', NULL, NULL, 'approved', NULL, '0', '2026-02-13 22:04:31', '2026-02-13 22:05:26', '25', '2026-02-13 22:04:31', '2026-02-14 06:05:26');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('46', '35', '1', '40.00', 'paymongo', 'cs_f7acee9fcbb3f4a3ad36a0ed', NULL, '0', NULL, NULL, 'cancelled', NULL, '0', '2026-02-15 02:46:04', NULL, NULL, '2026-02-15 02:46:04', '2026-02-15 10:46:06');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('47', '35', '1', '40.00', 'cash', NULL, NULL, '0', NULL, NULL, 'approved', NULL, '0', '2026-02-15 14:07:20', '2026-02-15 21:58:05', '25', '2026-02-15 14:07:20', '2026-02-16 05:58:05');
INSERT INTO `membership_requests` (`id`, `user_id`, `plan_id`, `amount`, `payment_method`, `paymongo_session_id`, `paymongo_payment_id`, `processed_successfully`, `reference_number`, `paymongo_checkout_url`, `status`, `start_date`, `is_scheduled`, `requested_at`, `approved_at`, `approved_by`, `created_at`, `updated_at`) VALUES ('48', '35', '3', '80.00', 'cash', NULL, NULL, '0', NULL, NULL, 'approved', '2026-02-17 00:00:00', '0', '2026-02-15 21:59:30', '2026-02-15 22:00:08', '25', '2026-02-15 21:59:30', '2026-02-16 06:00:08');

DROP TABLE IF EXISTS `memberships`;
CREATE TABLE `memberships` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `member_id` varchar(20) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `plan_id` int(11) NOT NULL,
  `start_date` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL,
  `payment_method` enum('paymongo','cash') NOT NULL,
  `amount_paid` decimal(10,2) NOT NULL,
  `approved_by` int(10) unsigned DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `paymongo_session_id` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `extended_from_id` int(11) DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `status` enum('pending','active','expired','cancelled','scheduled') NOT NULL DEFAULT 'pending',
  PRIMARY KEY (`id`),
  UNIQUE KEY `member_id` (`member_id`),
  KEY `plan_id` (`plan_id`),
  KEY `idx_user_status` (`user_id`),
  KEY `idx_expires` (`expires_at`),
  KEY `idx_paymongo` (`paymongo_session_id`),
  KEY `fk_extended_from` (`extended_from_id`),
  KEY `idx_user_status_expires` (`user_id`,`status`,`expires_at`),
  KEY `idx_status_expires` (`status`,`expires_at`),
  CONSTRAINT `fk_extended_from` FOREIGN KEY (`extended_from_id`) REFERENCES `memberships` (`id`) ON DELETE SET NULL,
  CONSTRAINT `memberships_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `memberships_ibfk_2` FOREIGN KEY (`plan_id`) REFERENCES `membership_plans` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `memberships` (`id`, `member_id`, `user_id`, `plan_id`, `start_date`, `expires_at`, `payment_method`, `amount_paid`, `approved_by`, `approved_at`, `paymongo_session_id`, `created_at`, `updated_at`, `extended_from_id`, `cancelled_at`, `status`) VALUES ('1', NULL, '35', '2', '2026-02-07 00:00:00', '2026-02-21 23:59:59', 'paymongo', '162.00', NULL, NULL, NULL, '2026-02-06 23:11:01', '2026-02-13 22:04:16', NULL, '2026-02-14 06:04:16', 'cancelled');
INSERT INTO `memberships` (`id`, `member_id`, `user_id`, `plan_id`, `start_date`, `expires_at`, `payment_method`, `amount_paid`, `approved_by`, `approved_at`, `paymongo_session_id`, `created_at`, `updated_at`, `extended_from_id`, `cancelled_at`, `status`) VALUES ('2', NULL, '35', '1', '2026-02-14 00:00:00', '2026-02-14 23:59:59', 'paymongo', '40.00', NULL, NULL, NULL, '2026-02-13 22:05:26', '2026-02-13 22:05:26', NULL, NULL, 'active');
INSERT INTO `memberships` (`id`, `member_id`, `user_id`, `plan_id`, `start_date`, `expires_at`, `payment_method`, `amount_paid`, `approved_by`, `approved_at`, `paymongo_session_id`, `created_at`, `updated_at`, `extended_from_id`, `cancelled_at`, `status`) VALUES ('3', NULL, '35', '3', '2026-02-16 00:00:00', '2026-03-18 23:59:59', 'cash', '120.00', NULL, NULL, NULL, '2026-02-15 21:58:05', '2026-02-15 22:00:08', NULL, NULL, 'active');

DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','warning','success','payment') DEFAULT 'info',
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=108 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('1', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Day Pass (until 11:59 PM)</strong><br>\r\n            Amount: ₱50.00<br>\r\n            Session ID: cs_2013f70452c0bd01e3a8a946<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 13:56:51');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('2', '35', 'Membership Request Rejected', 'Your request for <strong>Day Pass (until 11:59 PM)</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-06 13:58:47');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('3', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Day Pass (until 11:59 PM)</strong><br>\r\n            Amount: ₱50.00<br>\r\n            Session ID: cs_33d01d674d38637285435b30<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 14:01:05');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('4', '35', 'Membership Request Rejected', 'Your request for <strong>Day Pass (until 11:59 PM)</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-06 14:03:06');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('5', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Day Pass (until 11:59 PM)</strong><br>\r\n            Amount: ₱50.00<br>\r\n            Session ID: cs_fabf5e84a95cd518fa752a75<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 14:05:06');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('6', '35', 'Membership Request Rejected', 'Your request for <strong>Day Pass (until 11:59 PM)</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-06 14:08:39');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('7', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Day Pass (until 11:59 PM)</strong><br>\r\n            Amount: ₱50.00<br>\r\n            Session ID: cs_f04e99e11e8ec7b0dd2829eb<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 14:09:09');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('8', '35', 'Membership Request Rejected', 'Your request for <strong>Day Pass (until 11:59 PM)</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-06 14:12:14');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('9', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Day Pass (until 11:59 PM)</strong><br>\r\n            Amount: ₱50.00<br>\r\n            Session ID: cs_db0e0f65ad1297e46b3928bd<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 14:14:09');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('10', '35', 'Membership Request Rejected', 'Your request for <strong>Day Pass (until 11:59 PM)</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-06 14:17:15');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('11', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Day Pass (until 11:59 PM)</strong><br>\r\n            Amount: ₱50.00<br>\r\n            Session ID: cs_ae6600eb0b20c41452a21b7c<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 14:24:48');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('12', '35', 'Membership Request Rejected', 'Your request for <strong>Day Pass (until 11:59 PM)</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-06 14:30:10');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('13', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Day Pass (until 11:59 PM)</strong><br>\r\n            Amount: ₱50.00<br>\r\n            Session ID: cs_9b6d54f2168444cae77203ab<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 23:07:20');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('14', '35', 'Membership Request Rejected', 'Your request for <strong>Day Pass (until 11:59 PM)</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-06 23:08:32');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('15', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Day Pass (until 11:59 PM)</strong><br>\r\n            Amount: ₱50.00<br>\r\n            Session ID: cs_ccf3d89036d17f2bde6071a7<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 23:10:02');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('16', '35', 'Membership Approved 🎉', 'Your <strong>Day Pass (until 11:59 PM)</strong> membership is now active until <strong>February 7, 2026 at 11:59 PM</strong>!<br><br><strong>Member ID:</strong> MEM-2026-000001<br>Please present your Member ID at the front desk.', 'success', '1', '2026-02-06 23:11:05');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('17', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱70.00<br>\r\n            Session ID: cs_e1ef384575a60cbd862dd681<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 23:24:26');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('18', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-06 23:27:17');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('19', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱70.00<br>\r\n            Session ID: cs_4a58c66eaa12e3f97bf395ca<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 23:27:44');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('20', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-06 23:34:14');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('21', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱70.00<br>\r\n            Session ID: cs_49594e3b66265f99c2168666<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 23:35:22');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('22', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-06 23:36:06');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('23', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱70.00<br>\r\n            Session ID: cs_99daf26177544061984b9a4d<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 23:36:25');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('24', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-06 23:37:58');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('25', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱70.00<br>\r\n            Session ID: cs_2e6632c81cdb46d1b2b14ae0<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-06 23:40:26');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('26', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-06 23:40:49');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('27', NULL, 'Online Membership Payment Initiated', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱70.00<br>\r\n            Session ID: cs_cfa82aae807fdd67080ccded<br><br>\r\n            Awaiting successful payment.\r\n        ', '', '0', '2026-02-07 00:35:32');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('28', NULL, 'Online Membership Payment Initiated', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱70.00<br>\r\n            Session ID: cs_2c5e1f1a5f484ef40f8157d5<br><br>\r\n            Awaiting successful payment.\r\n        ', '', '0', '2026-02-07 00:35:52');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('29', NULL, 'Online Membership Payment Initiated', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱70.00<br>\r\n            Session ID: cs_b1a4ae7bc6ac8ee99411bf64<br><br>\r\n            Awaiting successful payment.\r\n        ', '', '0', '2026-02-07 00:38:20');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('30', NULL, 'Online Membership Payment Initiated', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱70.00<br>\r\n            Session ID: cs_ff914286c1357121bc6dbee8<br><br>\r\n            Awaiting successful payment.\r\n        ', '', '0', '2026-02-07 00:39:25');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('31', '25', 'New Membership Request', 'Cash payment of ₱56.00 for Weekly Pass (scheduled) (until Feb 14, 2026 11:59 PM)', 'warning', '1', '2026-02-07 03:54:00');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('32', NULL, 'New Cash Membership Request – Action Required', '\r\n        <strong>New CASH membership request – awaiting approval</strong><br><br>\r\n        User: <strong>alexis Buenaventura</strong><br>\r\n        Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n        Amount: ₱56.00<br>\r\n        Requested: Feb 07, 2026 11:54 AM<br><br>\r\n        <a href=\'membership_requests.php\'>→ Review & approve</a>\r\n    ', '', '0', '2026-02-07 03:54:00');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('33', '35', 'Membership Approved 🎉', 'Your <strong>Weekly Pass</strong> membership has been approved and is scheduled to begin on <strong>February 8, 2026</strong>.<br>Expires February 14, 2026.<br><br><strong>Member ID:</strong> MEM-2026-000001<br>Please present your Member ID at the front desk.', 'success', '1', '2026-02-07 03:56:17');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('34', '35', 'Booking Submitted (Cash)', 'Your cash booking for <strong>Zumba HIIT</strong> (Feb 7, 2026 • 3:00 PM – 4:00 PM) has been submitted.<br>Please pay at reception to complete.<br><strong class=\'text-red-700\'>No refunds once confirmed. No online payments accepted.</strong>', '', '1', '2026-02-07 04:06:04');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('35', '25', 'New Cash Booking', 'alexis Buenaventura booked “Zumba HIIT” (₱20.00) – cash – Feb 7, 2026 • 3:00 PM – 4:00 PM', 'warning', '1', '2026-02-07 04:06:04');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('36', '35', 'Booking Approved!', 'Your booking for \"Zumba HIIT\" on <strong>February 7, 2026 at 3:00 PM - 4:00 PM</strong> has been **approved**! See you there! 💪', 'success', '1', '2026-02-07 06:38:07');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('37', NULL, 'Online Membership Payment Initiated', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_54dc2858fa54c4a74ea52ea2<br><br>\r\n            Awaiting successful payment.\r\n        ', '', '0', '2026-02-11 22:49:31');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('38', NULL, 'Online Membership Payment Initiated', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_5e738ee30689872a60991a7c<br><br>\r\n            Awaiting successful payment.\r\n        ', '', '0', '2026-02-11 22:49:57');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('39', NULL, 'Online Membership Payment Initiated', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_eac8ed264dfbcf7e11fb6aee<br><br>\r\n            Awaiting successful payment.\r\n        ', '', '0', '2026-02-11 22:51:15');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('40', NULL, 'Online Membership Payment Initiated', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_029cb3241d8a7ec49e8e36e5<br><br>\r\n            Awaiting successful payment.\r\n        ', '', '0', '2026-02-11 22:52:59');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('41', NULL, 'Online Membership Payment Initiated', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_85e19a26f8afcbbf206f428f<br><br>\r\n            Awaiting successful payment.\r\n        ', '', '0', '2026-02-12 01:01:43');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('42', NULL, 'Online Membership Payment Initiated', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_c046d999baadb3886ba62db8<br><br>\r\n            Awaiting successful payment.\r\n        ', '', '0', '2026-02-12 01:02:19');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('43', NULL, 'Online Membership Payment Initiated', '\r\n            <strong>ONLINE MEMBERSHIP PAYMENT STARTED</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong> (ID: 35)<br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: <code>cs_5ca544c6b1ba06401526b98b</code><br><br>\r\n            <strong>Awaiting successful payment confirmation.</strong>\r\n        ', '', '0', '2026-02-12 01:38:44');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('44', NULL, 'Online Membership Payment Initiated', '\r\n            <strong>ONLINE MEMBERSHIP PAYMENT STARTED</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong> (ID: 35)<br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: <code>cs_825e6c075173f8b7e9b6f38f</code><br><br>\r\n            <strong>Awaiting successful payment confirmation.</strong>\r\n        ', '', '0', '2026-02-12 01:42:10');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('45', NULL, 'Online Payment Started', '\r\n<strong>ONLINE PAYMENT INITIATED – Awaiting completion</strong><br><br>\r\nUser: <strong>alexis Buenaventura</strong><br>\r\nPlan: <strong>Weekly Pass (scheduled)</strong><br>\r\nAmount: ₱56.00<br>\r\nSession: cs_f266c2b5bbbf2fe91e21ff06<br><br>\r\nStaff will be notified again when payment succeeds and request is ready for approval.\r\n        ', '', '0', '2026-02-12 01:44:29');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('46', NULL, 'Online Payment Started', '\r\n<strong>ONLINE PAYMENT INITIATED – Awaiting completion</strong><br><br>\r\nUser: <strong>alexis Buenaventura</strong><br>\r\nPlan: <strong>Weekly Pass (scheduled)</strong><br>\r\nAmount: ₱56.00<br>\r\nSession: cs_f54a4cc59647d81f2f236bda<br><br>\r\nStaff will be notified again when payment succeeds and request is ready for approval.\r\n        ', '', '0', '2026-02-12 01:46:02');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('47', NULL, 'Online Payment Attempt Started', '\r\n<strong>New ONLINE payment attempt started</strong><br><br>\r\nUser: <strong>alexis Buenaventura</strong><br>\r\nPlan: <strong>Weekly Pass (scheduled)</strong><br>\r\nAmount: ₱56.00<br>\r\nSession ID: cs_4a2f42a0f716b16269fb7a39<br><br>\r\nAwaiting successful payment. Staff will be notified again when payment is confirmed.\r\n        ', '', '0', '2026-02-12 01:49:38');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('48', NULL, 'Online Payment Attempt Started', '\r\n<strong>New ONLINE payment attempt started</strong><br><br>\r\nUser: <strong>alexis Buenaventura</strong><br>\r\nPlan: <strong>Weekly Pass (scheduled)</strong><br>\r\nAmount: ₱56.00<br>\r\nSession ID: cs_09f60d1ac819df3be8684097<br><br>\r\nAwaiting successful payment. Staff will be notified again when payment is confirmed.\r\n        ', '', '0', '2026-02-12 01:51:52');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('49', NULL, 'Online Payment Attempt Started', '\r\n<strong>New ONLINE payment attempt started</strong><br><br>\r\nUser: <strong>alexis Buenaventura</strong><br>\r\nPlan: <strong>Weekly Pass (scheduled)</strong><br>\r\nAmount: ₱56.00<br>\r\nSession ID: cs_89a073acf2ca12f6594be0a9<br><br>\r\nAwaiting successful payment. Staff will be notified again when payment is confirmed.\r\n        ', '', '0', '2026-02-12 01:52:43');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('50', NULL, 'Online Payment Session Started', '\r\n<strong>Online membership payment session started</strong><br><br>\r\nUser: <strong>alexis Buenaventura</strong><br>\r\nPlan: <strong>Weekly Pass (scheduled)</strong><br>\r\nAmount: ₱56.00<br>\r\nSession ID: cs_84852fadd120ae922bba8a11<br><br>\r\nAwaiting successful payment. Approval request will be sent only on success.\r\n        ', 'info', '0', '2026-02-12 01:58:35');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('51', NULL, 'Online Payment Session Started', '\r\n<strong>Online membership payment session started</strong><br><br>\r\nUser: <strong>alexis Buenaventura</strong><br>\r\nPlan: <strong>Weekly Pass (scheduled)</strong><br>\r\nAmount: ₱56.00<br>\r\nSession ID: cs_b2a400c8bc4dd29d65c31a29<br><br>\r\nAwaiting successful payment. Approval request will be sent only on success.\r\n        ', 'info', '0', '2026-02-12 04:27:30');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('52', NULL, 'New Online Payment Started', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session: cs_92120beaacd376bda8129002<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-12 21:21:07');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('53', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-12 21:22:15');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('54', NULL, 'New Online Payment Started', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session: cs_aa636dc5eb07e39a2dd1f5a6<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-12 21:22:29');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('55', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-12 21:22:46');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('56', NULL, 'New Online Payment Started', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session: cs_de92d028562a87634af0888a<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-12 21:25:35');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('57', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-12 21:26:01');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('58', NULL, 'New Online Payment Started', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session: cs_f3eafb96e31ae59cd85d940f<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-12 21:26:10');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('59', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-12 21:26:27');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('60', NULL, 'New Online Payment Started', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session: cs_eaf4d388c7b1350d104ffb5e<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-12 21:26:42');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('61', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-12 21:29:35');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('62', NULL, 'New Online Payment Started', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session: cs_6c3a8e3d2bdb2fb92bef33ef<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-12 21:29:50');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('63', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-12 21:30:34');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('64', NULL, 'New Online Payment Started', '\r\n            <strong>New ONLINE membership payment started</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session: cs_4ae499eb19ea43b4a63e6b21<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-12 21:30:44');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('65', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-12 21:30:56');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('66', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_bc728f42eaa3695fbee82ed9<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 00:00:09');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('67', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 00:00:54');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('68', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_73c092d0b67408f82808db26<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 00:01:03');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('69', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 00:01:25');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('70', NULL, 'New Online Membership Payment Started', '\r\n                <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n                User: <strong>alexis Buenaventura</strong><br>\r\n                Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n                Amount: ₱56.00<br>\r\n                Session ID: cs_fc072d633ec37b23ad1ef620<br><br>\r\n                <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n            ', '', '0', '2026-02-13 00:31:49');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('71', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 00:33:08');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('72', NULL, 'New Online Membership Payment Started', '\r\n                <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n                User: <strong>alexis Buenaventura</strong><br>\r\n                Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n                Amount: ₱56.00<br>\r\n                Session ID: cs_b6155b3c579077e547e15485<br><br>\r\n                <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n            ', '', '0', '2026-02-13 00:33:25');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('73', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 00:36:07');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('74', NULL, 'New Online Membership Payment Started', '\r\n                <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n                User: <strong>alexis Buenaventura</strong><br>\r\n                Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n                Amount: ₱56.00<br>\r\n                Session ID: cs_4a4ef86fe03326b2a84dd136<br><br>\r\n                <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n            ', '', '0', '2026-02-13 00:36:19');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('75', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 00:40:21');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('76', NULL, 'New Online Membership Payment Started', '\r\n                <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n                User: <strong>alexis Buenaventura</strong><br>\r\n                Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n                Amount: ₱56.00<br>\r\n                Session ID: cs_71f15cf3a818f72ee1939be7<br><br>\r\n                <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n            ', '', '0', '2026-02-13 00:40:49');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('77', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 00:55:11');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('78', NULL, 'New Online Membership Payment Started', '\r\n                <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n                User: <strong>alexis Buenaventura</strong><br>\r\n                Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n                Amount: ₱56.00<br>\r\n                Session ID: cs_fb41c92b473f02b06f4a394d<br><br>\r\n                <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n            ', '', '0', '2026-02-13 05:03:50');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('79', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 05:09:49');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('80', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_2f38b26ec75ccc497ee06ebb<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 05:21:58');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('81', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 05:22:16');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('82', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_8450c407d54f1107e1519272<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 05:43:20');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('83', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 05:49:06');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('84', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_47f76bf73b829260453fe9dc<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 05:49:23');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('85', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 06:52:50');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('86', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_df6addb8a6dab15f70f7dfc9<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 06:57:52');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('87', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 06:58:46');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('88', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_7f4ad0c9c738915f49da7e21<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 06:59:19');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('89', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 07:01:24');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('90', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_51b457393285f756e1ffb535<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 07:01:40');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('91', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Monthly Pass (scheduled)</strong><br>\r\n            Amount: ₱80.00<br>\r\n            Session ID: cs_b942b44ab1d55eb2d4bcd61d<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 07:02:11');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('92', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_0e3fbd161689e75529afbef2<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 07:10:50');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('93', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_d1ad747852b9c714194f2c8d<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 08:13:54');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('94', '35', 'Membership Request Rejected', 'Your request for <strong>Weekly Pass</strong> was not approved. Please contact the gym for more information.', '', '1', '2026-02-13 08:18:02');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('95', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Weekly Pass (scheduled)</strong><br>\r\n            Amount: ₱56.00<br>\r\n            Session ID: cs_24b339c766c217e4755ee8f0<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 08:18:28');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('96', '35', 'Membership Approved 🎉', 'Your <strong>Weekly Pass</strong> membership has been approved and is scheduled to begin on <strong>February 15, 2026</strong>.<br>Expires February 21, 2026.<br><br><strong>Member ID:</strong> MEM-2026-000001<br>Please present your Member ID at the front desk.', 'success', '1', '2026-02-13 08:19:24');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('97', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Day Pass (until 11:59 PM)</strong><br>\r\n            Amount: ₱40.00<br>\r\n            Session ID: cs_b3133cdf58a22fbcd7168bf7<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-13 22:04:31');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('98', '35', 'Membership Approved 🎉', 'Your <strong>Day Pass (until 11:59 PM)</strong> membership is now active until <strong>February 14, 2026 at 11:59 PM</strong>!<br><br><strong>Member ID:</strong> MEM-2026-000001<br>Please present your Member ID at the front desk.', 'success', '1', '2026-02-13 22:05:30');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('99', NULL, 'New Online Membership Payment Started', '\r\n            <strong>New ONLINE membership request (payment pending)</strong><br><br>\r\n            User: <strong>alexis Buenaventura</strong><br>\r\n            Plan: <strong>Day Pass (until 11:59 PM)</strong><br>\r\n            Amount: ₱40.00<br>\r\n            Session ID: cs_f7acee9fcbb3f4a3ad36a0ed<br><br>\r\n            <a href=\'membership_requests.php\'>→ View pending requests</a>\r\n        ', '', '0', '2026-02-15 02:46:04');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('100', '25', 'New Membership Request', 'Cash payment of ₱40.00 for Day Pass (until 11:59 PM) (until Feb 16, 2026 11:59 PM)', 'warning', '1', '2026-02-15 14:07:20');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('101', '36', 'New Membership Request', 'Cash payment of ₱40.00 for Day Pass (until 11:59 PM) (until Feb 16, 2026 11:59 PM)', 'warning', '0', '2026-02-15 14:07:20');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('102', '38', 'New Membership Request', 'Cash payment of ₱40.00 for Day Pass (until 11:59 PM) (until Feb 16, 2026 11:59 PM)', 'warning', '0', '2026-02-15 14:07:20');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('103', NULL, 'New Cash Membership Request – Action Required', '\r\n        <strong>New CASH membership request – awaiting approval</strong><br><br>\r\n        User: <strong>alexis Buenaventura</strong><br>\r\n        Plan: <strong>Day Pass (until 11:59 PM)</strong><br>\r\n        Amount: ₱40.00<br>\r\n        Requested: Feb 15, 2026 10:07 PM<br><br>\r\n        <a href=\'membership_requests.php\'>→ Review & approve</a>\r\n    ', '', '0', '2026-02-15 14:07:20');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('104', '35', 'Membership Approved 🎉', 'You’re in! 🎉 Your <strong>Day Pass (until 11:59 PM)</strong> membership is active right now<br>\r\n       and good through <strong>February 16, 2026 at 11:59 PM</strong>.<br><br>\r\n       Member ID: <strong>MEM-2026-000001</strong><br>Please present your Member ID at the front desk.', 'success', '1', '2026-02-15 21:58:09');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('105', '38', 'New Membership Request', 'Cash payment of ₱80.00 for Monthly Pass (scheduled) (until Mar 18, 2026 11:59 PM)', 'warning', '0', '2026-02-15 21:59:30');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('106', NULL, 'New Cash Membership Request – Action Required', '\r\n        <strong>New CASH membership request – awaiting approval</strong><br><br>\r\n        User: <strong>alexis Buenaventura</strong><br>\r\n        Plan: <strong>Monthly Pass (scheduled)</strong><br>\r\n        Amount: ₱80.00<br>\r\n        Requested: Feb 16, 2026 5:59 AM<br><br>\r\n        <a href=\'membership_requests.php\'>→ Review & approve</a>\r\n    ', '', '0', '2026-02-15 21:59:30');
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES ('107', '35', 'Membership Approved 🎉', 'Awesome! Your <strong>Monthly Pass</strong> membership is all set.<br>\r\n       It kicks off on <strong>February 17, 2026</strong><br>\r\n       and runs until <strong>March 18, 2026</strong>.<br><br>\r\n       Your Member ID is <strong>MEM-2026-000001</strong> — save it somewhere handy!<br>Please present your Member ID at the front desk.', 'success', '1', '2026-02-15 22:00:12');

DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `code` char(6) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_code` (`code`),
  KEY `idx_email` (`email`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `password_resets_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `password_resets` (`id`, `user_id`, `email`, `code`, `expires_at`, `created_at`) VALUES ('1', '22', 'tanggol056@gmail.com', 'PJSAE1', '2026-01-15 08:35:27', '2026-01-15 15:20:27');
INSERT INTO `password_resets` (`id`, `user_id`, `email`, `code`, `expires_at`, `created_at`) VALUES ('2', '22', 'tanggol056@gmail.com', '6HG3MD', '2026-01-15 08:36:08', '2026-01-15 15:21:08');
INSERT INTO `password_resets` (`id`, `user_id`, `email`, `code`, `expires_at`, `created_at`) VALUES ('3', '22', 'tanggol056@gmail.com', 'CBL45V', '2026-01-15 08:40:59', '2026-01-15 15:25:59');

DROP TABLE IF EXISTS `profile_images`;
CREATE TABLE `profile_images` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `filename` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `profile_images_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `profile_images` (`id`, `user_id`, `filename`, `is_active`, `created_at`) VALUES ('1', '3', 'profile_3_1769168326.jpg', '1', '2026-01-23 11:38:46');
INSERT INTO `profile_images` (`id`, `user_id`, `filename`, `is_active`, `created_at`) VALUES ('4', '25', 'profile_25_1770431540.jpg', '1', '2026-02-07 02:32:20');
INSERT INTO `profile_images` (`id`, `user_id`, `filename`, `is_active`, `created_at`) VALUES ('5', '35', 'profile_35_46fa56ef24476053ec53ae6dd34d.jpg', '1', '2026-02-07 02:45:11');

DROP TABLE IF EXISTS `services`;
CREATE TABLE `services` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_title` varchar(255) NOT NULL,
  `service_desc` text NOT NULL,
  `sort_order` int(11) DEFAULT 10,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `services` (`id`, `service_title`, `service_desc`, `sort_order`, `created_at`, `updated_at`) VALUES ('1', 'Fitness Assessment & Coaching', 'Start strong with body composition analysis, fitness assessments, and progress tracking—so every workout is backed by real data.', '10', '2026-01-26 08:18:05', '2026-02-05 14:19:30');
INSERT INTO `services` (`id`, `service_title`, `service_desc`, `sort_order`, `created_at`, `updated_at`) VALUES ('2', 'Personal Training (1-on-1 Coaching)', 'Get faster results with certified personal trainers who create customized workout and nutrition plans based on your goals—fat loss, muscle gain, or performance.', '20', '2026-01-26 08:18:12', '2026-02-05 14:18:44');
INSERT INTO `services` (`id`, `service_title`, `service_desc`, `sort_order`, `created_at`, `updated_at`) VALUES ('3', 'HIIT & Functional Training', 'Burn calories fast with high-intensity interval training and functional workouts that boost strength, mobility, and cardiovascular endurance.', '30', '2026-02-05 14:19:01', '2026-02-05 14:19:11');

DROP TABLE IF EXISTS `site_settings`;
CREATE TABLE `site_settings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `site_name` varchar(100) DEFAULT 'SRM Fitness Gym',
  `site_description` text DEFAULT NULL,
  `tagline` varchar(255) DEFAULT 'Transform Your Body & Mind',
  `about_us` text DEFAULT NULL,
  `about_mission` text DEFAULT NULL,
  `about_vision` text DEFAULT NULL,
  `about_image` varchar(255) DEFAULT NULL COMMENT 'e.g. uploads/about/gym-main.jpg',
  `address` varchar(255) DEFAULT NULL,
  `contact_email` varchar(100) DEFAULT NULL,
  `contact_phone` varchar(50) DEFAULT NULL,
  `facebook` varchar(255) DEFAULT NULL,
  `instagram` varchar(255) DEFAULT NULL,
  `twitter` varchar(255) DEFAULT NULL,
  `youtube` varchar(255) DEFAULT NULL,
  `primary_color` char(7) DEFAULT '#eab308',
  `accent_color` char(7) DEFAULT '#ca8a04',
  `logo_path` varchar(255) DEFAULT 'assets/logo/icon.png',
  `favicon_path` varchar(255) DEFAULT 'assets/logo/icon.png',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `site_settings` (`id`, `site_name`, `site_description`, `tagline`, `about_us`, `about_mission`, `about_vision`, `about_image`, `address`, `contact_email`, `contact_phone`, `facebook`, `instagram`, `twitter`, `youtube`, `primary_color`, `accent_color`, `logo_path`, `favicon_path`, `created_at`, `updated_at`) VALUES ('1', 'Super Red Metallic Fitness Gym', 'asdasdsadsad', '', 'Super Red Metallic Fitness Gym is where strength meets style, with a bold atmosphere that fuels ambition. Our state-of-the-art equipment and high-energy classes are designed to push you beyond your limits. We believe fitness is more than a workout—it’s a lifestyle built on resilience and confidence. Step inside, feel the fire, and transform yourself in the glow of red steel.', NULL, NULL, '1769398338_6976e0421366e.jpg', 'asdsadsadsad', 'superredmetallic3@gmail.com', '09123456789', 'https://www.facebook.com/NGLHUB', 'https://www.facebook.com/NGLHUB', 'https://www.facebook.com/NGLHUB', 'https://www.facebook.com/NGLHUB', '#eab308', '#ca8a04', 'assets/logo/icon.png', 'assets/logo/icon.png', '2026-01-26 01:39:00', '2026-01-26 03:32:18');

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `member_id` varchar(20) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `first_name` varchar(50) DEFAULT NULL,
  `middle_name` varchar(255) DEFAULT NULL,
  `last_name` varchar(255) DEFAULT NULL,
  `suffix` varchar(10) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `contact_number` varchar(20) DEFAULT NULL,
  `gender` enum('male','female','other') DEFAULT NULL,
  `birthdate` date DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT 'default.jpg',
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','staff','member') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `nationality` varchar(100) DEFAULT NULL,
  `membership_category` enum('Regular','Student') DEFAULT 'Regular',
  `student_id_image` varchar(255) DEFAULT NULL,
  `student_id_number` varchar(50) DEFAULT NULL,
  `account_status` varchar(50) DEFAULT NULL,
  `is_verified` tinyint(1) DEFAULT 0,
  `verification_email_sent_at` datetime DEFAULT NULL,
  `membership_category_updated_at` datetime DEFAULT NULL,
  `online_payment_blocked_until` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `member_id` (`member_id`),
  UNIQUE KEY `uniq_member_id` (`member_id`),
  UNIQUE KEY `member_id_2` (`member_id`),
  KEY `idx_email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `users` (`id`, `member_id`, `name`, `first_name`, `middle_name`, `last_name`, `suffix`, `address`, `contact_number`, `gender`, `birthdate`, `profile_image`, `email`, `password`, `role`, `created_at`, `nationality`, `membership_category`, `student_id_image`, `student_id_number`, `account_status`, `is_verified`, `verification_email_sent_at`, `membership_category_updated_at`, `online_payment_blocked_until`) VALUES ('25', NULL, '', 'Jeff', '', 'Janier', '', '', NULL, '', NULL, '', 'tanggol056@gmail.com', '$2y$10$wn/jy0vyY8xuGqHe2lyX0.cNPHkVrSN56UUF2W9/ubkIZ0dCVpq1m', 'admin', '2026-02-03 06:48:15', 'Filipino', 'Regular', NULL, NULL, NULL, '1', NULL, NULL, NULL);
INSERT INTO `users` (`id`, `member_id`, `name`, `first_name`, `middle_name`, `last_name`, `suffix`, `address`, `contact_number`, `gender`, `birthdate`, `profile_image`, `email`, `password`, `role`, `created_at`, `nationality`, `membership_category`, `student_id_image`, `student_id_number`, `account_status`, `is_verified`, `verification_email_sent_at`, `membership_category_updated_at`, `online_payment_blocked_until`) VALUES ('35', 'MEM-2026-000001', '', 'alexis', '', 'Buenaventura', '', 'Bahay no.10,, Zambales', NULL, 'male', '2002-11-26', 'default.jpg', 'jeffyname777@gmail.com', '$2y$10$OnCYAJOQ0RJpwu3XGbIyh.eRet5.plFMYOHEPceLCRUPluNUu1jZO', 'member', '2026-02-06 13:33:50', 'Filipino', 'Student', 'studentid_35_a01bc8a7df4b48a3eec98428.jpg', NULL, NULL, '1', NULL, '2026-02-07 10:45:11', NULL);
INSERT INTO `users` (`id`, `member_id`, `name`, `first_name`, `middle_name`, `last_name`, `suffix`, `address`, `contact_number`, `gender`, `birthdate`, `profile_image`, `email`, `password`, `role`, `created_at`, `nationality`, `membership_category`, `student_id_image`, `student_id_number`, `account_status`, `is_verified`, `verification_email_sent_at`, `membership_category_updated_at`, `online_payment_blocked_until`) VALUES ('36', NULL, '', 'Giann Kenneth', NULL, 'Lachica', NULL, NULL, NULL, NULL, NULL, 'default.jpg', 'lachicagk@gmail.com', '$2y$10$TRCebziUvsT0QVZJIhUJDunDL4kmmPzRLHR822yhaMDZ3bX.F.kKy', 'admin', '2026-02-07 09:17:14', NULL, 'Regular', NULL, NULL, NULL, '0', NULL, NULL, NULL);
INSERT INTO `users` (`id`, `member_id`, `name`, `first_name`, `middle_name`, `last_name`, `suffix`, `address`, `contact_number`, `gender`, `birthdate`, `profile_image`, `email`, `password`, `role`, `created_at`, `nationality`, `membership_category`, `student_id_image`, `student_id_number`, `account_status`, `is_verified`, `verification_email_sent_at`, `membership_category_updated_at`, `online_payment_blocked_until`) VALUES ('37', 'MEM-2026-000002', '', 'Jeff', NULL, 'Janier', NULL, NULL, NULL, NULL, NULL, 'default.jpg', 'jeffjanier.27@gmail.com', '', 'member', '2026-02-11 06:24:28', NULL, 'Regular', NULL, NULL, NULL, '1', NULL, NULL, NULL);
INSERT INTO `users` (`id`, `member_id`, `name`, `first_name`, `middle_name`, `last_name`, `suffix`, `address`, `contact_number`, `gender`, `birthdate`, `profile_image`, `email`, `password`, `role`, `created_at`, `nationality`, `membership_category`, `student_id_image`, `student_id_number`, `account_status`, `is_verified`, `verification_email_sent_at`, `membership_category_updated_at`, `online_payment_blocked_until`) VALUES ('38', 'MEM-2026-000003', '', 'John', '', 'Santnos', '', '#10 Blank street, Barangay San Guillermo, San Marcelino, Zambales', '09132456578', 'male', '2002-11-11', 'default.jpg', 'quantumnexussolutions2024@gmail.com', '', 'staff', '2026-02-11 06:26:07', 'Filipino', 'Regular', NULL, NULL, NULL, '1', NULL, '2026-02-11 15:01:13', NULL);

DROP TABLE IF EXISTS `why_us`;
CREATE TABLE `why_us` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `icon` varchar(100) NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `sort_order` int(11) DEFAULT 10,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `why_us` (`id`, `icon`, `title`, `description`, `sort_order`, `created_at`, `updated_at`) VALUES ('1', '', 'DRAMATIC DESIGN. DRIVEN RESULTS.', 'Step out of the gray and into the red. Our signature crimson lighting and metallic finishes aren\'t just for show—they are scientifically engineered to trigger focus and peak adrenaline.', '12', '2026-01-26 08:11:53', '2026-02-03 10:12:36');
INSERT INTO `why_us` (`id`, `icon`, `title`, `description`, `sort_order`, `created_at`, `updated_at`) VALUES ('2', '', 'THE FINISHING TOUCH TO YOUR HUSTLE', 'You work hard in the office; train harder in the arena. Join the city\'s most exclusive fitness collective and turn your potential into polished steel.', '11', '2026-01-26 08:12:01', '2026-02-03 10:13:29');
INSERT INTO `why_us` (`id`, `icon`, `title`, `description`, `sort_order`, `created_at`, `updated_at`) VALUES ('3', '', 'NOT JUST A GYM. AN ELITE CLUB.', 'Join the most driven fitness community in the city. We offer an exclusive, high-energy atmosphere for those who take their health—and their lifestyle—seriously.', '10', '2026-01-26 08:12:06', '2026-02-03 10:11:23');

DROP TABLE IF EXISTS `workout_plan_exercises`;
CREATE TABLE `workout_plan_exercises` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `plan_id` int(11) NOT NULL,
  `day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
  `exercise_name` varchar(255) NOT NULL,
  `sets` int(11) DEFAULT NULL,
  `reps` varchar(50) DEFAULT NULL,
  `weight_suggested` varchar(50) DEFAULT NULL,
  `rest_seconds` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `order` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `plan_id` (`plan_id`),
  CONSTRAINT `workout_plan_exercises_ibfk_1` FOREIGN KEY (`plan_id`) REFERENCES `workout_plans` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `workout_plans`;
CREATE TABLE `workout_plans` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `level` enum('beginner','intermediate','advanced') DEFAULT 'intermediate',
  `goal` varchar(100) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `workout_plans_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET FOREIGN_KEY_CHECKS=1;
