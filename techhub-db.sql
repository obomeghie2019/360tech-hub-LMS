-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 18, 2026 at 10:13 AM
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
-- Database: `techhub`
--

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int(10) UNSIGNED NOT NULL,
  `registration_id` int(10) UNSIGNED NOT NULL,
  `att_date` date NOT NULL,
  `time_in` time DEFAULT NULL,
  `time_out` time DEFAULT NULL,
  `method` enum('fingerprint','manual','reg_no') NOT NULL DEFAULT 'fingerprint',
  `note` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `attendance`
--

INSERT INTO `attendance` (`id`, `registration_id`, `att_date`, `time_in`, `time_out`, `method`, `note`) VALUES
(1, 1, '2026-12-17', '12:33:00', NULL, 'manual', 'Marked by Zekeri Saidi Danjuma');

-- --------------------------------------------------------

--
-- Table structure for table `courses`
--

CREATE TABLE `courses` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(160) NOT NULL,
  `slug` varchar(170) NOT NULL,
  `category` varchar(80) DEFAULT NULL,
  `level` enum('Beginner','Intermediate','Advanced') NOT NULL DEFAULT 'Beginner',
  `duration` varchar(60) DEFAULT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `summary` varchar(300) DEFAULT NULL,
  `description` mediumtext DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `courses`
--

INSERT INTO `courses` (`id`, `title`, `slug`, `category`, `level`, `duration`, `price`, `summary`, `description`, `image`, `is_published`, `sort_order`, `created_at`) VALUES
(1, 'Computer Appreciation & Digital Literacy', 'computer-appreciation', 'IT Training', 'Beginner', '4 weeks', 0.00, 'Get confident with computers, Microsoft Office, the internet, email and staying safe online.', '<p>A friendly starting point for anyone new to computers. You will learn Windows, Word, Excel, PowerPoint, internet research, email and online safety.</p>', NULL, 1, 1, '2026-12-14 10:36:34'),
(2, 'Web Development Bootcamp', 'web-development-bootcamp', 'Web & Mobile', 'Beginner', '12 weeks', 150000.00, 'HTML, CSS, JavaScript, PHP and MySQL — build and deploy real websites from scratch.', '<p>Go from zero to building and deploying dynamic websites. Includes a final project you can show to clients and employers.</p>', NULL, 1, 2, '2026-12-14 10:36:34'),
(3, 'Cybersecurity Fundamentals', 'cybersecurity-fundamentals', 'IT Training', 'Intermediate', '8 weeks', 120000.00, 'Threats, defences, network security, ethical hacking basics and security best practice.', '<p>Understand how attacks work and how to defend systems, networks and people.</p>', NULL, 1, 3, '2026-12-14 10:36:34'),
(4, 'AI & Automation for Business', 'ai-automation-for-business', 'AI & Automation', 'Beginner', '6 weeks', 100000.00, 'Use AI tools, chatbots and no-code automation to work smarter in any business.', '<p>Practical AI for professionals and business owners — no programming background needed.</p>', NULL, 1, 4, '2026-12-14 10:36:34');

-- --------------------------------------------------------

--
-- Table structure for table `enrollments`
--

CREATE TABLE `enrollments` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `course_id` int(10) UNSIGNED NOT NULL,
  `status` enum('pending','active','completed','rejected') NOT NULL DEFAULT 'pending',
  `payment_ref` varchar(120) DEFAULT NULL,
  `quiz_score` int(11) DEFAULT NULL,
  `enrolled_at` datetime NOT NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `enrollments`
--

INSERT INTO `enrollments` (`id`, `user_id`, `course_id`, `status`, `payment_ref`, `quiz_score`, `enrolled_at`, `completed_at`) VALUES
(1, 3, 4, 'completed', NULL, NULL, '2026-12-17 07:17:21', '2026-12-18 09:50:46');

-- --------------------------------------------------------

--
-- Table structure for table `inquiries`
--

CREATE TABLE `inquiries` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `service_id` int(10) UNSIGNED DEFAULT NULL,
  `subject` varchar(200) DEFAULT NULL,
  `message` text NOT NULL,
  `status` enum('new','read','closed') NOT NULL DEFAULT 'new',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `learner_fingerprints`
--

