<?php
// ================================================================
// index.php — روتر اصلی و رابط کاربری | QuizLand v1.0
// ================================================================
require_once __DIR__ . '/functions.php';

$page = $_GET['page'] ?? '';

// ──────────────────────────────────────────────────────────────
// 🔐  پردازش احراز هویت (باید قبل از currentUser باشد)
// ──────────────────────────────────────────────────────────────
if ($page === 'do_login') {
    header('Content-Type: application/json; charset=utf-8');
    $r = login(trim($_POST['email']??''), $_POST['password']??'');
    if (isset($r['error'])) { echo json_encode(['success'=>false,'message'=>$r['error']]); exit; }
    $redir = $r['role']==='teacher' ? 'index.php?page=dashboard' : 'index.php?page=my-classes';
    echo json_encode(['success'=>true,'redirect'=>$redir]); exit;
}
if ($page === 'do_register') {
    header('Content-Type: application/json; charset=utf-8');
    $r = register(trim($_POST['name']??''), trim($_POST['email']??''), $_POST['password']??'', $_POST['role']??'student');
    if (isset($r['error'])) { echo json_encode(['success'=>false,'message'=>$r['error']]); exit; }
    login(trim($_POST['email']??''), $_POST['password']??'');
    $redir = ($_POST['role']??'')==='teacher' ? 'index.php?page=dashboard' : 'index.php?page=my-classes';
    echo json_encode(['success'=>true,'redirect'=>$redir]); exit;
}

$user = currentUser();

// ──────────────────────────────────────────────────────────────
// 🔌  پردازش AJAX  (همه درخواست‌های JSON)
// ──────────────────────────────────────────────────────────────
if ($page === 'ajax') {
    $u   = requireAuth();
    $act = $_POST['action'] ?? $_GET['action'] ?? '';
    switch ($act) {
        // AUTH
        case 'logout': logout(); break;

        // CLASSES
        case 'create_class':
            $u = requireRole('teacher');
            $c = createClass($u['id'], trim($_POST['name']??''), trim($_POST['desc']??''), $_POST['color']??'#6C63FF');
            json_out(!isset($c['error']), $c['error']??'کلاس ساخته شد', $c);
        case 'join_class':
            $u = requireRole('student');
            $r = joinClass($u['id'], trim($_POST['code']??''));
            json_out(!isset($r['error']), $r['error']??'به کلاس پیوستید', $r);
        case 'remove_member':
            requireRole('teacher');
            removeMember((int)$_POST['class_id'], (int)$_POST['student_id']);
            json_out(true, 'دانشجو حذف شد');

        // QUIZZES
        case 'create_quiz':
            $u = requireRole('teacher');
            $id = createQuiz((int)$_POST['class_id'],trim($_POST['title']??''),trim($_POST['desc']??''),(int)($_POST['timer']??30));
            json_out(true,'کوییز ساخته شد',['quiz_id'=>$id]);
        case 'update_quiz':
            requireRole('teacher');
            updateQuiz((int)$_POST['quiz_id'],trim($_POST['title']??''),trim($_POST['desc']??''),(int)($_POST['timer']??30));
            json_out(true,'کوییز ذخیره شد');
        case 'delete_quiz':
            requireRole('teacher');
            deleteQuiz((int)$_POST['quiz_id']);
            json_out(true,'کوییز حذف شد');

        // QUESTIONS
        case 'save_question':
            requireRole('teacher');
            $type   = $_POST['type']   ?? 'multiple';
            $text   = trim($_POST['text']  ?? '');
            $answer = trim($_POST['answer']?? '');
            $pts    = (int)($_POST['points']??100);
            $opts   = json_decode($_POST['options_json']??'[]',true) ?: [];
            if (!$text || !$answer) json_out(false,'متن سوال و پاسخ الزامی است');
            $qid = (int)($_POST['question_id']??0);
            if ($qid) { updateQuestion($qid,$type,$text,$opts,$answer,$pts); $new=$qid; }
            else       { $new=addQuestion((int)$_POST['quiz_id'],$type,$text,$opts,$answer,$pts); }
            json_out(true,'سوال ذخیره شد',['question_id'=>$new]);
        case 'delete_question':
            requireRole('teacher');
            deleteQuestion((int)$_POST['question_id']);
            json_out(true,'سوال حذف شد');

        // SESSIONS
        case 'start_session':
            requireRole('teacher');
            $r = startSession((int)$_POST['quiz_id']);
            json_out(true,'سشن شروع شد',$r);
        
case 'join_session':
    requireRole('student');
    $s = getSessionByPin(trim($_POST['pin'] ?? ''));
    if (!$s || $s['status'] === 'finished') {
        json_out(false, 'پین معتبر نیست یا کوییز تمام شده');
    }
    // بررسی دسترسی گروهی
    if (!canStudentJoinSession($s['id'], $u['id'])) {
        json_out(false, '⛔ این آزمون فقط برای گروه‌های خاصی است و شما دسترسی ندارید');
    }
    joinSession($s['id'], $u['id']);
    json_out(true, 'پیوستید', ['session_id' => $s['id'], 'title' => $s['title']]);
	
case 'set_quiz_group_access':
    requireRole('teacher');
    $quizId   = (int)$_POST['quiz_id'];
    $groupIds = json_decode($_POST['group_ids'] ?? '[]', true) ?: [];
    // بررسی مالکیت
    $quiz = getQuiz($quizId);
    if (!$quiz || $quiz['teacher_id'] !== $u['id']) json_out(false, 'دسترسی غیرمجاز');
    setQuizGroupAccess($quizId, $groupIds);
    json_out(true, count($groupIds) ? count($groupIds) . ' گروه تنظیم شد' : 'محدودیت گروهی برداشته شد');

case 'get_quiz_group_access':
    requireRole('teacher');
    $quizId = (int)($_GET['quiz_id'] ?? 0);
    $groups = getQuizGroupAccess($quizId);
    json_out(true, '', ['group_ids' => $groups]);
        case 'advance_question':
            requireRole('teacher');
            $r = advanceQuestion((int)$_POST['session_id']);
            json_out(!isset($r['error']),$r['error']??'سوال بعدی',$r);
        case 'show_results':
            requireRole('teacher');
            showResults((int)$_POST['session_id']);
            json_out(true,'نتایج نمایش داده شد');
        case 'end_session':
            requireRole('teacher');
            endSession((int)$_POST['session_id']);
            json_out(true,'کوییز پایان یافت');

        // POLLING
        case 'get_state':
            $sid   = (int)($_GET['session_id'] ?? $_POST['session_id'] ?? 0);
            $isT   = $u['role']==='teacher';
            $state = getSessionState($sid,$isT);
            if ($isT && isset($state['question'])) {
                $state['question']['answer'] = $state['question']['answer'] ?? '';
            }
            if (!$isT && $u['id'] && isset($state['question'])) {
                $state['already_answered'] = hasAnswered($sid,$u['id'],(int)$state['question']['id']);
                $state['my_position']      = getStudentPosition($sid,$u['id']);
            }
            json_out(!isset($state['error']),$state['error']??'',$state);
        case 'get_players':
            $players = getSessionPlayers((int)($_GET['session_id']??0));
            json_out(true,'',$players ? ['players'=>$players] : ['players'=>[]]);

        // ANSWERS
        case 'submit_answer':
            requireRole('student');
            $r = submitAnswer((int)$_POST['session_id'],$u['id'],(int)$_POST['question_id'],$_POST['answer']??'');
            json_out(!isset($r['error']),$r['error']??'',$r);
		case 'create_poll':
            $u = requireRole('teacher');
            $opts = json_decode($_POST['options_json']??'[]',true) ?: [];
            if (count($opts) < 2) json_out(false,'حداقل ۲ گزینه لازم است');
            if (!trim($_POST['question']??'')) json_out(false,'سوال الزامی است');
            $id = createPoll(
                (int)$_POST['class_id'],
                $u['id'],
                trim($_POST['question']),
                $opts,
                (bool)($_POST['is_anonymous']??1)
            );
            json_out(true,'رای‌گیری ساخته شد',['poll_id'=>$id]);

        case 'vote':
            $u = requireRole('student');
            $r = castVote((int)$_POST['poll_id'],$u['id'],(int)$_POST['option_idx']);
            json_out(!isset($r['error']),$r['error']??'رای ثبت شد',$r);

        case 'get_poll_results':
            requireAuth();
            $pid  = (int)($_GET['poll_id']??$_POST['poll_id']??0);
            $data = getPollResults($pid);
            if (!$data) json_out(false,'رای‌گیری یافت نشد');
            $myVote = null;
            if (currentUser()['role']==='student')
                $myVote = getMyVote($pid, currentUser()['id']);
            json_out(true,'',$data + ['my_vote'=>$myVote]);

        case 'close_poll':
            requireRole('teacher');
            closePoll((int)$_POST['poll_id']);
            json_out(true,'رای‌گیری بسته شد');

        case 'delete_poll':
            requireRole('teacher');
            deletePoll((int)$_POST['poll_id']);
            json_out(true,'رای‌گیری حذف شد');

/*
// ─── گروه‌بندی ─────────────────────────────────────────────── */
        case 'create_group':
            requireRole('teacher');
            $gid = createGroup((int)$_POST['class_id'], trim($_POST['name']??''), $_POST['color']??'#6C63FF');
            json_out(true,'گروه ساخته شد',['group_id'=>$gid]);

        case 'delete_group':
            requireRole('teacher');
            deleteGroup((int)$_POST['group_id']);
            json_out(true,'گروه حذف شد');

        case 'assign_group':
            requireRole('teacher');
            $gid  = (int)$_POST['group_id'];
            $sids = json_decode($_POST['student_ids']??'[]',true) ?: [];
            // پاک‌کردن اعضای قبلی این گروه
            db()->prepare("DELETE FROM group_members WHERE group_id=?")->execute([$gid]);
            foreach ($sids as $sid) addToGroup($gid,(int)$sid);
            json_out(true,'اعضا تخصیص داده شدند');

        case 'auto_group':
            // گروه‌بندی خودکار تصادفی
            $u = requireRole('teacher');
            $cid   = (int)$_POST['class_id'];
            $size  = max(2,(int)($_POST['group_size']??3));
            $members = getClassMembers($cid);
            if (!$members) json_out(false,'عضوی در کلاس نیست');
            // حذف همه گروه‌های قبلی
            $pdo = db();
            $pdo->prepare("DELETE FROM class_groups WHERE class_id=?")->execute([$cid]);
            // shuffle و ساخت گروه
            shuffle($members);
            $chunks = array_chunk($members,$size);
            $colors = ['#6C63FF','#FF6584','#43C6AC','#F7971E','#2196F3','#E91E63'];
            foreach ($chunks as $i=>$chunk) {
                $gid = createGroup($cid,'گروه '.($i+1),$colors[$i%count($colors)]);
                foreach ($chunk as $m) addToGroup($gid,(int)$m['id']);
            }
            json_out(true,count($chunks).' گروه ساخته شد',['count'=>count($chunks)]);

/*
// ─── چت گروهی ──────────────────────────────────────────────── */
        case 'send_message':
            $u = requireAuth();
            $gid     = (int)$_POST['group_id'];
            $content = trim($_POST['content']??'');
            if (!$content) json_out(false,'پیام خالی است');
            if (mb_strlen($content)>1000) json_out(false,'پیام خیلی طولانی است');

            $group = getGroup($gid);
            if (!$group) json_out(false,'گروه یافت نشد');

            $isTeacher = $u['role']==='teacher';
            // دانشجو فقط اگر عضو گروه باشد
            if (!$isTeacher) {
                $s = db()->prepare("SELECT id FROM group_members WHERE group_id=? AND student_id=?");
                $s->execute([$gid,$u['id']]);
                if (!$s->fetch()) json_out(false,'شما عضو این گروه نیستید');
            }
            $mid = sendMessage($gid,$u['id'],$content,$isTeacher);
            json_out(true,'',[
                'message_id' => $mid,
                'sender'     => $u['name'],
                'avatar'     => $u['avatar'],
                'is_teacher' => $isTeacher,
                'content'    => $content,
                'created_at' => date('H:i'),
            ]);

        case 'get_messages':
            requireAuth();
            $gid    = (int)($_GET['group_id']??0);
            $lastId = (int)($_GET['last_id']??0);
            $msgs   = getMessages($gid,$lastId);
            json_out(true,'',[
                'messages'       => $msgs,
                'last_id'        => $msgs ? (int)end($msgs)['id'] : $lastId,
            ]);

/*
// ─── ابر کلمات ─────────────────────────────────────────────── */
        case 'create_wordcloud':
            $u = requireRole('teacher');
            $prompt = trim($_POST['prompt']??'');
            if (!$prompt) json_out(false,'سوال ابر کلمات الزامی است');
            $id = createWordcloud((int)$_POST['class_id'],$u['id'],$prompt);
            json_out(true,'ابر کلمات ساخته شد',['wc_id'=>$id]);

        case 'submit_word':
            $u = requireRole('student');
            $r = submitWord((int)$_POST['wc_id'],$u['id'],trim($_POST['word']??''));
            json_out(!isset($r['error']),$r['error']??'کلمه ارسال شد',$r);

       case 'get_wordcloud':
            requireAuth();
            $wcid = (int)($_GET['wc_id'] ?? $_POST['wc_id'] ?? 0);

            if (!$wcid) json_out(false, 'wc_id ارسال نشده');

            $wc = getWordcloud($wcid);

            // ⚠️  اگر wc وجود نداشته باشه خطا بده — نه response خالی
            if (!$wc) json_out(false, "ابر کلمات با id=$wcid یافت نشد");

            $words   = getWordcloudData($wcid);
            $myWords = [];

            $cu = currentUser();
            if ($cu && $cu['role'] === 'student') {
                $myWords = getMyWords($wcid, $cu['id']);
            }

            json_out(true, '', [
                'words'    => $words,
                'status'   => $wc['status'],
                'prompt'   => $wc['prompt'],
                'my_words' => $myWords,
            ]);

        case 'close_wordcloud':
            requireRole('teacher');
            closeWordcloud((int)$_POST['wc_id']);
            json_out(true,'ابر کلمات بسته شد');

        case 'delete_wordcloud':
            requireRole('teacher');
            deleteWordcloud((int)$_POST['wc_id']);
            json_out(true,'حذف شد');
        // ATTENDANCE
        case 'save_attendance':
            requireRole('teacher');
            $cid  = (int)$_POST['class_id'];
            $date = $_POST['date'] ?? date('Y-m-d');
            $rows = json_decode($_POST['rows']??'[]',true) ?: [];
            foreach ($rows as $row) markAttendance($cid,(int)$row['student_id'],$date,$row['status']??'present',$row['note']??'');
            json_out(true,'حضور و غیاب ذخیره شد');

        default: json_out(false,'عمل ناشناخته');
    }
}

