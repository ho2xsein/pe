<?php
// ================================================================
// functions.php — توابع اصلی | QuizLand v1.0  [آپدیت شده]
// ================================================================
// ⚠️  این فایل کامل است — جایگزین functions.php قدیمی کن
// ================================================================
require_once __DIR__ . '/config.php';

// ════════════════════════════════════════════════════════════════
// 🔐  امنیت و کمک‌کارها
// ════════════════════════════════════════════════════════════════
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

// ════════════════════════════════════════════════════════════════
// 👤  احراز هویت
// ════════════════════════════════════════════════════════════════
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
    $stmt->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$role,$av]);
    return ['success'=>true,'id'=>(int)$pdo->lastInsertId()];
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

// ════════════════════════════════════════════════════════════════
// 🏫  کلاس‌ها
// ════════════════════════════════════════════════════════════════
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

// ════════════════════════════════════════════════════════════════
// 📝  کوییزها
// ════════════════════════════════════════════════════════════════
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

// ════════════════════════════════════════════════════════════════
// ❓  سوالات
// ════════════════════════════════════════════════════════════════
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

// ════════════════════════════════════════════════════════════════
// 🎮  سشن کوییز زنده
// ════════════════════════════════════════════════════════════════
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
    } catch (PDOException $e) {}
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
            $userAns    = trim(mb_strtolower($ans,'UTF-8'));
            $correctAns = trim(mb_strtolower($q['correct_answer'],'UTF-8'));
            if ($userAns===$correctAns || mb_strpos($userAns,$correctAns,0,'UTF-8')!==false) { $isCorrect=1; }
            else { similar_text($userAns,$correctAns,$pct); $isCorrect=($pct>=70)?1:0; }
            break;
        case 'ordering':
            $isCorrect = ($ans===$q['correct_answer']) ? 1 : 0; break;
    }
    $score = 0;
    if ($isCorrect) {
        $timerMax   = max(1,(int)$session['timer_per_q']);
        $speedRatio = max(0.4, 1-($timeTaken/($timerMax*1.2)));
        $score      = (int)round($q['points']*$speedRatio);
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

// ════════════════════════════════════════════════════════════════
// 📋  حضور و غیاب
// ════════════════════════════════════════════════════════════════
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

// ════════════════════════════════════════════════════════════════
// 🗳️  رای‌گیری
// ════════════════════════════════════════════════════════════════
function createPoll(int $cid, int $tid, string $question, array $options, bool $anon=true): int {
    $pdo = db();
    $pdo->prepare("INSERT INTO polls (class_id,teacher_id,question,options_json,is_anonymous)
        VALUES(?,?,?,?,?)")
        ->execute([$cid,$tid,$question,json_encode($options,JSON_UNESCAPED_UNICODE),(int)$anon]);
    return (int)$pdo->lastInsertId();
}

function getClassPolls(int $cid): array {
    $s = db()->prepare("SELECT p.*,
        COUNT(DISTINCT pv.student_id) vote_count
        FROM polls p
        LEFT JOIN poll_votes pv ON pv.poll_id=p.id
        WHERE p.class_id=?
        GROUP BY p.id
        ORDER BY p.created_at DESC");
    $s->execute([$cid]);
    $rows = $s->fetchAll();
    foreach ($rows as &$r) $r['options'] = json_decode($r['options_json'],true);
    return $rows;
}

function getPoll(int $pid): ?array {
    $s = db()->prepare("SELECT * FROM polls WHERE id=?");
    $s->execute([$pid]);
    $r = $s->fetch();
    if (!$r) return null;
    $r['options'] = json_decode($r['options_json'],true);
    return $r;
}

function castVote(int $pid, int $uid, int $optIdx): array {
    $pdo = db();
    // بررسی وجود poll و فعال بودن
    $poll = getPoll($pid);
    if (!$poll) return ['error'=>'رای‌گیری یافت نشد'];
    if ($poll['status'] !== 'active') return ['error'=>'این رای‌گیری بسته شده'];
    if ($optIdx < 0 || $optIdx >= count($poll['options'])) return ['error'=>'گزینه نامعتبر'];
    try {
        $pdo->prepare("INSERT INTO poll_votes (poll_id,student_id,option_idx) VALUES(?,?,?)")
            ->execute([$pid,$uid,$optIdx]);
    } catch (PDOException $e) {
        if ($e->getCode()==23000) return ['error'=>'قبلاً رای دادید'];
        return ['error'=>'خطا در ثبت رای'];
    }
    return ['success'=>true];
}

function getPollResults(int $pid): array {
    $poll = getPoll($pid);
    if (!$poll) return [];
    // تعداد رای هر گزینه
    $s = db()->prepare("SELECT option_idx, COUNT(*) cnt FROM poll_votes WHERE poll_id=? GROUP BY option_idx");
    $s->execute([$pid]);
    $counts = [];
    foreach ($s->fetchAll() as $row) $counts[(int)$row['option_idx']] = (int)$row['cnt'];
    $total = array_sum($counts);
    $results = [];
    foreach ($poll['options'] as $i => $opt) {
        $cnt = $counts[$i] ?? 0;
        $results[] = [
            'option'  => $opt,
            'count'   => $cnt,
            'percent' => $total > 0 ? round($cnt/$total*100) : 0,
        ];
    }
    return ['question'=>$poll['question'],'total'=>$total,'results'=>$results,'status'=>$poll['status']];
}

function hasVoted(int $pid, int $uid): bool {
    $s = db()->prepare("SELECT id FROM poll_votes WHERE poll_id=? AND student_id=?");
    $s->execute([$pid,$uid]); return (bool)$s->fetch();
}

function getMyVote(int $pid, int $uid): ?int {
    $s = db()->prepare("SELECT option_idx FROM poll_votes WHERE poll_id=? AND student_id=?");
    $s->execute([$pid,$uid]);
    $r = $s->fetch();
    return $r ? (int)$r['option_idx'] : null;
}

function closePoll(int $pid): void {
    db()->prepare("UPDATE polls SET status='closed' WHERE id=?")->execute([$pid]);
}

function deletePoll(int $pid): void {
    db()->prepare("DELETE FROM polls WHERE id=?")->execute([$pid]);
}

// ════════════════════════════════════════════════════════════════
// 👥  گروه‌بندی و چت
// ════════════════════════════════════════════════════════════════
function createGroup(int $cid, string $name, string $color='#6C63FF'): int {
    $pdo = db();
    $pdo->prepare("INSERT INTO class_groups (class_id,name,color) VALUES(?,?,?)")
        ->execute([$cid,$name,$color]);
    return (int)$pdo->lastInsertId();
}

function getClassGroups(int $cid): array {
    $s = db()->prepare("SELECT g.*,
        COUNT(DISTINCT gm.student_id) member_count
        FROM class_groups g
        LEFT JOIN group_members gm ON gm.group_id=g.id
        WHERE g.class_id=?
        GROUP BY g.id
        ORDER BY g.created_at ASC");
    $s->execute([$cid]); return $s->fetchAll();
}

function getGroup(int $gid): ?array {
    $s = db()->prepare("SELECT g.*,c.teacher_id FROM class_groups g JOIN classes c ON c.id=g.class_id WHERE g.id=?");
    $s->execute([$gid]); return $s->fetch() ?: null;
}

function getGroupMembers(int $gid): array {
    $s = db()->prepare("SELECT u.id,u.name,u.avatar
        FROM users u JOIN group_members gm ON gm.student_id=u.id
        WHERE gm.group_id=? ORDER BY u.name");
    $s->execute([$gid]); return $s->fetchAll();
}

function addToGroup(int $gid, int $sid): void {
    try {
        db()->prepare("INSERT INTO group_members (group_id,student_id) VALUES(?,?)")->execute([$gid,$sid]);
    } catch (PDOException $e) {}
}

function removeFromGroup(int $gid, int $sid): void {
    db()->prepare("DELETE FROM group_members WHERE group_id=? AND student_id=?")->execute([$gid,$sid]);
}

function deleteGroup(int $gid): void {
    db()->prepare("DELETE FROM class_groups WHERE id=?")->execute([$gid]);
}

/** گروه‌های یک دانشجو در یک کلاس */
function getStudentGroups(int $cid, int $sid): array {
    $s = db()->prepare("SELECT g.* FROM class_groups g
        JOIN group_members gm ON gm.group_id=g.id
        WHERE g.class_id=? AND gm.student_id=?");
    $s->execute([$cid,$sid]); return $s->fetchAll();
}

/** ارسال پیام (student یا teacher) */
function sendMessage(int $gid, int $senderId, string $content, bool $isTeacher=false): int {
    $pdo = db();
    $pdo->prepare("INSERT INTO group_messages (group_id,sender_id,content,is_teacher) VALUES(?,?,?,?)")
        ->execute([$gid,$senderId,trim($content),(int)$isTeacher]);
    return (int)$pdo->lastInsertId();
}

/** دریافت پیام‌های جدیدتر از lastId */
function getMessages(int $gid, int $lastId=0, int $limit=50): array {
    $s = db()->prepare("SELECT m.*,u.name sender_name,u.avatar sender_avatar
        FROM group_messages m JOIN users u ON u.id=m.sender_id
        WHERE m.group_id=? AND m.id>?
        ORDER BY m.id ASC LIMIT ?");
    $s->execute([$gid,$lastId,$limit]); return $s->fetchAll();
}

/** آخرین id پیام یک گروه (برای polling) */
function getLastMessageId(int $gid): int {
    $s = db()->prepare("SELECT MAX(id) FROM group_messages WHERE group_id=?");
    $s->execute([$gid]); return (int)$s->fetchColumn();
}

// ════════════════════════════════════════════════════════════════
// ☁️  ابر کلمات
// ════════════════════════════════════════════════════════════════
function createWordcloud(int $cid, int $tid, string $prompt): int {
    $pdo = db();
    $pdo->prepare("INSERT INTO wordclouds (class_id,teacher_id,prompt) VALUES(?,?,?)")
        ->execute([$cid,$tid,$prompt]);
    return (int)$pdo->lastInsertId();
}

function getClassWordclouds(int $cid): array {
    $s = db()->prepare("SELECT wc.*,COUNT(w.id) word_count
        FROM wordclouds wc
        LEFT JOIN wordcloud_words w ON w.wordcloud_id=wc.id
        WHERE wc.class_id=?
        GROUP BY wc.id
        ORDER BY wc.created_at DESC");
    $s->execute([$cid]); return $s->fetchAll();
}

function getWordcloud(int $wcid): ?array {
    $s = db()->prepare("SELECT * FROM wordclouds WHERE id=?");
    $s->execute([$wcid]); return $s->fetch() ?: null;
}

function submitWord(int $wcid, int $uid, string $word): array {
    $pdo = db();
    $wc = getWordcloud($wcid);
    if (!$wc) return ['error'=>'ابر کلمات یافت نشد'];
    if ($wc['status'] !== 'active') return ['error'=>'این ابر کلمات بسته شده'];

    $word = trim(mb_substr($word,0,50,'UTF-8'));
    if (!$word) return ['error'=>'کلمه خالی است'];

    // حداکثر ۳ کلمه از یک دانشجو
    $s = db()->prepare("SELECT COUNT(*) FROM wordcloud_words WHERE wordcloud_id=? AND student_id=?");
    $s->execute([$wcid,$uid]);
    if ((int)$s->fetchColumn() >= 3) return ['error'=>'حداکثر ۳ کلمه می‌توانید ارسال کنید'];

    $pdo->prepare("INSERT INTO wordcloud_words (wordcloud_id,student_id,word) VALUES(?,?,?)")
        ->execute([$wcid,$uid,$word]);
    return ['success'=>true];
}

function getWordcloudData(int $wcid): array {
    $s = db()->prepare("SELECT word, COUNT(*) weight
        FROM wordcloud_words
        WHERE wordcloud_id=?
        GROUP BY word
        ORDER BY weight DESC
        LIMIT 100");
    $s->execute([$wcid]);
    return $s->fetchAll();
}

function getMyWords(int $wcid, int $uid): array {
    $s = db()->prepare("SELECT word FROM wordcloud_words WHERE wordcloud_id=? AND student_id=?");
    $s->execute([$wcid,$uid]);
    return array_column($s->fetchAll(),'word');
}

function closeWordcloud(int $wcid): void {
    db()->prepare("UPDATE wordclouds SET status='closed' WHERE id=?")->execute([$wcid]);
}

function deleteWordcloud(int $wcid): void {
    db()->prepare("DELETE FROM wordclouds WHERE id=?")->execute([$wcid]);
}
function setQuizGroupAccess(int $quizId, array $groupIds): void {
    $pdo = db();
    $pdo->prepare("DELETE FROM quiz_group_access WHERE quiz_id=?")->execute([$quizId]);
    foreach ($groupIds as $gid) {
        try {
            $pdo->prepare("INSERT INTO quiz_group_access (quiz_id,group_id) VALUES(?,?)")
                ->execute([$quizId, (int)$gid]);
        } catch (PDOException $e) {}
    }
}

/** گروه‌های مجاز یک کوییز (خالی = بدون محدودیت) */
function getQuizGroupAccess(int $quizId): array {
    $s = db()->prepare("SELECT group_id FROM quiz_group_access WHERE quiz_id=?");
    $s->execute([$quizId]);
    return array_column($s->fetchAll(), 'group_id');
}

/** آیا دانشجو مجاز به شرکت در این سشن است؟ */
function canStudentJoinSession(int $sessionId, int $studentId): bool {
    $session = getSession($sessionId);
    if (!$session) return false;

    $allowedGroups = getQuizGroupAccess((int)$session['quiz_id']);

    // اگر هیچ گروهی تعریف نشده → همه مجازند
    if (empty($allowedGroups)) return true;

    // بررسی اینکه دانشجو در یکی از گروه‌های مجاز باشد
    $pdo = db();
    $in  = implode(',', array_fill(0, count($allowedGroups), '?'));
    $s   = $pdo->prepare(
        "SELECT id FROM group_members WHERE student_id=? AND group_id IN ($in)"
    );
    $s->execute(array_merge([$studentId], $allowedGroups));
    return (bool)$s->fetch();
}