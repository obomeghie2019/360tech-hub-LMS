# 360 Tech Hub — Website, LMS & Admin CMS

PHP 8 + MySQL website for **360 Tech Hub (360 Global Network Limited)**: a public website for nine services, an online Academy (LMS), and an admin dashboard to manage all of it.

## Features

**Public website**
- Home page: hero, stats, the nine services, featured courses, why-us, testimonials, call to action
- A page for each service with a "Request this service" form, plus a page listing all services:
  IT Training & Skills · AI & Automation · Software Development · Web & Mobile Development · IT/ICT Consultancy · CCTV Installation · Solar Installation · Home & Hotel Automation · General Contracts
- Course catalogue with search and categories, and a page for each course
- About and other CMS pages, a contact page, a WhatsApp button, and certificate verification
- Works on mobile; SEO title and description on every page

**LMS (Academy)**
- Student sign-up and login, plus a profile page with password change
- Free courses activate straight away. Paid courses show your bank details; the student enters a payment reference and an admin approves it.
- Lesson player with YouTube/Vimeo video, rich text, lesson tracking and a progress bar
- Final multiple-choice quiz (the pass mark is set in Settings)
- Printable certificate with a unique ID that anyone can check at `/verify.php`

**Learner registration** (`/register-learner.php`)
- Public form: tech skill (with amount, duration and prerequisites shown when selected), personal details, next of kin, declaration
- Passport photo upload is **optional**. Without one, the printable A4 slip shows a box marked "Affix passport photograph here"
- Registration number generated automatically (e.g. `360TH/2026/0001`), plus a printable/PDF registration slip with payment details and signature lines

**Attendance** (DigitalPersona U.are.U 4500 fingerprint)
- Windows **Attendance Station** app (source in `attendance-station/`) enrols fingerprints and takes attendance. It keeps working offline and syncs later
- Admin daily register: present, absent, late and missing-fingerprint counts, plus manual mark-in/out
- Reports by date range and tech skill (attendance %, late days) with CSV export
- Live full-screen display for the entrance, with sign-in by registration number as a fallback

**Admin CMS** (`/admin`)
- **Tech Skills**: add skills learners can register for, with amount, duration, prerequisites and description
- **Learner Registrations**: approve, record payments, change skill, upload/replace passport, print slip, manage fingerprints, CSV export
- **Attendance**: daily register, reports, scanner setup (API key, late time, sign-out cool-down)
- Dashboard: new registrations, present today, students, enrolments, certificates, revenue, pending payments, latest inquiries, popular courses
- Manage **Services, Courses, Lessons, Quiz questions, Pages and Testimonials**: create, edit and delete, with image upload and a rich-text editor
- **Enrolments**: approve or reject payments, enrol a student by hand, mark a course complete, export to CSV
- **Inquiries** inbox: service requests from the website, with reply by email or WhatsApp
- **Users**: add users, change roles (student / instructor / admin), reset passwords
- **Settings**: brand, homepage text and stats, contacts, bank details, social links, Google Map
- Instructors can manage courses and enrolments only; admins can manage everything

## Latest changes (schema 6)
- **Tech skills are courses.** Every tech skill (Admin → Tech Skills) now has a matching course, created automatically and kept in step when you save the skill (title, price, duration and "open" follow the skill). It shows on the homepage, the Courses page and in the instructor's Courses list, where instructors add the thumbnail, modules, lessons and labs. Existing courses with the same title as a tech skill are linked instead of duplicated. Untick "Open for registration" on a skill to hide its course. Deleting a skill hides its course.
- **Add a learner to the LMS:** on a registration (Admin → Learners → open one), once at least 50% of the fee is paid, staff (admin or instructor) can enter the learner's active email and a password (or leave blank to generate one). The learner's login is created, they are enrolled in the skill's course, and the login details are emailed to them.

## Latest changes (schema 5)
- **AI marking setup** is now its own page, **Admin → AI marking setup**, open to administrators and instructors. The key is never shown again after saving.
- **Certificates for offline learners:** **Admin → Certificate setup** (administrators and instructors). Choose: Online only, per course (tick courses, or tick it inside the course), or all learners. Online learners always get certificates.
- **Email verification at sign-up:** new accounts must click the link in an email (valid 48 hours) before they can log in. Existing accounts are verified automatically, and accounts made by an admin are verified. Staff can verify or resend from Admin → Users. Turn verification on or off in **Admin → Email setup** (administrators only).
- **Email setup:** sends with PHP `mail()` or with SMTP (TLS/SSL/none) and has a test-email button. Set the **Site address** there so links in emails are correct. It is also saved automatically when an administrator opens the admin area, so check it.
- **Forgot password** on the login page: a reset link by email (valid 60 minutes, one use).
- **Learning mode switch:** on the learner's page (Admin → Learners) staff can switch Online / physical class; every change is logged. Learners can also ask for a change on **My Learning**, and staff approve or decline it.