// ──────────────────────────────────────────────────────────────
// 🔄  ریدایرکت‌های منطقی
// ──────────────────────────────────────────────────────────────
if ($user && in_array($page,['login','register',''])) {
    redirect($user['role']==='teacher' ? 'index.php?page=dashboard' : 'index.php?page=my-classes');
}
if (!$user && !in_array($page,['login','register'])) {
    redirect('index.php?page=login');
}

// ──────────────────────────────────────────────────────────────
// 🖼️  توابع layout
// ──────────────────────────────────────────────────────────────
function htmlHead(string $title='', bool $wide=false): void { ?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title ? $title.' — '.APP_NAME : APP_NAME) ?></title>
<link rel="stylesheet" href="style.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
</head>
<body class="<?= $wide?'wide':'' ?>">
<div id="toast-container"></div>
<?php }

function htmlFoot(): void { ?>
<script>const POLL_MS=<?= POLL_MS ?>,CSRF='<?= csrf() ?>';</script>
<script src="wordcloud.js"></script>
<script src="scripts.js"></script>
</body></html>
<?php }

function navBar(array $user): void {
    $isT = $user['role']==='teacher'; ?>
<nav class="navbar">
  <div class="nav-brand">
    <span class="brand-icon">🎮</span>
    <span><?= APP_NAME ?></span>
  </div>
  <div class="nav-links">
    <?php if ($isT): ?>
      <a href="index.php?page=dashboard" class="nav-link <?= ($_GET['page']??'')==='dashboard'?'active':'' ?>">📊 داشبورد</a>
      <a href="index.php?page=classes"   class="nav-link <?= ($_GET['page']??'')==='classes'  ?'active':'' ?>">🏫 کلاس‌ها</a>
    <?php else: ?>
      <a href="index.php?page=my-classes" class="nav-link <?= ($_GET['page']??'')==='my-classes'?'active':'' ?>">📚 کلاس‌هایم</a>
      <a href="index.php?page=join"       class="nav-link <?= ($_GET['page']??'')==='join'    ?'active':'' ?>">➕ پیوستن</a>
    <?php endif; ?>
  </div>
  <div class="nav-user">
    <span class="user-av"><?= e($user['avatar']) ?></span>
    <span class="user-nm"><?= e($user['name']) ?></span>
    <button class="btn btn-sm btn-ghost" onclick="QL.logout()">خروج</button>
  </div>
</nav>
<?php }

// ──────────────────────────────────────────────────────────────
// 📄  صفحه: لاگین
// ──────────────────────────────────────────────────────────────
if ($page==='login') {
    htmlHead('ورود');
?>
<div class="auth-wrap">
  <div class="auth-card">
    <div class="auth-logo">🎮</div>
    <h1><?= APP_NAME ?></h1>
    <p class="auth-sub">یادگیری تعاملی و سرگرم‌کننده</p>
    <form id="loginForm" class="auth-form">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <div class="field"><label>ایمیل</label><input type="email" name="email" required placeholder="email@example.com"></div>
      <div class="field"><label>رمز عبور</label><input type="password" name="password" required placeholder="••••••"></div>
      <button class="btn btn-primary btn-block btn-lg" type="submit">ورود <span class="btn-arrow">←</span></button>
    </form>
    <p class="auth-switch">حساب ندارید؟ <a href="index.php?page=register">ثبت‌نام کنید</a></p>
  </div>
  <div class="auth-bg-shapes">
    <div class="shape s1"></div><div class="shape s2"></div><div class="shape s3"></div>
  </div>
</div>
<script>
document.getElementById('loginForm').addEventListener('submit',async e=>{
  e.preventDefault();
  const fd=new FormData(e.target);
  fd.append('action','do_login');
  const r=await fetch('index.php?page=do_login',{method:'POST',body:fd});
  const d=await r.json();
  if(d.success) location.href=d.redirect;
  else showToast(d.message,'error');
});
function showToast(msg,t='info'){
  const el=document.createElement('div');
  el.className='toast toast-'+t;el.textContent=msg;
  document.getElementById('toast-container').appendChild(el);
  setTimeout(()=>el.remove(),3500);
}
</script>
<?php htmlFoot(); exit; }
// ────────────────────────────────────────────────────────────────
// بخش ۲: صفحه رای‌گیری (استاد)  — page=polls&class_id=X
// ────────────────────────────────────────────────────────────────

