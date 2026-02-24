<?php
// ================================================================
// functions.php — توابع اصلی | QuizLand v1.0
// ================================================================
require_once __DIR__ . '/config.php';

// ────────────────────────────────────────────────────────────────
// 🔐  امنیت و کمک‌کارها
// ────────────────────────────────────────────────────────────────
function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verifyCsrf(): bool {
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    return hash_equals($_SESSION['csrf'] ?? '', $t);
}
function json_out(bool $ok, string $msg = '', array $d = []): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['success'=>$ok,'message'=>$msg], $d), JSON_UNESCAPED_UNICODE);
    exit;
}
function isAjax(): bool {
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) ||
           strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
}
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function redirect(string $url): void { header('Location: '.$url); exit; }

// ────────────────────────────────────────────────────────────────
// 👤  احراز هویت
// ────────────────────────────────────────────────────────────────
function register(string $name, string $email, string $password, string $role = 'student'): array {
    if (mb_strlen($name) < 2)              return ['error' => 'نام باید حداقل ۲ کاراکتر باشد'];
    if (!filter_var($email,FILTER_VALIDATE_EMAIL)) return ['error' => 'ایمیل معتبر نیست'];
    if (strlen($password) < 6)             return ['error' => 'رمز عبور حداقل ۶ کاراکتر'];
    if (!in_array($role,['teacher','student'])) $role = 'student';

    $pdo  = db();
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email=?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) return ['error' => 'این ایمیل قبلاً ثبت شده'];

    $avatars = ['🎓','📚','🌟','🦊','🐼','🦋','🎯','🌈','⚡','🎮','🦁','🐯'];
    $av = $avatars[array_rand($avatars)];

    $stmt = $pdo->prepare("INSERT INTO users (name,email,password,role,avatar) VALUES(?,?,?,?,?)");
    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $av]);
    return ['success'=>true, 'id'=>(int)$pdo->lastInsertId()];
}

function login(string $email, string $password): array {
    $stmt = db()->prepare("SELECT * FROM users WHERE email=?");
    $stmt->execute([$email]);
    $u = $stmt->fetch();
    if (!$u || !password_verify($password, $u['password'])) return ['error'=>'ایمیل یا رمز عبور اشتباه است'];
    $_SESSION['uid']    = $u['id'];
    $_SESSION['uname']  = $u['name'];
    $_SESSION['urole']  = $u['role'];
    $_SESSION['uavatar']= $u['avatar'];
    return ['success'=>true,'role'=>$u['role']];
}
function logout(): void { session_destroy(); redirect('index.php?page=login'); }
function currentUser(): ?array {
    if (empty($_SESSION['uid'])) return null;
    return ['id'=>$_SESSION['uid'],'name'=>$_SESSION['uname'],'role'=>$_SESSION['urole'],'avatar'=>$_SESSION['uavatar']];
}
function requireAuth(): array {
    $u = currentUser();
    if (!$u) { isAjax() ? json_out(false,'لطفاً وارد شوید') : redirect('index.php?page=login'); }
    return $u;
}
function requireRole(string $role): array {
    $u = requireAuth();
    if ($u['role']!==$role) { isAjax() ? json_out(false,'دسترسی غیرمجاز') : redirect('index.php'); }
    return $u;
}

// ────────────────────────────────────────────────────────────────
// 🏫  کلاس‌ها
// ────────────────────────────────────────────────────────────────
function createClass(int $tid, string $name, string $desc='', string $color='#6C63FF'): array {
    $pdo = db();
    do {
        $code = strtoupper(substr(md5(uniqid('',true)),0,6));
        $r = $pdo->prepare("SELECT id FROM classes WHERE code=?");
        $r->execute([$code]);
    } while ($r->fetch());

    $pdo->prepare("INSERT INTO classes (teacher_id,name,description,code,color) VALUES(?,?,?,?,?)")
        ->execute([$tid,$name,$desc,$code,$color]);
    return ['id'=>(int)$pdo->lastInsertId(),'code'=>$code];
}

