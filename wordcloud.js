// ================================================================
// wordcloud.js  — موتور ابر کلمات بدون کتابخانه خارجی
// در <head> یا قبل از scripts.js لود کن:
// <script src="wordcloud.js"></script>
// ================================================================

const WCEngine = (() => {

  const COLORS = [
    '#6C63FF','#FF6584','#43C6AC','#F7971E',
    '#2196F3','#E91E63','#9C27B0','#00BCD4',
    '#8BC34A','#FF5722','#607D8B','#FFC107'
  ];

  // ── فونت فارسی رو مطمئن بشیم لود شده ──────────────────────
  async function ensureFont() {
    try {
      await document.fonts.load('bold 20px Vazirmatn');
    } catch(e) {}
  }

  // ── رسم اصلی ────────────────────────────────────────────────
  async function draw(canvasId, words) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;

    await ensureFont();

    const ctx  = canvas.getContext('2d');
    const W    = canvas.width;
    const H    = canvas.height;

    // پاک‌کردن
    ctx.clearRect(0, 0, W, H);

    // پس‌زمینه
    ctx.fillStyle = 'rgba(15,20,50,0.6)';
    ctx.fillRect(0, 0, W, H);

    if (!words || !words.length) {
      ctx.fillStyle = 'rgba(255,255,255,0.3)';
      ctx.font = 'bold 16px Vazirmatn, sans-serif';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText('هنوز کلمه‌ای ارسال نشده', W / 2, H / 2);
      return;
    }

    const maxWeight = Math.max(...words.map(w => +w.weight));

    // محاسبه اندازه‌ها
    const items = words.map((w, i) => {
      const ratio    = maxWeight > 0 ? +w.weight / maxWeight : 0.3;
      const fontSize = Math.round(13 + ratio * 42); // 13px - 55px
      return {
        text      : w.word,
        weight    : +w.weight,
        fontSize,
        color     : COLORS[i % COLORS.length],
      };
    });

    // مرتب از بزرگ به کوچک
    items.sort((a, b) => b.fontSize - a.fontSize);

    const placed = []; // {x, y, w, h}[]

    for (const item of items) {
      ctx.font = `bold ${item.fontSize}px Vazirmatn, sans-serif`;
      const tw = ctx.measureText(item.text).width;
      const th = item.fontSize;

      const pos = findPosition(W, H, tw, th, placed);
      if (!pos) continue; // جا نبود

      ctx.fillStyle = item.color;
      ctx.textAlign    = 'left';
      ctx.textBaseline = 'top';
      ctx.fillText(item.text, pos.x, pos.y);

      placed.push({ x: pos.x, y: pos.y, w: tw, h: th });
    }
  }

  // ── پیدا کردن جای خالی (spiral از مرکز) ────────────────────
  function findPosition(W, H, tw, th, placed) {
    const cx   = W / 2;
    const cy   = H / 2;
    const maxR = Math.max(W, H);
    const step = 0.22;   // زاویه هر قدم (رادیان)
    const rInc = 2.5;    // رشد شعاع

    let angle = 0;
    let r     = 0;

    for (let i = 0; i < 2000; i++) {
      // شعاع رشد می‌کنه به‌صورت مارپیچ
      r     = rInc * (angle / (2 * Math.PI));
      angle += step;

      // موقعیت مرکز کلمه
      const cx2 = cx + r * Math.cos(angle);
      const cy2 = cy + r * Math.sin(angle);

      // گوشه چپ-بالا
      const x = cx2 - tw / 2;
      const y = cy2 - th / 2;

      // چک مرز canvas
      if (x < 4 || x + tw > W - 4 || y < 4 || y + th > H - 4) continue;

      // چک تداخل با کلمات قبلی
      if (!overlaps(x, y, tw, th, placed)) {
        return { x, y };
      }
    }
    return null; // جای خالی پیدا نشد
  }

  // ── بررسی تداخل AABB ────────────────────────────────────────
  function overlaps(x, y, w, h, placed) {
    const pad = 5;
    for (const p of placed) {
      if (
        x - pad < p.x + p.w &&
        x + w + pad > p.x   &&
        y - pad < p.y + p.h &&
        y + h + pad > p.y
      ) return true;
    }
    return false;
  }

  return { draw };
})();