if ($page === 'polls') {
    $u   = requireRole('teacher');
    $cid = (int)($_GET['class_id'] ?? 0);
    $cls = getClass($cid, $u['id']);
    if (!$cls) redirect('index.php?page=classes');
    $polls = getClassPolls($cid);
    htmlHead('رای‌گیری — ' . $cls['name']); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <div>
      <a href="index.php?page=class&id=<?= $cid ?>" class="back-link">← <?= e($cls['name']) ?></a>
      <h2>🗳️ رای‌گیری‌ها</h2>
    </div>
    <div class="btn-group">
      <!-- دکمه رفرش -->
      <button class="btn btn-outline" onclick="QL.refreshPolls(POLL_IDS)">🔄 رفرش</button>
      <button class="btn btn-primary" onclick="QL.modal('create-poll-modal')">➕ رای‌گیری جدید</button>
    </div>
  </div>

  <?php if (!$polls): ?>
  <div class="empty-state">هنوز رای‌گیری‌ای نساختید.</div>
  <?php endif; ?>

  <div class="poll-list">
  <?php foreach ($polls as $p): ?>
    <div class="poll-card" id="poll-card-<?= $p['id'] ?>">
      <div class="poll-head">
        <span class="poll-status <?= $p['status'] === 'active' ? 'status-active' : 'status-finished' ?>">
          <?= $p['status'] === 'active' ? '🟢 فعال' : '🔴 بسته' ?>
        </span>
        <?php if ($p['is_anonymous']): ?>
          <span class="poll-anon">🎭 ناشناس</span>
        <?php endif; ?>
        <div class="poll-acts">
          <?php if ($p['status'] === 'active'): ?>
          <button class="btn btn-xs btn-outline" onclick="QL.closePoll(<?= $p['id'] ?>)">بستن</button>
          <?php endif; ?>
          <button class="btn btn-xs btn-danger" onclick="QL.deletePoll(<?= $p['id'] ?>, this)">🗑</button>
        </div>
      </div>

      <h4 class="poll-q"><?= e($p['question']) ?></h4>

      <!-- ⚠️  id="pr-{pollId}" — لود اولیه توسط JS -->
      <div class="poll-results" id="pr-<?= $p['id'] ?>">
        <div class="pr-loading">⏳ در حال بارگذاری...</div>
      </div>

      <div class="poll-footer">
        <span>👥 <span id="poll-total-<?= $p['id'] ?>"><?= $p['vote_count'] ?></span> رای</span>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</div>

<!-- Modal: رای‌گیری جدید -->
<div class="modal" id="create-poll-modal">
  <div class="modal-box">
    <div class="modal-head">
      <h3>🗳️ رای‌گیری جدید</h3>
      <button onclick="QL.closeModal()" class="modal-close">✕</button>
    </div>
    <input type="hidden" id="pm-class-id" value="<?= $cid ?>">
    <div class="field">
      <label>سوال *</label>
      <input id="pm-question" placeholder="سوال خود را بنویسید...">
    </div>
    <div class="field">
      <label>گزینه‌ها (حداقل ۲)</label>
      <div id="pm-options">
        <div class="pm-opt-row">
          <input type="text" placeholder="گزینه ۱" class="pm-opt-inp">
          <button type="button" onclick="this.parentNode.remove()" class="btn btn-xs btn-danger">✕</button>
        </div>
        <div class="pm-opt-row">
          <input type="text" placeholder="گزینه ۲" class="pm-opt-inp">
          <button type="button" onclick="this.parentNode.remove()" class="btn btn-xs btn-danger">✕</button>
        </div>
      </div>
      <button class="btn btn-xs btn-ghost mt-1" onclick="QL.addPollOption()">+ گزینه جدید</button>
    </div>
    <div class="field">
      <label class="toggle-label">
        <input type="checkbox" id="pm-anon" checked>
        <span>🎭 رای‌گیری ناشناس</span>
      </label>
    </div>
    <div class="modal-foot">
      <button class="btn btn-ghost" onclick="QL.closeModal()">انصراف</button>
      <button class="btn btn-primary" onclick="QL.createPoll()">ساخت 🗳️</button>
    </div>
  </div>
</div>

<script>
  const POLL_IDS = <?= json_encode(array_column($polls, 'id')) ?>;
  // شروع فوری + polling خودکار
  document.addEventListener('DOMContentLoaded', () => {
    QL.startPollResultsPolling(POLL_IDS);
  });
</script>
<?php htmlFoot(); exit; }

// ────────────────────────────────────────────────────────────────
// بخش ۳: صفحه گروه‌بندی (استاد)  — page=groups&class_id=X
// ────────────────────────────────────────────────────────────────
if ($page==='groups') {
    $u   = requireRole('teacher');
    $cid = (int)($_GET['class_id']??0);
    $cls = getClass($cid,$u['id']);
    if (!$cls) redirect('index.php?page=classes');
    $groups  = getClassGroups($cid);
    $members = getClassMembers($cid);
    htmlHead('گروه‌بندی — '.$cls['name']); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <div>
      <a href="index.php?page=class&id=<?= $cid ?>" class="back-link">← <?= e($cls['name']) ?></a>
      <h2>👥 گروه‌بندی</h2>
    </div>
    <div class="btn-group">
      <button class="btn btn-outline" onclick="QL.modal('auto-group-modal')">🔀 گروه‌بندی خودکار</button>
      <button class="btn btn-primary" onclick="QL.modal('create-group-modal')">➕ گروه جدید</button>
    </div>
  </div>

  <?php if (!$groups): ?>
  <div class="empty-state">هنوز گروهی نساختید. از گروه‌بندی خودکار یا دستی استفاده کنید.</div>
  <?php endif; ?>

  <div class="groups-grid">
  <?php foreach ($groups as $g): ?>
    <?php $gMembers = getGroupMembers($g['id']); ?>
    <div class="group-card" style="--gc:<?= e($g['color']) ?>">
      <div class="gc-head">
        <span class="gc-dot" style="background:<?= e($g['color']) ?>"></span>
        <strong><?= e($g['name']) ?></strong>
        <span class="text-muted" style="font-size:.8rem"><?= count($gMembers) ?> نفر</span>
        <div class="gc-acts">
          <button class="btn btn-xs btn-outline" onclick="QL.openGroupChat(<?= $g['id'] ?>,'<?= e($g['name']) ?>')">💬 چت</button>
          <button class="btn btn-xs btn-outline" onclick="QL.openAssign(<?= $g['id'] ?>,'<?= e($g['name']) ?>')">✏️ ویرایش اعضا</button>
          <button class="btn btn-xs btn-danger" onclick="QL.deleteGroup(<?= $g['id'] ?>,this)">🗑</button>
        </div>
      </div>
      <div class="gc-members">
        <?php foreach ($gMembers as $m): ?>
        <span class="gc-member"><span><?= e($m['avatar']) ?></span> <?= e($m['name']) ?></span>
        <?php endforeach; ?>
        <?php if (!$gMembers): ?><span class="text-muted" style="font-size:.82rem">عضوی ندارد</span><?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</div>

<!-- Modal: گروه جدید -->
<div class="modal" id="create-group-modal">
  <div class="modal-box">
    <div class="modal-head"><h3>➕ گروه جدید</h3><button onclick="QL.closeModal()" class="modal-close">✕</button></div>
    <input type="hidden" id="cg-class-id" value="<?= $cid ?>">
    <div class="field"><label>نام گروه *</label><input id="cg-name" placeholder="مثال: گروه آلفا"></div>
    <div class="field"><label>رنگ</label>
      <div class="color-pick">
        <?php foreach (json_decode(CLASS_COLORS) as $cl): ?>
        <label class="cp-opt"><input type="radio" name="cg-color" value="<?= $cl ?>"><span style="background:<?= $cl ?>"></span></label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="modal-foot">
      <button class="btn btn-ghost" onclick="QL.closeModal()">انصراف</button>
      <button class="btn btn-primary" onclick="QL.createGroup()">ساخت ✓</button>
    </div>
  </div>
</div>

<!-- Modal: گروه‌بندی خودکار -->
<div class="modal" id="auto-group-modal">
  <div class="modal-box">
    <div class="modal-head"><h3>🔀 گروه‌بندی خودکار</h3><button onclick="QL.closeModal()" class="modal-close">✕</button></div>
    <input type="hidden" id="ag-class-id" value="<?= $cid ?>">
    <p class="text-muted" style="margin-bottom:1rem">دانشجویان به‌صورت تصادفی در گروه‌های مساوی تقسیم می‌شوند. گروه‌های قبلی حذف خواهند شد.</p>
    <div class="field"><label>تعداد نفر در هر گروه</label>
      <input type="number" id="ag-size" value="3" min="2" max="10">
    </div>
    <div class="modal-foot">
      <button class="btn btn-ghost" onclick="QL.closeModal()">انصراف</button>
      <button class="btn btn-primary" onclick="QL.autoGroup()">🔀 گروه‌بندی</button>
    </div>
  </div>
</div>

<!-- Modal: تخصیص اعضا -->
<div class="modal" id="assign-modal">
  <div class="modal-box">
    <div class="modal-head"><h3 id="assign-title">✏️ اعضای گروه</h3><button onclick="QL.closeModal()" class="modal-close">✕</button></div>
    <input type="hidden" id="assign-gid">
    <div id="assign-list" class="assign-list">
      <?php foreach ($members as $m): ?>
      <label class="assign-row">
        <input type="checkbox" class="assign-chk" value="<?= $m['id'] ?>">
        <span><?= e($m['avatar']) ?> <?= e($m['name']) ?></span>
      </label>
      <?php endforeach; ?>
    </div>
    <div class="modal-foot">
      <button class="btn btn-ghost" onclick="QL.closeModal()">انصراف</button>
      <button class="btn btn-primary" onclick="QL.saveAssign()">💾 ذخیره</button>
    </div>
  </div>
</div>

<!-- Modal: چت گروهی -->
<div class="modal" id="group-chat-modal">
  <div class="modal-box modal-lg">
    <div class="modal-head">
      <h3 id="chat-group-name">💬 چت گروه</h3>
      <button onclick="QL.closeGroupChat()" class="modal-close">✕</button>
    </div>
    <div class="chat-box" id="chat-box"></div>
    <div class="chat-input-row">
      <input id="chat-input" placeholder="پیام خود را بنویسید..." onkeydown="if(event.key==='Enter')QL.sendMsg()">
      <button class="btn btn-primary" onclick="QL.sendMsg()">ارسال ←</button>
    </div>
  </div>
</div>
<script>const GROUPS_CLASS_ID=<?= $cid ?>;</script>
<?php htmlFoot(); exit; }

// ────────────────────────────────────────────────────────────────
// بخش ۴: صفحه ابر کلمات (استاد)  — page=wordclouds&class_id=X
// ────────────────────────────────────────────────────────────────

