-- AUTOMATIC NOON BACKUP
-- Generated: 2026-02-05 14:12:05 (Asia/Manila)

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


DROP TABLE IF EXISTS `contact_messages`;
CREATE TABLE `contact_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `submitted_at` datetime DEFAULT current_timestamp(),
  `is_read` tinyint(1) DEFAULT 0,
  `ip_address` varchar(45) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `contact_messages` (`id`,`name`,`email`,`subject`,`message`,`submitted_at`,`is_read`,`ip_address`) VALUES ('1','Graciela Berrios','better@ai-srmfitnessgym.com','better@ai-srmfitnessgym.com','Users search using AI more & more.\r\n\r\nAdd srmfitnessgym.com to our AI-optimized directory now to increase your chances of being recommended / mentioned.\r\n\r\nList it here:  https://AIREG.pro','2026-02-05 08:29:19','0','204.114.69.41');

DROP TABLE IF EXISTS `contact_submissions`;
CREATE TABLE `contact_submissions` (
  `    id` int(11) NOT NULL AUTO_INCREMENT,
  `    name` varchar(100) NOT NULL,
  `    email` varchar(100) NOT NULL,
  `    subject` varchar(150) NOT NULL,
  `    message` text NOT NULL,
  `    ip_address` varchar(45) DEFAULT NULL,
  `    submitted_at` datetime DEFAULT current_timestamp(),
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
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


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

INSERT INTO `faqs` (`id`,`question`,`answer`,`sort_order`,`created_at`,`updated_at`,`is_active`) VALUES ('1','What are your gym hours?','We are open every day from 5:00 AM to 11:00 PM.','10','2026-01-26 08:09:02','2026-02-03 20:45:19','1');
INSERT INTO `faqs` (`id`,`question`,`answer`,`sort_order`,`created_at`,`updated_at`,`is_active`) VALUES ('2','Do you offer special training?','Yes, we have certified trainers available for personal training.','20','2026-01-26 08:10:00','2026-02-03 20:45:59','1');
INSERT INTO `faqs` (`id`,`question`,`answer`,`sort_order`,`created_at`,`updated_at`,`is_active`) VALUES ('3','Do you offer short-term passes/membership?','Day-pass: Enjoy full access to the gym for a single day, great for visitors or those trying us out.\r\nWeekly-pass: A one-week membership that allows unlimited workouts during the week, perfect for short-term stays or busy schedules.\r\nMonthly-pass: A flexible month-long membership with unlimited access, ideal for those who want commitment without a long-term contract.','30','2026-02-03 20:48:59','2026-02-03 20:48:59','1');
INSERT INTO `faqs` (`id`,`question`,`answer`,`sort_order`,`created_at`,`updated_at`,`is_active`) VALUES ('4','How does the Digital Pass work?','Members receive a unique digital pass that can be accessed via the web system or mobile device. This pass acts as your secure entry credential, eliminating the need for physical cards.','40','2026-02-03 20:51:09','2026-02-03 20:51:09','1');
INSERT INTO `faqs` (`id`,`question`,`answer`,`sort_order`,`created_at`,`updated_at`,`is_active`) VALUES ('5','is my membership informations safe?','Yes. All membership data is stored using encrypted protocols and multi-layer authentication to ensure your information remains private and secure.','50','2026-02-03 20:51:38','2026-02-03 20:51:38','1');
INSERT INTO `faqs` (`id`,`question`,`answer`,`sort_order`,`created_at`,`updated_at`,`is_active`) VALUES ('6','How do I access the system?','Simply log in through our secure web portal using your registered email and password. Premium members may also enable two-factor authentication for added protection.','60','2026-02-03 20:51:57','2026-02-03 20:52:10','1');
INSERT INTO `faqs` (`id`,`question`,`answer`,`sort_order`,`created_at`,`updated_at`,`is_active`) VALUES ('7','Can I upgrade my membership online?','Yes. Upgrades to day-pass, weekly-pass, or monthly-pass plans can be done directly through the web system, with instant activation of new features.','70','2026-02-03 20:52:59','2026-02-03 20:52:59','1');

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
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `gym_classes` (`id`,`name`,`schedule_date`,`description`,`price`,`instructor`,`start_time`,`end_time`,`duration_minutes`,`capacity`,`recurring`,`is_active`,`created_at`,`updated_at`) VALUES ('1','HIIT Blast','2026-01-10','High-intensity interval training for fat burn','350.00','Coach Mike','18:00:00','10:00:00','45','15','none','1','2025-12-30 03:00:12','2026-01-10 01:02:29');
INSERT INTO `gym_classes` (`id`,`name`,`schedule_date`,`description`,`price`,`instructor`,`start_time`,`end_time`,`duration_minutes`,`capacity`,`recurring`,`is_active`,`created_at`,`updated_at`) VALUES ('2','Yoga Flow','2026-01-11','Relaxing vinyasa yoga for flexibility','250.00','Sarah Yoga','07:00:00','10:00:00','60','25','none','1','2025-12-30 03:00:12','2026-01-19 13:22:56');
INSERT INTO `gym_classes` (`id`,`name`,`schedule_date`,`description`,`price`,`instructor`,`start_time`,`end_time`,`duration_minutes`,`capacity`,`recurring`,`is_active`,`created_at`,`updated_at`) VALUES ('3','Zumba Party','2026-01-10','Fun dance fitness class','200.00','DJ Anna','19:00:00','10:00:00','60','30','none','1','2025-12-30 03:00:12','2026-01-10 01:02:29');
INSERT INTO `gym_classes` (`id`,`name`,`schedule_date`,`description`,`price`,`instructor`,`start_time`,`end_time`,`duration_minutes`,`capacity`,`recurring`,`is_active`,`created_at`,`updated_at`) VALUES ('4','Strength Training','2026-01-30','Weight lifting and muscle building','300.00','Coach Rex','05:30:00','10:00:00','90','12','none','1','2025-12-30 03:00:12','2026-01-27 04:50:23');
INSERT INTO `gym_classes` (`id`,`name`,`schedule_date`,`description`,`price`,`instructor`,`start_time`,`end_time`,`duration_minutes`,`capacity`,`recurring`,`is_active`,`created_at`,`updated_at`) VALUES ('5','sample YOPGA','2026-01-21','dasdasdasdsadsadsadsa','20.00','coach dean','07:30:00','10:30:00','60','20','none','1','2026-01-19 22:47:16','2026-01-19 22:47:52');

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

INSERT INTO `hero_carousel` (`id`,`title`,`subtitle`,`image`,`button_text`,`button_link`,`sort_order`,`is_active`,`created_at`,`updated_at`) VALUES ('1','POWER. PROGRESS. PRIDE.','Elevate your training with our world-class gym facilities.','/uploads/hero/1770084219_ea8d7fbfd32f3a27.jpg','','','2','1','2026-01-22 07:41:28','2026-02-03 10:05:52');
INSERT INTO `hero_carousel` (`id`,`title`,`subtitle`,`image`,`button_text`,`button_link`,`sort_order`,`is_active`,`created_at`,`updated_at`) VALUES ('2','THE ULTIMATE TRAINING GROUND','Visit us at Dream Plaza Corner Subic and experience the most advanced gym floor in the city.','/uploads/hero/1770084235_e3e7a9400a50838e.jpg','','','3','1','2026-01-22 07:49:13','2026-02-03 10:08:08');
INSERT INTO `hero_carousel` (`id`,`title`,`subtitle`,`image`,`button_text`,`button_link`,`sort_order`,`is_active`,`created_at`,`updated_at`) VALUES ('3','UNLEASH YOUR INNER ATHLETE','Precision equipment and elite coaching to help you shatter your personal bests.','/uploads/hero/1770084106_6cc1fd8e153dd240.jpg','','','1','1','2026-01-22 08:05:41','2026-02-03 10:05:09');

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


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
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `member_testimonies` (`id`,`user_id`,`testimony`,`rating`,`status`,`is_hidden`,`is_active`,`admin_note`,`created_at`,`updated_at`) VALUES ('1','3','Good and best gym ever','5','approved','0','1','','2026-01-26 09:20:29','2026-01-26 09:27:16');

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
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `member_workout_plans` (`id`,`user_id`,`day_of_week`,`exercise_name`,`sets`,`reps`,`weight`,`rest_seconds`,`notes`,`created_at`,`updated_at`) VALUES ('1','22','Wednesday','asd','123','123','123.00','123','123123213','2026-01-11 00:33:11','2026-01-11 00:33:11');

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

INSERT INTO `membership_plans` (`id`,`sort_order`,`name`,`display_name`,`description`,`regular_price`,`student_discount_percent`,`duration_days`,`color_class`,`created_at`,`plan_category`) VALUES ('1','10','day-pass','Day Pass (until 11:59 PM)','','50.00','20.00','1','bg-gradient-to-br from-amber-500 to-orange-600','2025-12-29 07:09:10','base');
INSERT INTO `membership_plans` (`id`,`sort_order`,`name`,`display_name`,`description`,`regular_price`,`student_discount_percent`,`duration_days`,`color_class`,`created_at`,`plan_category`) VALUES ('2','10','weekly-pass','Weekly Pass','','70.00','20.00','7','bg-gradient-to-br from-emerald-500 to-teal-600','2025-12-29 07:09:10','base');
INSERT INTO `membership_plans` (`id`,`sort_order`,`name`,`display_name`,`description`,`regular_price`,`student_discount_percent`,`duration_days`,`color_class`,`created_at`,`plan_category`) VALUES ('3','10','monthly-pass','Monthly Pass','','100.00','20.00','30','bg-gradient-to-br from-indigo-500 to-purple-600','2025-12-29 07:09:10','base');

DROP TABLE IF EXISTS `membership_requests`;
CREATE TABLE `membership_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `plan_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('paymongo','cash') NOT NULL,
  `paymongo_session_id` varchar(255) DEFAULT NULL,
  `paymongo_checkout_url` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected','completed') DEFAULT 'pending',
  `start_date` datetime DEFAULT NULL COMMENT 'Optional: When membership should start (used for upgrades from day-pass)',
  `is_scheduled` tinyint(1) DEFAULT 0 COMMENT 'Flag if this request is scheduled to start later',
  `requested_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_paymongo_session` (`paymongo_session_id`),
  KEY `plan_id` (`plan_id`),
  KEY `approved_by` (`approved_by`),
  KEY `idx_user_status` (`user_id`,`status`),
  KEY `idx_paymongo_session` (`paymongo_session_id`),
  CONSTRAINT `membership_requests_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `membership_requests_ibfk_2` FOREIGN KEY (`plan_id`) REFERENCES `membership_plans` (`id`),
  CONSTRAINT `membership_requests_ibfk_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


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

INSERT INTO `password_resets` (`id`,`user_id`,`email`,`code`,`expires_at`,`created_at`) VALUES ('1','22','tanggol056@gmail.com','PJSAE1','2026-01-15 08:35:27','2026-01-15 15:20:27');
INSERT INTO `password_resets` (`id`,`user_id`,`email`,`code`,`expires_at`,`created_at`) VALUES ('2','22','tanggol056@gmail.com','6HG3MD','2026-01-15 08:36:08','2026-01-15 15:21:08');
INSERT INTO `password_resets` (`id`,`user_id`,`email`,`code`,`expires_at`,`created_at`) VALUES ('3','22','tanggol056@gmail.com','CBL45V','2026-01-15 08:40:59','2026-01-15 15:25:59');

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
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `profile_images` (`id`,`user_id`,`filename`,`is_active`,`created_at`) VALUES ('1','3','profile_3_1769168326.jpg','1','2026-01-23 11:38:46');

DROP TABLE IF EXISTS `services`;
CREATE TABLE `services` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_title` varchar(255) NOT NULL,
  `service_desc` text NOT NULL,
  `sort_order` int(11) DEFAULT 10,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `services` (`id`,`service_title`,`service_desc`,`sort_order`,`created_at`,`updated_at`) VALUES ('1','asdasdsadsadasdasd','asdsadsadsadasd','10','2026-01-26 08:18:05','2026-01-26 08:18:05');
