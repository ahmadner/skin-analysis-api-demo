<?php
require_once __DIR__ . '/db.php';
skin_db();
demo_head('Skin Analysis API (demo) | Laravel-style REST API with token auth', 'Interactive console for a bilingual (Arabic/English) REST API that turns a face photo into skin insights. Token auth, validation, rate limiting. Built by Ahmad Nueirat.', '#be185d');
?>
<?php demo_banner('skinapi', 'REST JSON API · Bearer tokens (hashed) · Validation · Rate limiting · AR/EN · GD image analysis'); ?>
<header class="topnav">
  <div class="wrap">
    <a class="brand" href="./"><span class="brand-mark">◎</span> Skin Analysis API</a>
    <nav><a href="#console" class="active">Console</a><a href="#reference">API reference</a><a href="api/v1/" target="_blank">/api/v1</a></nav>
  </div>
</header>

<main class="wrap">
  <section class="hero">
    <h1>Upload a face photo, get structured skin insights as JSON.</h1>
    <p>This is the backend of a mobile app I built: a REST API with token login, social sign-in in production, and answers in Arabic or English. Try it right here. The photo is analysed in memory and never saved.</p>
  </section>

  <section id="console" class="grid" style="grid-template-columns:1fr 1.15fr;align-items:start">
    <div class="stack">
      <div class="card">
        <div class="row between"><h3 style="margin:0">1 · Authenticate</h3><span class="badge" id="auth-state">No token</span></div>
        <p class="small muted">POST /api/v1/auth/login returns a Bearer token. Only its SHA-256 hash is stored.</p>
        <div class="grid" style="grid-template-columns:1fr 1fr;gap:8px">
          <input id="email" value="demo@example.com" aria-label="Email">
          <input id="password" value="demo1234" type="password" aria-label="Password">
        </div>
        <div class="row" style="margin-top:10px">
          <button class="btn" id="btn-login">Log in</button>
          <button class="btn ghost" id="btn-register">Register new</button>
          <button class="btn ghost" id="btn-me">GET /me</button>
        </div>
        <div class="row small muted" style="margin-top:10px"><span>Social login in production:</span><span class="badge gray">Google</span><span class="badge gray">Facebook</span></div>
      </div>

      <div class="card">
        <div class="row between"><h3 style="margin:0">2 · Analyse a photo</h3>
          <div class="row"><label class="small" style="margin:0">Response language</label>
            <select id="lang" style="width:auto"><option value="en">English</option><option value="ar">العربية</option></select></div>
        </div>
        <p class="small muted">POST /api/v1/analyses, multipart/form-data, field <code>image</code> (JPG/PNG/WebP, max 4 MB).</p>
        <label class="drop" id="drop">
          <input type="file" id="file" accept="image/jpeg,image/png,image/webp" hidden>
          <canvas id="preview" width="220" height="220" hidden></canvas>
          <span id="drop-text">Drop a selfie here or click to choose</span>
        </label>
        <div class="row" style="margin-top:10px">
          <button class="btn ghost" id="btn-sample">Use a generated sample</button>
          <button class="btn" id="btn-analyse" disabled>Analyse</button>
          <button class="btn ghost" id="btn-history">GET /analyses</button>
        </div>
      </div>

      <div class="card" id="result" hidden></div>
    </div>

    <div class="card pad-0" style="position:sticky;top:76px">
      <div class="row between" style="padding:12px 16px;border-bottom:1px solid var(--line)">
        <strong id="req-line" class="small"><code>Waiting for a request…</code></strong>
        <span class="badge gray" id="status">–</span>
      </div>
      <pre id="out" style="border-radius:0;min-height:420px;max-height:640px">{
  "hint": "Log in, then analyse a photo. Raw responses appear here."
}</pre>
    </div>
  </section>

  <section id="reference" class="section">
    <h2>API reference</h2>
    <div class="card table-wrap">
      <table>
        <thead><tr><th>Method</th><th>Endpoint</th><th>Auth</th><th>Description</th></tr></thead>
        <tbody>
          <tr><td><span class="badge ok">POST</span></td><td><code>/api/v1/auth/register</code></td><td>–</td><td>name, email, password → 201 with token</td></tr>
          <tr><td><span class="badge ok">POST</span></td><td><code>/api/v1/auth/login</code></td><td>–</td><td>email, password → token</td></tr>
          <tr><td><span class="badge ok">POST</span></td><td><code>/api/v1/auth/logout</code></td><td>Bearer</td><td>Revokes the current token</td></tr>
          <tr><td><span class="badge">GET</span></td><td><code>/api/v1/me</code></td><td>Bearer</td><td>Current user and analysis count</td></tr>
          <tr><td><span class="badge ok">POST</span></td><td><code>/api/v1/analyses</code></td><td>Bearer</td><td>multipart <code>image</code>, optional <code>concerns[]</code> → skin type, 5 scores, routine</td></tr>
          <tr><td><span class="badge">GET</span></td><td><code>/api/v1/analyses</code></td><td>Bearer</td><td>Last 20 analyses</td></tr>
          <tr><td><span class="badge">GET</span></td><td><code>/api/v1/analyses/{id}</code></td><td>Bearer</td><td>One analysis (owner only, 404 otherwise)</td></tr>
        </tbody>
      </table>
    </div>
    <div class="grid grid-2" style="margin-top:18px">
      <div class="card"><h3>Try it with curl</h3>