if ($page === 'wordclouds') {
    $u   = requireRole('teacher');
    $cid = (int)($_GET['class_id'] ?? 0);
    $cls = getClass($cid, $u['id']);
    if (!$cls) redirect('index.php?page=classes');
    $wcs = getClassWordclouds($cid);
    htmlHead('ابر کلمات — ' . $cls['name']); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <div>
      <a href="index.php?page=class&id=<?= $cid ?>" class="back-link">← <?= e($cls['name']) ?></a>
      <h2>☁️ ابر کلمات</h2>
    </div>
    <button class="btn btn-primary" onclick="QL.modal('create-wc-modal')">➕ ابر کلمات جدید</button>
  </div>

  <?php if (!$wcs): ?>
  <div class="empty-state">هنوز ابر کلماتی نساختید.</div>
  <?php endif; ?>

  <div class="wc-list">
  <?php foreach ($wcs as $wc): ?>
    <div class="wc-card">
      <div class="wc-head">
        <div style="flex:1">
          <span class="poll-status <?= $wc['status'] === 'active' ? 'status-active' : 'status-finished' ?>">
            <?= $wc['status'] === 'active' ? '🟢 فعال' : '🔴 بسته' ?>
          </span>
          <strong style="margin-right:.5rem"><?= e($wc['prompt']) ?></strong>
          <span class="text-muted">
            (<span id="wc-count-<?= $wc['id'] ?>"><?= $wc['word_count'] ?></span> کلمه)
          </span>
        </div>
        <div class="btn-group">
          <!-- دکمه رفرش -->
          <button class="btn btn-xs btn-outline" onclick="QL.refreshWordcloud(<?= $wc['id'] ?>)">🔄</button>
          <?php if ($wc['status'] === 'active'): ?>
          <button class="btn btn-xs btn-outline" onclick="QL.closeWC(<?= $wc['id'] ?>)">بستن</button>
          <?php endif; ?>
          <button class="btn btn-xs btn-danger" onclick="QL.deleteWC(<?= $wc['id'] ?>, this)">🗑</button>
        </div>
      </div>

      <!-- Canvas با پس‌زمینه مناسب -->
      <div class="wc-canvas-wrap">
        <canvas id="wc-canvas-<?= $wc['id'] ?>" width="800" height="280"></canvas>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</div>

<!-- Modal: ابر کلمات جدید -->
<div class="modal" id="create-wc-modal">
  <div class="modal-box">
    <div class="modal-head">
      <h3>☁️ ابر کلمات جدید</h3>
      <button onclick="QL.closeModal()" class="modal-close">✕</button>
    </div>
    <input type="hidden" id="wc-class-id" value="<?= $cid ?>">
    <div class="field">
      <label>سوال / موضوع *</label>
      <input id="wc-prompt" placeholder="مثال: اولین کلمه‌ای که با فیزیک به ذهنتان می‌رسد">
    </div>
    <div class="modal-foot">
      <button class="btn btn-ghost" onclick="QL.closeModal()">انصراف</button>
      <button class="btn btn-primary" onclick="QL.createWC()">ساخت ☁️</button>
    </div>
  </div>
</div>

<script>
  const WC_IDS = <?= json_encode(array_column($wcs, 'id')) ?>;
  document.addEventListener('DOMContentLoaded', () => {
    QL.initWordclouds(WC_IDS);
  });
</script>
<?php htmlFoot(); exit; }



// ────────────────────────────────────────────────────────────────
// بخش ۵: صفحه رای‌گیری (دانشجو)  — page=student-polls&class_id=X
// ────────────────────────────────────────────────────────────────
if ($page === 'student-polls') {
    $u   = requireRole('student');
    $cid = (int)($_GET['class_id'] ?? 0);
    $pdo = db();
    $chk = $pdo->prepare("SELECT c.* FROM classes c JOIN class_members cm ON cm.class_id=c.id WHERE c.id=? AND cm.student_id=?");
    $chk->execute([$cid, $u['id']]);
    $cls = $chk->fetch();
    if (!$cls) redirect('index.php?page=my-classes');
    $polls = getClassPolls($cid);
    htmlHead('رای‌گیری'); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <div>
      <a href="index.php?page=student-class&id=<?= $cid ?>" class="back-link">← <?= e($cls['name']) ?></a>
      <h2>🗳️ رای‌گیری‌ها</h2>
    </div>
    <button class="btn btn-outline" onclick="QL.refreshPolls(POLL_IDS_S)">🔄 رفرش</button>
  </div>

  <?php if (!$polls): ?>
  <div class="empty-state">هنوز رای‌گیری‌ای وجود ندارد.</div>
  <?php endif; ?>

  <div class="poll-list">
  <?php foreach ($polls as $p):
    $myVote = getMyVote($p['id'], $u['id']);
    $voted  = $myVote !== null;
  ?>
    <div class="poll-card" id="poll-card-<?= $p['id'] ?>">
      <div class="poll-head">
        <span class="poll-status <?= $p['status'] === 'active' ? 'status-active' : 'status-finished' ?>">
          <?= $p['status'] === 'active' ? '🟢 فعال' : '🔴 بسته' ?>
        </span>
        <?php if ($p['is_anonymous']): ?>
          <span class="poll-anon">🎭 ناشناس</span>
        <?php endif; ?>
      </div>

      <h4 class="poll-q"><?= e($p['question']) ?></h4>

      <?php if ($p['status'] === 'active' && !$voted): ?>
      <!-- دکمه‌های رای دادن -->
      <div class="poll-vote-opts" id="pvo-<?= $p['id'] ?>">
        <?php foreach ($p['options'] as $i => $opt): ?>
        <button class="btn btn-outline vote-btn"
                onclick="QL.castVote(<?= $p['id'] ?>, <?= $i ?>, this)">
          <?= e($opt) ?>
        </button>
        <?php endforeach; ?>
      </div>
      <!-- نتایج hidden — بعد از رای نمایش داده می‌شه -->
      <div class="poll-results" id="spr-<?= $p['id'] ?>" style="display:none"></div>

      <?php else: ?>
      <!-- رای داده یا بسته — نتایج نمایش داده میشه -->
      <div class="poll-results" id="spr-<?= $p['id'] ?>">
        <div class="pr-loading">⏳ در حال بارگذاری...</div>
      </div>
      <?php endif; ?>

      <div class="poll-footer">
        <span>👥 <span id="poll-total-<?= $p['id'] ?>"><?= $p['vote_count'] ?></span> رای</span>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</div>

<script>
  const POLL_IDS_S   = <?= json_encode(array_column($polls, 'id')) ?>;
  const VOTED_POLLS  = <?= json_encode(
    array_keys(array_filter(
      $polls,
      fn($p) => getMyVote($p['id'], $u['id']) !== null
    ))
  ) ?>;

  document.addEventListener('DOMContentLoaded', () => {
    // فقط poll هایی که رای داده شده یا بسته‌اند رو poll کن
    const toShow = POLL_IDS_S.filter(id => {
      const el = document.getElementById(`spr-${id}`);
      return el && el.style.display !== 'none';
    });
    if (toShow.length) QL.startStudentPollPolling(toShow);
  });
</script>
<?php htmlFoot(); exit; }



// ────────────────────────────────────────────────────────────────
// بخش ۶: صفحه ابر کلمات (دانشجو)  — page=student-wc&class_id=X
// ────────────────────────────────────────────────────────────────

