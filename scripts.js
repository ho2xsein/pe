// ================================================================
// scripts.js — منطق frontend | QuizLand v1.0
// ================================================================

const QL = (() => {
  /* ─── ابزارها ──────────────────────────────────────────────── */
    /* ═══════════════════════════════════════════════════════════════
     🗳️  رای‌گیری
  ═══════════════════════════════════════════════════════════════ */
  let pollResultsTimer = null;

function addPollOption() {
    const wrap = document.getElementById('pm-options');
    const idx  = wrap.querySelectorAll('.pm-opt-row').length + 1;
    const row  = document.createElement('div');
    row.className = 'pm-opt-row';
    row.innerHTML = `<input type="text" placeholder="گزینه ${idx}" class="pm-opt-inp">
      <button type="button" onclick="this.parentNode.remove()" class="btn btn-xs btn-danger">✕</button>`;
    wrap.appendChild(row);
  }

// ── ساخت poll (اصلاح: class_id درست ارسال بشه) ─────────────
  async function createPoll() {
    const cid      = document.getElementById('pm-class-id')?.value;
    const question = document.getElementById('pm-question')?.value.trim();
    const opts     = [...document.querySelectorAll('.pm-opt-inp')]
                       .map(i => i.value.trim()).filter(Boolean);
    const anon     = document.getElementById('pm-anon')?.checked ? 1 : 0;

    if (!question) return toast('سوال الزامی است', 'error');
    if (opts.length < 2) return toast('حداقل ۲ گزینه لازم است', 'error');

    const fd = new FormData();
    fd.append('action',       'create_poll');
    fd.append('csrf',         CSRF);
    fd.append('class_id',     cid);
    fd.append('question',     question);
    fd.append('options_json', JSON.stringify(opts));
    fd.append('is_anonymous', anon);

    const res = await fetch('index.php?page=ajax', {method:'POST', body:fd})
                  .then(x => x.json());
    if (res.success) {
      toast('رای‌گیری ساخته شد ✓', 'success');
      closeModal();
      setTimeout(() => location.reload(), 800);
    } else {
      toast(res.message, 'error');
    }
  }

  async function castVote(pollId, optIdx, btn) {
    const r = await api('vote', {poll_id: pollId, option_idx: optIdx});
    if (r.success) {
      toast('رای ثبت شد ✓', 'success');
      const card     = btn.closest('.poll-card');
      const voteWrap = card.querySelector('.poll-vote-opts');
      if (voteWrap) voteWrap.innerHTML = '<div class="text-muted" style="font-size:.85rem;padding:.3rem 0">در حال نمایش نتایج...</div>';
      await loadPollResult(pollId);
    } else {
      toast(r.message, 'error');
    }
  }

let _pollTimer = null;

  // ── بارگذاری و نمایش نتیجه یک poll ─────────────────────────
  async function loadPollResult(pollId) {
    const r = await fetch(
      `index.php?page=ajax&action=get_poll_results&poll_id=${pollId}`
    ).then(x => x.json()).catch(() => null);

    if (!r || !r.success) return;

    // هم نمای استاد (#pr-ID) هم دانشجو (#spr-ID)
    const wrap = document.getElementById(`pr-${pollId}`)
               || document.getElementById(`spr-${pollId}`);
    if (!wrap) return;

    const total   = r.total || 0;
    const myVote  = r.my_vote ?? null;
    const results = r.results || [];

    let html = '';
    results.forEach((row, i) => {
      const mine = (myVote !== null && myVote === i);
      html += `
        <div class="pr-row ${mine ? 'pr-mine' : ''}">
          <div class="pr-label">${escHtml(row.option)}${mine ? ' ✓' : ''}</div>
          <div class="pr-bar-wrap">
            <div class="pr-bar" style="width:${row.percent}%"></div>
          </div>
          <div class="pr-pct">${row.percent}%</div>
        </div>`;
    });
    html += `<div class="poll-total">👥 ${toFa(total)} رای</div>`;
    wrap.innerHTML = html;
  }

  // ── polling خودکار نتایج (استاد + دانشجو) ──────────────────
  function startPollResultsPolling(ids) {
    if (!ids || !ids.length) return;
    ids.forEach(id => loadPollResult(id)); // بارگذاری فوری
    clearInterval(_pollTimer);
    _pollTimer = setInterval(() => {
      ids.forEach(id => loadPollResult(id));
    }, POLL_MS);
  }

  // ── رفرش دستی ───────────────────────────────────────────────
  function refreshPolls(ids) {
    ids.forEach(id => loadPollResult(id));
    toast('نتایج آپدیت شد', 'info');
  }
  // برای دانشجو — با رای شخصی
  function startStudentPollPolling(ids, uid) {
    if (!ids || !ids.length) return;
    clearInterval(pollResultsTimer);
    pollResultsTimer = setInterval(()=>{
      ids.forEach(id => loadPollResult(id));
    }, POLL_MS);
    ids.forEach(id => loadPollResult(id));
  }

 async function closePoll(pollId) {
    const r = await api('close_poll', {poll_id: pollId});
    if (r.success) { toast('رای‌گیری بسته شد', 'success'); setTimeout(() => location.reload(), 700); }
    else toast(r.message, 'error');
  }

 async function deletePoll(pollId, btn) {
    if (!confirm('رای‌گیری حذف شود؟')) return;
    const r = await api('delete_poll', {poll_id: pollId});
    if (r.success) { btn.closest('.poll-card').remove(); toast('حذف شد', 'success'); }
    else toast(r.message, 'error');
  }

  /* ═══════════════════════════════════════════════════════════════
     👥  گروه‌بندی
  ═══════════════════════════════════════════════════════════════ */
async function createGroup() {
    const cid   = document.getElementById('cg-class-id')?.value;
    const name  = document.getElementById('cg-name')?.value.trim();
    const color = document.querySelector('[name="cg-color"]:checked')?.value || '#6C63FF';
    if (!name) return toast('نام گروه الزامی است', 'error');
    const r = await api('create_group', {class_id: cid, name, color});
    if (r.success) { toast('گروه ساخته شد ✓', 'success'); closeModal(); setTimeout(() => location.reload(), 700); }
    else toast(r.message, 'error');
  }

  async function autoGroup() {
    const cid  = document.getElementById('ag-class-id')?.value;
    const size = document.getElementById('ag-size')?.value || 3;
    if (!confirm('گروه‌های قبلی حذف و گروه‌بندی جدید انجام می‌شود. ادامه؟')) return;
    const r = await api('auto_group', {class_id: cid, group_size: size});
    if (r.success) { toast(r.message, 'success'); closeModal(); setTimeout(() => location.reload(), 800); }
    else toast(r.message, 'error');
  }

  async function deleteGroup(gid, btn) {
    if (!confirm('گروه و تمام پیام‌هایش حذف شود؟')) return;
    const r = await api('delete_group', {group_id: gid});
    if (r.success) { btn.closest('.group-card').remove(); toast('حذف شد', 'success'); }
    else toast(r.message, 'error');
  }

  function openAssign(gid, name) {
    document.getElementById('assign-gid').value = gid;
    document.getElementById('assign-title').textContent = `✏️ اعضای "${name}"`;
    modal('assign-modal');
  }

  async function saveAssign() {
    const gid  = document.getElementById('assign-gid')?.value;
    const sids = [...document.querySelectorAll('.assign-chk:checked')].map(c => c.value);
    const r = await api('assign_group', {group_id: gid, student_ids: JSON.stringify(sids)});
    if (r.success) { toast('اعضا ذخیره شدند ✓', 'success'); closeModal(); setTimeout(() => location.reload(), 700); }
    else toast(r.message, 'error');
  }


  /* ═══════════════════════════════════════════════════════════════
     💬  چت گروهی
  ═══════════════════════════════════════════════════════════════ */
 let _activeGroupId = null, _chatLastId = 0, _chatTimer = null;

  function openGroupChat(gid, name) {
    _activeGroupId = gid;
    _chatLastId    = 0;
    document.getElementById('chat-group-name').textContent = `💬 ${name}`;
    document.getElementById('chat-box').innerHTML = '';
    modal('group-chat-modal');
    clearInterval(_chatTimer);
    fetchMessages();
    _chatTimer = setInterval(fetchMessages, POLL_MS);
  }

  function closeGroupChat() {
    clearInterval(_chatTimer);
    _chatTimer     = null;
    _activeGroupId = null;
    closeModal();
  }

  async function fetchMessages() {
    if (!_activeGroupId) return;
    const r = await fetch(
      `index.php?page=ajax&action=get_messages&group_id=${_activeGroupId}&last_id=${_chatLastId}`
    ).then(x => x.json()).catch(() => null);

    if (!r || !r.success || !r.messages.length) return;
    _chatLastId = r.last_id;

    const box  = document.getElementById('chat-box');
    const myId = typeof CHAT_MY_UID !== 'undefined' ? CHAT_MY_UID : 0;

    r.messages.forEach(m => {
      const isMe      = +m.sender_id === +myId;
      const isTeacher = +m.is_teacher === 1;
      const div = document.createElement('div');
      div.className = `chat-msg ${isMe ? 'chat-me' : 'chat-other'} ${isTeacher ? 'chat-teacher' : ''}`;
      div.innerHTML = `
        ${!isMe ? `<div class="chat-sender">${m.sender_avatar || '👤'} ${escHtml(m.sender_name)}${isTeacher ? ' 👨‍🏫' : ''}</div>` : ''}
        <div class="chat-bubble">${escHtml(m.content)}</div>
        <div class="chat-time">${(m.created_at || '').slice(11, 16)}</div>`;
      box.appendChild(div);
    });
    box.scrollTop = box.scrollHeight;
  }

  async function sendMsg() {
    if (!_activeGroupId) return;
    const inp  = document.getElementById('chat-input');
    const text = inp?.value.trim();
    if (!text) return;
    inp.value = '';
    const r = await api('send_message', {group_id: _activeGroupId, content: text});
    if (!r.success) { toast(r.message, 'error'); inp.value = text; }
    else fetchMessages();
  }

  function escHtml(s) {
    return String(s)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;')
      .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }


  /* ═══════════════════════════════════════════════════════════════
     ☁️  ابر کلمات
  ═══════════════════════════════════════════════════════════════ */
/* ═══════════════════════════════════════════════════════════════
     ☁️  ابر کلمات — بازنویسی کامل
  ═══════════════════════════════════════════════════════════════ */
  const _wcTimers = {};

  // ── دریافت داده و رسم ───────────────────────────────────────
 async function drawWordcloud(wcId) {
    const canvas = document.getElementById(`wc-canvas-${wcId}`);
    if (!canvas) {
      console.warn(`[WC] canvas wc-canvas-${wcId} پیدا نشد`);
      return;
    }

    let r = null;
    try {
      const res = await fetch(
        `index.php?page=ajax&action=get_wordcloud&wc_id=${wcId}`
      );
      r = await res.json();
    } catch (e) {
      console.error('[WC] fetch error:', e);
      return;
    }

    // لاگ برای دیباگ
    console.log(`[WC id=${wcId}]`, r);

    if (!r || !r.success) {
      console.warn(`[WC] id=${wcId} — ${r?.message}`);
      // نمایش خطا روی canvas
      _drawError(canvas, r?.message || 'خطا در بارگذاری');
      return;
    }

    const words = r.words || [];

    // آپدیت counter
    const counter = document.getElementById(`wc-count-${wcId}`);
    if (counter) counter.textContent = words.length;

    // رسم
    if (typeof WCEngine !== 'undefined') {
      await WCEngine.draw(`wc-canvas-${wcId}`, words);
    } else {
      console.error('[WC] WCEngine تعریف نشده — wordcloud.js لود نشده؟');
      _drawError(canvas, 'خطا: wordcloud.js لود نشده');
    }
  }

  // helper: نمایش پیام خطا روی canvas
  function _drawError(canvas, msg) {
    const ctx = canvas.getContext('2d');
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = 'rgba(15,20,50,0.6)';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = '#FF6584';
    ctx.font = 'bold 15px Vazirmatn, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(msg || 'خطا', canvas.width / 2, canvas.height / 2);
  }


  // ── ارسال کلمه دانشجو ───────────────────────────────────────
  async function submitWord(wcId) {
    const inp  = document.getElementById(`wcw-${wcId}`);
    const word = inp?.value.trim();
    if (!word) return toast('کلمه را وارد کنید', 'error');

    const r = await api('submit_word', {wc_id: wcId, word});
    if (r.success) {
      toast('کلمه ارسال شد ✓', 'success');
      inp.value = '';
      await drawWordcloud(wcId);
      // بعد از ارسال صفحه رو رفرش کن تا badge کلمات آپدیت بشه
      setTimeout(() => location.reload(), 1200);
    } else {
      toast(r.message, 'error');
    }
  }

  // ── رفرش دستی ───────────────────────────────────────────────
  async function refreshWordcloud(wcId) {
    await drawWordcloud(wcId);
    toast('ابر کلمات آپدیت شد', 'info');
  }

  // ── init: رسم اولیه + polling ────────────────────────────────
  function initWordclouds(ids) {
    if (!ids || !ids.length) {
      console.log('[WC] ids خالی است');
      return;
    }

    console.log('[WC] init for ids:', ids);

    // رسم اولیه با کمی تاخیر (فونت + DOM آماده بشن)
    setTimeout(async () => {
      for (const id of ids) {
        await drawWordcloud(id);
      }
    }, 500);

    // polling هر ۴ ثانیه
    ids.forEach(id => {
      clearInterval(_wcTimers[id]);
      _wcTimers[id] = setInterval(() => drawWordcloud(id), 4000);
    });
  }

  async function createWC() {
    const cid    = document.getElementById('wc-class-id')?.value;
    const prompt = document.getElementById('wc-prompt')?.value.trim();
    if (!prompt) return toast('سوال ابر کلمات الزامی است', 'error');
    const r = await api('create_wordcloud', {class_id: cid, prompt});
    if (r.success) {
      toast('ابر کلمات ساخته شد ✓', 'success');
      closeModal();
      setTimeout(() => location.reload(), 800);
    } else {
      toast(r.message, 'error');
    }
  }

  async function closeWC(wcId) {
    const r = await api('close_wordcloud', {wc_id: wcId});
    if (r.success) { toast('بسته شد', 'success'); setTimeout(() => location.reload(), 700); }
    else toast(r.message, 'error');
  }

  async function deleteWC(wcId, btn) {
    if (!confirm('ابر کلمات حذف شود؟')) return;
    const r = await api('delete_wordcloud', {wc_id: wcId});
    if (r.success) { btn.closest('.wc-card').remove(); toast('حذف شد', 'success'); }
    else toast(r.message, 'error');
  }
  
  let pollTimer = null, timerInterval = null;

  async function api(action, data = {}, method = 'POST') {
    try {
      const fd = new FormData();
      fd.append('action', action);
      fd.append('csrf', CSRF);
      Object.entries(data).forEach(([k, v]) => fd.append(k, v));
      const res = method === 'GET'
        ? await fetch(`index.php?page=ajax&action=${action}&${new URLSearchParams(data)}`)
        : await fetch('index.php?page=ajax', { method: 'POST', body: fd });
      return await res.json();
    } catch { return { success: false, message: 'خطای شبکه' }; }
  }

  function toast(msg, type = 'info') {
    const el = document.createElement('div');
    el.className = `toast toast-${type}`;
    el.textContent = msg;
    document.getElementById('toast-container').appendChild(el);
    setTimeout(() => el.remove(), 3500);
  }

  function modal(id) {
    const m = document.getElementById(id);
    if (m) { m.classList.add('open'); m.addEventListener('click', e => { if (e.target === m) closeModal(); }, { once: true }); }
  }
  function closeModal() {
    document.querySelectorAll('.modal.open').forEach(m => m.classList.remove('open'));
  }

  function toFa(n) {
    return String(n).replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹'[d]);
  }

  /* ─── تب‌ها ─────────────────────────────────────────────────── */
  document.addEventListener('click', e => {
    if (e.target.classList.contains('tab')) {
      const tab = e.target.dataset.tab;
      document.querySelectorAll('.tab').forEach(t => t.classList.toggle('active', t.dataset.tab === tab));
      document.querySelectorAll('.tab-content').forEach(c => c.classList.toggle('active', c.id === 'tab-' + tab));
    }
  });

  /* ─── لاگ‌اوت ──────────────────────────────────────────────── */
  async function logout() {
    await api('logout');
    location.href = 'index.php?page=login';
  }

  /* ─── کلاس‌ها ──────────────────────────────────────────────── */
  async function createClass() {
    const name  = document.getElementById('cc-name')?.value.trim();
    const desc  = document.getElementById('cc-desc')?.value.trim() || '';
    const color = document.querySelector('[name="cc-color"]:checked')?.value || '#6C63FF';
    if (!name) return toast('نام کلاس الزامی است', 'error');
    const r = await api('create_class', { name, desc, color });
    if (r.success) { toast('کلاس ساخته شد ✓', 'success'); setTimeout(() => location.reload(), 800); }
    else toast(r.message, 'error');
  }

  async function joinClass() {
    const code = document.getElementById('join-code')?.value.trim();
    if (!code) return toast('کد کلاس را وارد کنید', 'error');
    const r = await api('join_class', { code });
    if (r.success) { toast('به کلاس پیوستید ✓', 'success'); setTimeout(() => location.href = 'index.php?page=my-classes', 900); }
    else toast(r.message, 'error');
  }

  async function joinQuiz() {
    const pin = document.getElementById('quiz-pin')?.value.trim();
    if (pin.length !== 6) return toast('پین ۶ رقمی را وارد کنید', 'error');
    const r = await api('join_session', { pin });
    if (r.success) location.href = `index.php?page=live&session=${r.session_id || ''}`;
    else toast(r.message, 'error');
  }
	async function openGroupAccess(quizId, quizTitle) {
    document.getElementById('ga-quiz-id').value = quizId;

    const list = document.getElementById('ga-groups-list');

    // گروه‌های فعلی این کوییز را بگیر
    const r = await fetch(
      `index.php?page=ajax&action=get_quiz_group_access&quiz_id=${quizId}`
    ).then(x => x.json()).catch(() => null);

    const currentGroupIds = r?.group_ids || [];

    // گروه‌های کلاس از PHP (CLASS_GROUPS_DATA)
    const groups = typeof CLASS_GROUPS_DATA !== 'undefined' ? CLASS_GROUPS_DATA : [];

    if (!groups.length) {
      list.innerHTML = `<div class="empty-state" style="padding:1rem">
        ابتدا از صفحه گروه‌بندی، گروه بسازید.
        <br><a href="index.php?page=groups&class_id=${CLASS_ID_FOR_GA}" class="btn btn-sm btn-outline" style="margin-top:.5rem">رفتن به گروه‌بندی</a>
      </div>`;
    } else {
      list.innerHTML = groups.map(g => `
        <label class="assign-row">
          <input type="checkbox" class="ga-chk" value="${g.id}"
                 ${currentGroupIds.includes(+g.id) ? 'checked' : ''}>
          <span class="gc-dot" style="background:${g.color};width:10px;height:10px;border-radius:50%;display:inline-block"></span>
          <span>${g.name}</span>
          <span class="text-muted" style="font-size:.8rem;margin-right:auto">${g.member_count} نفر</span>
        </label>`).join('');
    }

    modal('group-access-modal');
  }

  async function saveGroupAccess() {
    const quizId  = document.getElementById('ga-quiz-id')?.value;
    const groupIds = [...document.querySelectorAll('.ga-chk:checked')].map(c => +c.value);

    const r = await api('set_quiz_group_access', {
      quiz_id:   quizId,
      group_ids: JSON.stringify(groupIds),
    });

    if (r.success) {
      toast(r.message || 'دسترسی ذخیره شد ✓', 'success');
      closeModal();
      // آپدیت بصری دکمه کوییز
      updateQuizAccessBadge(+quizId, groupIds);
    } else {
      toast(r.message, 'error');
    }
  }

  async function clearGroupAccess() {
    const quizId = document.getElementById('ga-quiz-id')?.value;
    // تیک همه را بردار
    document.querySelectorAll('.ga-chk').forEach(c => c.checked = false);
    const r = await api('set_quiz_group_access', {
      quiz_id:   quizId,
      group_ids: JSON.stringify([]),
    });
    if (r.success) {
      toast('محدودیت گروهی برداشته شد ✓', 'success');
      closeModal();
      updateQuizAccessBadge(+quizId, []);
    } else {
      toast(r.message, 'error');
    }
  }

  /** badge بصری روی کارت کوییز */
  function updateQuizAccessBadge(quizId, groupIds) {
    // دنبال badge قبلی بگرد
    const row = document.querySelector(`.quiz-row[data-qid="${quizId}"]`);
    if (!row) return;
    let badge = row.querySelector('.qa-badge');
    if (!badge) {
      badge = document.createElement('span');
      badge.className = 'qa-badge';
      row.querySelector('.qr-info').appendChild(badge);
    }
    if (groupIds.length) {
      badge.textContent = `🔒 ${groupIds.length} گروه`;
      badge.style.cssText = 'background:rgba(247,151,30,.15);color:var(--warning);padding:.15rem .5rem;border-radius:6px;font-size:.75rem;font-weight:700';
    } else {
      badge.textContent = '🌐 همه';
      badge.style.cssText = 'background:rgba(67,198,172,.1);color:var(--success);padding:.15rem .5rem;border-radius:6px;font-size:.75rem;font-weight:700';
    }
  }
  async function removeMember(classId, studentId, btn) {
    if (!confirm('آیا مطمئن هستید؟')) return;
    const r = await api('remove_member', { class_id: classId, student_id: studentId });
    if (r.success) { btn.closest('.member-row').remove(); toast('حذف شد', 'success'); }
    else toast(r.message, 'error');
  }

  /* ─── کوییزها ──────────────────────────────────────────────── */
  async function createQuiz() {
    const classId = document.getElementById('cq-class-id')?.value;
    const title   = document.getElementById('cq-title')?.value.trim();
    const desc    = document.getElementById('cq-desc')?.value.trim() || '';
    const timer   = document.getElementById('cq-timer')?.value || 30;
    if (!title) return toast('عنوان الزامی است', 'error');
    const r = await api('create_quiz', { class_id: classId, title, desc, timer });
    if (r.success) { toast('کوییز ساخته شد ✓', 'success'); setTimeout(() => location.href = `index.php?page=quiz-builder&id=${r.quiz_id}`, 800); }
    else toast(r.message, 'error');
  }

  async function saveQuizSettings() {
    const qid   = document.getElementById('qs-quiz-id')?.value;
    const title = document.getElementById('qs-title')?.value.trim();
    const desc  = document.getElementById('qs-desc')?.value.trim() || '';
    const timer = document.getElementById('qs-timer')?.value || 30;
    if (!title) return toast('عنوان الزامی است', 'error');
    const r = await api('update_quiz', { quiz_id: qid, title, desc, timer });
    if (r.success) { toast('ذخیره شد ✓', 'success'); closeModal(); setTimeout(() => location.reload(), 700); }
    else toast(r.message, 'error');
  }

  async function deleteQuiz(qid) {
    if (!confirm('کوییز و تمام سوالاتش حذف شود؟')) return;
    const r = await api('delete_quiz', { quiz_id: qid });
    if (r.success) { toast('حذف شد', 'success'); setTimeout(() => location.reload(), 700); }
    else toast(r.message, 'error');
  }

  /* ─── سوالات ────────────────────────────────────────────────── */
  let currentQType = 'multiple';

  function setQType(type) {
    currentQType = type;
    document.querySelectorAll('.tp-btn').forEach(b => b.classList.toggle('active', b.dataset.type === type));
    ['multiple','truefalse','short','ordering'].forEach(t => {
      const el = document.getElementById('q-' + t);
      if (el) el.classList.toggle('hidden', t !== type);
    });
  }

  function addOption() {
    const wrap = document.getElementById('options-wrap');
    const idx  = wrap.querySelectorAll('.opt-row').length;
    const row  = document.createElement('div');
    row.className = 'opt-row';
    row.innerHTML = `<input type="radio" name="correct-opt" value="${idx}"><input type="text" placeholder="گزینه ${idx+1}" class="opt-input">`;
    wrap.appendChild(row);
  }

  function addOrderItem() {
    const wrap = document.getElementById('ordering-wrap');
    const idx  = wrap.querySelectorAll('.ord-row').length + 1;
    const row  = document.createElement('div');
    row.className = 'ord-row';
    row.innerHTML = `<span class="ord-num">${idx}</span><input type="text" placeholder="آیتم ${idx}" class="ord-input">`;
    wrap.appendChild(row);
  }

  // رویداد کلیک برای دکمه‌های ویرایش
  document.addEventListener('click', e => {
    const btn = e.target.closest('.edit-q-btn');
    if (btn) editQuestion(btn.dataset.id, btn.dataset.q);
  });

  function editQuestion(qid, dataStr) {
    try {
      const q = JSON.parse(dataStr);
      document.getElementById('qm-title').textContent  = '✏️ ویرایش سوال';
      document.getElementById('qm-question-id').value  = qid;
      document.getElementById('qm-text').value         = q.question_text || '';
      document.getElementById('qm-points').value       = q.points || 100;
      setQType(q.type || 'multiple');

      if (q.type === 'multiple' && q.options) {
        const wrap = document.getElementById('options-wrap');
        wrap.innerHTML = '';
        q.options.forEach((opt, i) => {
          const row = document.createElement('div'); row.className = 'opt-row';
          row.innerHTML = `<input type="radio" name="correct-opt" value="${i}" ${q.correct_answer==i?'checked':''}><input type="text" class="opt-input" value="${opt.replace(/"/g,'&quot;')}">`;
          wrap.appendChild(row);
        });
      }
      if (q.type === 'truefalse') {
        const tf = document.querySelector(`[name="tf-ans"][value="${q.correct_answer}"]`);
        if (tf) tf.checked = true;
      }
      if (q.type === 'short') {
        const sa = document.getElementById('short-answer');
        if (sa) sa.value = q.correct_answer || '';
      }
      if (q.type === 'ordering' && q.options) {
        const wrap = document.getElementById('ordering-wrap');
        wrap.innerHTML = '';
        q.options.forEach((opt, i) => {
          const row = document.createElement('div'); row.className = 'ord-row';
          row.innerHTML = `<span class="ord-num">${i+1}</span><input type="text" class="ord-input" value="${opt.replace(/"/g,'&quot;')}">`;
          wrap.appendChild(row);
        });
      }
      modal('add-question-modal');
    } catch (e) { toast('خطا در بارگذاری سوال','error'); }
  }

  async function saveQuestion() {
    const quizId     = document.getElementById('qm-quiz-id')?.value;
    const questionId = document.getElementById('qm-question-id')?.value || '';
    const text       = document.getElementById('qm-text')?.value.trim();
    const points     = document.getElementById('qm-points')?.value || 100;
    if (!text) return toast('متن سوال الزامی است', 'error');

    let opts = [], answer = '';
    if (currentQType === 'multiple') {
      const inputs  = document.querySelectorAll('.opt-input');
      const correct = document.querySelector('[name="correct-opt"]:checked');
      opts   = [...inputs].map(i => i.value.trim()).filter(Boolean);
      if (opts.length < 2) return toast('حداقل ۲ گزینه لازم است', 'error');
      if (!correct) return toast('پاسخ صحیح را انتخاب کنید', 'error');
      answer = String(correct.value); // مهم: 0 رو به string تبدیل کن
    } else if (currentQType === 'truefalse') {
      const tf = document.querySelector('[name="tf-ans"]:checked');
      if (!tf) return toast('پاسخ صحیح را انتخاب کنید', 'error');
      answer = tf.value;
    } else if (currentQType === 'short') {
      answer = document.getElementById('short-answer')?.value.trim();
      if (!answer) return toast('پاسخ الزامی است', 'error');
      // ذخیره پاسخ خام — مقایسه ۷۰٪ در functions.php
    } else if (currentQType === 'ordering') {
      const inputs = document.querySelectorAll('.ord-input');
      opts   = [...inputs].map(i => i.value.trim()).filter(Boolean);
      if (opts.length < 2) return toast('حداقل ۲ آیتم لازم است', 'error');
      answer = opts.join('||');
    }

    const r = await api('save_question', {
      quiz_id: quizId, question_id: questionId,
      type: currentQType, text, points,
      options_json: JSON.stringify(opts), answer
    });
    if (r.success) {
      toast('سوال ذخیره شد ✓', 'success');
      closeModal();
      setTimeout(() => location.reload(), 600);
    } else toast(r.message, 'error');
  }

  async function deleteQuestion(qid, btn) {
    if (!confirm('سوال حذف شود؟')) return;
    const r = await api('delete_question', { question_id: qid });
    if (r.success) { btn.closest('.q-item').remove(); toast('حذف شد', 'success'); }
    else toast(r.message, 'error');
  }

  /* ─── حضور غیاب ─────────────────────────────────────────────── */
  function setAtt(btn) {
    const row = btn.closest('.att-row');
    row.querySelectorAll('.att-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
  }

  async function saveAttendance(classId, date) {
    const rows = [];
    document.querySelectorAll('.att-row').forEach(row => {
      const sid    = row.dataset.sid;
      const active = row.querySelector('.att-btn.active');
      const note   = row.querySelector('.att-note')?.value.trim() || '';
      if (sid) rows.push({ student_id: sid, status: active?.dataset.status || 'absent', note });
    });
    const r = await api('save_attendance', { class_id: classId, date, rows: JSON.stringify(rows) });
    if (r.success) toast('حضور و غیاب ذخیره شد ✓', 'success');
    else toast(r.message, 'error');
  }

  /* ─── اجرای کوییز (استاد) ───────────────────────────────────── */
  let sessionId = null, totalPlayers = 0, playerPollTimer = null;

  async function startSession(quizId) {
    const r = await api('start_session', { quiz_id: quizId });
    if (!r.success) return toast(r.message, 'error');
    sessionId = r.session_id;
    document.getElementById('pin-display').textContent   = r.pin;
    document.getElementById('gen-pin-btn').style.display = 'none';
    document.getElementById('start-btn').disabled        = false;
    toast('پین تولید شد — منتظر بازیکنان باشید', 'info');
    pollPlayers();
  }

  function pollPlayers() {
    if (!sessionId) return;
    playerPollTimer = setInterval(async () => {
      const r = await fetch(`index.php?page=ajax&action=get_players&session_id=${sessionId}`).then(x => x.json());
      if (!r.success) return;
      const players = r.players || [];
      totalPlayers  = players.length;
      document.getElementById('player-count').textContent  = toFa(totalPlayers);
      const wrap = document.getElementById('player-bubbles');
      wrap.innerHTML = players.slice(-20).map(p => `<span class="pb-item">${p.avatar} ${p.name}</span>`).join('');
    }, POLL_MS);
  }

  async function startQuiz() {
    if (!sessionId) return toast('ابتدا پین تولید کنید', 'error');
    clearInterval(playerPollTimer);
    await advanceQuestion();
  }

  async function advanceQuestion() {
    if (!sessionId) return toast('سشن فعالی وجود ندارد','error');
    clearInterval(timerInterval);
	_timerDone = false;
    const r = await api('advance_question', { session_id: sessionId });
    if (r.finished) {
      showScreen('run-finished');
      loadFinalLeaderboard();
      return;
    }
    if (!r.success) return toast(r.message,'error');
    // poll برای نمایش سوال
    startTeacherPoll();
  }

  async function showResults() {
    if (!sessionId) return;
    clearInterval(timerInterval);
    await api('show_results', { session_id: sessionId });
    startTeacherPoll();
  }

  async function endSession() {
    if (!sessionId) return;
    clearInterval(timerInterval); clearInterval(pollTimer);
    await api('end_session', { session_id: sessionId });
    showScreen('run-finished');
    loadFinalLeaderboard();
  }

  function startTeacherPoll() {
    clearInterval(pollTimer);
    pollTimer = setInterval(fetchTeacherState, POLL_MS);
    fetchTeacherState();
  }
let _timerDone = false;

  async function fetchTeacherState() {
    if (!sessionId) return;
    const r = await fetch(`index.php?page=ajax&action=get_state&session_id=${sessionId}`).then(x => x.json());
    if (!r.success) return;
    const d = r;
    totalPlayers = d.player_count || 0;

    if (d.status === 'question' && d.question) {
      showScreen('run-question');
      document.getElementById('rq-num').textContent     = toFa(d.current_q);
      document.getElementById('rq-total').textContent   = toFa(d.total_questions);
      document.getElementById('run-q-text').textContent = d.question.text;
      document.getElementById('ans-count').textContent  = toFa(d.answer_count || 0);
      document.getElementById('total-players').textContent = toFa(totalPlayers);
      renderTeacherOptions(d.question);
if (!timerInterval && !_timerDone) startTimerUI(d.timer_per_q, d.question_started_at, 0, null);
    }
    else if (d.status === 'results') {
      clearInterval(timerInterval); timerInterval = null;
      showScreen('run-results');
      if (d.question_stats) renderResultsChart(d.question_stats);
      if (d.leaderboard)    renderLeaderboard(d.leaderboard, 'run-leaderboard');
    }
    else if (d.status === 'finished') {
      clearInterval(pollTimer); clearInterval(timerInterval);
      showScreen('run-finished');
      if (d.leaderboard) renderLeaderboard(d.leaderboard, 'final-leaderboard');
    }
  }

  function renderTeacherOptions(q) {
    const wrap = document.getElementById('run-options');
    const icons = ['🔴','🔵','🟡','🟢','🟣','🟠'];
    let html = '';
    if (q.type === 'multiple' && q.options) {
      html = q.options.map((o,i) => `<div class="run-option ${String(i)===String(q.answer)?'correct':''}">${icons[i]} ${o}</div>`).join('');
    } else if (q.type === 'truefalse') {
      html = `<div class="run-option ${q.answer==='true'?'correct':''}">✅ درست</div><div class="run-option ${q.answer==='false'?'correct':''}">❌ غلط</div>`;
    } else if (q.type === 'short') {
      html = `<div class="run-option correct">✏️ پاسخ: ${q.answer}</div>`;
    } else if (q.type === 'ordering' && q.options) {
      html = `<div class="run-option" style="grid-column:1/-1">🔢 ترتیب صحیح: ${q.options.join(' → ')}</div>`;
    }
    wrap.innerHTML = html;
  }

  function renderResultsChart(stats) {
    const wrap = document.getElementById('results-chart');
    if (!stats.length) return;
    const max = Math.max(...stats.map(s => +s.cnt), 1);
    const colors = ['var(--opt-r)','var(--opt-b)','var(--opt-y)','var(--opt-g)'];
    wrap.innerHTML = stats.map((s,i) => `
      <div class="rbc-row">
        <div class="rbc-label">${s.answer}</div>
        <div class="rbc-bar" style="width:${(s.cnt/max*100)}%;background:${colors[i%4]}"></div>
        <div class="rbc-cnt">${toFa(s.cnt)} نفر</div>
      </div>`).join('');
  }

  async function loadFinalLeaderboard() {
    const r = await fetch(`index.php?page=ajax&action=get_state&session_id=${sessionId}`).then(x => x.json());
    if (r.leaderboard) renderLeaderboard(r.leaderboard, 'final-leaderboard');
  }

  /* ─── اجرای کوییز (دانش‌آموز) ──────────────────────────────── */
  let myScore = 0, mySessionId = null, answeredQuestion = null;

  function initLiveStudent() {
    if (typeof LIVE_SESSION_ID === 'undefined') return;
    mySessionId = LIVE_SESSION_ID;
    startStudentPoll();
  }

  function startStudentPoll() {
    clearInterval(pollTimer);
    pollTimer = setInterval(fetchStudentState, POLL_MS);
    fetchStudentState();
  }

  async function fetchStudentState() {
    if (!mySessionId) return;
    const r = await fetch(`index.php?page=ajax&action=get_state&session_id=${mySessionId}&uid=${typeof MY_UID!=='undefined'?MY_UID:''}`).then(x => x.json());
    if (!r.success) return;

    if (r.status === 'waiting') {
      showLiveScreen('live-wait');
    }
    else if (r.status === 'question' && r.question) {
     const qid = r.question.id;
      // متن و شماره سوال همیشه آپدیت بشه
      document.getElementById('lq-num').textContent      = toFa(r.current_q);
      document.getElementById('live-q-text').textContent = r.question.text;

      if (answeredQuestion !== qid) {
        document.getElementById('answer-feedback')?.classList.add('hidden');
        showLiveScreen('live-question');
        // گزینه‌ها فقط برای سوال جدید بازسازی بشن

renderStudentOptions(r.question, r.already_answered);
if (!r.already_answered && !timerInterval) startTimerUI(r.timer_per_q, r.question_started_at, qid, r.question);
        else { clearInterval(timerInterval); timerInterval = null; }
      }
      if (r.my_position) {
        myScore = r.my_position.total_score || 0;
        document.getElementById('my-score').textContent = toFa(myScore);
      }
    }
    else if (r.status === 'results') {
      clearInterval(timerInterval); timerInterval = null;
      showLiveScreen('live-results');
      if (r.leaderboard) renderLeaderboard(r.leaderboard, 'live-leaderboard');
      if (r.my_position) {
        document.getElementById('my-position').innerHTML =
          `رتبه شما: <strong>${toFa(r.my_position.pos)}</strong> | امتیاز: <strong>${toFa(r.my_position.total_score)}</strong>`;
      }
      answeredQuestion = null;
    }
    else if (r.status === 'finished') {
      clearInterval(pollTimer); clearInterval(timerInterval);
      showLiveScreen('live-finished');
      if (r.leaderboard) renderLeaderboard(r.leaderboard, 'final-lb');
      if (r.my_position) {
        document.getElementById('my-final').textContent = `امتیاز نهایی شما: ${toFa(r.my_position.total_score)} | رتبه: ${toFa(r.my_position.pos)}`;
      }
      spawnConfetti();
    }
  }

  // ترتیب shuffle فقط یک بار برای هر سوال جدید ذخیره میشه
  let _shuffledOpts = null, _lastShuffleQid = null;
  let _selectedOrderItem = null;

  function renderStudentOptions(q, alreadyAnswered) {
    const wrap  = document.getElementById('live-options');
    const icons = ['🔴','🔵','🟡','🟢','🟣','🟠'];
    let html = '';
    if (q.type === 'multiple' && q.options) {
      html = q.options.map((opt,i) => `<button class="live-opt ${alreadyAnswered?'answered':''}" onclick="QL.submitAns(${q.id},${i},'${mySessionId}')">${icons[i]} ${opt}</button>`).join('');
    } else if (q.type === 'truefalse') {
      html = `<button class="live-opt tf-option ${alreadyAnswered?'answered':''}" onclick="QL.submitAns(${q.id},'true','${mySessionId}')">✅ درست</button>
              <button class="live-opt tf-option ${alreadyAnswered?'answered':''}" onclick="QL.submitAns(${q.id},'false','${mySessionId}')">❌ غلط</button>`;
    } else if (q.type === 'short') {
      // input رو فقط یک بار می‌سازیم تا کیبورد موبایل بسته نشه
      if (!document.getElementById('short-ans-input')) {
        html = `<div class="short-input-wrap" style="grid-column:1/-1">
          <input id="short-ans-input" type="text" placeholder="پاسخ خود را بنویسید..." ${alreadyAnswered?'disabled':''} autocomplete="off">
          <button id="short-ans-btn" class="btn btn-primary" ${alreadyAnswered?'disabled':''}>ارسال ✓</button>
        </div>`;
        wrap.innerHTML = html;
        document.getElementById('short-ans-btn').onclick = () => {
          const val = document.getElementById('short-ans-input').value;
          QL.submitAns(q.id, val, mySessionId);
        };
        return;
      }
      return; // input قبلاً هست، بازسازی نکن
       } else if (q.type === 'ordering' && q.options) {
      // اگر قبلاً برای این سوال رندر شده، دیگه بازسازی نکن
      if (_lastShuffleQid === q.id && document.getElementById('ord-list')) {
        return;
      }
      if (_lastShuffleQid !== q.id) {
        _shuffledOpts      = [...q.options].sort(() => Math.random() - 0.5);
        _lastShuffleQid    = q.id;
        _selectedOrderItem = null;
      }
      html = `<div class="ordering-list" id="ord-list" style="grid-column:1/-1">
        ${_shuffledOpts.map((o, i) => `
          <div class="ordering-item" data-val="${o.replace(/"/g,'&quot;')}" onclick="QL.selectOrderItem(this)">
            <span class="ord-num">${i + 1}</span>
            <span class="ord-text">${o}</span>
          </div>`).join('')}
      </div>
      <div style="grid-column:1/-1;display:flex;gap:.5rem;margin-top:.5rem">
        <button class="btn btn-ghost btn-sm" onclick="QL.resetOrdering()">↺ ریست</button>
        <button class="btn btn-primary" onclick="QL.submitOrdering(${q.id},'${mySessionId}')">ثبت ترتیب ✓</button>
      </div>`;
      wrap.innerHTML = html;
      return; // بدون initDragDrop
    }
    wrap.innerHTML = html;
    // خط   if (q.type === 'ordering') initDragDrop();   رو حذف کن

  }

  async function submitAns(qid, ans, sid) {
    if (answeredQuestion === qid) return;
    answeredQuestion = qid;
    document.querySelectorAll('.live-opt').forEach(b => b.classList.add('answered'));
    const r = await api('submit_answer', { session_id: sid, question_id: qid, answer: String(ans) });
    if (!r.success) return;
    const fb = document.getElementById('answer-feedback');
    if (r.is_correct) {
      fb.className = 'fb-correct'; fb.textContent = `✅ درست! +${toFa(r.score)} امتیاز`;
      myScore += r.score;
      document.getElementById('my-score').textContent = toFa(myScore);
    } else {
      fb.className = 'fb-wrong'; fb.textContent = `❌ اشتباه`;
    }
    fb.classList.remove('hidden');
  }


  function selectOrderItem(el) {
    if (_selectedOrderItem === null) {
      _selectedOrderItem = el;
      el.classList.add('selected');
    } else if (_selectedOrderItem === el) {
      el.classList.remove('selected');
      _selectedOrderItem = null;
    } else {
      // swap
      const a = _selectedOrderItem, b = el;
      const tmpText = a.querySelector('.ord-text').textContent;
      const tmpVal  = a.dataset.val;
      a.querySelector('.ord-text').textContent = b.querySelector('.ord-text').textContent;
      a.dataset.val = b.dataset.val;
      b.querySelector('.ord-text').textContent = tmpText;
      b.dataset.val = tmpVal;
      a.classList.remove('selected');
      _selectedOrderItem = null;
      // آپدیت شماره‌ها
      document.querySelectorAll('#ord-list .ordering-item')
        .forEach((item, i) => item.querySelector('.ord-num').textContent = i + 1);
    }
  }

  function resetOrdering() {
    if (!_shuffledOpts) return;
    document.querySelectorAll('#ord-list .ordering-item').forEach((item, i) => {
      item.querySelector('.ord-text').textContent = _shuffledOpts[i];
      item.dataset.val = _shuffledOpts[i];
    });
    if (_selectedOrderItem) { _selectedOrderItem.classList.remove('selected'); _selectedOrderItem = null; }
  }

  function submitOrdering(qid, sid) {
    const items = [...document.querySelectorAll('#ord-list .ordering-item')];
    const ans   = items.map(i => i.dataset.val).join('||');
    submitAns(qid, ans, sid);
  }

  /* ─── تایمر ─────────────────────────────────────────────────── */
// ─── این تابع رو کامل پیدا کن و جایگزین کن ───────────────────
// تابع قدیمی: startTimerUI(seconds, startedAt, qid, question)
// تابع جدید زیر هم تایمر استاد هم دانشجو رو مدیریت میکنه

// محتوای داخل startTimerUI رو کامل با این عوض کن
// signature دست نخوره: function startTimerUI(seconds, startedAt, qid, question)

  function startTimerUI(seconds, startedAt, qid, question) {
    clearInterval(timerInterval);

    // زمان گذشته رو از PHP timestamp بگیر (اگه نبود از 0 شروع کن)

const elapsed = (startedAt && typeof startedAt === 'number')
  ? Math.floor(Date.now() / 1000) + 9000 - startedAt
  : 0;
    let remaining = Math.max(0, seconds - elapsed);

    const circumf = 283;

    function update() {
      const r = Math.max(0, remaining);

      // دانشجو
      const timerVal = document.getElementById('live-timer');
      const ringFill = document.getElementById('ring-fill');
      if (timerVal) timerVal.textContent = toFa(r);
      if (ringFill) {
        const ratio = seconds > 0 ? r / seconds : 0;
        ringFill.style.strokeDashoffset = circumf * (1 - ratio);
        ringFill.style.stroke = ratio > .5 ? 'var(--success)' : ratio > .25 ? 'var(--warning)' : 'var(--danger)';
      }

      // استاد
      const barFill = document.getElementById('timer-fill');
      const barVal  = document.getElementById('timer-val');
      if (barFill) barFill.style.width = `${seconds > 0 ? (r / seconds) * 100 : 0}%`;
      if (barVal)  barVal.textContent  = toFa(r);

      if (remaining <= 0) {
clearInterval(timerInterval);
timerInterval = null;
_timerDone    = true;
answeredQuestion = qid;
        return;
      }
      remaining--;
    }

    update();
    timerInterval = setInterval(update, 1000);
  }

// ─── تابع startLiveTimer رو کامل حذف کن ──────────────────────
// (تابعی که شروعش اینه:  function startLiveTimer(seconds, ...)
//  دیگه لازم نیست و با startTimerUI تداخل داره)

  function startLiveTimer(seconds, startedAt, qid, question) {
    startTimerUI(seconds, startedAt, qid, question);
    // Teacher timer bar
    const fill = document.getElementById('timer-fill');
    const val  = document.getElementById('timer-val');
    if (!fill && !val) return;
	const serverStart = startedAt ? new Date(startedAt.replace(' ', 'T')).getTime() : Date.now();
    const elapsed     = Math.floor((Date.now() - serverStart) / 1000);
    let remaining     = Math.max(0, seconds - elapsed);
    const t2 = setInterval(() => {
      if (fill) fill.style.width = `${(remaining / seconds) * 100}%`;
      if (val) val.textContent = toFa(remaining);
      remaining--;
      if (remaining < 0) clearInterval(t2);
    }, 1000);
  }

  /* ─── لیدربورد ──────────────────────────────────────────────── */
  function renderLeaderboard(data, targetId) {
    const wrap  = document.getElementById(targetId);
    if (!wrap) return;
    const medals = ['🥇','🥈','🥉'];
    wrap.innerHTML = `<div class="lb-title">🏆 لیدربورد</div>` +
      data.map((p, i) => `
        <div class="lb-row">
          <div class="lb-rank">${medals[i] || toFa(i+1)}</div>
          <div class="lb-av">${p.avatar}</div>
          <div class="lb-name">${p.name}</div>
          <div class="lb-score">${toFa(p.total_score)}</div>
        </div>`).join('');
  }

  /* ─── confetti ───────────────────────────────────────────────── */
  function spawnConfetti() {
    const wrap   = document.getElementById('confetti-wrap');
    if (!wrap) return;
    const colors = ['#6C63FF','#FF6584','#43C6AC','#F7971E','#2196F3','#E91E63'];
    for (let i = 0; i < 80; i++) {
      const el = document.createElement('div');
      el.className = 'confetti-piece';
      el.style.cssText = `left:${Math.random()*100}%;background:${colors[~~(Math.random()*colors.length)]};
        width:${6+Math.random()*8}px;height:${6+Math.random()*8}px;
        animation-duration:${2+Math.random()*3}s;animation-delay:${Math.random()*2}s;`;
      wrap.appendChild(el);
    }
  }

  /* ─── drag & drop ترتیبی ─────────────────────────────────────── */
  function initDragDrop() {
    const list = document.getElementById('ord-list');
    if (!list) return;
    let dragged = null;
    list.addEventListener('dragstart', e => { dragged = e.target.closest('.ordering-item'); if (dragged) dragged.classList.add('dragging'); });
    list.addEventListener('dragend',   e => { if (dragged) dragged.classList.remove('dragging'); dragged = null; });
    list.addEventListener('dragover',  e => {
      e.preventDefault();
      const over = e.target.closest('.ordering-item');
      if (over && over !== dragged) list.insertBefore(dragged, over.nextSibling);
    });
  }

  /* ─── کمک‌کار صفحه‌ها ──────────────────────────────────────── */
  function showScreen(id) {
    document.querySelectorAll('.run-screen').forEach(s => s.classList.toggle('active', s.id === id));
  }
  function showLiveScreen(id) {
    document.querySelectorAll('.live-screen').forEach(s => s.classList.toggle('active', s.id === id));
  }

  /* ─── init ──────────────────────────────────────────────────── */
  window.addEventListener('DOMContentLoaded', () => {
    // Tab default
    const firstTab = document.querySelector('.tab');
    if (firstTab && !document.querySelector('.tab.active')) firstTab.classList.add('active');
    const firstContent = document.querySelector('.tab-content');
    if (firstContent && !document.querySelector('.tab-content.active')) firstContent.classList.add('active');
    // Live student
    if (typeof LIVE_SESSION_ID !== 'undefined' && !IS_TEACHER) initLiveStudent();
    // Teacher run page auto init
    if (typeof IS_TEACHER !== 'undefined' && IS_TEACHER && typeof RUN_QUIZ_ID !== 'undefined') {
      // Wait for teacher to click "تولید پین"
    }
  });

  return {
    // عمومی
    modal, closeModal, toast, logout,
    // کلاس
    createClass, joinClass, joinQuiz, removeMember,
    // کوییز
    createQuiz, saveQuizSettings, deleteQuiz,
    // سوال
    setQType, addOption, addOrderItem, editQuestion, saveQuestion, deleteQuestion,
    // حضور
    setAtt, saveAttendance,
    // اجرای کوییز (استاد)
    startSession, startQuiz, advanceQuestion, showResults, endSession,
	
   // 🗳️ رای‌گیری
    addPollOption, createPoll, castVote, closePoll, deletePoll,
    startPollResultsPolling, startStudentPollPolling,
    refreshPolls,

    // 👥 گروه‌بندی
    createGroup, autoGroup, deleteGroup, openAssign, saveAssign,

    // 💬 چت
    openGroupChat, closeGroupChat, sendMsg,

    // ☁️ ابر کلمات
    createWC, submitWord, closeWC, deleteWC,
    initWordclouds, refreshWordcloud,
	openGroupAccess, saveGroupAccess, clearGroupAccess,
    // اجرای کوییز (دانش‌آموز)
	submitAns, submitOrdering, selectOrderItem, resetOrdering,  };
})();