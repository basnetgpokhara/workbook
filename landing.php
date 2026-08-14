<?php
/**
 * Public marketing landing page — MDBootstrap (MDB UI Kit) design.
 * Served to guests at the site root; logged-in users go to their dashboard.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect('/dashboard.php');
}

$schoolName  = get_setting('school_name', 'Green Valley School');
$schoolAddr  = get_setting('school_address', 'Kathmandu, Nepal');
$schoolPhone = get_setting('school_phone', '01-4455667');
$schoolEmail = get_setting('school_email', 'info@school.edu');

$teacherCount   = (int)db()->query("SELECT COUNT(*) FROM teachers")->fetchColumn();
$activeTeachers = (int)db()->query("SELECT COUNT(*) FROM teachers t JOIN users u ON u.id = t.user_id WHERE u.status = 'active'")->fetchColumn();
$workbookCount  = (int)db()->query("SELECT COUNT(*) FROM workbooks")->fetchColumn();
$approvedWorkbooks = (int)db()->query("SELECT COUNT(*) FROM workbooks WHERE status = 'approved'")->fetchColumn();
$worksheetCount = (int)db()->query("SELECT COUNT(*) FROM worksheets")->fetchColumn();
$publishedWorksheets = (int)db()->query("SELECT COUNT(*) FROM worksheets WHERE status = 'published'")->fetchColumn();

// ---- Live data for the "Live From the Database" popups ----
$liveTeachers = db()->query(
    "SELECT t.id, u.name, u.email,
            COALESCE(d.name, '-') AS dept,
            COALESCE(t.designation, '-') AS designation,
            u.status
     FROM teachers t
     JOIN users u ON u.id = t.user_id
     LEFT JOIN departments d ON d.id = t.department_id
     ORDER BY u.name"
)->fetchAll();

$liveWorkbooks = db()->query(
    "SELECT w.id, w.lesson_title, w.topic, w.lesson_date, w.status,
            u.name AS teacher_name,
            c.name AS class_name, s.name AS section_name, sub.name AS subject_name
     FROM workbooks w
     JOIN teachers t ON t.id = w.teacher_id
     JOIN users u ON u.id = t.user_id
     JOIN classes c ON c.id = w.class_id
     JOIN sections s ON s.id = w.section_id
     JOIN subjects sub ON sub.id = w.subject_id
     ORDER BY w.lesson_date DESC, w.id DESC"
)->fetchAll();

$liveWorksheets = db()->query(
    "SELECT ws.id, ws.worksheet_title, ws.topic, ws.category, ws.status, ws.downloads_count,
            (SELECT COUNT(*) FROM worksheet_files wf WHERE wf.worksheet_id = ws.id) AS file_count,
            (SELECT wf.id FROM worksheet_files wf WHERE wf.worksheet_id = ws.id ORDER BY wf.id LIMIT 1) AS first_file_id,
            u.name AS teacher_name,
            c.name AS class_name, s.name AS section_name, sub.name AS subject_name
     FROM worksheets ws
     JOIN teachers t ON t.id = ws.teacher_id
     JOIN users u ON u.id = t.user_id
     JOIN classes c ON c.id = ws.class_id
     JOIN sections s ON s.id = ws.section_id
     JOIN subjects sub ON sub.id = ws.subject_id
     ORDER BY ws.id DESC"
)->fetchAll();

// Distinct values for the popup filters (derived from live data)
$live_uniq = function (array $rows, string $key): array {
    $vals = [];
    foreach ($rows as $r) {
        $vals[(string)$r[$key]] = true;
    }
    $vals = array_keys($vals);
    sort($vals, SORT_STRING);
    return $vals;
};
$tDepts      = $live_uniq($liveTeachers, 'dept');
$tStatuses   = $live_uniq($liveTeachers, 'status');
$wbTeachers  = $live_uniq($liveWorkbooks, 'teacher_name');
$wbClasses   = $live_uniq($liveWorkbooks, 'class_name');
$wbSubjects  = $live_uniq($liveWorkbooks, 'subject_name');
$wbStatuses  = $live_uniq($liveWorkbooks, 'status');
$wsTeachers  = $live_uniq($liveWorksheets, 'teacher_name');
$wsClasses   = $live_uniq($liveWorksheets, 'class_name');
$wsSubjects  = $live_uniq($liveWorksheets, 'subject_name');
$wsCategories = $live_uniq($liveWorksheets, 'category');
$wsStatuses  = $live_uniq($liveWorksheets, 'status');

// ---- Home page content (customizable by Super Admin via Settings) ----
$homeStatsTitle = get_setting('home_stats_title', 'Trusted across the school');
$homeHero = [
    1 => [
        'badge' => get_setting('home_hero1_badge', 'Digital Lesson Planning'),
        'title' => get_setting('home_hero1_title', 'Plan lessons digitally, and share workbooks &amp; worksheets with ease.'),
        'sub'   => get_setting('home_hero1_sub', 'Replace the paper workbook with a modern, secure platform where teachers plan daily lessons and manage worksheets by class, subject, section and period.'),
    ],
    2 => [
        'badge' => get_setting('home_hero2_badge', 'Smart Worksheet Repository'),
        'title' => get_setting('home_hero2_title', 'A digital repository for every class &amp; subject.'),
        'sub'   => get_setting('home_hero2_sub', 'Upload, approve and download worksheets — practice sheets, tests, projects and assignments — searchable and tied to your fixed timetable.'),
    ],
    3 => [
        'badge' => get_setting('home_hero3_badge', 'Secure &amp; Role-Based'),
        'title' => get_setting('home_hero3_title', 'One platform. Three roles — Super Admin, Admin, Teacher.'),
        'sub'   => get_setting('home_hero3_sub', 'Full control for administrators, focused daily teaching for teachers, and a safe approval workflow in between.'),
    ],
];
$homeAboutTitle = get_setting('home_about_title', 'A complete hub for our school');
$homeAboutSub   = get_setting('home_about_sub', 'Our digital Workbook &amp; Worksheet Management System helps teachers keep a daily record of every lesson, stay consistent with their fixed timetable, and share the right worksheets with the right classes — all in one place.');
$homeWbTitle    = get_setting('home_wb_title', 'Every lesson, logged and approved.');
$homeWbSub      = get_setting('home_wb_sub', 'Teachers create structured daily lesson plans, submit them for review, get them approved, and print or export any lesson in seconds.');
$homeWsTitle    = get_setting('home_ws_title', 'Right worksheet, right class, right day.');
$homeWsSub      = get_setting('home_ws_sub', 'From practice sheets to unit tests — upload once, and it is organized, searchable and downloadable by class, subject, teacher and topic.');

$publishedSheets = db()->query(
    "SELECT ws.worksheet_title, ws.status, c.name AS class_name, s.name AS section_name, sub.name AS subject_name
     FROM worksheets ws
     JOIN classes c ON c.id = ws.class_id
     JOIN sections s ON s.id = ws.section_id
     JOIN subjects sub ON sub.id = ws.subject_id
     WHERE ws.status = 'published'
     ORDER BY ws.id DESC LIMIT 4"
)->fetchAll();

$workbookFeatures = [
    'Daily digital lesson plans with objectives, methods, activities, assessment & homework.',
    'Draft → submit → admin approve/reject workflow with remarks.',
    'Timetable-aware: pick a date & period and the class/subject auto-fill.',
    'Print or export any lesson to PDF with the school letterhead.',
];

$worksheetFeatures = [
    '8 categories — practice, homework, revision, class test, unit test, project, assignment & activity sheet.',
    'Upload PDF, Word, images or ZIP, plus an answer key.',
    'Rebound to the day & period so students always get the right sheet.',
    'Approval & download counter on every published worksheet.',
];

$faqs = [
    ['q' => 'What is a Workbook (lesson plan)?', 'a' => 'A daily digital lesson plan created by teachers covering the lesson title, objectives, teaching methods, activities, assessment and homework for each class and period.'],
    ['q' => 'Can teachers upload worksheets?', 'a' => 'Yes. Teachers create worksheets with instructions, marks and duration, and attach files (PDF, Word, images, ZIP). Worksheets go through admin approval before being published.'],
    ['q' => 'How is access controlled?', 'a' => 'The system has three roles — Super Admin, Admin and Teacher. Each role uses a separate login and only sees what it is allowed to manage.'],
    ['q' => 'Are worksheets available by day and period?', 'a' => "Yes. Based on a teacher's fixed weekly timetable, worksheets are tied to a specific day and period, so students always get the right material for the right class."],
    ['q' => 'Can I print a lesson plan?', 'a' => 'Yes, every lesson plan is printable and can be saved as a PDF directly from the browser, complete with the school letterhead.'],
    ['q' => 'How are reports generated?', 'a' => 'Admins can generate teacher-wise, class-wise, subject-wise and monthly reports for workbooks and worksheets, plus export database backups.'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($schoolName) ?> | Workbook &amp; Worksheet System</title>
    <?= favicon_link() ?>
    <!-- MDBootstrap CSS (local) + Font Awesome (local) -->
    <link rel="stylesheet" href="<?= url('/assets/mdb/css/mdb.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/fontawesome/css/all.min.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/nepali-datepicker.css') ?>">
    <link rel="stylesheet" href="<?= url('/assets/css/app.css') ?>">
    <style>
        /* ---- Landing page look & feel (layered on assets/css/app.css) ---- */
        :root { --brand:#3b71ca; }
        html { scroll-behavior:smooth; }
        body { background:#fff; color:#4b5563; }
        .section-anchor { scroll-margin-top:88px; }
        section { position:relative; }

        /* Top bar */
        .topbar{ background:#0d1523; color:#cbd5e1; font-size:.8rem; }
        .topbar a{ color:#cbd5e1; }
        .topbar a:hover{ color:#8ab4ff; }

        /* Navbar */
        .navbar-landing{
            background:rgba(255,255,255,.88); backdrop-filter:saturate(180%) blur(14px);
            -webkit-backdrop-filter:saturate(180%) blur(14px);
            border-bottom:1px solid rgba(16,24,40,.07); box-shadow:none !important;
        }
        .navbar-landing .nav-link{ font-weight:600; color:#334155; font-size:.92rem; position:relative; }
        .navbar-landing .nav-link:hover{ color:var(--brand); }
        .navbar-landing .nav-link::after{
            content:""; position:absolute; left:.5rem; right:.5rem; bottom:.15rem; height:2px;
            border-radius:2px; background:var(--brand-gradient); transform:scaleX(0);
            transition:transform .2s var(--ease); transform-origin:left;
        }
        .navbar-landing .nav-link:hover::after{ transform:scaleX(1); }

        /* Hero slides */
        .hero-slide{
            min-height:640px; display:flex; align-items:center; position:relative; overflow:hidden;
        }
        .hero-slide::before{
            content:''; position:absolute; inset:0;
            background:
                radial-gradient(900px 520px at 12% 18%, rgba(255,255,255,.20), transparent 55%),
                radial-gradient(760px 480px at 88% 82%, rgba(255,255,255,.13), transparent 55%);
        }
        .hero-slide::after{
            content:''; position:absolute; inset:auto 0 0 0; height:140px;
            background:linear-gradient(to bottom, transparent, rgba(255,255,255,.10));
        }
        .hero-slide > .container{ position:relative; z-index:2; }
        .hero-eyebrow{
            display:inline-flex; align-items:center; gap:.5rem;
            letter-spacing:.18em; text-transform:uppercase; font-size:.72rem; font-weight:700;
            background:rgba(255,255,255,.13); border:1px solid rgba(255,255,255,.22);
            padding:.45rem .9rem; border-radius:999px; backdrop-filter:blur(8px);
        }
        .hero-title{ font-weight:800; letter-spacing:-.035em; line-height:1.08; }
        .hero-title .accent{ color:#ffe08a; }
        .hero-lead{ color:rgba(232,238,247,.88); max-width:620px; font-size:1.06rem; }
        .hero-stats{ display:flex; gap:.75rem; flex-wrap:wrap; }
        .stat-chip{
            background:rgba(255,255,255,.12) !important; color:#fff !important;
            border:1px solid rgba(255,255,255,.22); backdrop-filter:blur(8px);
            font-weight:600; font-size:.85rem;
        }
        .carousel-indicators [data-mdb-slide-to]{ width:26px; height:4px; border-radius:4px; }

        /* Section helpers */
        .eyebrow{
            display:inline-block; letter-spacing:.16em; text-transform:uppercase;
            font-size:.72rem; font-weight:700; color:var(--brand-500);
            background:var(--brand-50); padding:.35rem .8rem; border-radius:999px;
        }
        .display-5, .display-4{ font-weight:800; letter-spacing:-.03em; color:#0f172a; }
        h2, h3, h4, h5 { color:#0f172a; }

        .feature-card{
            border:1px solid #eef2f7; border-radius:1.1rem; padding:1.6rem; height:100%;
            background:#fff; transition:transform .25s var(--ease), box-shadow .25s var(--ease), border-color .25s var(--ease);
        }
        .feature-card:hover{ transform:translateY(-5px); box-shadow:0 1.25rem 2.5rem -1rem rgba(18,102,241,.28); border-color:#dbe7ff; }
        .feature-card .ico{
            width:54px; height:54px; border-radius:1rem; display:flex; align-items:center;
            justify-content:center; font-size:1.3rem; margin-bottom:1rem;
        }
        .display-card{
            border-radius:1.35rem; color:#fff; padding:2.5rem; height:100%;
            background:linear-gradient(135deg,#3b71ca,#5b9dff); position:relative; overflow:hidden;
            box-shadow:0 1.5rem 3rem -1.25rem rgba(18,102,241,.55);
        }
        .display-card::after{ content:''; position:absolute; width:240px; height:240px; border-radius:50%; background:rgba(255,255,255,.12); top:-70px; right:-70px; }
        .display-card.green{ background:linear-gradient(135deg,#0f7a54,#2fb379); box-shadow:0 1.5rem 3rem -1.25rem rgba(20,164,77,.5); }
        .display-card.dark{ background:linear-gradient(135deg,#111c31,#1e3a5f); box-shadow:0 1.5rem 3rem -1.25rem rgba(16,24,40,.5); }
        .display-card i.big, .display-card i.big-icon{ font-size:4rem; opacity:.9; }
        .display-card h4, .display-card h5 { color:#fff; }

        .counter-num{
            background:linear-gradient(135deg,#fff,#bfd8ff); -webkit-background-clip:text;
            background-clip:text; color:transparent; font-weight:800; letter-spacing:-.03em;
        }
        .check-list li{ display:flex; gap:.7rem; margin-bottom:.9rem; align-items:flex-start; }
        .check-list i{ margin-top:.22rem; }
        .contact-card{
            border:1px solid #eef2f7; border-radius:1.1rem; padding:1.6rem; height:100%; text-align:center;
            background:#fff; transition:transform .22s var(--ease), box-shadow .22s var(--ease);
        }
        .contact-card:hover{ transform:translateY(-4px); box-shadow:0 1rem 2rem -.75rem rgba(16,24,40,.18); }
        .contact-card .ico{
            width:54px; height:54px; border-radius:1rem; display:flex; align-items:center;
            justify-content:center; font-size:1.25rem; margin:0 auto .9rem;
        }

        .accordion-item{ border:1px solid #eef2f7 !important; border-radius:.9rem !important; margin-bottom:.6rem; overflow:hidden; }
        .accordion-button{ font-weight:700; color:#0f172a; font-size:.95rem; }
        .accordion-button:not(.collapsed){ background:var(--brand-50); color:var(--brand-600); box-shadow:none; }
        .accordion-button:focus{ box-shadow:none; }

        .table thead th{ background:#f8fafc; }

        footer{ background:#0d1523; color:#94a3b8; }
        footer h6{ color:#fff; font-weight:700; letter-spacing:.02em; }
        footer a{ color:#94a3b8; text-decoration:none; transition:color .15s var(--ease); }
        footer a:hover{ color:#8ab4ff; }

        @media (max-width:767px){
            .hero-slide{ min-height:540px; text-align:center; }
            .hero-stats{ justify-content:center; }
            .hero-title{ font-size:2.15rem; }
        }
    </style>
</head>
<body>

<!-- ================= TOP BAR ================= -->
<div class="topbar py-2 d-none d-md-block">
    <div class="container d-flex justify-content-between align-items-center">
        <div class="d-flex flex-wrap" style="gap:1.4rem;">
            <span><i class="fa-solid fa-phone me-1" style="color:#8ab4ff"></i> <?= e($schoolPhone) ?></span>
            <span><i class="fa-solid fa-envelope me-1" style="color:#8ab4ff"></i> <?= e($schoolEmail) ?></span>
            <span><i class="fa-solid fa-location-dot me-1" style="color:#8ab4ff"></i> <?= e($schoolAddr) ?></span>
        </div>
        <div class="d-flex align-items-center" style="gap:.4rem;">
            <span class="me-1">Follow</span>
            <a class="btn btn-transparent btn-sm p-0 px-1" href="#" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
            <a class="btn btn-transparent btn-sm p-0 px-1" href="#" aria-label="YouTube"><i class="fa-brands fa-youtube"></i></a>
            <a class="btn btn-transparent btn-sm p-0 px-1" href="#" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
            <a class="btn btn-transparent btn-sm p-0 px-1" href="#" aria-label="X"><i class="fa-brands fa-x-twitter"></i></a>
        </div>
    </div>
</div>

<!-- ================= NAVBAR ================= -->
<nav class="navbar navbar-expand-lg navbar-landing sticky-top shadow-3">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="#home">
            <span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary text-white" style="width:38px;height:38px;font-size:1.05rem;">
                <?php $appLogo = get_setting('school_logo'); ?>
                <?php if ($appLogo): ?>
                    <img src="<?= e(url('/uploads/photos/' . rawurlencode($appLogo))) ?>" class="rounded-2" style="width:38px;height:38px;object-fit:cover;" alt="">
                <?php else: ?>
                    <i class="fa-solid fa-book-open"></i>
                <?php endif; ?>
            </span>
            <span class="fw-bold fs-5" style="color:#0f172a;"><?= e($schoolName) ?></span>
        </a>
        <button class="navbar-toggler" type="button" data-mdb-toggle="collapse" data-mdb-target="#navMenu" aria-controls="navMenu" aria-expanded="false" aria-label="Toggle">
            <i class="fa-solid fa-bars"></i>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav mx-auto mb-2 mb-lg-0">
                <li class="nav-item"><a class="nav-link" href="#home">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="#workbooks">Workbook</a></li>
                <li class="nav-item"><a class="nav-link" href="#worksheets">Worksheet</a></li>
                <li class="nav-item"><a class="nav-link" href="#teachers">Teacher</a></li>
                <li class="nav-item"><a class="nav-link" href="#about">About Us</a></li>
                <li class="nav-item"><a class="nav-link" href="#contact">Contact Us</a></li>
                <li class="nav-item"><a class="nav-link" href="#faq">FAQ</a></li>
            </ul>
            <a class="btn btn-primary btn-rounded px-4" href="<?= url('/auth/login.php') ?>">
                <i class="fa-solid fa-right-to-bracket me-2"></i>Login
            </a>
        </div>
    </div>
</nav>

<!-- ================= HERO ================= -->
<div id="home" class="carousel slide" data-mdb-ride="carousel" data-mdb-interval="5000">
    <div class="carousel-indicators">
        <button type="button" data-mdb-target="#home" data-mdb-slide-to="0" class="active"></button>
        <button type="button" data-mdb-target="#home" data-mdb-slide-to="1"></button>
        <button type="button" data-mdb-target="#home" data-mdb-slide-to="2"></button>
    </div>
    <div class="carousel-inner">
        <!-- slide 1 -->
        <div class="carousel-item active">
            <div class="hero-slide text-white" style="background:linear-gradient(120deg,#081a3e 0%,#0f2f6b 55%,#1c52a8 100%);">
                <div class="container">
                    <span class="hero-eyebrow"><i class="fa-solid fa-chalkboard-user me-2"></i><?= e($homeHero[1]['badge']) ?></span>
                    <h1 class="display-4 fw-bold hero-title mt-3"><?= e($homeHero[1]['title']) ?></h1>
                    <p class="hero-lead mt-4 fs-5"><?= e($homeHero[1]['sub']) ?></p>
                    <div class="mt-4 d-flex flex-wrap gap-2">
                        <a class="btn btn-light btn-lg btn-rounded px-4" href="#worksheets"><i class="fa-solid fa-file-lines me-2"></i>Explore Worksheets</a>
                        <a class="btn btn-outline-light btn-lg btn-rounded px-4" href="<?= url('/auth/login.php') ?>"><i class="fa-solid fa-user-plus me-2"></i>Teacher Login</a>
                    </div>
                    <div class="hero-stats mt-5">
                        <span class="stat-chip badge rounded-pill p-3"><i class="fa-solid fa-chalkboard-user me-2"></i><?= (int)$teacherCount ?> Teachers</span>
                        <span class="stat-chip badge rounded-pill p-3"><i class="fa-solid fa-book-open me-2"></i><?= (int)$workbookCount ?> Workbooks</span>
                        <span class="stat-chip badge rounded-pill p-3"><i class="fa-solid fa-file-lines me-2"></i><?= (int)$worksheetCount ?> Worksheets</span>
                    </div>
                </div>
            </div>
        </div>
        <!-- slide 2 -->
        <div class="carousel-item">
            <div class="hero-slide text-white" style="background:linear-gradient(120deg,#0b3a2b 0%,#127252 55%,#1f9f74 100%);">
                <div class="container">
                    <span class="hero-eyebrow"><i class="fa-solid fa-folder-open me-2"></i><?= e($homeHero[2]['badge']) ?></span>
                    <h1 class="display-4 fw-bold hero-title mt-3"><?= e($homeHero[2]['title']) ?></h1>
                    <p class="hero-lead mt-4 fs-5"><?= e($homeHero[2]['sub']) ?></p>
                    <div class="mt-4"><a class="btn btn-light btn-lg btn-rounded px-4" href="#worksheets"><i class="fa-solid fa-magnifying-glass me-2"></i>See Worksheet Features</a></div>
                </div>
            </div>
        </div>
        <!-- slide 3 -->
        <div class="carousel-item">
            <div class="hero-slide text-white" style="background:linear-gradient(120deg,#2a1045 0%,#6a2fb0 60%,#a05ce6 100%);">
                <div class="container">
                    <span class="hero-eyebrow"><i class="fa-solid fa-shield-halved me-2"></i><?= e($homeHero[3]['badge']) ?></span>
                    <h1 class="display-4 fw-bold hero-title mt-3"><?= e($homeHero[3]['title']) ?></h1>
                    <p class="hero-lead mt-4 fs-5"><?= e($homeHero[3]['sub']) ?></p>
                    <div class="mt-4"><a class="btn btn-accent btn-lg btn-rounded px-4" href="<?= url('/auth/login.php') ?>"><i class="fa-solid fa-right-to-bracket me-2"></i>Login to the Portal</a></div>
                </div>
            </div>
        </div>
    </div>
    <button class="carousel-control-prev" type="button" data-mdb-target="#home" data-mdb-slide="prev"><i class="fa-solid fa-chevron-left fa-2x"></i></button>
    <button class="carousel-control-next" type="button" data-mdb-target="#home" data-mdb-slide="next"><i class="fa-solid fa-chevron-right fa-2x"></i></button>
</div>

<!-- ================= ABOUT ================= -->
<section id="about" class="section-anchor py-5 bg-light">
    <div class="container">
        <div class="row g-5 align-items-center">
            <div class="col-lg-5">
                <div class="display-card dark p-4">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="badge bg-white rounded-circle p-3"><i class="fa-solid fa-school text-primary fs-4"></i></span>
                        <div>
                            <h4 class="mb-0 fw-bold"><?= e($schoolName) ?></h4>
                            <small class="opacity-75"><?= e($schoolAddr) ?></small>
                        </div>
                    </div>
                    <p class="mt-3 opacity-75">An organized digital home for the whole school — teachers, lessons, worksheets and reporting in one secure portal.</p>
                    <div class="floating-stats mt-3">
                        <span class="badge bg-primary rounded-pill p-2 px-3"><i class="fa-solid fa-chalkboard-user me-1"></i><?= (int)$teacherCount ?> Teachers</span>
                        <span class="badge bg-success rounded-pill p-2 px-3"><i class="fa-solid fa-book-open me-1"></i><?= (int)$workbookCount ?> Workbooks</span>
                        <span class="badge bg-danger rounded-pill p-2 px-3"><i class="fa-solid fa-file-lines me-1"></i><?= (int)$worksheetCount ?> Worksheets</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-7">
                <span class="eyebrow text-primary">About the Portal</span>
                <h2 class="display-5 mt-2"><?= e($homeAboutTitle) ?></h2>
                <p class="lead text-secondary"><?= e($homeAboutSub) ?></p>
                <div class="row g-3 mt-2">
                    <div class="col-sm-6">
                        <div class="feature-card"><span class="ico soft-primary mb-3"><i class="fa-solid fa-book-open"></i></span><h6 class="fw-bold">Daily Workbooks</h6><p class="small text-muted mb-0 mb-2">Structured, approvable lesson plans.</p></div>
                    </div>
                    <div class="col-sm-6">
                        <div class="feature-card"><span class="ico bg-success bg-opacity-10 text-success mb-3"><i class="fa-solid fa-file-lines"></i></span><h6 class="fw-bold">Worksheet Library</h6><p class="small text-muted mb-0 mb-2">Searchable, approved papers.</p></div>
                    </div>
                    <div class="col-sm-6">
                        <div class="feature-card"><span class="ico bg-warning bg-opacity-10 text-warning mb-3"><i class="fa-solid fa-calendar-week"></i></span><h6 class="fw-bold">Fixed Timetables</h6><p class="small text-muted mb-0 mb-2">Mon–Fri auto-fill class &amp; period.</p></div>
                    </div>
                    <div class="col-sm-6">
                        <div class="feature-card"><span class="ico bg-danger bg-opacity-10 text-danger mb-3"><i class="fa-solid fa-shield-halved"></i></span><h6 class="fw-bold">Secure &amp; RBAC</h6><p class="small text-muted mb-0 mb-2">Admin, Teacher &amp; Super Admin roles.</p></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ================= WORKBOOK ================= -->
<section id="workbooks" class="section-anchor py-5">
    <div class="container">
        <div class="row g-5 align-items-center">
            <div class="col-lg-6">
                <span class="eyebrow text-primary">Workbook — Daily Lesson Plan</span>
                <h2 class="display-5 mt-2 mb-3"><?= e($homeWbTitle) ?></h2>
                <p class="lead text-secondary"><?= e($homeWbSub) ?></p>
                <ul class="check-list list-unstyled mt-4">
                    <?php foreach ($workbookFeatures as $f): ?>
                        <li class="d-flex gap-3"><i class="fa-solid fa-circle-check text-primary mt-1"></i><span><?= e($f) ?></span></li>
                    <?php endforeach; ?>
                </ul>
                <a class="btn btn-primary btn-lg btn-rounded px-4 mt-3" href="<?= url('/auth/login.php') ?>"><i class="fa-solid fa-pen-to-square me-2"></i>Create a Workbook</a>
            </div>
            <div class="col-lg-6">
                <div class="display-card p-4">
                    <i class="fa-solid fa-book-open big-icon mb-3"></i>
                    <h3 class="fw-bold"><?= (int)$workbookCount ?> lesson plans and counting</h3>
                    <p class="opacity-75">From a single note to a full, approved daily plan — created, reviewed and printed in minutes.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ================= WORKSHEET ================= -->
<section id="worksheets" class="section-anchor py-5 bg-light">
    <div class="container">
        <div class="row g-5 align-items-center">
            <div class="col-lg-6 order-lg-2">
                <span class="eyebrow text-primary">Worksheet Repository</span>
                <h2 class="display-4 mt-2 mb-3"><?= e($homeWsTitle) ?></h2>
                <p class="lead text-secondary"><?= e($homeWsSub) ?></p>
                <ul class="check-list list-unstyled mt-4">
                    <?php foreach ($worksheetFeatures as $f): ?>
                        <li class="d-flex gap-3"><i class="fa-solid fa-circle-check text-success mt-1"></i><span><?= e($f) ?></span></li>
                    <?php endforeach; ?>
                </ul>
                <a class="btn btn-success btn-lg btn-rounded px-4 mt-3" href="<?= url('/auth/login.php') ?>"><i class="fa-solid fa-file-circle-plus me-2"></i>Manage Worksheets</a>
            </div>
            <div class="col-lg-6 order-lg-1">
                <div class="display-card green p-4">
                    <i class="fa-solid fa-file-lines big-icon mb-3"></i>
                    <h3 class="fw-bold"><?= (int)$worksheetCount ?> worksheets published</h3>
                    <?php if ($publishedSheets): ?>
                        <p class="opacity-75">A few recent ones:</p>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($publishedSheets as $w): ?>
                                <span class="badge bg-white bg-opacity-25 rounded-pill px-3 py-2"><i class="fa-solid fa-file me-1"></i><?= e($w['class_name']) ?> · <?= e($w['subject_name']) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="opacity-75">Ready to go live for every class and subject.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ================= COUNTERS ================= -->
<section id="teachers" class="section-anchor py-4" style="background:linear-gradient(135deg,#0f172a,#1e3a6f);">
    <div class="container">
        <div class="text-center mb-3">
            <span class="eyebrow" style="color:#8ab4ff;"><i class="fa-solid fa-database me-1"></i>Live From the Database</span>
            <h4 class="mt-2 mb-0 fw-bold text-white"><?= e($homeStatsTitle) ?></h4>
            <p class="text-white-50 small mb-0">Real-time numbers straight from the portal.</p>
        </div>
        <div class="row g-3">
            <div class="col-md-4">
                <div class="card border-0 shadow-lg h-100" style="border-radius:1rem;">
                    <div class="card-body text-center p-3">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-3 soft-primary mb-2" style="width:44px;height:44px;font-size:1.1rem;"><i class="fa-solid fa-chalkboard-user"></i></span>
                        <div class="fs-3 fw-bold counter" data-target="<?= (int)$activeTeachers ?>">0</div>
                        <div class="fw-bold text-uppercase small" style="letter-spacing:.08em;color:#1e3a6f;">Teachers</div>
                        <div class="text-muted small"><?= (int)$activeTeachers ?> active</div>
                        <button type="button" class="btn btn-outline-primary btn-rounded btn-sm px-3 mt-2" data-mdb-toggle="modal" data-mdb-target="#teachersModal"><i class="fa-solid fa-list me-1"></i>View Teachers</button>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm h-100" style="border-radius:1rem;background:linear-gradient(135deg,#1266f1,#3aa2ff);">
                    <div class="card-body text-center p-3 text-white">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-white text-primary mb-2" style="width:44px;height:44px;font-size:1.1rem;"><i class="fa-solid fa-book-open"></i></span>
                        <div class="fs-3 fw-bold counter" data-target="<?= (int)$workbookCount ?>">0</div>
                        <div class="fw-bold text-uppercase small" style="letter-spacing:.08em;">Workbooks</div>
                        <div class="small opacity-75"><?= (int)$approvedWorkbooks ?> approved</div>
                        <button type="button" class="btn btn-light btn-rounded btn-sm px-3 mt-2" data-mdb-toggle="modal" data-mdb-target="#workbooksModal"><i class="fa-solid fa-list me-1"></i>View Workbooks</button>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm h-100" style="border-radius:1rem;background:linear-gradient(135deg,#0f7a53,#2fb379);">
                    <div class="card-body text-center p-3 text-white">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-white text-success mb-2" style="width:44px;height:44px;font-size:1.1rem;"><i class="fa-solid fa-file-lines"></i></span>
                        <div class="fs-3 fw-bold counter" data-target="<?= (int)$worksheetCount ?>">0</div>
                        <div class="fw-bold text-uppercase small" style="letter-spacing:.08em;">Worksheets</div>
                        <div class="small opacity-75"><?= (int)$publishedWorksheets ?> published</div>
                        <button type="button" class="btn btn-light btn-rounded btn-sm px-3 mt-2" data-mdb-toggle="modal" data-mdb-target="#worksheetsModal"><i class="fa-solid fa-list me-1"></i>View Worksheets</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ================= FAQ ================= -->
<section id="faq" class="section-anchor py-5">
    <div class="container" style="max-width:820px;">
        <div class="text-center mb-4">
            <span class="eyebrow text-primary">FAQ</span>
            <h2 class="display-5 mt-2">Frequently Asked Questions</h2>
        </div>
        <div class="accordion" id="faqAccordion">
            <?php $i = 0; foreach ($faqs as $f): $i++; $show = $i === 1 ? 'show' : ''; ?>
                <div class="accordion-item rounded-3 mb-2 shadow-sm" style="border:0;">
                    <h2 class="accordion-header" id="faqHead<?= $i ?>">
                        <button class="accordion-button <?= $show ? '' : 'collapsed' ?>" type="button" data-mdb-toggle="collapse" data-mdb-target="#faqBody<?= $i ?>" aria-expanded="<?= $show ? 'true' : 'false' ?>" aria-controls="faqBody<?= $i ?>">
                            <?= e($f['q']) ?>
                        </button>
                    </h2>
                    <div id="faqBody<?= $i ?>" class="accordion-collapse collapse <?= $show ?>" aria-labelledby="faqHead<?= $i ?>" data-mdb-parent="#faqAccordion">
                        <div class="accordion-body text-secondary small"><?= e($f['a']) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ================= CONTACT ================= -->
<section id="contact" class="section-anchor py-5 bg-light">
    <div class="container">
        <div class="text-center mb-4">
            <span class="eyebrow text-primary">Contact Us</span>
            <h2 class="display-4 mt-2">Get in touch</h2>
        </div>
        <div class="row mb-4 g-3">
            <div class="col-md-4"><div class="contact-card"><span class="ico soft-primary"><i class="fa-solid fa-location-dot"></i></span><h6 class="fw-bold">Address</h6><p class="text-muted small mb-0"><?= e($schoolAddr) ?></p></div></div>
            <div class="col-md-4"><div class="contact-card"><span class="ico bg-success bg-opacity-10 text-success"><i class="fa-solid fa-phone"></i></span><h6 class="fw-bold">Phone</h6><p class="text-muted small mb-0"><?= e($schoolPhone) ?></p></div></div>
            <div class="col-md-4"><div class="contact-card"><span class="ico bg-warning bg-opacity-10 text-warning"><i class="fa-solid fa-envelope"></i></span><h6 class="fw-bold">Email</h6><p class="text-muted small mb-0"><?= e($schoolEmail) ?></p></div></div>
        </div>
        <div class="row justify-content-center">
            <div class="col-lg-7">
                <div class="card shadow-sm border-0"><div class="card-body p-4">
                    <form onsubmit="document.getElementById('msgOk').classList.remove('d-none'); this.reset(); return false;">
                        <div class="row g-3">
                            <div class="col-md-6"><input class="form-control" placeholder="Your name" required></div>
                            <div class="col-md-6"><input type="email" class="form-control" placeholder="Email address" required></div>
                            <div class="col-12"><textarea class="form-control" rows="3" placeholder="How can we help?" required></textarea></div>
                            <div class="col-12 d-flex align-items-center gap-3">
                                <button class="btn btn-primary btn-rounded px-4"><i class="fa-solid fa-paper-plane me-2"></i>Send Message</button>
                                <span class="text-success small d-none" id="msgOk"><i class="fa-solid fa-circle-check me-1"></i>Thank you! Message noted.</span>
                            </div>
                        </div>
                    </form>
                </div></div>
            </div>
        </div>
    </div>
</section>

<!-- ================= FOOTER ================= -->
<footer class="pt-5 pb-0">
    <div class="container">
        <div class="row g-4 pb-4">
            <div class="col-lg-4">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="badge bg-primary rounded-circle p-2"><i class="fa-solid fa-book-open text-white"></i></span>
                    <span class="fw-bold fs-5 text-white"><?= e($schoolName) ?></span>
                </div>
                <p class="small text-white-50">A modern digital platform for teachers to create workbooks, share approved worksheets and stay organized with a fixed weekly timetable.</p>
                <div class="d-flex gap-2">
                    <a class="btn btn-sm rounded-circle" style="background:rgba(255,255,255,.08);" href="#" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                    <a class="btn btn-sm rounded-circle" style="background:rgba(255,255,255,.08);" href="#" aria-label="YouTube"><i class="fa-brands fa-youtube"></i></a>
                    <a class="btn btn-sm rounded-circle" style="background:rgba(255,255,255,.08);" href="#" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
                    <a class="btn btn-sm rounded-circle" style="background:rgba(255,255,255,.08);" href="#" aria-label="X"><i class="fa-brands fa-x-twitter"></i></a>
                </div>
            </div>
            <div class="col-lg-2 col-6">
                <h6>Quick Links</h6>
                <div class="d-grid gap-2 small"><a href="#home">Home</a><a href="#workbooks">Workbook</a><a href="#worksheets">Worksheet</a><a href="#teachers">Teacher</a></div>
            </div>
            <div class="col-lg-3 col-6">
                <h6>More</h6>
                <div class="d-grid gap-2 small"><a href="#about">About Us</a><a href="#contact">Contact Us</a><a href="#faq">FAQ</a><a href="<?= url('/auth/login.php') ?>">Login</a></div>
            </div>
            <div class="col-lg-3">
                <h6>Contact</h6>
                <div class="d-grid gap-2 small">
                    <span><i class="fa-solid fa-location-dot me-2"></i><?= e($schoolAddr) ?></span>
                    <span><i class="fa-solid fa-phone me-2"></i><?= e($schoolPhone) ?></span>
                    <span><i class="fa-solid fa-envelope me-2"></i><?= e($schoolEmail) ?></span>
                </div>
            </div>
        </div>
        <div class="border-top pt-3 pb-3 d-md-flex justify-content-between align-items-center" style="border-color:rgba(255,255,255,.1)!important;">
            <?php $nbY = ad_to_bs(date('Y-m-d')); $nbY = $nbY ? $nbY['year'] : date('Y'); ?>
            <span class="small">&copy; <?= $nbY ?> <?= e($schoolName) ?>. All rights reserved.</span>
            <span class="small">Powered by <strong><?= e(APP_SHORT_NAME) ?></strong></span>
        </div>
    </div>
</footer>

<!-- ================= LIVE DATA POPUPS ================= -->
<div class="modal fade" id="teachersModal" tabindex="-1" aria-labelledby="teachersModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-3">
                <h5 class="modal-title" id="teachersModalLabel"><i class="fa-solid fa-chalkboard-user me-2 text-primary"></i>Teachers (<?= count($liveTeachers) ?>)</h5>
                <button type="button" class="btn-close" data-mdb-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="card mb-3 border-0 bg-light">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-5">
                                <label class="form-label">Search</label>
                                <input type="text" class="form-control form-control-sm" data-text-filter placeholder="Name or email...">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Department</label>
                                <select class="form-select form-select-sm" data-filter="data-dept">
                                    <option value="">All</option>
                                    <?php foreach ($tDepts as $d): ?><option value="<?= e($d) ?>"><?= e($d) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Status</label>
                                <select class="form-select form-select-sm" data-filter="data-status">
                                    <option value="">All</option>
                                    <?php foreach ($tStatuses as $st): ?><option value="<?= e($st) ?>"><?= e(ucfirst($st)) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary w-100 live-reset"><i class="fa-solid fa-rotate-left me-1"></i>Reset</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr><th>#</th><th>Name</th><th>Email</th><th>Department</th><th>Designation</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php if (!$liveTeachers): ?>
                                <tr><td colspan="6"><div class="empty-state"><i class="fas fa-inbox"></i><p>No teachers in the database yet.</p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($liveTeachers as $i => $t): ?>
                                    <tr class="live-row" data-name="<?= e(strtolower($t['name'])) ?>" data-email="<?= e(strtolower($t['email'])) ?>" data-dept="<?= e($t['dept']) ?>" data-status="<?= e($t['status']) ?>">
                                        <td><?= $i + 1 ?></td>
                                        <td class="fw-semibold"><?= e($t['name']) ?></td>
                                        <td class="text-muted small"><?= e($t['email']) ?></td>
                                        <td><?= e($t['dept']) ?></td>
                                        <td><?= e($t['designation']) ?></td>
                                        <td><?= status_badge($t['status']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="text-center text-muted small py-3 d-none" data-empty-msg>No teachers match your filters.</div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="workbooksModal" tabindex="-1" aria-labelledby="workbooksModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-3">
                <h5 class="modal-title" id="workbooksModalLabel"><i class="fa-solid fa-book-open me-2 text-primary"></i>Workbooks (<?= count($liveWorkbooks) ?>)</h5>
                <button type="button" class="btn-close" data-mdb-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="card mb-3 border-0 bg-light">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label">Search</label>
                                <input type="text" class="form-control form-control-sm" data-text-filter placeholder="Lesson title or teacher...">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Teacher</label>
                                <select class="form-select form-select-sm" data-filter="data-teacher">
                                    <option value="">All</option>
                                    <?php foreach ($wbTeachers as $t): ?><option value="<?= e($t) ?>"><?= e($t) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Class</label>
                                <select class="form-select form-select-sm" data-filter="data-class">
                                    <option value="">All</option>
                                    <?php foreach ($wbClasses as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Subject</label>
                                <select class="form-select form-select-sm" data-filter="data-subject">
                                    <option value="">All</option>
                                    <?php foreach ($wbSubjects as $s): ?><option value="<?= e($s) ?>"><?= e($s) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Status</label>
                                <select class="form-select form-select-sm" data-filter="data-status">
                                    <option value="">All</option>
                                    <?php foreach ($wbStatuses as $st): ?><option value="<?= e($st) ?>"><?= e(ucfirst($st)) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row g-2 align-items-end mt-2">
                            <div class="col-6 col-md-2">
                                <label class="form-label">From Date (BS)</label>
                                <div class="nepali-date">
                                    <div class="input-group">
                                        <input type="text" class="form-control form-control-sm ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                                        <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fa-solid fa-xmark"></i></button>
                                    </div>
                                    <input type="hidden" class="ndp-ad" data-date-filter="from">
                                </div>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label">To Date (BS)</label>
                                <div class="nepali-date">
                                    <div class="input-group">
                                        <input type="text" class="form-control form-control-sm ndp-display" readonly placeholder="Select BS date" autocomplete="off">
                                        <button type="button" class="input-group-text btn btn-outline-secondary ndp-clear" tabindex="-1" title="Clear"><i class="fa-solid fa-xmark"></i></button>
                                    </div>
                                    <input type="hidden" class="ndp-ad" data-date-filter="to">
                                </div>
                            </div>
                            <div class="col-12 col-md-auto">
                                <button type="button" class="btn btn-sm btn-outline-secondary live-reset"><i class="fa-solid fa-rotate-left me-1"></i>Reset Filters</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr><th>#</th><th>Lesson Title</th><th>Teacher</th><th>Class</th><th>Subject</th><th>Date</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php if (!$liveWorkbooks): ?>
                                <tr><td colspan="7"><div class="empty-state"><i class="fas fa-inbox"></i><p>No workbooks in the database yet.</p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($liveWorkbooks as $i => $w): ?>
                                    <tr class="live-row" data-title="<?= e(strtolower($w['lesson_title'] . ' ' . ($w['topic'] ?? ''))) ?>" data-teacher="<?= e($w['teacher_name']) ?>" data-class="<?= e($w['class_name']) ?>" data-subject="<?= e($w['subject_name']) ?>" data-status="<?= e($w['status']) ?>" data-date="<?= e($w['lesson_date']) ?>">
                                        <td><?= $i + 1 ?></td>
                                        <td class="fw-semibold"><?= e($w['lesson_title']) ?></td>
                                        <td><?= e($w['teacher_name']) ?></td>
                                        <td><?= e($w['class_name'] . '-' . $w['section_name']) ?></td>
                                        <td><?= e($w['subject_name']) ?></td>
                                        <td class="text-muted small"><?= format_date($w['lesson_date']) ?></td>
                                        <td><?= status_badge($w['status']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="text-center text-muted small py-3 d-none" data-empty-msg>No workbooks match your filters.</div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="worksheetsModal" tabindex="-1" aria-labelledby="worksheetsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-3">
                <h5 class="modal-title" id="worksheetsModalLabel"><i class="fa-solid fa-file-lines me-2 text-success"></i>Worksheets (<?= count($liveWorksheets) ?>)</h5>
                <button type="button" class="btn-close" data-mdb-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="card mb-3 border-0 bg-light">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label">Search</label>
                                <input type="text" class="form-control form-control-sm" data-text-filter placeholder="Title or teacher...">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Teacher</label>
                                <select class="form-select form-select-sm" data-filter="data-teacher">
                                    <option value="">All</option>
                                    <?php foreach ($wsTeachers as $t): ?><option value="<?= e($t) ?>"><?= e($t) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Class</label>
                                <select class="form-select form-select-sm" data-filter="data-class">
                                    <option value="">All</option>
                                    <?php foreach ($wsClasses as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Subject</label>
                                <select class="form-select form-select-sm" data-filter="data-subject">
                                    <option value="">All</option>
                                    <?php foreach ($wsSubjects as $s): ?><option value="<?= e($s) ?>"><?= e($s) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Category</label>
                                <select class="form-select form-select-sm" data-filter="data-category">
                                    <option value="">All</option>
                                    <?php foreach ($wsCategories as $c): ?><option value="<?= e($c) ?>"><?= e(category_label($c)) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row g-2 mt-0">
                            <div class="col-md-2">
                                <label class="form-label">Status</label>
                                <select class="form-select form-select-sm" data-filter="data-status">
                                    <option value="">All</option>
                                    <?php foreach ($wsStatuses as $st): ?><option value="<?= e($st) ?>"><?= e(ucfirst($st)) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button type="button" class="btn btn-sm btn-outline-secondary w-100 live-reset"><i class="fa-solid fa-rotate-left me-1"></i>Reset</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr><th>#</th><th>Title</th><th>Teacher</th><th>Class</th><th>Subject</th><th>Category</th><th>Downloads</th><th>Status</th><th class="text-end">Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php if (!$liveWorksheets): ?>
                                <tr><td colspan="9"><div class="empty-state"><i class="fas fa-inbox"></i><p>No worksheets in the database yet.</p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($liveWorksheets as $i => $ws): ?>
                                    <tr class="live-row" data-title="<?= e(strtolower($ws['worksheet_title'] . ' ' . ($ws['topic'] ?? ''))) ?>" data-teacher="<?= e($ws['teacher_name']) ?>" data-class="<?= e($ws['class_name']) ?>" data-subject="<?= e($ws['subject_name']) ?>" data-category="<?= e($ws['category']) ?>" data-status="<?= e($ws['status']) ?>">
                                        <td><?= $i + 1 ?></td>
                                        <td class="fw-semibold"><?= e($ws['worksheet_title']) ?></td>
                                        <td><?= e($ws['teacher_name']) ?></td>
                                        <td><?= e($ws['class_name'] . '-' . $ws['section_name']) ?></td>
                                        <td><?= e($ws['subject_name']) ?></td>
                                        <td><span class="badge soft-muted"><?= e(category_label($ws['category'])) ?></span></td>
                                        <td><i class="fa-solid fa-download me-1 text-muted"></i><?= (int)$ws['downloads_count'] ?></td>
                                        <td><?= status_badge($ws['status']) ?></td>
                                        <td class="text-end fc-nowrap">
                                            <?php if ($ws['status'] === 'published'): ?>
                                                <a href="<?= url('/worksheets/public-view.php?id=' . $ws['id']) ?>" class="btn btn-sm btn-outline-primary btn-rounded" title="View worksheet"><i class="fa-solid fa-eye"></i></a>
                                                <?php if ((int)$ws['file_count'] > 0): ?>
                                                    <a href="<?= url('/worksheets/download.php?id=' . $ws['id'] . '&file=' . (int)$ws['first_file_id']) ?>" class="btn btn-sm btn-outline-success btn-rounded" title="Download worksheet"><i class="fa-solid fa-download"></i></a>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="text-center text-muted small py-3 d-none" data-empty-msg>No worksheets match your filters.</div>
            </div>
        </div>
    </div>
</div>

<!-- MDB JavaScript -->
<script src="<?= url('/assets/mdb/js/mdb.min.js') ?>"></script>
<!-- Nepali (Bikram Sambat) date-picker for the filter date inputs -->
<script>window.__NepaliCalendar = <?= function_exists('nepali_js_data') ? nepali_js_data() : 'null' ?>;</script>
<script src="<?= url('/assets/js/nepali-datepicker.js') ?>"></script>
<script>
    // Animated counters when scrolled into view
    (function () {
        var counters = document.querySelectorAll('.counter');
        function run(el) {
            var target = parseInt(el.getAttribute('data-target') || '0', 10), t0 = null;
            function step(ts) {
                if (!t0) t0 = ts;
                var p = Math.min((ts - t0) / 1200, 1);
                el.textContent = Math.floor(p * target);
                if (p < 1) requestAnimationFrame(step); else el.textContent = target;
            }
            requestAnimationFrame(step);
        }
        var io = new IntersectionObserver(function (es) {
            es.forEach(function (e) { if (e.isIntersecting) { run(e.target); io.unobserve(e.target); } });
        }, { threshold: 0.4 });
        counters.forEach(function (c) { io.observe(c); });
    })();

    // Live-data popup filtering (search + dropdowns per modal)
    (function () {
        function bindLiveFilter(modalId, textKeys) {
            var modal = document.getElementById(modalId);
            if (!modal) return;
            var rows = Array.prototype.slice.call(modal.querySelectorAll('tbody .live-row'));
            var empty = modal.querySelector('[data-empty-msg]');
            var text = modal.querySelector('[data-text-filter]');
            var selects = modal.querySelectorAll('select[data-filter]');
            var dateFrom = modal.querySelector('[data-date-filter="from"]');
            var dateTo = modal.querySelector('[data-date-filter="to"]');
            var reset = modal.querySelector('.live-reset');
            function apply() {
                var q = (text && text.value.trim().toLowerCase()) || '';
                var any = false;
                rows.forEach(function (row) {
                    var show = true;
                    if (q) {
                        var hay = textKeys.map(function (k) { return (row.getAttribute(k) || '').toLowerCase(); }).join(' ');
                        show = hay.indexOf(q) !== -1;
                    }
                    if (show) {
                        selects.forEach(function (sel) {
                            var key = sel.getAttribute('data-filter');
                            var want = sel.value;
                            if (want && (row.getAttribute(key) || '') !== want) show = false;
                        });
                    }
                    if (show && (dateFrom || dateTo)) {
                        var d = row.getAttribute('data-date') || '';
                        if (dateFrom && dateFrom.value && d < dateFrom.value) show = false;
                        if (dateTo && dateTo.value && d > dateTo.value) show = false;
                    }
                    row.style.display = show ? '' : 'none';
                    if (show) any = true;
                });
                if (empty) empty.classList.toggle('d-none', !rows.length || any);
            }
            if (text) text.addEventListener('input', apply);
            selects.forEach(function (sel) { sel.addEventListener('change', apply); });
            if (dateFrom) dateFrom.addEventListener('change', apply);
            if (dateTo) dateTo.addEventListener('change', apply);
            if (reset) reset.addEventListener('click', function () {
                if (text) text.value = '';
                selects.forEach(function (sel) { sel.value = ''; });
                if (dateFrom) dateFrom.value = '';
                if (dateTo) dateTo.value = '';
                modal.querySelectorAll('.nepali-date .ndp-display').forEach(function (d) { d.value = ''; });
                apply();
            });
        }
        bindLiveFilter('teachersModal', ['data-name', 'data-email']);
        bindLiveFilter('workbooksModal', ['data-title', 'data-teacher']);
        bindLiveFilter('worksheetsModal', ['data-title', 'data-teacher']);
    })();
</script>
</body>
</html>