if ($page === 'student-wc') {
    $u   = requireRole('student');
    $cid = (int)($_GET['class_id'] ?? 0);
    $pdo = db();
    $chk = $pdo->prepare("SELECT c.* FROM classes c JOIN class_members cm ON cm.class_id=c.id WHERE c.id=? AND cm.student_id=?");
    $chk->execute([$cid, $u['id']]);
    $cls = $chk->fetch();
    if (!$cls) redirect('index.php?page=my-classes');
    $wcs = getClassWordclouds($cid);
    htmlHead('ابر کلمات'); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <div>
      <a href="index.php?page=student-class&id=<?= $cid ?>" class="back-link">← <?= e($cls['name']) ?></a>
      <h2>☁️ ابر کلمات</h2>
    </div>
    <button class="btn btn-outline" onclick="WC_IDS_S.forEach(id=>QL.refreshWordcloud(id));QL.toast('آپدیت شد','info')">🔄 رفرش</button>
  </div>

  <?php if (!$wcs): ?>
  <div class="empty-state">هنوز ابر کلماتی وجود ندارد.</div>
  <?php endif; ?>

  <div class="wc-list">
  <?php foreach ($wcs as $wc):
    $myWords   = getMyWords($wc['id'], $u['id']);
    $canSubmit = $wc['status'] === 'active' && count($myWords) < 3;
  ?>
    <div class="wc-card">
      <div class="wc-head">
        <div style="flex:1">
          <span class="poll-status <?= $wc['status'] === 'active' ? 'status-active' : 'status-finished' ?>">
            <?= $wc['status'] === 'active' ? '🟢 فعال' : '🔴 بسته' ?>
          </span>
          <strong style="margin-right:.5rem"><?= e($wc['prompt']) ?></strong>
        </div>
        <button class="btn btn-xs btn-outline" onclick="QL.refreshWordcloud(<?= $wc['id'] ?>)">🔄</button>
      </div>

      <?php if ($canSubmit): ?>
      <div class="wc-submit-row">
        <input type="text" class="wc-word-inp" id="wcw-<?= $wc['id'] ?>"
               placeholder="کلمه خود را بنویسید..." maxlength="50"
               onkeydown="if(event.key==='Enter')QL.submitWord(<?= $wc['id'] ?>)">
        <button class="btn btn-primary btn-sm" onclick="QL.submitWord(<?= $wc['id'] ?>)">ارسال ✓</button>
      </div>
      <?php endif; ?>

      <?php if ($myWords): ?>
      <div class="my-words">
        <span class="text-muted" style="font-size:.82rem">کلمات شما: </span>
        <?php foreach ($myWords as $w): ?>
        <span class="my-word-badge"><?= e($w) ?></span>
        <?php endforeach; ?>
        <?php if (count($myWords) >= 3): ?>
        <span class="text-muted" style="font-size:.8rem"> (حداکثر رسیده)</span>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <div class="wc-canvas-wrap">
        <canvas id="wc-canvas-<?= $wc['id'] ?>" width="800" height="240"></canvas>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</div>

<script>
  const WC_IDS_S = <?= json_encode(array_column($wcs, 'id')) ?>;
  document.addEventListener('DOMContentLoaded', () => {
    QL.initWordclouds(WC_IDS_S);
  });
</script>
<?php htmlFoot(); exit; }
// ────────────────────────────────────────────────────────────────
// بخش ۷: صفحه چت دانشجو  — page=student-groups&class_id=X
// ────────────────────────────────────────────────────────────────
if ($page==='student-groups') {
    $u   = requireRole('student');
    $cid = (int)($_GET['class_id']??0);
    $pdo = db();
    $chk = $pdo->prepare("SELECT c.* FROM classes c JOIN class_members cm ON cm.class_id=c.id WHERE c.id=? AND cm.student_id=?");
    $chk->execute([$cid,$u['id']]);
    $cls = $chk->fetch();
    if (!$cls) redirect('index.php?page=my-classes');
    $myGroups = getStudentGroups($cid,$u['id']);
    htmlHead('گروه‌های من'); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <div>
      <a href="index.php?page=student-class&id=<?= $cid ?>" class="back-link">← <?= e($cls['name']) ?></a>
      <h2>💬 گروه‌های من</h2>
    </div>
  </div>
  <?php if (!$myGroups): ?><div class="empty-state">هنوز به گروهی تخصیص داده نشدید.</div><?php endif; ?>
  <div class="groups-grid">
  <?php foreach ($myGroups as $g):
    $gm = getGroupMembers($g['id']);
  ?>
    <div class="group-card" style="--gc:<?= e($g['color']) ?>">
      <div class="gc-head">
        <span class="gc-dot" style="background:<?= e($g['color']) ?>"></span>
        <strong><?= e($g['name']) ?></strong>
        <span class="text-muted" style="font-size:.8rem"><?= count($gm) ?> نفر</span>
        <button class="btn btn-sm btn-primary" onclick="QL.openGroupChat(<?= $g['id'] ?>,'<?= e($g['name']) ?>')">💬 چت</button>
      </div>
      <div class="gc-members">
        <?php foreach ($gm as $m): ?>
        <span class="gc-member <?= $m['id']==$u['id']?'gc-me':'' ?>"><span><?= e($m['avatar']) ?></span><?= e($m['name']) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</div>

<!-- Modal: چت گروهی -->
<div class="modal" id="group-chat-modal">
  <div class="modal-box modal-lg">
    <div class="modal-head">
      <h3 id="chat-group-name">💬 چت</h3>
      <button onclick="QL.closeGroupChat()" class="modal-close">✕</button>
    </div>
    <div class="chat-box" id="chat-box"></div>
    <div class="chat-input-row">
      <input id="chat-input" placeholder="پیام بنویسید..." onkeydown="if(event.key==='Enter')QL.sendMsg()">
      <button class="btn btn-primary" onclick="QL.sendMsg()">ارسال ←</button>
    </div>
  </div>
</div>
<script>const CHAT_MY_UID=<?= $u['id'] ?>, CHAT_MY_NAME='<?= e($u['name']) ?>';</script>
<?php htmlFoot(); exit; }
// ──────────────────────────────────────────────────────────────
// 📄  صفحه: ثبت‌نام
// ──────────────────────────────────────────────────────────────
if ($page==='register') {
    htmlHead('ثبت‌نام');
?>
<div class="auth-wrap">
  <div class="auth-card">
    <div class="auth-logo">🎓</div>
    <h1>ثبت‌نام در <?= APP_NAME ?></h1>
    <form id="regForm" class="auth-form">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <div class="field"><label>نام و نام‌خانوادگی</label><input name="name" required placeholder="نام شما"></div>
      <div class="field"><label>ایمیل</label><input type="email" name="email" required placeholder="email@example.com"></div>
      <div class="field"><label>رمز عبور</label><input type="password" name="password" required placeholder="حداقل ۶ کاراکتر"></div>
      <div class="field">
        <label>نقش شما</label>
        <div class="role-pick">
          <label class="role-opt"><input type="radio" name="role" value="teacher" required><span>👨‍🏫 استاد</span></label>
          <label class="role-opt"><input type="radio" name="role" value="student" required><span>🎓 دانشجو</span></label>
        </div>
      </div>
      <button class="btn btn-primary btn-block btn-lg" type="submit">ثبت‌نام <span class="btn-arrow">←</span></button>
    </form>
    <p class="auth-switch">حساب دارید؟ <a href="index.php?page=login">وارد شوید</a></p>
  </div>
  <div class="auth-bg-shapes">
    <div class="shape s1"></div><div class="shape s2"></div><div class="shape s3"></div>
  </div>
</div>
<script>
document.getElementById('regForm').addEventListener('submit',async e=>{
  e.preventDefault();
  const fd=new FormData(e.target);
  fd.append('action','do_register');
  const r=await fetch('index.php?page=do_register',{method:'POST',body:fd});
  const d=await r.json();
  if(d.success) location.href=d.redirect;
  else showToast(d.message,'error');
});
function showToast(msg,t='info'){
  const el=document.createElement('div');el.className='toast toast-'+t;el.textContent=msg;
  document.getElementById('toast-container').appendChild(el);setTimeout(()=>el.remove(),3500);
}
</script>
<?php htmlFoot(); exit; }

// ──────────────────────────────────────────────────────────────
// 🔐  پردازش فرم‌های احراز هویت
// ──────────────────────────────────────────────────────────────
if ($page==='do_login') {
    header('Content-Type: application/json; charset=utf-8');
    $r = login(trim($_POST['email']??''), $_POST['password']??'');
    if (isset($r['error'])) { echo json_encode(['success'=>false,'message'=>$r['error']]); exit; }
    $redir = $r['role']==='teacher' ? 'index.php?page=dashboard' : 'index.php?page=my-classes';
    echo json_encode(['success'=>true,'redirect'=>$redir]); exit;
}
if ($page==='do_register') {
    header('Content-Type: application/json; charset=utf-8');
    $r = register(trim($_POST['name']??''), trim($_POST['email']??''), $_POST['password']??'', $_POST['role']??'student');
    if (isset($r['error'])) { echo json_encode(['success'=>false,'message'=>$r['error']]); exit; }
    login(trim($_POST['email']??''), $_POST['password']??'');
    $redir = ($_POST['role']??'')==='teacher' ? 'index.php?page=dashboard' : 'index.php?page=my-classes';
    echo json_encode(['success'=>true,'redirect'=>$redir]); exit;
}

// ──────────────────────────────────────────────────────────────
// 📄  داشبورد استاد
// ──────────────────────────────────────────────────────────────
if ($page==='dashboard') {
    $u = requireRole('teacher');
    $classes = getTeacherClasses($u['id']);
    htmlHead('داشبورد'); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <div>
      <h2>سلام <?= e($u['avatar'].' '.$u['name']) ?> 👋</h2>
      <p class="text-muted">خوشحالیم که اینجایی!</p>
    </div>
    <button class="btn btn-primary" onclick="QL.modal('create-class-modal')">➕ کلاس جدید</button>
  </div>

  <div class="stats-row">
    <div class="stat-card"><div class="stat-val"><?= count($classes) ?></div><div class="stat-lbl">کلاس فعال</div></div>
    <div class="stat-card"><div class="stat-val"><?= array_sum(array_column($classes,'member_count')) ?></div><div class="stat-lbl">دانشجو</div></div>
    <div class="stat-card"><div class="stat-val"><?= array_sum(array_column($classes,'quiz_count')) ?></div><div class="stat-lbl">کوییز</div></div>
  </div>

  <h3 class="section-title">کلاس‌های اخیر</h3>
  <?php if (!$classes): ?><div class="empty-state">🎓 هنوز کلاسی نساختید. اولین کلاس خود را بسازید!</div><?php endif; ?>
  <div class="cards-grid">
    <?php foreach ($classes as $c): ?>
    <div class="class-card" style="--card-color:<?= e($c['color']) ?>">
      <div class="cc-top">
        <div class="cc-icon">🏫</div>
        <span class="cc-code">کد: <?= e($c['code']) ?></span>
      </div>
      <h4><?= e($c['name']) ?></h4>
      <p class="text-muted"><?= e($c['description']??'') ?></p>
      <div class="cc-stats">
        <span>👥 <?= $c['member_count'] ?></span>
        <span>📝 <?= $c['quiz_count'] ?></span>
      </div>
      <a href="index.php?page=class&id=<?= $c['id'] ?>" class="btn btn-sm btn-outline">مشاهده ←</a>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- Modal: ساخت کلاس -->
<div class="modal" id="create-class-modal">
  <div class="modal-box">
    <div class="modal-head"><h3>➕ کلاس جدید</h3><button onclick="QL.closeModal()" class="modal-close">✕</button></div>
    <div class="field"><label>نام کلاس *</label><input id="cc-name" placeholder="مثال: فیزیک یازدهم"></div>
    <div class="field"><label>توضیحات</label><textarea id="cc-desc" rows="2" placeholder="توضیح کوتاه..."></textarea></div>
    <div class="field"><label>رنگ کارت</label>
      <div class="color-pick">
        <?php foreach (json_decode(CLASS_COLORS) as $cl): ?>
        <label class="cp-opt"><input type="radio" name="cc-color" value="<?= $cl ?>"><span style="background:<?= $cl ?>"></span></label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="modal-foot">
      <button class="btn btn-ghost" onclick="QL.closeModal()">انصراف</button>
      <button class="btn btn-primary" onclick="QL.createClass()">ساخت کلاس 🚀</button>
    </div>
  </div>
</div>
<?php htmlFoot(); exit; }

// ──────────────────────────────────────────────────────────────
// 📄  لیست کلاس‌ها (استاد)
// ──────────────────────────────────────────────────────────────
if ($page==='classes') {
    $u = requireRole('teacher');
    $classes = getTeacherClasses($u['id']);
    htmlHead('کلاس‌ها'); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <h2>🏫 کلاس‌های من</h2>
    <button class="btn btn-primary" onclick="QL.modal('create-class-modal')">➕ کلاس جدید</button>
  </div>
  <?php if (!$classes): ?><div class="empty-state">هنوز کلاسی نساختید.</div><?php endif; ?>
  <div class="cards-grid">
  <?php foreach ($classes as $c): ?>
    <div class="class-card" style="--card-color:<?= e($c['color']) ?>">
      <div class="cc-top"><div class="cc-icon">🏫</div><span class="cc-code">کد: <?= e($c['code']) ?></span></div>
      <h4><?= e($c['name']) ?></h4>
      <div class="cc-stats"><span>👥 <?= $c['member_count'] ?></span><span>📝 <?= $c['quiz_count'] ?></span></div>
      <a href="index.php?page=class&id=<?= $c['id'] ?>" class="btn btn-sm btn-outline">ورود به کلاس ←</a>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<!-- همان modal -->
<div class="modal" id="create-class-modal">
  <div class="modal-box">
    <div class="modal-head"><h3>➕ کلاس جدید</h3><button onclick="QL.closeModal()" class="modal-close">✕</button></div>
    <div class="field"><label>نام کلاس *</label><input id="cc-name" placeholder="مثال: ریاضی دهم"></div>
    <div class="field"><label>توضیحات</label><textarea id="cc-desc" rows="2"></textarea></div>
    <div class="field"><label>رنگ</label><div class="color-pick">
      <?php foreach (json_decode(CLASS_COLORS) as $cl): ?>
      <label class="cp-opt"><input type="radio" name="cc-color" value="<?= $cl ?>"><span style="background:<?= $cl ?>"></span></label>
      <?php endforeach; ?>
    </div></div>
    <div class="modal-foot"><button class="btn btn-ghost" onclick="QL.closeModal()">انصراف</button><button class="btn btn-primary" onclick="QL.createClass()">ساخت 🚀</button></div>
  </div>
</div>
<?php htmlFoot(); exit; }