INSERT INTO `services` (`id`,`service_title`,`service_desc`,`sort_order`,`created_at`,`updated_at`) VALUES ('2','asdasdsadsadsadsa','asdsadsadsadasda','20','2026-01-26 08:18:12','2026-01-26 08:18:12');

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

INSERT INTO `site_settings` (`id`,`site_name`,`site_description`,`tagline`,`about_us`,`about_mission`,`about_vision`,`about_image`,`address`,`contact_email`,`contact_phone`,`facebook`,`instagram`,`twitter`,`youtube`,`primary_color`,`accent_color`,`logo_path`,`favicon_path`,`created_at`,`updated_at`) VALUES ('1','Super Red Metallic Fitness Gym','asdasdsadsad','','Super Red Metallic Fitness Gym is where strength meets style, with a bold atmosphere that fuels ambition. Our state-of-the-art equipment and high-energy classes are designed to push you beyond your limits. We believe fitness is more than a workout—it’s a lifestyle built on resilience and confidence. Step inside, feel the fire, and transform yourself in the glow of red steel.','','','1769398338_6976e0421366e.jpg','asdsadsadsad','superredmetallic3@gmail.com','09123456789','https://www.facebook.com/NGLHUB','https://www.facebook.com/NGLHUB','https://www.facebook.com/NGLHUB','https://www.facebook.com/NGLHUB','#eab308','#ca8a04','assets/logo/icon.png','assets/logo/icon.png','2026-01-26 01:39:00','2026-01-26 03:32:18');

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
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `member_id` (`member_id`),
  UNIQUE KEY `uniq_member_id` (`member_id`),
  UNIQUE KEY `member_id_2` (`member_id`),
  KEY `idx_email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=27 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `users` (`id`,`member_id`,`name`,`first_name`,`middle_name`,`last_name`,`suffix`,`address`,`contact_number`,`gender`,`birthdate`,`profile_image`,`email`,`password`,`role`,`created_at`,`nationality`,`membership_category`,`student_id_image`,`student_id_number`,`account_status`,`is_verified`,`verification_email_sent_at`) VALUES ('25','','','Jeff','','Janier','','','','','','','tanggol056@gmail.com','$2y$10$wn/jy0vyY8xuGqHe2lyX0.cNPHkVrSN56UUF2W9/ubkIZ0dCVpq1m','admin','2026-02-03 06:48:15','','Regular','','','','0','');
INSERT INTO `users` (`id`,`member_id`,`name`,`first_name`,`middle_name`,`last_name`,`suffix`,`address`,`contact_number`,`gender`,`birthdate`,`profile_image`,`email`,`password`,`role`,`created_at`,`nationality`,`membership_category`,`student_id_image`,`student_id_number`,`account_status`,`is_verified`,`verification_email_sent_at`) VALUES ('26','','','Juan','Dela','Cruz','Jr.','BuratKo69Sulasok.23.Olongapocity','','','','default.jpg','ljayson785@gmail.com','$2y$10$yFzr0LLbg8Q5J86wCj7M0OvMQJhgOHBwQGOo64UvYGY.W7Zn1ZC9C','member','2026-02-04 22:24:23','Filipino','Regular','','','','1','');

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

INSERT INTO `why_us` (`id`,`icon`,`title`,`description`,`sort_order`,`created_at`,`updated_at`) VALUES ('1','','DRAMATIC DESIGN. DRIVEN RESULTS.','Step out of the gray and into the red. Our signature crimson lighting and metallic finishes aren\'t just for show—they are scientifically engineered to trigger focus and peak adrenaline.','12','2026-01-26 08:11:53','2026-02-03 10:12:36');
INSERT INTO `why_us` (`id`,`icon`,`title`,`description`,`sort_order`,`created_at`,`updated_at`) VALUES ('2','','THE FINISHING TOUCH TO YOUR HUSTLE','You work hard in the office; train harder in the arena. Join the city\'s most exclusive fitness collective and turn your potential into polished steel.','11','2026-01-26 08:12:01','2026-02-03 10:13:29');
INSERT INTO `why_us` (`id`,`icon`,`title`,`description`,`sort_order`,`created_at`,`updated_at`) VALUES ('3','','NOT JUST A GYM. AN ELITE CLUB.','Join the most driven fitness community in the city. We offer an exclusive, high-energy atmosphere for those who take their health—and their lifestyle—seriously.','10','2026-01-26 08:12:06','2026-02-03 10:11:23');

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
