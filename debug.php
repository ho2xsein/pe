<?php
// ================================================================
// debug_wc.php — این فایل رو در کنار بقیه فایل‌ها بذار
// بعد برو به:  http://localhost/debug_wc.php?wc_id=1
// ================================================================
require_once __DIR__ . '/functions.php';

$wcId  = (int)($_GET['wc_id'] ?? 1);
$words = getWordcloudData($wcId);
$wc    = getWordcloud($wcId);

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<title>Debug WordCloud</title>
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700;900&display=swap" rel="stylesheet">
<style>
  body { background:#1a1a2e; color:#fff; font-family:Vazirmatn,sans-serif; padding:2rem; }
  pre  { background:#0f0f1a; padding:1rem; border-radius:8px; font-size:.85rem; direction:ltr; }
  canvas { border:1px solid #333; display:block; margin:1rem 0; }
  .ok  { color:#43C6AC; } .err { color:#FF6584; }
</style>
</head>
<body>

<h2>🔍 Debug ابر کلمات — wc_id = <?= $wcId ?></h2>

<!-- ۱. بررسی داده از PHP -->
<h3>۱. داده از دیتابیس (PHP)</h3>
<?php if (!$wc): ?>
  <p class="err">❌ wordcloud با id=<?= $wcId ?> پیدا نشد!</p>
  <p>ابر کلمات موجود:</p>
  <pre><?php
    $all = db()->query("SELECT id, prompt, status FROM wordclouds LIMIT 10")->fetchAll();
    print_r($all);
  ?></pre>
<?php else: ?>
  <p class="ok">✅ wordcloud پیدا شد</p>
  <pre><?php print_r($wc); ?></pre>
  <h4>کلمات (<?= count($words) ?> عدد):</h4>
  <pre><?php print_r($words); ?></pre>
<?php endif; ?>

<!-- ۲. بررسی API endpoint -->
<h3>۲. تست API endpoint</h3>
<pre id="api-result">در حال بررسی...</pre>

<!-- ۳. Canvas تست -->
<h3>۳. Canvas رسم مستقیم</h3>
<canvas id="test-canvas" width="800" height="300"></canvas>
<p id="canvas-status">در حال رسم...</p>

<script>
// ── تست API ─────────────────────────────────────────────────
async function testAPI() {
  const pre = document.getElementById('api-result');
  try {
    const r = await fetch(`index.php?page=ajax&action=get_wordcloud&wc_id=<?= $wcId ?>`);
    const text = await r.text();
    pre.textContent = 'HTTP ' + r.status + '\n\n' + text;
    try {
      const json = JSON.parse(text);
      if (json.success) {
        pre.style.color = '#43C6AC';
        pre.textContent += '\n\n✅ JSON valid — words: ' + (json.words||[]).length;
        return json.words || [];
      } else {
        pre.style.color = '#FF6584';
        pre.textContent += '\n\n❌ success=false: ' + json.message;
      }
    } catch(e) {
      pre.style.color = '#FF6584';
      pre.textContent += '\n\n❌ JSON parse error: ' + e.message;
    }
  } catch(e) {
    pre.style.color = '#FF6584';
    pre.textContent = '❌ fetch error: ' + e.message;
  }
  return [];
}

// ── رسم مستقیم روی canvas ────────────────────────────────────
async function drawDirect(words) {
  const status = document.getElementById('canvas-status');
  const canvas = document.getElementById('test-canvas');
  const ctx    = canvas.getContext('2d');
  const W = canvas.width, H = canvas.height;

  // پس‌زمینه
  ctx.fillStyle = '#0f1030';
  ctx.fillRect(0, 0, W, H);

  // صبر برای فونت
  status.textContent = '⏳ منتظر لود فونت...';
  try {
    await document.fonts.load('bold 30px Vazirmatn');
    status.textContent = '✅ فونت لود شد';
  } catch(e) {
    status.textContent = '⚠️ فونت لود نشد (' + e + ') — ادامه با فونت پیش‌فرض';
  }

  if (!words || !words.length) {
    ctx.fillStyle = 'rgba(255,255,255,.4)';
    ctx.font = 'bold 20px Vazirmatn, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText('داده‌ای وجود ندارد', W/2, H/2);
    status.textContent += ' | ❌ words خالی است';
    return;
  }

  const COLORS = ['#6C63FF','#FF6584','#43C6AC','#F7971E','#2196F3','#E91E63'];
  const maxW   = Math.max(...words.map(w => +w.weight));

  // رسم ساده — بدون spiral فقط برای تست
  let x = 20, y = 50;
  words.forEach((item, i) => {
    const size = 14 + Math.round((+item.weight / maxW) * 36);
    ctx.font      = `bold ${size}px Vazirmatn, sans-serif`;
    ctx.fillStyle = COLORS[i % COLORS.length];
    ctx.textAlign    = 'left';
    ctx.textBaseline = 'top';

    const tw = ctx.measureText(item.word).width;
    if (x + tw > W - 20) { x = 20; y += size + 14; }
    if (y > H - 40) return;

    ctx.fillText(item.word, x, y);
    x += tw + 18;
  });

  status.textContent += ` | ✅ ${words.length} کلمه رسم شد`;
}

// ── اجرا ─────────────────────────────────────────────────────
(async () => {
  const words = await testAPI();
  await drawDirect(words);
})();
</script>

<!-- ۴. تست session -->
<h3>۴. وضعیت session</h3>
<pre><?php
session_start();
echo "uid  = " . ($_SESSION['uid']   ?? 'ندارد') . "\n";
echo "role = " . ($_SESSION['urole'] ?? 'ندارد') . "\n";
echo "wc_id passed = " . $wcId . "\n";
?></pre>

</body>
</html>