// ──────────────────────────────────────────────────────────────
// 📄  جزئیات کلاس (استاد)
// ──────────────────────────────────────────────────────────────
if ($page==='class') {
    $u   = requireRole('teacher');
    $cid = (int)($_GET['id']??0);
    $cls = getClass($cid,$u['id']);
    if (!$cls) { redirect('index.php?page=classes'); }
    $members = getClassMembers($cid);
    $quizzes = getClassQuizzes($cid);
    $attDates= getAttendanceDates($cid);
    htmlHead($cls['name']); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <div>
      <a href="index.php?page=classes" class="back-link">← کلاس‌ها</a>
      <h2 style="color:<?= e($cls['color']) ?>"><?= e($cls['name']) ?></h2>
      <p class="text-muted">کد دعوت: <strong class="code-badge"><?= e($cls['code']) ?></strong></p>
    </div>
    <div class="btn-group">
      <button class="btn btn-success" onclick="QL.modal('create-quiz-modal')">➕ کوییز جدید</button>
      <a href="index.php?page=attendance&class_id=<?= $cid ?>" class="btn btn-outline">📋 حضور غیاب</a>
      <a href="index.php?page=polls&class_id=<?= $cid ?>" class="btn btn-outline">🗳️ رای‌گیری</a>
      <a href="index.php?page=groups&class_id=<?= $cid ?>" class="btn btn-outline">👥 گروه‌بندی</a>
      <a href="index.php?page=wordclouds&class_id=<?= $cid ?>" class="btn btn-outline">☁️ ابر کلمات</a>
    </div>
  </div>

  <!-- TABS -->
  <div class="tabs">
    <button class="tab active" data-tab="quizzes">📝 کوییزها (<?= count($quizzes) ?>)</button>
    <button class="tab" data-tab="members">👥 اعضا (<?= count($members) ?>)</button>
  </div>

  <!-- TAB: کوییزها -->
  <div class="tab-content active" id="tab-quizzes">
    <?php if (!$quizzes): ?>
    <div class="empty-state">هنوز کوییزی نساختید.</div>
    <?php endif; ?>

    <div class="quiz-list">
    <?php foreach ($quizzes as $qz):
      $accessGroups = getQuizGroupAccess($qz['id']);
    ?>
      <div class="quiz-row" data-qid="<?= $qz['id'] ?>">
        <div class="qr-info">
          <span class="qr-status status-<?= $qz['status'] ?>">
            <?= ['draft'=>'پیش‌نویس','active'=>'فعال','finished'=>'پایان‌یافته'][$qz['status']] ?>
          </span>
          <strong><?= e($qz['title']) ?></strong>
          <span class="text-muted">⏱ <?= $qz['timer_per_q'] ?>ث | ❓ <?= $qz['question_count'] ?> سوال</span>
          <?php if ($accessGroups): ?>
          <span class="qa-badge" style="background:rgba(247,151,30,.15);color:var(--warning);padding:.15rem .5rem;border-radius:6px;font-size:.75rem;font-weight:700">
            🔒 <?= count($accessGroups) ?> گروه
          </span>
          <?php else: ?>
          <span class="qa-badge" style="background:rgba(67,198,172,.1);color:var(--success);padding:.15rem .5rem;border-radius:6px;font-size:.75rem;font-weight:700">
            🌐 همه
          </span>
          <?php endif; ?>
        </div>
        <div class="btn-group">
          <a href="index.php?page=quiz-builder&id=<?= $qz['id'] ?>" class="btn btn-sm btn-outline">✏️ ویرایش</a>
          <button class="btn btn-sm btn-outline"
                  onclick="QL.openGroupAccess(<?= $qz['id'] ?>, '<?= e($qz['title']) ?>')">
            👥 گروه‌ها
          </button>
          <a href="index.php?page=quiz-run&id=<?= $qz['id'] ?>" class="btn btn-sm btn-primary">▶ اجرا</a>
          <button class="btn btn-sm btn-danger" onclick="QL.deleteQuiz(<?= $qz['id'] ?>)">🗑</button>
        </div>
      </div>
    <?php endforeach; ?>
    </div>
  </div>

  <!-- TAB: اعضا -->
  <div class="tab-content" id="tab-members">
    <?php if (!$members): ?>
    <div class="empty-state">هنوز عضوی ندارید.</div>
    <?php endif; ?>
    <div class="member-list">
    <?php foreach ($members as $m): ?>
      <div class="member-row">
        <span class="av"><?= e($m['avatar']) ?></span>
        <div class="mr-info">
          <strong><?= e($m['name']) ?></strong>
          <small><?= e($m['email']) ?></small>
        </div>
        <button class="btn btn-sm btn-danger"
                onclick="QL.removeMember(<?= $cid ?>,<?= $m['id'] ?>,this)">حذف</button>
      </div>
    <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- Modal: کوییز جدید -->
<div class="modal" id="create-quiz-modal">
  <div class="modal-box">
    <div class="modal-head">
      <h3>📝 کوییز جدید</h3>
      <button onclick="QL.closeModal()" class="modal-close">✕</button>
    </div>
    <input type="hidden" id="cq-class-id" value="<?= $cid ?>">
    <div class="field"><label>عنوان *</label><input id="cq-title" placeholder="مثال: آزمون فصل ۳"></div>
    <div class="field"><label>توضیحات</label><textarea id="cq-desc" rows="2"></textarea></div>
    <div class="field"><label>زمان هر سوال (ثانیه)</label><input type="number" id="cq-timer" value="30" min="5" max="300"></div>
    <div class="modal-foot">
      <button class="btn btn-ghost" onclick="QL.closeModal()">انصراف</button>
      <button class="btn btn-primary" onclick="QL.createQuiz()">ساخت ✓</button>
    </div>
  </div>
</div>

<!-- Modal: دسترسی گروهی کوییز -->
<div class="modal" id="group-access-modal">
  <div class="modal-box">
    <div class="modal-head">
      <h3>👥 دسترسی گروهی به کوییز</h3>
      <button onclick="QL.closeModal()" class="modal-close">✕</button>
    </div>
    <input type="hidden" id="ga-quiz-id">
    <p class="text-muted" style="margin-bottom:1rem;font-size:.9rem">
      اگر هیچ گروهی انتخاب نکنید، <strong>همه دانشجویان</strong> می‌توانند شرکت کنند.
    </p>
    <div id="ga-groups-list" class="assign-list">
      <div class="text-muted" style="text-align:center;padding:1rem">⏳</div>
    </div>
    <div class="modal-foot">
      <button class="btn btn-ghost" onclick="QL.closeModal()">انصراف</button>
      <button class="btn btn-outline" onclick="QL.clearGroupAccess()">🌐 همه دسترسی دارند</button>
      <button class="btn btn-primary" onclick="QL.saveGroupAccess()">💾 ذخیره</button>
    </div>
  </div>
</div>

<script>
const CLASS_GROUPS_DATA = <?= json_encode(getClassGroups($cid)) ?>;
const CLASS_ID_FOR_GA   = <?= $cid ?>;
</script>
<?php htmlFoot(); exit; }