<pre>BASE=<?= h((!empty($_SERVER['HTTPS']) ? 'https' : 'https') . '://' . ($_SERVER['HTTP_HOST'] ?? 'skinapi.ahmadner.top') . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/')) ?>/api/v1
TOKEN=$(curl -s -X POST $BASE/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"demo@example.com","password":"demo1234"}' | jq -r .token)

curl -s -X POST $BASE/analyses \
  -H "Authorization: Bearer $TOKEN" \
  -H 'Accept-Language: ar' \
  -F image=@selfie.jpg | jq</pre></div>
      <div class="card"><h3>How the production version works</h3>
        <ul class="small" style="padding-left:18px;margin:0">
          <li>Laravel 10 with Passport tokens and Socialite (Google, Facebook) sign-in.</li>
          <li>The photo goes to the OpenAI API with a structured prompt; the reply is validated into the same JSON shape you see here.</li>
          <li>Every message is translated server-side, so the Flutter app just sends <code>Accept-Language</code>.</li>
          <li>A Flutter kiosk app on Android POS devices uses the same endpoints.</li>
          <li>This demo swaps the AI call for a local colour-statistics engine so it runs free on shared hosting.</li>
        </ul></div>
    </div>
  </section>
</main>

<style>
  .drop { display: grid; place-items: center; gap: 8px; border: 2px dashed var(--line); border-radius: 12px; padding: 18px; cursor: pointer; text-align: center; color: var(--muted); font-weight: 500; min-height: 130px; }
  .drop.over, .drop:hover { border-color: var(--accent); }
  .drop canvas { border-radius: 12px; max-width: 160px; height: auto; }
  .gauge { margin: 8px 0; } .gauge .bar { height: 8px; background: var(--line); border-radius: 99px; overflow: hidden; margin-top: 3px; }
  .gauge .bar i { display: block; height: 100%; background: var(--accent); transition: width .5s ease; }
  [dir="rtl"] { text-align: right; }
  @media (max-width: 900px) { #console { grid-template-columns: 1fr !important; } #console > .card { position: static !important; } }
</style>
<script src="app.js"></script>
<script>
const $ = s => document.querySelector(s);
const BASE = 'api/v1/';
let token = sessionStorage.getItem('skin_token') || '';
let blob = null;
const setAuth = () => { $('#auth-state').textContent = token ? 'Bearer ' + token.slice(0, 8) + '…' : 'No token'; $('#auth-state').className = 'badge ' + (token ? 'ok' : ''); $('#btn-analyse').disabled = !(token && blob); };

async function call(method, path, body, isForm) {
  const headers = { 'Accept': 'application/json', 'Accept-Language': $('#lang').value };
  if (token) headers['Authorization'] = 'Bearer ' + token;
  if (body && !isForm) headers['Content-Type'] = 'application/json';
  $('#req-line').innerHTML = `<code>${method} /api/v1/${esc(path)}</code>`;
  $('#status').textContent = '…';
  const t0 = performance.now();
  const res = await fetch(BASE + path, { method, headers, body: isForm ? body : body ? JSON.stringify(body) : undefined });
  const data = await res.json().catch(() => ({ message: 'Non-JSON response' }));
  $('#status').textContent = `${res.status} · ${Math.round(performance.now() - t0)} ms`;
  $('#status').className = 'badge ' + (res.ok ? 'ok' : res.status === 429 ? 'warn' : 'bad');
  $('#out').textContent = JSON.stringify(data, null, 2);
  return { ok: res.ok, data };
}

$('#btn-login').onclick = async () => {
  const r = await call('POST', 'auth/login', { email: $('#email').value, password: $('#password').value });
  if (r.ok) { token = r.data.token; sessionStorage.setItem('skin_token', token); setAuth(); toast('Token received'); }
};
$('#btn-register').onclick = async () => {
  const email = `visitor${Math.floor(Math.random() * 1e6)}@example.com`;
  const r = await call('POST', 'auth/register', { name: 'Demo Visitor', email, password: 'secret123' });
  if (r.ok) { token = r.data.token; sessionStorage.setItem('skin_token', token); $('#email').value = email; $('#password').value = 'secret123'; setAuth(); toast('Account created, token received'); }
};
$('#btn-me').onclick = () => call('GET', 'me');
$('#btn-history').onclick = () => call('GET', 'analyses');

function showPreview(src) {
  const img = new Image();
  img.onload = () => {
    const c = $('#preview'), ctx = c.getContext('2d'), s = Math.min(img.width, img.height);
    ctx.drawImage(img, (img.width - s) / 2, (img.height - s) / 2, s, s, 0, 0, c.width, c.height);
    c.hidden = false; $('#drop-text').textContent = 'Ready. Click Analyse.';
  };
  img.src = src;
}
$('#file').onchange = e => { const f = e.target.files[0]; if (!f) return; blob = f; showPreview(URL.createObjectURL(f)); setAuth(); };
const drop = $('#drop');
['dragover', 'dragenter'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
drop.addEventListener('drop', e => { const f = e.dataTransfer.files[0]; if (f) { blob = f; showPreview(URL.createObjectURL(f)); setAuth(); } });

$('#btn-sample').onclick = () => {
  // Draw a simple stylised face so visitors without a selfie can try the API.
  const c = document.createElement('canvas'); c.width = c.height = 480; const x = c.getContext('2d');
  const tone = [[224, 172, 140], [198, 140, 110], [240, 200, 170], [170, 120, 90]][Math.floor(Math.random() * 4)];
  x.fillStyle = '#dbe4ef'; x.fillRect(0, 0, 480, 480);
  const g = x.createRadialGradient(220, 200, 30, 240, 240, 220);
  g.addColorStop(0, `rgb(${tone.map(v => Math.min(255, v + 30))})`); g.addColorStop(1, `rgb(${tone})`);
  x.fillStyle = g; x.beginPath(); x.ellipse(240, 250, 150, 190, 0, 0, Math.PI * 2); x.fill();
  for (let i = 0; i < 260; i++) { x.fillStyle = `rgba(${150 + Math.random() * 80},${70 + Math.random() * 40},${60},${Math.random() * .18})`; x.beginPath(); x.arc(150 + Math.random() * 180, 180 + Math.random() * 200, Math.random() * 4, 0, 7); x.fill(); }
  x.fillStyle = 'rgba(255,255,255,.35)'; x.beginPath(); x.ellipse(240, 170, 60, 20, 0, 0, 7); x.fill();
  x.fillStyle = '#3b2a20'; [190, 290].forEach(cx => { x.beginPath(); x.ellipse(cx, 220, 16, 9, 0, 0, 7); x.fill(); });
  x.strokeStyle = '#a0524a'; x.lineWidth = 6; x.beginPath(); x.arc(240, 320, 40, .2, Math.PI - .2); x.stroke();
  c.toBlob(b => { blob = new File([b], 'sample.png', { type: 'image/png' }); showPreview(URL.createObjectURL(b)); setAuth(); }, 'image/png');
};

$('#btn-analyse').onclick = async () => {
  const fd = new FormData(); fd.append('image', blob); fd.append('concerns[]', 'shine');
  $('#btn-analyse').disabled = true; $('#btn-analyse').textContent = 'Analysing…';
  const r = await call('POST', 'analyses', fd, true);
  $('#btn-analyse').disabled = false; $('#btn-analyse').textContent = 'Analyse';
  if (!r.ok) { if (r.data.message) toast(r.data.message); return; }
  const a = r.data.data, rtl = a.locale === 'ar';
  const labels = rtl ? { hydration: 'الترطيب', oiliness: 'الدهون', redness: 'الاحمرار', texture: 'الملمس', evenness: 'توحد اللون' } : { hydration: 'Hydration', oiliness: 'Oiliness', redness: 'Redness', texture: 'Texture', evenness: 'Evenness' };
  $('#result').hidden = false;
  $('#result').setAttribute('dir', rtl ? 'rtl' : 'ltr');
  $('#result').innerHTML = `<div class="row between"><h3 style="margin:0">${rtl ? 'النتيجة' : 'Result'}</h3><span class="badge">${esc(a.skin_type.label)}</span></div>
    <p style="margin:8px 0">${esc(a.summary)}</p>
    ${Object.entries(a.scores).map(([k, v]) => `<div class="gauge"><div class="row between small"><span>${labels[k]}</span><strong>${v}</strong></div><div class="bar"><i style="width:${v}%"></i></div></div>`).join('')}
    <h3 style="margin-top:12px">${rtl ? 'الروتين المقترح' : 'Suggested routine'}</h3>
    <ul class="small" style="padding-inline-start:18px">${a.recommendations.map(x => `<li>${esc(x)}</li>`).join('')}</ul>
    <p class="small muted" style="margin:0">${esc(a.disclaimer)}</p>`;
};
setAuth();
</script>
<?php demo_foot(); ?>