function getTeacherClasses(int $tid): array {
    $s = db()->prepare("SELECT c.*,
        COUNT(DISTINCT cm.student_id) member_count,
        COUNT(DISTINCT q.id) quiz_count
        FROM classes c
        LEFT JOIN class_members cm ON cm.class_id=c.id
        LEFT JOIN quizzes q ON q.class_id=c.id
        WHERE c.teacher_id=? GROUP BY c.id ORDER BY c.created_at DESC");
    $s->execute([$tid]); return $s->fetchAll();
}

function getClass(int $cid, int $tid=0): ?array {
    $sql = "SELECT c.*,u.name teacher_name FROM classes c JOIN users u ON u.id=c.teacher_id WHERE c.id=?";
    $p   = [$cid];
    if ($tid) { $sql .= " AND c.teacher_id=?"; $p[] = $tid; }
    $s = db()->prepare($sql); $s->execute($p); return $s->fetch() ?: null;
}

function joinClass(int $sid, string $code): array {
    $pdo = db();
    $s = $pdo->prepare("SELECT id FROM classes WHERE code=?");
    $s->execute([strtoupper(trim($code))]);
    $c = $s->fetch();
    if (!$c) return ['error'=>'کد کلاس معتبر نیست'];
    try {
        $pdo->prepare("INSERT INTO class_members (class_id,student_id) VALUES(?,?)")->execute([$c['id'],$sid]);
    } catch (PDOException $e) {
        if ($e->getCode()==23000) return ['error'=>'قبلاً در این کلاس عضو هستید'];
        return ['error'=>'خطا در عضویت'];
    }
    return ['success'=>true,'class_id'=>$c['id']];
}

function getStudentClasses(int $sid): array {
    $s = db()->prepare("SELECT c.*,u.name teacher_name,cm.joined_at,
        COUNT(DISTINCT cm2.student_id) member_count
        FROM classes c
        JOIN class_members cm  ON cm.class_id=c.id AND cm.student_id=?
        JOIN users u ON u.id=c.teacher_id
        LEFT JOIN class_members cm2 ON cm2.class_id=c.id
        GROUP BY c.id ORDER BY cm.joined_at DESC");
    $s->execute([$sid]); return $s->fetchAll();
}

function getClassMembers(int $cid): array {
    $s = db()->prepare("SELECT u.id,u.name,u.avatar,u.email,cm.joined_at
        FROM users u JOIN class_members cm ON cm.student_id=u.id
        WHERE cm.class_id=? ORDER BY u.name");
    $s->execute([$cid]); return $s->fetchAll();
}

function removeMember(int $cid, int $sid): void {
    db()->prepare("DELETE FROM class_members WHERE class_id=? AND student_id=?")->execute([$cid,$sid]);
}

// ────────────────────────────────────────────────────────────────
// 📝  کوییزها
// ────────────────────────────────────────────────────────────────
function createQuiz(int $cid, string $title, string $desc='', int $timer=30): int {
    $pdo = db();
    $pdo->prepare("INSERT INTO quizzes (class_id,title,description,timer_per_q) VALUES(?,?,?,?)")
        ->execute([$cid,$title,$desc,$timer]);
    return (int)$pdo->lastInsertId();
}
function updateQuiz(int $qid, string $title, string $desc, int $timer): void {
    db()->prepare("UPDATE quizzes SET title=?,description=?,timer_per_q=? WHERE id=?")
        ->execute([$title,$desc,$timer,$qid]);
}
function deleteQuiz(int $qid): void {
    db()->prepare("DELETE FROM quizzes WHERE id=?")->execute([$qid]);
}
function getClassQuizzes(int $cid): array {
    $s = db()->prepare("SELECT q.*,COUNT(qu.id) question_count
        FROM quizzes q LEFT JOIN questions qu ON qu.quiz_id=q.id
        WHERE q.class_id=? GROUP BY q.id ORDER BY q.created_at DESC");
    $s->execute([$cid]); return $s->fetchAll();
}
function getQuiz(int $qid): ?array {
    $s = db()->prepare("SELECT q.*,c.teacher_id FROM quizzes q JOIN classes c ON c.id=q.class_id WHERE q.id=?");
    $s->execute([$qid]); return $s->fetch() ?: null;
}

// ────────────────────────────────────────────────────────────────
// ❓  سوالات (چندگزینه‌ای / درست-غلط / تشریحی / ترتیبی)
// ────────────────────────────────────────────────────────────────
function addQuestion(int $qzid, string $type, string $text, $opts, string $ans, int $pts=100): int {
    $pdo = db();
    $s = $pdo->prepare("INSERT INTO questions
        (quiz_id,type,question_text,options_json,correct_answer,points,order_num)
        VALUES(?,?,?,?,?,?,(SELECT COALESCE(MAX(order_num),0)+1 FROM questions q2 WHERE q2.quiz_id=?))");
    $s->execute([$qzid,$type,$text,
        is_array($opts)?json_encode($opts,JSON_UNESCAPED_UNICODE):$opts,
        $ans,$pts,$qzid]);
    return (int)$pdo->lastInsertId();
}
function updateQuestion(int $qid, string $type, string $text, $opts, string $ans, int $pts=100): void {
    db()->prepare("UPDATE questions SET type=?,question_text=?,options_json=?,correct_answer=?,points=? WHERE id=?")
        ->execute([$type,$text,
            is_array($opts)?json_encode($opts,JSON_UNESCAPED_UNICODE):$opts,
            $ans,$pts,$qid]);
}
function deleteQuestion(int $qid): void {
    db()->prepare("DELETE FROM questions WHERE id=?")->execute([$qid]);
}
function getQuestions(int $qzid): array {
    $s = db()->prepare("SELECT * FROM questions WHERE quiz_id=? ORDER BY order_num,id");
    $s->execute([$qzid]);
    $qs = $s->fetchAll();
    foreach ($qs as &$q) if ($q['options_json']) $q['options']=json_decode($q['options_json'],true);
    return $qs;
}

// ────────────────────────────────────────────────────────────────
// 🎮  سشن کوییز زنده
// ────────────────────────────────────────────────────────────────
function startSession(int $qzid): array {
    $pdo = db();
    do {
        $pin = str_pad((string)rand(100000,999999),6,'0',STR_PAD_LEFT);
        $r   = $pdo->prepare("SELECT id FROM quiz_sessions WHERE pin=? AND status!='finished'");
        $r->execute([$pin]);
    } while ($r->fetch());

    $pdo->prepare("INSERT INTO quiz_sessions (quiz_id,pin,status) VALUES(?,?,'waiting')")->execute([$qzid,$pin]);
    $sid = (int)$pdo->lastInsertId();
    $pdo->prepare("UPDATE quizzes SET status='active' WHERE id=?")->execute([$qzid]);
    return ['session_id'=>$sid,'pin'=>$pin];
}

function getSessionByPin(string $pin): ?array {
    $s = db()->prepare("SELECT qs.*,q.title,q.timer_per_q,
        COUNT(DISTINCT sp.student_id) player_count
        FROM quiz_sessions qs JOIN quizzes q ON q.id=qs.quiz_id
        LEFT JOIN session_players sp ON sp.session_id=qs.id
        WHERE qs.pin=? GROUP BY qs.id");
    $s->execute([$pin]); return $s->fetch() ?: null;
}

function getSession(int $sid): ?array {
    $s = db()->prepare("SELECT qs.*,q.title,q.timer_per_q,q.class_id,q.id quiz_id2
        FROM quiz_sessions qs JOIN quizzes q ON q.id=qs.quiz_id WHERE qs.id=?");
    $s->execute([$sid]); return $s->fetch() ?: null;
}

function joinSession(int $sid, int $studentId): void {
    try {
        db()->prepare("INSERT INTO session_players (session_id,student_id) VALUES(?,?)")->execute([$sid,$studentId]);
    } catch (PDOException $e) { /* already joined */ }
}

function advanceQuestion(int $sid): array {
    $pdo     = db();
    $session = getSession($sid);
    if (!$session) return ['error'=>'سشن یافت نشد'];
    $questions = getQuestions($session['quiz_id']);
    $nextIdx   = $session['current_question'] + 1;

    if ($nextIdx > count($questions)) {
        $pdo->prepare("UPDATE quiz_sessions SET status='finished' WHERE id=?")->execute([$sid]);
        $pdo->prepare("UPDATE quizzes SET status='finished' WHERE id=?")->execute([$session['quiz_id']]);
        return ['finished'=>true];
    }
    $pdo->prepare("UPDATE quiz_sessions SET current_question=?,status='question',question_started_at=NOW() WHERE id=?")
        ->execute([$nextIdx,$sid]);
    return ['question_index'=>$nextIdx,'total'=>count($questions)];
}

function showResults(int $sid): void {
    db()->prepare("UPDATE quiz_sessions SET status='results' WHERE id=?")->execute([$sid]);
}
function endSession(int $sid): void {
    $s = getSession($sid);
    db()->prepare("UPDATE quiz_sessions SET status='finished' WHERE id=?")->execute([$sid]);
    if ($s) db()->prepare("UPDATE quizzes SET status='finished' WHERE id=?")->execute([$s['quiz_id']]);
}

function getSessionState(int $sid, bool $isTeacher=false): array {
    $session = getSession($sid);
    if (!$session) return ['error'=>'سشن یافت نشد'];

    $state = [
        'session_id'          => $sid,
        'status'              => $session['status'],
        'current_q'           => $session['current_question'],
        'timer_per_q'         => (int)$session['timer_per_q'],
		'server_time'         => time(),
		'question_started_at' => $session['question_started_at'] ? (int)strtotime($session['question_started_at']) : null,
        'player_count'        => getPlayerCount($sid),
        'pin'                 => $session['pin'],
    ];

    $questions = getQuestions($session['quiz_id']);
    $state['total_questions'] = count($questions);

    if ($session['status']==='question' && $session['current_question']>0) {
        $q = $questions[$session['current_question']-1] ?? null;
        if ($q) {
            $state['question'] = [
                'id'      => $q['id'],
                'type'    => $q['type'],
                'text'    => $q['question_text'],
                'options' => $q['options'] ?? null,
                'points'  => $q['points'],
            ];
            if ($isTeacher) $state['question']['answer'] = $q['correct_answer'];
            $state['answer_count'] = getAnswerCount($sid,$q['id']);
        }
    }

    if (in_array($session['status'],['results','finished'])) {
        $state['leaderboard'] = getLeaderboard($sid,15);
        if ($isTeacher && $session['status']==='results' && $session['current_question']>0) {
            $q = $questions[$session['current_question']-1] ?? null;
            if ($q) $state['question_stats'] = getQuestionStats($sid,$q['id']);
        }
    }

    return $state;
}

function getPlayerCount(int $sid): int {
    $s = db()->prepare("SELECT COUNT(*) FROM session_players WHERE session_id=?");
    $s->execute([$sid]); return (int)$s->fetchColumn();
}

function getAnswerCount(int $sid, int $qid): int {
    $s = db()->prepare("SELECT COUNT(*) FROM responses WHERE session_id=? AND question_id=?");
    $s->execute([$sid,$qid]); return (int)$s->fetchColumn();
}

function getSessionPlayers(int $sid): array {
    $s = db()->prepare("SELECT u.name,u.avatar,sp.joined_at
        FROM session_players sp JOIN users u ON u.id=sp.student_id
        WHERE sp.session_id=? ORDER BY sp.joined_at DESC");
    $s->execute([$sid]); return $s->fetchAll();
}

// ────────────────────────────────────────────────────────────────
// 📊  پاسخ‌ها / امتیاز
// ────────────────────────────────────────────────────────────────
function submitAnswer(int $sid, int $uid, int $qid, string $ans): array {
    $pdo = db();
    $ck  = $pdo->prepare("SELECT id FROM responses WHERE session_id=? AND student_id=? AND question_id=?");
    $ck->execute([$sid,$uid,$qid]);
    if ($ck->fetch()) return ['error'=>'قبلاً پاسخ دادید'];

    $sq = $pdo->prepare("SELECT * FROM questions WHERE id=?"); $sq->execute([$qid]);
    $q  = $sq->fetch();
    if (!$q) return ['error'=>'سوال یافت نشد'];

    $session   = getSession($sid);
    $timeTaken = 0;
    if ($session['question_started_at']) $timeTaken = max(0, time()-strtotime($session['question_started_at']));

    $isCorrect = 0;
    switch ($q['type']) {
        case 'multiple':
        case 'truefalse':
            $isCorrect = (trim(strtolower($ans))===trim(strtolower($q['correct_answer']))) ? 1 : 0; break;
        case 'short':
            $userAns    = trim(mb_strtolower($ans, 'UTF-8'));
            $correctAns = trim(mb_strtolower($q['correct_answer'], 'UTF-8'));
            // درست اگر: عین هم، یا جواب صحیح داخل متن دانشجو باشه، یا ۷۰٪ شباهت
            if ($userAns === $correctAns || mb_strpos($userAns, $correctAns, 0, 'UTF-8') !== false) {
                $isCorrect = 1;
            } else {
                similar_text($userAns, $correctAns, $pct);
                $isCorrect = ($pct >= 70) ? 1 : 0;
            }
            break;
        case 'ordering':
            $isCorrect = ($ans===$q['correct_answer']) ? 1 : 0; break;
    }

    $score = 0;
    if ($isCorrect) {
        $timerMax   = max(1,(int)$session['timer_per_q']);
        $speedRatio = max(0.4, 1 - ($timeTaken / ($timerMax * 1.2)));
        $score      = (int)round($q['points'] * $speedRatio);
    }

    $pdo->prepare("INSERT INTO responses (session_id,student_id,question_id,answer,is_correct,score,time_taken)
        VALUES(?,?,?,?,?,?,?)")->execute([$sid,$uid,$qid,$ans,$isCorrect,$score,$timeTaken]);
    $pdo->prepare("UPDATE session_players SET total_score=total_score+? WHERE session_id=? AND student_id=?")
        ->execute([$score,$sid,$uid]);

    return ['success'=>true,'is_correct'=>(bool)$isCorrect,'score'=>$score,'correct_answer'=>$q['correct_answer']];
}

function getLeaderboard(int $sid, int $limit=10): array {
    $s = db()->prepare("SELECT u.name,u.avatar,sp.total_score,
        RANK() OVER (ORDER BY sp.total_score DESC) rnk
        FROM session_players sp JOIN users u ON u.id=sp.student_id
        WHERE sp.session_id=? ORDER BY sp.total_score DESC LIMIT ?");
    $s->execute([$sid,$limit]); return $s->fetchAll();
}

function getStudentPosition(int $sid, int $uid): array {
    $s = db()->prepare("SELECT sp.total_score,
        (SELECT COUNT(*)+1 FROM session_players s2 WHERE s2.session_id=? AND s2.total_score>sp.total_score) pos
        FROM session_players sp WHERE sp.session_id=? AND sp.student_id=?");
    $s->execute([$sid,$sid,$uid]);
    return $s->fetch() ?: ['total_score'=>0,'pos'=>0];
}

function hasAnswered(int $sid, int $uid, int $qid): bool {
    $s = db()->prepare("SELECT id FROM responses WHERE session_id=? AND student_id=? AND question_id=?");
    $s->execute([$sid,$uid,$qid]); return (bool)$s->fetch();
}

function getQuestionStats(int $sid, int $qid): array {
    $s = db()->prepare("SELECT answer,COUNT(*) cnt,SUM(is_correct) correct FROM responses
        WHERE session_id=? AND question_id=? GROUP BY answer ORDER BY cnt DESC");
    $s->execute([$sid,$qid]); return $s->fetchAll();
}

// ────────────────────────────────────────────────────────────────
// 📋  حضور و غیاب
// ────────────────────────────────────────────────────────────────
function markAttendance(int $cid, int $sid, string $date, string $status='present', string $note=''): void {
    db()->prepare("INSERT INTO attendance (class_id,student_id,date,status,note) VALUES(?,?,?,?,?)
        ON DUPLICATE KEY UPDATE status=VALUES(status),note=VALUES(note)")
        ->execute([$cid,$sid,$date,$status,$note]);
}

function getAttendanceForDate(int $cid, string $date): array {
    $s = db()->prepare("SELECT u.id,u.name,u.avatar,COALESCE(a.status,'absent') status,COALESCE(a.note,'') note
        FROM users u JOIN class_members cm ON cm.student_id=u.id AND cm.class_id=?
        LEFT JOIN attendance a ON a.student_id=u.id AND a.class_id=? AND a.date=?
        ORDER BY u.name");
    $s->execute([$cid,$cid,$date]); return $s->fetchAll();
}

function getAttendanceDates(int $cid): array {
    $s = db()->prepare("SELECT DISTINCT date FROM attendance WHERE class_id=? ORDER BY date DESC");
    $s->execute([$cid]); return array_column($s->fetchAll(),'date');
}

function getStudentAttSummary(int $cid, int $sid): array {
    $s = db()->prepare("SELECT
        COUNT(CASE WHEN status='present' THEN 1 END) present,
        COUNT(CASE WHEN status='absent'  THEN 1 END) absent,
        COUNT(CASE WHEN status='late'    THEN 1 END) late,
        COUNT(*) total
        FROM attendance WHERE class_id=? AND student_id=?");
    $s->execute([$cid,$sid]); return $s->fetch() ?: ['present'=>0,'absent'=>0,'late'=>0,'total'=>0];
}

function getClassAttSummary(int $cid): array {
    $s = db()->prepare("SELECT u.name,u.avatar,
        COUNT(CASE WHEN a.status='present' THEN 1 END) present,
        COUNT(CASE WHEN a.status='absent'  THEN 1 END) absent,
        COUNT(CASE WHEN a.status='late'    THEN 1 END) late
        FROM users u JOIN class_members cm ON cm.student_id=u.id AND cm.class_id=?
        LEFT JOIN attendance a ON a.student_id=u.id AND a.class_id=?
        GROUP BY u.id ORDER BY u.name");
    $s->execute([$cid,$cid]); return $s->fetchAll();
}