// ──────────────────────────────────────────────────────────────
// 📄  سازنده کوییز
// ──────────────────────────────────────────────────────────────
if ($page==='quiz-builder') {
    $u    = requireRole('teacher');
    $qzid = (int)($_GET['id']??0);
    $quiz = getQuiz($qzid);
    if (!$quiz || $quiz['teacher_id']!==$u['id']) redirect('index.php?page=classes');
    $questions = getQuestions($qzid);
    htmlHead('سازنده کوییز'); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <div>
      <a href="index.php?page=class&id=<?= $quiz['class_id'] ?>" class="back-link">← برگشت</a>
      <h2>✏️ <?= e($quiz['title']) ?></h2>
      <p class="text-muted">⏱ <?= $quiz['timer_per_q'] ?> ثانیه | <?= count($questions) ?> سوال</p>
    </div>
    <div class="btn-group">
      <button class="btn btn-outline" onclick="QL.modal('quiz-settings-modal')">⚙️ تنظیمات</button>
      <a href="index.php?page=quiz-run&id=<?= $qzid ?>" class="btn btn-success">▶ اجرای کوییز</a>
    </div>
  </div>

  <div class="builder-wrap">
    <!-- لیست سوالات -->
    <div class="question-list" id="question-list">
      <?php foreach ($questions as $i=>$q): ?>
      <div class="q-item" data-id="<?= $q['id'] ?>">
        <div class="qi-num"><?= $i+1 ?></div>
        <div class="qi-body">
          <span class="qi-type type-<?= $q['type'] ?>"><?= ['multiple'=>'چندگزینه‌ای','truefalse'=>'درست/غلط','short'=>'تشریحی','ordering'=>'ترتیبی'][$q['type']] ?></span>
          <p><?= e(mb_substr($q['question_text'],0,80)).(mb_strlen($q['question_text'])>80?'...':'') ?></p>
        </div>
        <div class="qi-acts">
          <button class="btn btn-xs btn-outline edit-q-btn" data-id="<?= $q['id'] ?>" data-q="<?= htmlspecialchars(json_encode($q, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">✏️</button>
          <button onclick="QL.deleteQuestion(<?= $q['id'] ?>,this)" class="btn btn-xs btn-danger">🗑</button>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if (!$questions): ?><div class="empty-state" id="no-q-msg">هنوز سوالی اضافه نشده.</div><?php endif; ?>
    </div>

    <!-- دکمه افزودن سوال -->
    <button class="btn btn-primary add-q-btn" onclick="QL.modal('add-question-modal')">➕ افزودن سوال</button>
  </div>
</div>

<!-- Modal: سوال -->
<div class="modal" id="add-question-modal">
  <div class="modal-box modal-lg">
    <div class="modal-head">
      <h3 id="qm-title">➕ سوال جدید</h3>
      <button onclick="QL.closeModal()" class="modal-close">✕</button>
    </div>
    <input type="hidden" id="qm-quiz-id" value="<?= $qzid ?>">
    <input type="hidden" id="qm-question-id" value="">

    <div class="field">
      <label>نوع سوال</label>
      <div class="type-pick">
        <button class="tp-btn active" data-type="multiple" onclick="QL.setQType('multiple')">🔘 چندگزینه‌ای</button>
        <button class="tp-btn" data-type="truefalse" onclick="QL.setQType('truefalse')">✅ درست/غلط</button>
        <button class="tp-btn" data-type="short"     onclick="QL.setQType('short')">✏️ تشریحی</button>
        <button class="tp-btn" data-type="ordering"  onclick="QL.setQType('ordering')">🔢 ترتیبی</button>
      </div>
    </div>
    <div class="field"><label>متن سوال *</label><textarea id="qm-text" rows="3" placeholder="سوال خود را بنویسید..."></textarea></div>
    <div class="field"><label>امتیاز</label><input type="number" id="qm-points" value="100" min="10" max="1000" step="10"></div>

    <!-- چندگزینه‌ای -->
    <div id="q-multiple" class="q-type-section">
      <label>گزینه‌ها (پاسخ صحیح را علامت بزنید)</label>
      <div id="options-wrap">
        <?php for($i=0;$i<4;$i++): ?>
        <div class="opt-row"><input type="radio" name="correct-opt" value="<?= $i ?>"><input type="text" placeholder="گزینه <?= $i+1 ?>" class="opt-input"></div>
        <?php endfor; ?>
      </div>
      <button class="btn btn-xs btn-ghost" onclick="QL.addOption()">+ افزودن گزینه</button>
    </div>

    <!-- درست/غلط -->
    <div id="q-truefalse" class="q-type-section hidden">
      <label>پاسخ صحیح</label>
      <div class="tf-pick">
        <label class="tf-opt"><input type="radio" name="tf-ans" value="true"> ✅ درست</label>
        <label class="tf-opt"><input type="radio" name="tf-ans" value="false"> ❌ غلط</label>
      </div>
    </div>

    <!-- تشریحی -->
    <div id="q-short" class="q-type-section hidden">
      <div class="field"><label>پاسخ صحیح (مطابقت متنی)</label><input id="short-answer" placeholder="پاسخ مورد انتظار"></div>
    </div>

    <!-- ترتیبی -->
    <div id="q-ordering" class="q-type-section hidden">
      <label>آیتم‌ها (به ترتیب صحیح وارد کنید)</label>
      <div id="ordering-wrap">
        <?php for($i=0;$i<4;$i++): ?><div class="ord-row"><span class="ord-num"><?= $i+1 ?></span><input type="text" placeholder="آیتم <?= $i+1 ?>" class="ord-input"></div><?php endfor; ?>
      </div>
      <button class="btn btn-xs btn-ghost" onclick="QL.addOrderItem()">+ آیتم جدید</button>
    </div>

    <div class="modal-foot">
      <button class="btn btn-ghost" onclick="QL.closeModal()">انصراف</button>
      <button class="btn btn-primary" onclick="QL.saveQuestion()">💾 ذخیره سوال</button>
    </div>
  </div>
</div>

<!-- Modal: تنظیمات کوییز -->
<div class="modal" id="quiz-settings-modal">
  <div class="modal-box">
    <div class="modal-head"><h3>⚙️ تنظیمات کوییز</h3><button onclick="QL.closeModal()" class="modal-close">✕</button></div>
    <input type="hidden" id="qs-quiz-id" value="<?= $qzid ?>">
    <div class="field"><label>عنوان</label><input id="qs-title" value="<?= e($quiz['title']) ?>"></div>
    <div class="field"><label>توضیحات</label><textarea id="qs-desc" rows="2"><?= e($quiz['description']??'') ?></textarea></div>
    <div class="field"><label>زمان هر سوال (ثانیه)</label><input type="number" id="qs-timer" value="<?= $quiz['timer_per_q'] ?>" min="5" max="300"></div>
    <div class="modal-foot">
      <button class="btn btn-ghost" onclick="QL.closeModal()">انصراف</button>
      <button class="btn btn-primary" onclick="QL.saveQuizSettings()">💾 ذخیره</button>
    </div>
  </div>
</div>
<?php htmlFoot(); exit; }

// ──────────────────────────────────────────────────────────────
// 📄  اجرای کوییز (استاد — صفحه کنترل)
// ──────────────────────────────────────────────────────────────
if ($page==='quiz-run') {
    $u    = requireRole('teacher');
    $qzid = (int)($_GET['id']??0);
    $quiz = getQuiz($qzid);
    if (!$quiz || $quiz['teacher_id']!==$u['id']) redirect('index.php?page=classes');
    $qs = getQuestions($qzid);
    if (!$qs) {
        redirect('index.php?page=quiz-builder&id='.$qzid.'&err=no_questions');
    }
    htmlHead('اجرای کوییز: '.$quiz['title'], true); navBar($u);
?>
<div class="run-wrap" id="run-wrap">
  <!-- لابی -->
  <div id="run-lobby" class="run-screen active">
    <div class="lobby-card">
      <h2>🎮 <?= e($quiz['title']) ?></h2>
      <p class="text-muted">کوییز آماده اجرا است</p>
      <div class="pin-display" id="pin-display">—</div>
      <p class="pin-hint">دانشجویان این پین را وارد کنند</p>
      <div class="player-bubbles" id="player-bubbles"></div>
      <div class="player-counter">👥 <span id="player-count">۰</span> نفر پیوسته‌اند</div>
      <button class="btn btn-success btn-xl" id="start-btn" onclick="QL.startQuiz()" disabled>
        🚀 شروع کوییز
      </button>
      <button class="btn btn-ghost" onclick="QL.startSession(<?= $qzid ?>)" id="gen-pin-btn">
        🔑 تولید پین
      </button>
    </div>
  </div>

  <!-- سوال فعال (نمای استاد) -->
  <div id="run-question" class="run-screen">
    <div class="run-header">
      <div class="run-qnum">سوال <span id="rq-num">۱</span> از <span id="rq-total"><?= count($qs) ?></span></div>
      <div class="run-timer-bar"><div class="timer-fill" id="timer-fill"></div></div>
      <div class="run-timer-val" id="timer-val"><?= $quiz['timer_per_q'] ?></div>
      <div class="run-answers-count">پاسخ‌ها: <span id="ans-count">۰</span>/<span id="total-players">۰</span></div>
    </div>
    <div class="run-q-text" id="run-q-text">...</div>
    <div class="run-options teacher" id="run-options"></div>
    <div class="run-ctrl">
      <button class="btn btn-outline btn-lg" onclick="QL.showResults()">📊 نمایش نتایج</button>
      <button class="btn btn-primary btn-lg" onclick="QL.advanceQuestion()">سوال بعدی ◄</button>
    </div>
  </div>

  <!-- نتایج -->
  <div id="run-results" class="run-screen">
    <h2 class="results-title">📊 نتایج سوال</h2>
    <div class="results-bar-chart" id="results-chart"></div>
    <div class="leaderboard" id="run-leaderboard"></div>
    <div class="run-ctrl">
      <button class="btn btn-primary btn-xl" onclick="QL.advanceQuestion()">سوال بعدی ←</button>
    </div>
  </div>

  <!-- پایان -->
  <div id="run-finished" class="run-screen">
    <div class="finish-header">🏆 پایان کوییز</div>
    <div class="final-leaderboard" id="final-leaderboard"></div>
    <a href="index.php?page=class&id=<?= $quiz['class_id'] ?>" class="btn btn-outline btn-lg">🔙 برگشت به کلاس</a>
  </div>
</div>
<script>const RUN_QUIZ_ID=<?= $qzid ?>,RUN_TIMER=<?= $quiz['timer_per_q'] ?>,IS_TEACHER=true;</script>
<?php htmlFoot(); exit; }

// ──────────────────────────────────────────────────────────────
// 📄  حضور و غیاب
// ──────────────────────────────────────────────────────────────
if ($page==='attendance') {
    $u   = requireRole('teacher');
    $cid = (int)($_GET['class_id']??0);
    $cls = getClass($cid,$u['id']);
    if (!$cls) redirect('index.php?page=classes');
    $today   = date('Y-m-d');
    $date    = $_GET['date'] ?? $today;
    $members = getAttendanceForDate($cid,$date);
    $dates   = getAttendanceDates($cid);
    $summary = getClassAttSummary($cid);
    htmlHead('حضور و غیاب'); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <div>
      <a href="index.php?page=class&id=<?= $cid ?>" class="back-link">← <?= e($cls['name']) ?></a>
      <h2>📋 حضور و غیاب</h2>
    </div>
    <div class="btn-group">
      <input type="date" id="att-date" value="<?= $date ?>" onchange="location.href='index.php?page=attendance&class_id=<?= $cid ?>&date='+this.value" class="input-date">
      <button class="btn btn-primary" onclick="QL.saveAttendance(<?= $cid ?>,'<?= $date ?>')">💾 ذخیره</button>
    </div>
  </div>

  <div class="att-list" id="att-list">
  <?php foreach ($members as $m): ?>
    <div class="att-row" data-sid="<?= $m['id'] ?>">
      <div class="att-user"><span class="av"><?= e($m['avatar']) ?></span><strong><?= e($m['name']) ?></strong></div>
      <div class="att-btns">
        <button class="att-btn <?= $m['status']==='present'?'active':'' ?>" data-status="present" onclick="QL.setAtt(this)">✅ حاضر</button>
        <button class="att-btn <?= $m['status']==='late'?'active':'' ?>"    data-status="late"    onclick="QL.setAtt(this)">⏰ تأخیر</button>
        <button class="att-btn <?= $m['status']==='absent'?'active':'' ?>"  data-status="absent"  onclick="QL.setAtt(this)">❌ غایب</button>
      </div>
      <input class="att-note" placeholder="یادداشت..." value="<?= e($m['note']??'') ?>">
    </div>
  <?php endforeach; ?>
  <?php if (!$members): ?><div class="empty-state">هنوز عضوی در این کلاس نیست.</div><?php endif; ?>
  </div>

  <?php if ($dates): ?>
  <h3 class="section-title mt-2">تاریخچه</h3>
  <div class="date-chips">
    <?php foreach (array_slice($dates,0,10) as $d): ?>
    <a href="?page=attendance&class_id=<?= $cid ?>&date=<?= $d ?>" class="chip <?= $d===$date?'active':'' ?>"><?= $d ?></a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <h3 class="section-title mt-2">خلاصه حضور اعضا</h3>
  <div class="att-summary">
  <?php foreach ($summary as $s): ?>
    <div class="as-row">
      <span class="av"><?= e($s['avatar']) ?></span>
      <span class="as-name"><?= e($s['name']) ?></span>
      <div class="as-bars">
        <span class="bar-green"><?= $s['present'] ?> حاضر</span>
        <span class="bar-yellow"><?= $s['late'] ?> تأخیر</span>
        <span class="bar-red"><?= $s['absent'] ?> غایب</span>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<?php htmlFoot(); exit; }