CREATE TABLE `learner_fingerprints` (
  `id` int(10) UNSIGNED NOT NULL,
  `registration_id` int(10) UNSIGNED NOT NULL,
  `finger` varchar(30) NOT NULL DEFAULT 'Right index',
  `fmd` mediumtext NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `learner_registrations`
--

CREATE TABLE `learner_registrations` (
  `id` int(10) UNSIGNED NOT NULL,
  `reg_no` varchar(30) DEFAULT NULL,
  `token` char(32) NOT NULL,
  `skill_id` int(10) UNSIGNED DEFAULT NULL,
  `skill_title` varchar(160) NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `duration` varchar(60) DEFAULT NULL,
  `prerequisites` text DEFAULT NULL,
  `surname` varchar(80) NOT NULL,
  `first_name` varchar(80) NOT NULL,
  `other_names` varchar(80) DEFAULT NULL,
  `gender` enum('Male','Female') DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `phone` varchar(30) NOT NULL,
  `email` varchar(190) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `state_of_origin` varchar(60) DEFAULT NULL,
  `lga` varchar(80) DEFAULT NULL,
  `qualification` varchar(80) DEFAULT NULL,
  `occupation` varchar(120) DEFAULT NULL,
  `schedule` varchar(40) DEFAULT NULL,
  `nok_name` varchar(120) DEFAULT NULL,
  `nok_phone` varchar(30) DEFAULT NULL,
  `nok_relationship` varchar(60) DEFAULT NULL,
  `how_heard` varchar(80) DEFAULT NULL,
  `passport` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected','graduated') NOT NULL DEFAULT 'pending',
  `amount_paid` decimal(12,2) NOT NULL DEFAULT 0.00,
  `admin_note` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `learner_registrations`
--

INSERT INTO `learner_registrations` (`id`, `reg_no`, `token`, `skill_id`, `skill_title`, `amount`, `duration`, `prerequisites`, `surname`, `first_name`, `other_names`, `gender`, `dob`, `phone`, `email`, `address`, `state_of_origin`, `lga`, `qualification`, `occupation`, `schedule`, `nok_name`, `nok_phone`, `nok_relationship`, `how_heard`, `passport`, `status`, `amount_paid`, `admin_note`, `created_at`) VALUES
(1, '360TH/2026/0001', 'e3dbd68afe29edcf3f3d4761d096d282', 22, 'Mobile App Development (Flutter, API, Backend, Firebase)', 320000.00, '24 weeks', 'Any programming experience; own a laptop (16GB RAM, SSD 258GB, G5 or G6 recommended)', 'Obomeghie', 'Lukman', 'Adam', NULL, '2007-10-31', '08038354389', 'obomeghie.lukman@gmail.com', 'Plot 37 Oscar Street, Off Ekhei Girls Road', 'Edo', 'ESTAKO WEST', 'B.Sc / B.Tech / B.Ed', 'Asst. Lecturer', 'Weekday (Afternoon)', 'Bilikis Abubakar Obomeghie', '08144660464', 'Spouse', 'Friend / Family', NULL, 'approved', 300000.00, '', '2026-12-16 21:42:20');

-- --------------------------------------------------------

--
-- Table structure for table `lessons`
--

CREATE TABLE `lessons` (
  `id` int(10) UNSIGNED NOT NULL,
  `course_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(200) NOT NULL,
  `video_url` varchar(300) DEFAULT NULL,
  `content` mediumtext DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `lessons`
--

INSERT INTO `lessons` (`id`, `course_id`, `title`, `video_url`, `content`, `sort_order`) VALUES
(1, 1, 'Staying safe online', '', '<p>Strong passwords, spotting phishing messages, and protecting your personal information.</p>', 3),
(2, 1, 'Working with files and folders', '', '<p>Learn to create, rename, move and delete files and folders, and how to keep your work organised.</p>', 2),
(3, 1, 'Welcome & how a computer works', '', '<p>Welcome! In this lesson you will learn the main parts of a computer: input devices (keyboard, mouse), the system unit (CPU, memory, storage) and output devices (monitor, printer).</p><p><strong>Task:</strong> List five devices around you and say whether each is input, output or storage.</p>', 1),
(4, 2, 'Styling with CSS', '', '<p>Colours, fonts, spacing, Flexbox and responsive layouts.</p>', 3),
(5, 2, 'Your first HTML page', '', '<p>Create <code>index.html</code> with headings, paragraphs, links and images.</p>', 2),
(6, 2, 'How the web works', '', '<p>Browsers, servers, domains, HTTP and how a web page reaches your screen.</p>', 1),
(8, 4, 'Introduction', 'https://www.youtube.com/watch?v=Dhl0KPWDeh4', '<p><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">AI automation for beginners focuses on using no‑code tools like Zapier, Make, n8n, and AI models such as ChatGPT to automate repetitive tasks, improve efficiency, and build simple workflows without programming. It typically starts with understanding triggers, actions, data flow, and how AI adds decision‑making to automation workflows.</strong></p><h2><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">What AI Automation Is</strong></h2><p><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">AI automation combines traditional workflow automation with AI models that can analyze data, make predictions, and perform tasks with judgment rather than fixed rules.</span></p><ol><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Traditional automation = rule-based actions.</span></li><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">AI automation = learns from data, adapts, and responds intelligently. </span></li></ol><h2><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Why It Matters</strong></h2><p><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Beginners benefit from AI automation because it:</span></p><ol><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Increases productivity by removing repetitive work.</span></li><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Improves decision-making with AI-driven insights.</span></li><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Reduces operational costs.</span></li><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Enhances customer support through automated agents. </span></li></ol><h2><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Core Concepts Beginners Must Learn</strong></h2><ol><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Triggers:</strong><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\"> Events that start an automation (e.g., “new email received”).</span></li><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Actions:</strong><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\"> Tasks performed automatically (e.g., “summarize email using ChatGPT”).</span></li><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Workflows:</strong><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\"> Chains of triggers and actions.</span></li><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">AI Steps:</strong><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\"> Adding models like ChatGPT or Claude for reasoning, summarization, or classification.</span></li><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Data Flow:</strong><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\"> How information moves between steps.</span></li></ol><h2><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Best Beginner-Friendly Tools</strong></h2><ol><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Zapier:</strong><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\"> Easiest no-code automation platform; widely used. </span></li><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">Make (Integromat):</strong><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\"> More advanced visual builder.</span></li><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">n8n:</strong><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\"> Open-source, flexible, great for technical users.</span></li><li data-list=\"bullet\"><span class=\"ql-ui\" contenteditable=\"false\"></span><strong style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\">AI models:</strong><span style=\"background-color: rgb(255, 255, 255); color: rgb(0, 0, 0);\"> ChatGPT, Claude, and other LLMs integrated into workflows.</span></li></ol><p><br></p>', 0);

-- --------------------------------------------------------

--
-- Table structure for table `lesson_progress`
--

CREATE TABLE `lesson_progress` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `lesson_id` int(10) UNSIGNED NOT NULL,
  `completed_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `lesson_progress`
--

INSERT INTO `lesson_progress` (`user_id`, `lesson_id`, `completed_at`) VALUES
(3, 8, '2026-12-18 09:50:46');

-- --------------------------------------------------------

--
-- Table structure for table `pages`
--

CREATE TABLE `pages` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(160) NOT NULL,
  `slug` varchar(170) NOT NULL,
  `body` mediumtext DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `show_in_menu` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pages`
--

INSERT INTO `pages` (`id`, `title`, `slug`, `body`, `image`, `is_published`, `show_in_menu`, `sort_order`) VALUES
(1, 'About Us', 'about', '<p><strong>360 GLOBAL NETWORK LIMITED</strong> is a CAC-registered company providing technology training and technology services. We exist to build practical tech skills and to deliver dependable technology solutions — all the way around.</p><h3>Our mission</h3><p>To equip young people, professionals and organisations with relevant technology skills, and to deliver quality ICT, power and automation solutions that solve real problems.</p><h3>Our vision</h3><p>To be a leading hub for technology training and innovation in Nigeria and across Africa.</p><h3>Why choose us</h3><ul><li>Hands-on, project-based learning with experienced instructors</li><li>One team for training, software, infrastructure, security and power</li><li>Certificates, mentorship and internship support for learners</li><li>Transparent pricing and after-sales support for every project</li></ul>', NULL, 1, 1, 1),
(2, 'Privacy Policy', 'privacy-policy', '<p>We collect only the information needed to provide our training and services (such as your name, email and phone number). We do not sell your data. Contact us to update or delete your information.</p>', NULL, 1, 0, 9);

-- --------------------------------------------------------

--
-- Table structure for table `questions`
--

CREATE TABLE `questions` (
  `id` int(10) UNSIGNED NOT NULL,
  `course_id` int(10) UNSIGNED NOT NULL,
  `question` text NOT NULL,
  `option_a` varchar(255) NOT NULL,
  `option_b` varchar(255) NOT NULL,
  `option_c` varchar(255) DEFAULT NULL,
  `option_d` varchar(255) DEFAULT NULL,
  `answer` enum('a','b','c','d') NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `questions`
--

INSERT INTO `questions` (`id`, `course_id`, `question`, `option_a`, `option_b`, `option_c`, `option_d`, `answer`, `sort_order`) VALUES
(1, 1, 'A message asking you to \"verify your bank PIN\" by link is most likely…', 'A phishing attempt', 'A bank update', 'A system error', 'A virus scan', 'a', 3),
(2, 1, 'Which is the strongest password?', '123456', 'password', 'Tr0p!cal-Mango-77', 'yourname', 'c', 2),
(3, 1, 'Which of these is an input device?', 'Monitor', 'Keyboard', 'Printer', 'Speaker', 'b', 1),
(4, 2, 'Which language is mainly used to style web pages?', 'PHP', 'SQL', 'CSS', 'Python', 'c', 2),
(5, 2, 'What does HTML stand for?', 'HyperText Markup Language', 'High Tech Modern Language', 'Home Tool Markup Language', 'Hyperlink Text Mode Language', 'a', 1);

-- --------------------------------------------------------

--
-- Table structure for table `services`
--

CREATE TABLE `services` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(150) NOT NULL,
  `slug` varchar(160) NOT NULL,
  `icon` varchar(60) DEFAULT NULL,
  `summary` varchar(300) DEFAULT NULL,
  `body` mediumtext DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `services`
--

INSERT INTO `services` (`id`, `title`, `slug`, `icon`, `summary`, `body`, `image`, `sort_order`, `is_active`) VALUES
(1, 'IT Training & Skills', 'it-training-skills', 'bi-mortarboard', 'Practical, instructor-led training in computer fundamentals, networking, cybersecurity, cloud and more — for individuals, students and staff teams.', '<p>Our training programmes are built around hands-on labs and real projects, not just theory. Learners leave with skills employers and clients pay for.</p><h3>What we teach</h3><ul><li>Computer appreciation and digital literacy</li><li>Networking (CCNA-track), Linux and system administration</li><li>Cybersecurity fundamentals and ethical hacking</li><li>Cloud computing and DevOps (AWS, Azure, GCP, Docker, Kubernetes)</li><li>Data analysis with Excel, SQL, Power BI and Python</li><li>Corporate staff training and SIWES/IT placements</li></ul><p>Join a scheduled class at the hub, request a custom corporate session, or learn online through our Academy.</p>', NULL, 1, 1),
(2, 'AI & Automation', 'ai-automation', 'bi-robot', 'Put artificial intelligence to work: chatbots, document processing, analytics, and workflow automation that save your team hours every week.', '<p>We help organisations adopt AI responsibly and practically.</p><ul><li>AI chatbots and virtual assistants for customer service (web, WhatsApp)</li><li>Business process automation and system integrations</li><li>Machine learning models for prediction and classification</li><li>Data dashboards and reporting automation</li><li>AI training and workshops for teams and leadership</li></ul>', NULL, 2, 1),
(3, 'Software Development', 'software-development', 'bi-code-slash', 'Custom software built around how your organisation actually works — school, hospital, inventory, payroll, e-voting and enterprise systems.', '<p>From requirements to deployment and support, we design and build reliable software.</p><ul><li>School management and result-processing systems</li><li>Inventory, POS, payroll and HR systems</li><li>E-voting, e-recruitment and portal systems</li><li>APIs and third-party integrations (payments, SMS, email)</li><li>Cloud deployment, maintenance and support</li></ul>', NULL, 3, 1),
(4, 'Web & Mobile Development', 'web-mobile-development', 'bi-phone', 'Fast, modern websites, web apps and Android/iOS mobile apps that look great and convert visitors into customers.', '<ul><li>Corporate and business websites</li><li>E-commerce stores with Paystack/Flutterwave payments</li><li>Web portals and dashboards</li><li>Cross-platform mobile apps (Flutter / React Native)</li><li>Hosting, domains, business email and SEO</li></ul>', NULL, 4, 1),
(5, 'IT/ICT Consultancy', 'it-ict-consultancy', 'bi-diagram-3', 'Independent advice and planning for ICT infrastructure, digital transformation, procurement and IT policy.', '<ul><li>ICT needs assessment and digital transformation roadmaps</li><li>Network design, structured cabling and Wi-Fi</li><li>Server, cloud and backup strategy</li><li>Cybersecurity audits and IT policy development</li><li>Procurement advisory and project supervision</li></ul>', NULL, 5, 1),
(6, 'CCTV Installation', 'cctv-installation', 'bi-camera-video', 'Professional CCTV and security systems with remote phone viewing for homes, offices, schools, estates and hotels.', '<ul><li>Site survey and camera placement planning</li><li>IP and HD analogue camera systems, NVR/DVR setup</li><li>Remote viewing on phone and computer</li><li>Access control, intercom and alarm systems</li><li>Maintenance contracts and upgrades</li></ul>', NULL, 6, 1),
(7, 'Solar Installation', 'solar-installation', 'bi-sun', 'Reliable solar power and inverter systems sized properly for your load, so you can stop depending on the grid and generator.', '<ul><li>Energy audit and load assessment</li><li>Solar panels, inverters and lithium/tubular batteries</li><li>Solar street lights and solar water pumping</li><li>Residential, commercial and institutional installations</li><li>Maintenance, repairs and system upgrades</li></ul>', NULL, 7, 1),
(8, 'Home & Hotel Automation', 'home-hotel-automation', 'bi-house-gear', 'Smart lighting, access, climate and entertainment control for homes and hotels — managed from a phone or a central panel.', '<ul><li>Smart lighting, switches and scene control</li><li>Smart door locks and hotel key-card systems</li><li>Automated curtains, climate and energy management</li><li>Hotel room management and guest Wi-Fi</li><li>Video doorbells and integrated security</li></ul>', NULL, 8, 1),
(9, 'General Contracts', 'general-contracts', 'bi-briefcase', 'Supply, installation and general contracting for ICT equipment, electrical works and technology projects for public and private clients.', '<ul><li>Supply of computers, networking equipment and accessories</li><li>Electrical installation and structured cabling</li><li>ICT centre and computer lab setup</li><li>Government and corporate contract execution</li><li>Facility maintenance contracts</li></ul>', NULL, 9, 1);

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `k` varchar(60) NOT NULL,
  `v` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`k`, `v`) VALUES
('address', 'Top-Floor, Shagadi House, Opp. Ekhei Girls Sec. School, Iyekhei, Auchi, Edo State, Nigeria'),
('attendance_api_key', '95ec90888ae80b0702060305baa2a9d2c0fcc4a3'),
('attendance_cooldown', '30'),
('bank_details', 'Bank: GTBank\r\nAccount Number: 0587172753\r\nAccount Name: 360 Global Network Limited'),
('company_name', 'A Sub-divison of 360 Global Network Limited'),
('currency', '₦'),
('email', '360techhub@360globalnetwork.com.ng'),
('facebook', ''),
('hero_subtitle', 'From hands-on IT training and AI to software, CCTV, solar and smart automation — 360 GLOBAL NETWORK LIMITED trains people and delivers technology projects for homes, hotels, businesses and government.'),
('hero_title', 'Technology skills and solutions, all the way around.'),
('instagram', ''),
('late_after', '09:15'),
('linkedin', ''),
('map_embed', ''),
('office_hours', 'Mon – Sat, 8:00am – 6:00pm'),
('pass_mark', '50'),
('phone', '+234 812 332 5172 +234 816 900 4095'),
('reg_prefix', '360TH'),
('site_name', '360 GLOBAL NETWORK LIMITED'),
('stat_courses', '15+'),
('stat_projects', '120+'),
('stat_trained', '500+'),
('stat_years', '5+'),
('tagline', 'Learn Build and Innovate'),
('whatsapp', '23488123325172'),
('x', '');

-- --------------------------------------------------------

--
-- Table structure for table `tech_skills`
--

CREATE TABLE `tech_skills` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(160) NOT NULL,
  `slug` varchar(170) NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `duration` varchar(60) DEFAULT NULL,
  `prerequisites` text DEFAULT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tech_skills`
--

INSERT INTO `tech_skills` (`id`, `title`, `slug`, `amount`, `duration`, `prerequisites`, `description`, `is_active`, `sort_order`) VALUES
(1, 'Computer Appreciation & Office Productivity', 'computer-appreciation-office', 70000.00, '10 weeks', '', 'Windows, Microsoft Word, Excel, PowerPoint, internet essentials and email.', 1, 1),
(2, 'Frontend Web Development (HTML, CSS, JavaScript)', 'frontend-web-development', 150000.00, '12 weeks', 'Basic computer literacy; own a laptop', 'Build responsive websites with HTML, CSS, JavaScript and Git.', 1, 2),
(3, 'Backend Development (PHP & MySQL + Laravel)', 'backend-php-mysql', 200000.00, '24 weeks', 'Frontend Web Development or HTML/CSS knowledge; own a laptop', 'Server-side programming, databases, authentication and deployment.', 1, 3),
(4, 'Python Programming', 'python-data', 200000.00, '24 weeks', 'Basic computer literacy + basic programming skills; secondary school mathematics', 'Python, Excel, SQL, pandas and data visualisation.', 1, 4),
(5, 'Cybersecurity Fundamentals', 'cybersecurity-fundamentals-skill', 150000.00, '12 weeks', 'Basic computer and networking knowledge recommended', 'Threats, network defence, ethical hacking basics and security tools.', 1, 5),
(6, 'Mobile App Development (Flutter, API, Backend, Firebase) + Google Playstore Publishing', 'mobile-app-flutter', 450000.00, '40 weeks', 'Any programming experience; own a laptop (16GB RAM, SSD 258GB, G5 or G6 recommended)', 'Cross-platform Android and iOS apps with Flutter and Firebase.', 1, 6),
(7, 'AI & Automation for Beginners', 'ai-automation-beginners', 150000.00, '7 weeks', 'Basic Computer knowledge, internet expirience', 'AI tools, prompt engineering, chatbots and no-code automation.', 1, 9),
(10, 'Graphic Design (Canva, Photoshop)', 'graphic-design', 80000.00, '8 weeks', 'Basic computer literacy', 'Design principles, branding and social media graphics.', 1, 10),
(21, 'Cybersecurity Essential (Hands on Practicals)', 'cybersecurity-essential-hands-on-practicals', 300000.00, '24 weeks', 'Knowledge of cyber security fundamentals', '', 1, 6),
(22, 'Mobile App Development (Flutter, API, Backend, Firebase)', 'mobile-app-flutter-2', 320000.00, '24 weeks', 'Any programming experience; own a laptop (16GB RAM, SSD 258GB, G5 or G6 recommended)', 'Cross-platform Android and iOS apps with Flutter and Firebase.', 1, 7),
(23, 'Mastery Code with AI', 'code-with-ai', 180000.00, '12 weeks', 'Basic Computer knowledge, internet expirience', '', 1, 9);

-- --------------------------------------------------------

--
-- Table structure for table `testimonials`
--

CREATE TABLE `testimonials` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `role` varchar(120) DEFAULT NULL,
  `message` text NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `testimonials`
--

INSERT INTO `testimonials` (`id`, `name`, `role`, `message`, `sort_order`, `is_active`) VALUES
(1, 'Blessing O.', 'Web Development graduate', 'I joined with zero coding knowledge. Three months later I built my first paid website for a client. The instructors are patient and very practical.', 1, 1),
(2, 'Hotel Manager', 'Hospitality client', '360 GLOBAL NETWORK LIMITED installed our CCTV and smart key-card system. Clean work, on schedule, and they trained our staff before leaving.', 2, 1),
(3, 'Engr. Ibrahim A.', 'Business owner', 'Our solar system has run the office for over a year with no downtime. They sized it right the first time.', 3, 1);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('student','instructor','admin') NOT NULL DEFAULT 'student',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `phone`, `password`, `role`, `created_at`) VALUES
(1, '360admin', '360admin@360globalnetwork.com.ng', NULL, '$2y$10$nCN3CWIzwbipQbLgyMSyjuuJ55wG9C1NR6WDMuttewSu2Lw3QJQx.', 'admin', '2026-12-14 10:38:18'),
(2, 'Zekeri Saidi Danjuma', 'ativist29@gmail.com', '', '$2y$10$12D2sM2K5iKpd8LyEvRtWeAsTbJjHba/kyePTETk1u61U98kFhA0O', 'instructor', '2026-12-16 22:04:05'),
(3, 'Bilikis Abubakar Obomeghie', 'bilikis.becky2026@gmail.com', '08144660464', '$2y$10$uvizRXUv4FLzTQ/exqdBEuI.HDq3vz.z/rGHDja7zdJ8yryuQ8eci', 'student', '2026-12-17 07:16:47');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_day` (`registration_id`,`att_date`),
  ADD KEY `idx_date` (`att_date`);

--
-- Indexes for table `courses`
--
ALTER TABLE `courses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_enrol` (`user_id`,`course_id`),
  ADD KEY `course_id` (`course_id`);

--
-- Indexes for table `inquiries`
--
ALTER TABLE `inquiries`
  ADD PRIMARY KEY (`id`),
  ADD KEY `service_id` (`service_id`);

--
-- Indexes for table `learner_fingerprints`
--
ALTER TABLE `learner_fingerprints`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_finger` (`registration_id`,`finger`);

--
-- Indexes for table `learner_registrations`
--
ALTER TABLE `learner_registrations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `reg_no` (`reg_no`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `skill_id` (`skill_id`);

--
-- Indexes for table `lessons`
--
ALTER TABLE `lessons`
  ADD PRIMARY KEY (`id`),
  ADD KEY `course_id` (`course_id`);

--
-- Indexes for table `lesson_progress`
--
ALTER TABLE `lesson_progress`
  ADD PRIMARY KEY (`user_id`,`lesson_id`),
  ADD KEY `lesson_id` (`lesson_id`);

--
-- Indexes for table `pages`
--
ALTER TABLE `pages`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `questions`
--
ALTER TABLE `questions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `course_id` (`course_id`);

--
-- Indexes for table `services`
--
ALTER TABLE `services`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`k`);

--
-- Indexes for table `tech_skills`
--
ALTER TABLE `tech_skills`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `testimonials`
--
ALTER TABLE `testimonials`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `courses`
--
ALTER TABLE `courses`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `enrollments`
--
ALTER TABLE `enrollments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `inquiries`
--
ALTER TABLE `inquiries`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `learner_fingerprints`
--
ALTER TABLE `learner_fingerprints`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `learner_registrations`
--
ALTER TABLE `learner_registrations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `lessons`
--
ALTER TABLE `lessons`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `pages`
--
ALTER TABLE `pages`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `questions`
--
ALTER TABLE `questions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `services`
--
ALTER TABLE `services`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `tech_skills`
--
ALTER TABLE `tech_skills`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- AUTO_INCREMENT for table `testimonials`
--
ALTER TABLE `testimonials`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`registration_id`) REFERENCES `learner_registrations` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD CONSTRAINT `enrollments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `enrollments_ibfk_2` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `inquiries`
--
ALTER TABLE `inquiries`
  ADD CONSTRAINT `inquiries_ibfk_1` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `learner_fingerprints`
--
ALTER TABLE `learner_fingerprints`
  ADD CONSTRAINT `learner_fingerprints_ibfk_1` FOREIGN KEY (`registration_id`) REFERENCES `learner_registrations` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `learner_registrations`
--
ALTER TABLE `learner_registrations`
  ADD CONSTRAINT `learner_registrations_ibfk_1` FOREIGN KEY (`skill_id`) REFERENCES `tech_skills` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `lessons`
--
ALTER TABLE `lessons`
  ADD CONSTRAINT `lessons_ibfk_1` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `lesson_progress`
--
ALTER TABLE `lesson_progress`
  ADD CONSTRAINT `lesson_progress_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `lesson_progress_ibfk_2` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `questions`
--
ALTER TABLE `questions`
  ADD CONSTRAINT `questions_ibfk_1` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
