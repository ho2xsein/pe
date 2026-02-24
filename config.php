<?php
// ================================================================
// config.php — تنظیمات اصلی | QuizLand v1.0
// ================================================================

session_start();

define('DB_HOST',    'localhost');
define('DB_NAME',    'pe');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

define('APP_NAME',    'کا ام یو کوییز');
define('APP_VERSION', '1.0.0');
define('CSRF_SECRET', 'QL_S3cr3t_2024_ChangeThisNow!');
define('POLL_MS',     2000);
define('MAX_OPTIONS', 10);

define('CLASS_COLORS', json_encode([
    '#6C63FF','#FF6584','#43C6AC','#F7971E','#2196F3','#E91E63'
]));

// ----------------------------------------------------------------
// 🔌  اتصال PDO (Singleton)
// ----------------------------------------------------------------
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn  = 'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset='.DB_CHARSET;
            $opts = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        } catch (PDOException $e) {
            http_response_code(500);
            die(json_encode(['success'=>false,'message'=>'خطا در اتصال به دیتابیس: '.$e->getMessage()]));
        }
    }
    return $pdo;
}

// ----------------------------------------------------------------
// 🗄️  ساخت جداول
// ----------------------------------------------------------------
function initDatabase(): void {
    $pdo = db();
    $tables = [
    // ── جداول اصلی ──────────────────────────────────────────────
    "CREATE TABLE IF NOT EXISTS users (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        name       VARCHAR(100)  NOT NULL,
        email      VARCHAR(150)  UNIQUE NOT NULL,
        password   VARCHAR(255)  NOT NULL,
        role       ENUM('teacher','student') NOT NULL DEFAULT 'student',
        avatar     VARCHAR(10)   DEFAULT '🎓',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
	"CREATE TABLE IF NOT EXISTS quiz_group_access (
    id       INT AUTO_INCREMENT PRIMARY KEY,
    quiz_id  INT NOT NULL,
    group_id INT NOT NULL,
    UNIQUE KEY uq_qga (quiz_id, group_id),
    FOREIGN KEY (quiz_id)  REFERENCES quizzes(id)       ON DELETE CASCADE,
    FOREIGN KEY (group_id) REFERENCES class_groups(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS classes (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        teacher_id  INT NOT NULL,
        name        VARCHAR(150) NOT NULL,
        description TEXT,
        code        VARCHAR(8)   UNIQUE NOT NULL,
        color       VARCHAR(7)   DEFAULT '#6C63FF',
        created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS class_members (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        class_id   INT NOT NULL,
        student_id INT NOT NULL,
        joined_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_member (class_id, student_id),
        FOREIGN KEY (class_id)   REFERENCES classes(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id)   ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS quizzes (
        id           INT AUTO_INCREMENT PRIMARY KEY,
        class_id     INT NOT NULL,
        title        VARCHAR(200) NOT NULL,
        description  TEXT,
        timer_per_q  INT     DEFAULT 30,
        status       ENUM('draft','active','finished') DEFAULT 'draft',
        created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS questions (
        id             INT AUTO_INCREMENT PRIMARY KEY,
        quiz_id        INT NOT NULL,
        type           ENUM('multiple','truefalse','short','ordering') NOT NULL DEFAULT 'multiple',
        question_text  TEXT NOT NULL,
        options_json   TEXT,
        correct_answer TEXT NOT NULL,
        points         INT  DEFAULT 100,
        order_num      INT  DEFAULT 0,
        FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS quiz_sessions (
        id                  INT AUTO_INCREMENT PRIMARY KEY,
        quiz_id             INT NOT NULL,
        current_question    INT DEFAULT 0,
        status              ENUM('waiting','question','results','finished') DEFAULT 'waiting',
        pin                 VARCHAR(6) UNIQUE NOT NULL,
        started_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        question_started_at TIMESTAMP NULL,
        FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS session_players (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        session_id  INT NOT NULL,
        student_id  INT NOT NULL,
        total_score INT DEFAULT 0,
        joined_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_player (session_id, student_id),
        FOREIGN KEY (session_id) REFERENCES quiz_sessions(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS responses (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        session_id  INT NOT NULL,
        student_id  INT NOT NULL,
        question_id INT NOT NULL,
        answer      TEXT,
        is_correct  TINYINT(1) DEFAULT 0,
        score       INT        DEFAULT 0,
        time_taken  FLOAT      DEFAULT 0,
        answered_at TIMESTAMP  DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_response (session_id, student_id, question_id),
        FOREIGN KEY (session_id) REFERENCES quiz_sessions(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS attendance (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        class_id   INT NOT NULL,
        student_id INT NOT NULL,
        date       DATE NOT NULL,
        status     ENUM('present','absent','late') DEFAULT 'present',
        note       VARCHAR(200) DEFAULT '',
        marked_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_att (class_id, student_id, date),
        FOREIGN KEY (class_id)   REFERENCES classes(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id)   ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // ── 🗳️  رای‌گیری ──────────────────────────────────────────────
    "CREATE TABLE IF NOT EXISTS polls (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        class_id    INT NOT NULL,
        teacher_id  INT NOT NULL,
        question    VARCHAR(500) NOT NULL,
        options_json TEXT NOT NULL,              -- JSON array of option strings
        is_anonymous TINYINT(1) DEFAULT 1,
        status      ENUM('active','closed') DEFAULT 'active',
        created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (class_id)   REFERENCES classes(id) ON DELETE CASCADE,
        FOREIGN KEY (teacher_id) REFERENCES users(id)   ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS poll_votes (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        poll_id    INT NOT NULL,
        student_id INT NOT NULL,
        option_idx INT NOT NULL,                 -- index در options_json
        voted_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_vote (poll_id, student_id),
        FOREIGN KEY (poll_id)    REFERENCES polls(id)   ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id)   ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // ── 👥  گروه‌بندی و چت ─────────────────────────────────────────
    "CREATE TABLE IF NOT EXISTS class_groups (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        class_id   INT NOT NULL,
        name       VARCHAR(100) NOT NULL,
        color      VARCHAR(7)   DEFAULT '#6C63FF',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS group_members (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        group_id   INT NOT NULL,
        student_id INT NOT NULL,
        UNIQUE KEY uq_gm (group_id, student_id),
        FOREIGN KEY (group_id)   REFERENCES class_groups(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id)        ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS group_messages (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        group_id   INT NOT NULL,
        sender_id  INT NOT NULL,           -- student یا teacher
        content    TEXT NOT NULL,
        is_teacher TINYINT(1) DEFAULT 0,   -- پیام استاد؟
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (group_id)  REFERENCES class_groups(id) ON DELETE CASCADE,
        FOREIGN KEY (sender_id) REFERENCES users(id)        ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // ── ☁️  ابر کلمات ──────────────────────────────────────────────
    "CREATE TABLE IF NOT EXISTS wordclouds (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        class_id   INT NOT NULL,
        teacher_id INT NOT NULL,
        prompt     VARCHAR(300) NOT NULL,          -- سوال استاد
        status     ENUM('active','closed') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (class_id)   REFERENCES classes(id) ON DELETE CASCADE,
        FOREIGN KEY (teacher_id) REFERENCES users(id)   ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS wordcloud_words (
        id           INT AUTO_INCREMENT PRIMARY KEY,
        wordcloud_id INT NOT NULL,
        student_id   INT NOT NULL,
        word         VARCHAR(100) NOT NULL,
        submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        -- هر دانشجو حداکثر ۳ کلمه
        FOREIGN KEY (wordcloud_id) REFERENCES wordclouds(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id)   REFERENCES users(id)      ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    foreach ($tables as $sql) {
        $pdo->exec($sql);
    }
}

if (empty($_SESSION['db_ready'])) {
    initDatabase();
    $_SESSION['db_ready'] = true;
}