// ──────────────────────────────────────────────────────────────
// 📄  کلاس‌های دانشجو
// ──────────────────────────────────────────────────────────────
if ($page==='my-classes') {
    $u = requireRole('student');
    $classes = getStudentClasses($u['id']);
    htmlHead('کلاس‌هایم'); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <h2>📚 کلاس‌های من</h2>
    <a href="index.php?page=join" class="btn btn-primary">➕ پیوستن به کلاس</a>
  </div>
  <?php if (!$classes): ?><div class="empty-state">هنوز به هیچ کلاسی نپیوستید.<br><a href="index.php?page=join" class="btn btn-primary mt-1">➕ پیوستن</a></div><?php endif; ?>
  <div class="cards-grid">
  <?php foreach ($classes as $c): ?>
    <div class="class-card" style="--card-color:<?= e($c['color']) ?>">
      <div class="cc-top"><div class="cc-icon">🏫</div><span class="text-muted">👨‍🏫 <?= e($c['teacher_name']) ?></span></div>
      <h4><?= e($c['name']) ?></h4>
      <div class="cc-stats"><span>👥 <?= $c['member_count'] ?></span></div>
      <a href="index.php?page=student-class&id=<?= $c['id'] ?>" class="btn btn-sm btn-outline">ورود ←</a>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<?php htmlFoot(); exit; }

// ──────────────────────────────────────────────────────────────
// 📄  پیوستن به کلاس
// ──────────────────────────────────────────────────────────────
if ($page==='join') {
    $u = requireRole('student');
    htmlHead('پیوستن'); navBar($u);
?>
<div class="main-wrap center-wrap">
  <div class="join-card">
    <div class="join-icon">🔑</div>
    <h2>پیوستن به کلاس</h2>
    <p class="text-muted">کد کلاس را از استاد خود بگیرید</p>
    <div class="field"><input id="join-code" placeholder="کد ۶ رقمی کلاس" maxlength="8" class="input-lg text-center" oninput="this.value=this.value.toUpperCase()"></div>
    <button class="btn btn-primary btn-block btn-lg" onclick="QL.joinClass()">پیوستن 🚀</button>
    <hr class="divider">
    <h2>شرکت در کوییز زنده</h2>
    <p class="text-muted">پین کوییز را از استاد بگیرید</p>
    <div class="field"><input id="quiz-pin" placeholder="پین ۶ رقمی کوییز" maxlength="6" class="input-lg text-center pin-input" oninput="this.value=this.value.replace(/\D/g,'')"></div>
    <button class="btn btn-success btn-block btn-lg" onclick="QL.joinQuiz()">ورود به کوییز 🎮</button>
  </div>
</div>
<?php htmlFoot(); exit; }

// ──────────────────────────────────────────────────────────────
// 📄  کوییز زنده (دانشجو)
// ──────────────────────────────────────────────────────────────
if ($page==='live') {
    $u   = requireRole('student');
    $sid = (int)($_GET['session']??0);
    if (!$sid) redirect('index.php?page=join');
    $session = getSession($sid);
    if (!$session) redirect('index.php?page=join');
    joinSession($sid,$u['id']);
    htmlHead('کوییز زنده', true);
?>
<div class="live-wrap" id="live-wrap">
  <!-- انتظار -->
  <div id="live-wait" class="live-screen active">
    <div class="wait-card">
      <div class="wait-anim">🎮</div>
      <h2><?= e($session['title']) ?></h2>
      <p>منتظر استاد بمانید...</p>
      <div class="pulse-dots"><span></span><span></span><span></span></div>
      <div class="my-info">
        <span class="av"><?= e($u['avatar']) ?></span>
        <strong><?= e($u['name']) ?></strong>
      </div>
    </div>
  </div>

  <!-- سوال -->
  <div id="live-question" class="live-screen">
    <div class="live-header">
      <div class="live-qnum">سوال <span id="lq-num">۱</span></div>
      <div class="live-timer-wrap">
        <svg class="timer-ring" viewBox="0 0 100 100">
          <circle class="ring-bg" cx="50" cy="50" r="45"/>
          <circle class="ring-fill" id="ring-fill" cx="50" cy="50" r="45"/>
        </svg>
        <span class="timer-text" id="live-timer"><?= $session['timer_per_q'] ?></span>
      </div>
      <div class="live-score">⭐ <span id="my-score">۰</span></div>
    </div>
    <div class="live-q-text" id="live-q-text">...</div>
    <div class="live-options" id="live-options"></div>
    <div id="answer-feedback" class="hidden"></div>
  </div>

  <!-- نتایج سوال -->
  <div id="live-results" class="live-screen">
    <div class="lb-title">🏆 لیدربورد</div>
    <div class="leaderboard animated" id="live-leaderboard"></div>
    <div class="my-position" id="my-position"></div>
    <p class="text-muted pulse">منتظر سوال بعدی...</p>
  </div>

  <!-- پایان -->
  <div id="live-finished" class="live-screen">
    <div class="finish-confetti" id="confetti-wrap"></div>
    <div class="finish-card">
      <div class="trophy-anim">🏆</div>
      <h2>کوییز پایان یافت!</h2>
      <div class="final-lb" id="final-lb"></div>
      <div class="my-final-score" id="my-final"></div>
      <a href="index.php?page=my-classes" class="btn btn-primary btn-lg mt-1">برگشت به کلاس‌ها</a>
    </div>
  </div>
</div>
<script>const LIVE_SESSION_ID=<?= $sid ?>,MY_UID=<?= $u['id'] ?>,LIVE_TIMER=<?= $session['timer_per_q'] ?>,IS_TEACHER=false;</script>
<?php htmlFoot(); exit; }

// ──────────────────────────────────────────────────────────────
// 📄  صفحه کلاس (دانشجو)
// ──────────────────────────────────────────────────────────────
if ($page === 'student-class') {
    $u   = requireRole('student');
    $cid = (int)($_GET['id'] ?? 0);

    // بررسی عضویت
    $pdo  = db();
    $chk  = $pdo->prepare("SELECT c.* FROM classes c JOIN class_members cm ON cm.class_id=c.id WHERE c.id=? AND cm.student_id=?");
    $chk->execute([$cid, $u['id']]);
    $cls  = $chk->fetch();
    if (!$cls) redirect('index.php?page=my-classes');

    $quizzes = getClassQuizzes($cid);
    $attSum  = getStudentAttSummary($cid, $u['id']);
    htmlHead($cls['name']); navBar($u);
?>
<div class="main-wrap">
  <div class="page-header">
    <div>
      <a href="index.php?page=my-classes" class="back-link">← کلاس‌هایم</a>
      <h2 style="color:<?= e($cls['color']) ?>"><?= e($cls['name']) ?></h2>
    </div>
	<a href="index.php?page=student-polls&class_id=<?= $cid ?>" class="btn btn-outline">🗳️ رای‌گیری</a>	<a href="index.php?page=student-groups&class_id=<?= $cid ?>" class="btn btn-outline">👥 گروه‌هایم</a>

	<a href="index.php?page=student-wc&class_id=<?= $cid ?>" class="btn btn-outline">☁️ ابر کلمات</a>
    <a href="index.php?page=join" class="btn btn-success">🎮 ورود با پین</a>
  </div>

  <!-- آمار حضور -->
  <div class="stats-row">
    <div class="stat-card"><div class="stat-val" style="color:var(--success)"><?= $attSum['present'] ?></div><div class="stat-lbl">حاضر</div></div>
    <div class="stat-card"><div class="stat-val" style="color:var(--warning)"><?= $attSum['late'] ?></div><div class="stat-lbl">تأخیر</div></div>
    <div class="stat-card"><div class="stat-val" style="color:var(--danger)"><?= $attSum['absent'] ?></div><div class="stat-lbl">غایب</div></div>
    <div class="stat-card"><div class="stat-val"><?= $attSum['total'] ?></div><div class="stat-lbl">کل جلسات</div></div>
  </div>

  <h3 class="section-title">📝 کوییزهای کلاس</h3>
  <?php if (!$quizzes): ?>
    <div class="empty-state">هنوز کوییزی توسط استاد اضافه نشده.</div>
  <?php endif; ?>
  <div class="quiz-list">
  <?php foreach ($quizzes as $qz): ?>
    <div class="quiz-row">
      <div class="qr-info">
        <span class="qr-status status-<?= $qz['status'] ?>"><?= ['draft'=>'پیش‌نویس','active'=>'فعال','finished'=>'پایان‌یافته'][$qz['status']] ?></span>
        <strong><?= e($qz['title']) ?></strong>
        <span class="text-muted">❓ <?= $qz['question_count'] ?> سوال | ⏱ <?= $qz['timer_per_q'] ?>ث</span>
      </div>
      <?php if ($qz['status'] === 'active'): ?>
        <a href="index.php?page=join" class="btn btn-sm btn-success">🎮 شرکت در کوییز</a>
      <?php else: ?>
        <span class="btn btn-sm btn-ghost" style="cursor:default">
          <?= $qz['status']==='finished' ? '✅ پایان یافته' : '⏳ هنوز شروع نشده' ?>
        </span>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<?php htmlFoot(); exit; }

// Fallback
redirect('index.php?page=login');