## What's new (December 2026 update)
- **Green theme** matching the logo, new logo in the header, footer, slip and certificate, and a **pre-loader** (globe) on every page, with a fuller splash on the home page.
- **Instalments:** learners choose to pay in full or in two parts (70% + 30%; the split is editable in Settings). Admins record each payment on the learner's page. The printed slip shows the schedule, **all payment accounts** and a **no-refund notice at the bottom**.
- **Payment accounts, logo, refund notice and AI marking** are all set in **Admin → Settings**.
- **Certificates and course completion are for Online learners only.** Learners who registered for a physical class (morning, afternoon, weekend) can study and do labs but cannot finish a course or get a certificate. Learners are matched to their registration by email or phone, or linked by hand on the learner's admin page.
- **Modules:** each course is built from modules (Courses → Modules). A module has lessons, tasks/practical labs and one **module assessment** (its quiz questions). A learner must finish every lesson, pass every *required* lab/task and pass the assessment before the next module unlocks. The course is completed when the last module is done. Learners see an overall progress bar with a percentage, a breakdown (lessons, practical labs, assessments) and a bar for each module.
- **Homepage courses:** the homepage shows **every published course** that learners can enrol in. To hide a course, untick *Published* on it. Each course has a **thumbnail** you can upload or replace (cropped to 16:9 automatically).
- **Tasks & practical labs** (Courses → Modules → Tasks & labs): learners code in an **in-page online editor** (VS Code-style, with Maximize and Minimize; vscode.dev itself cannot be shown inside a page) and hand in text, files or a public GitHub link. Marked by a free AI service (Groq, Gemini or OpenRouter key in Settings); instructors can override marks under **Marking**. Quizzes can include written answers marked the same way.
- **Instructors explain each task/lab** from their profile (**My profile → Explain my tasks and labs**).
- The database upgrades itself on first visit after uploading these files (or open `/upgrade.php`).

## Install (cPanel / any PHP host)

1. Upload the folder contents to `public_html` (or to a subfolder).
2. In cPanel → **MySQL Databases**, create a database and a user, and give the user ALL privileges on that database.
3. Open `https://yourdomain.com/install.php`. Enter the database details and your admin account, then click **Install**.
4. **Delete `install.php`** from the server.
5. Log in at `/login.php`. You'll land in the admin dashboard. Then:
   - **Settings**: set your real phone, WhatsApp, email, address and bank details
   - **Services / Courses**: edit the starter content and upload images
   - **Pages → About Us**: adjust your story

Requirements: PHP 8.0+ with PDO MySQL and fileinfo; MySQL 5.7+ or MariaDB 10.3+. Apache `.htaccess` files are included. The `uploads/` folder must be writable.

**Azure App Service / VPS:** the same steps apply. Point the web root at this folder. On Nginx, deny access to `/includes`, `config.php` and `schema.sql`, and block PHP execution in `/uploads`.

## Upgrading an existing installation
If you installed an earlier version, upload the new files and open `/upgrade.php` while logged in as admin. It adds the new tables and settings without touching your existing content. Then delete `upgrade.php`, or keep it: only admins can run it.

## Fingerprint attendance setup
See `attendance-station/README.md`. In short: install the DigitalPersona U.are.U SDK on the entrance PC, copy `DPUruNet.dll` into `attendance-station/lib`, build, then paste the API URL and key from **Admin → Attendance → Scanner setup**. You don't need to upload the `attendance-station` folder to your web host.

## Notes
- Security: passwords are hashed with bcrypt, and every form has CSRF protection. All queries use prepared statements. Uploads are checked by their real file type, and scripts can't run in the uploads folder. Login attempts are rate-limited, and the contact form has a spam honeypot.
- Lesson and page content is HTML written by admins. Only give admin and instructor roles to people you trust.
- New inquiries are emailed to the Settings email through PHP `mail()`, which works on most cPanel hosts. For reliable delivery, add SMTP (e.g. PHPMailer).
- Ideas for later: online card payment (Paystack/Flutterwave), email verification and password reset by email, SMS notifications.

## Schema 7: starter course content for the tech skills

Every tech-skill course now comes with ready-made, editable content: modules, lessons, a required practical lab (or task) per module, and a 4-question assessment per module (pass mark 50).

- The text lives in `includes/starter_content.txt` and is copied into the database **once**. After that it is ordinary content: edit it under **Admin → Courses → Modules** (lessons, labs, questions).
- Courses covered (matched by title): Computer Appreciation, Frontend, Backend (PHP/MySQL/Laravel), Python, Cybersecurity Fundamentals, Cybersecurity Essential (hands-on), Mobile App Development, and Mobile App Development + Google Playstore Publishing (one extra module).
- A course that already has any module, lesson, lab or question is skipped, so nothing you wrote is overwritten or duplicated.
- It runs on upgrade (`upgrade.php` or first page load) and when a tech skill is saved. Renaming a course so its title no longer matches stops the match; it never deletes content.
