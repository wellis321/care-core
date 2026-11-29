<?php
/**
 * DEVELOPMENT ONLY. A router for `php -S` that signs a request in as a chosen demo user (?__as=staff|manager|admin), so screenshots of signed-in pages can be
 * taken with a headless browser. It refuses to do anything unless CC_DEV_ROUTER=1, the database name contains "demo", and the request comes from this machine.
 * Never deploy it: tests/ is blocked from the web by .htaccess, and it would do nothing there anyway.
 *   CC_DEV_ROUTER=1 DEMO_MODE=true DB_NAME=...demo... php -S localhost:8096 -t public tests/tools/dev-session-router.php
 */
define('CC_TOOLS_ROOT', dirname(__DIR__, 2));
if (getenv('CC_DEV_ROUTER') !== '1' || stripos((string) getenv('DB_NAME'), 'demo') === false || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) { http_response_code(403); exit('dev router disabled'); }
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$f = realpath(CC_TOOLS_ROOT . '/public' . $path);
if ($f !== false && str_starts_with($f, CC_TOOLS_ROOT . '/public/') && is_file($f) && !str_ends_with($f, '.php')) return false;
parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $q);
unset($_SERVER['HTTP_ACCEPT_ENCODING']);   // Care Core gzips a page for a browser that accepts it; what this router adds to a page must be added to plain text
if ($path === '/__rect.js') {   // reports where an element is on the page, so a screenshot can be cropped to it
    header('Content-Type: application/javascript');
    echo "(function(){var sel=new URL(document.currentScript.src).searchParams.get('sel');window.addEventListener('load',function(){var e=document.querySelector(sel);if(!e)return;var r=e.getBoundingClientRect();document.documentElement.setAttribute('data-rect',JSON.stringify({x:r.left+scrollX,y:r.top+scrollY,w:r.width,h:r.height}));});})();";
    return true;
}
if ($path === '/__axe.js') {   // the accessibility scanner (axe-core), from a copy on this machine: AXE_PATH or the suite design kit's tools folder
    $axe = getenv('AXE_PATH') ?: CC_TOOLS_ROOT . '/../suite-design/tools/axe.min.js';
    header('Content-Type: application/javascript'); is_file($axe) ? readfile($axe) : print('window.__axeMissing = true;');
    return true;
}
if ($path === '/__probe.js') {   // runs axe (when asked) and measures the page, then writes the result where a headless browser can read it
    header('Content-Type: application/javascript');
    echo <<<'JS'
(function () {
  var p = new URL(document.currentScript.src).searchParams, wantAxe = p.get('axe') === '1';
  function measure() {
    var d = document.documentElement, m = {innerWidth: innerWidth, scrollWidth: d.scrollWidth, overflowX: d.scrollWidth > innerWidth + 1, title: document.title, lang: d.lang};
    var small = [];
    var sel = 'a[href], button, input:not([type=hidden]):not([type=file]), select, textarea, summary, [role=button], [tabindex]:not([tabindex="-1"])';
    Array.prototype.forEach.call(document.querySelectorAll(sel), function (e) {
      var r = e.getBoundingClientRect(); if (!r.width || !r.height) return;
      var cs = getComputedStyle(e); if (cs.visibility === 'hidden' || cs.display === 'none') return;
      // inline links inside a sentence are exempt from the minimum target size
      var inline = e.tagName === 'A' && cs.display === 'inline' && e.closest('p, li, dd, label, span.small, .hint, figcaption, .alert, .callout, .info-box, .success-box');
      if (!inline && (r.width < 24 || r.height < 24)) small.push((e.id ? '#' + e.id : e.tagName.toLowerCase() + (e.className ? '.' + String(e.className).split(' ')[0] : '')) + ' ' + Math.round(r.width) + 'x' + Math.round(r.height) + ' "' + (e.textContent || e.getAttribute('aria-label') || '').trim().slice(0, 30) + '"');
    });
    if (m.overflowX) {
      var wide = []; Array.prototype.forEach.call(document.querySelectorAll('body *'), function (e) { var r = e.getBoundingClientRect(); if (r.right > innerWidth + 1 && r.width > 0 && getComputedStyle(e).position !== 'fixed') wide.push({s: e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + (e.className && typeof e.className === 'string' ? '.' + e.className.split(' ')[0] : ''), r: Math.round(r.right), w: Math.round(r.width)}); });
      wide.sort(function (a, b) { return b.r - a.r; }); m.wide = wide.slice(0, 4);
    }
    var under44 = [];
    Array.prototype.forEach.call(document.querySelectorAll('button, .btn, input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]), select, textarea'), function (e) { var r = e.getBoundingClientRect(), cs = getComputedStyle(e); if (!r.width || !r.height || cs.visibility === 'hidden' || e.hidden || e.closest('[hidden]')) return; if (r.height < 43.5 && e.tagName !== 'TEXTAREA') under44.push(e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + ' ' + Math.round(r.height) + 'px'); });
    m.under44 = under44.slice(0, 8);
    m.smallTargets = small.slice(0, 12);
    // every focusable element must show a focus indicator of at least 2px
    var weak = [];
    Array.prototype.forEach.call(document.querySelectorAll(sel), function (e) {
      var r = e.getBoundingClientRect(); if (!r.width || !r.height || getComputedStyle(e).visibility === 'hidden') return;
      try { e.focus({preventScroll: true}); } catch (x) {}
      var cs = getComputedStyle(e), w = parseFloat(cs.outlineWidth) || 0, shadow = cs.boxShadow && cs.boxShadow !== 'none';
      if (document.activeElement === e && !(cs.outlineStyle !== 'none' && w >= 2) && !shadow) weak.push(e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + ' outline=' + cs.outlineStyle + ' ' + cs.outlineWidth);
    });
    m.weakFocus = weak.slice(0, 12);
    var clipped = [];
    Array.prototype.forEach.call(document.querySelectorAll('body *'), function (e) { var cs = getComputedStyle(e); if ((cs.overflow === 'hidden' || cs.overflowY === 'hidden') && e.scrollHeight > e.clientHeight + 2 && e.clientHeight > 0 && e.tagName !== 'HTML' && e.tagName !== 'BODY') clipped.push(e.tagName.toLowerCase() + (e.className ? '.' + String(e.className).split(' ')[0] : '')); });
    m.clipped = clipped.slice(0, 8);
    return m;
  }
  function done(extra) { var m = measure(); if (extra) m.axe = extra; document.documentElement.setAttribute('data-probe', JSON.stringify(m)); }
  window.addEventListener('load', function () {
    if (!wantAxe || !window.axe) return done(null);
    var tags = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];
    axe.run(document, {runOnly: {type: 'tag', values: tags}, resultTypes: ['violations', 'incomplete']}).then(function (r) {
      var pick = function (list) { return list.map(function (v) { return {id: v.id, impact: v.impact, help: v.help, n: v.nodes.length, sel: v.nodes.slice(0, 3).map(function (n) { return n.target.join(' ') + ' :: ' + (n.failureSummary || '').split('\n').slice(1, 3).join(' | ').slice(0, 160); })}; }); };
      return axe.run(document, {runOnly: {type: 'rule', values: ['color-contrast-enhanced']}, resultTypes: ['violations']}).then(function (aaa) {
        done({violations: pick(r.violations), incomplete: pick(r.incomplete), enhancedContrast: pick(aaa.violations)});
      });
    }).catch(function (e) { done({error: String(e)}); });
  });
})();
JS;
    return true;
}
if ($path === '/__frame.html') {   // shows a page in a frame of an exact width, to test the layout at 320 CSS pixels (a headless window cannot be that narrow)
    header('Content-Type: text/html');
    $w = (int) ($q['w'] ?? 320); $u = (string) ($q['u'] ?? '/'); $u .= (str_contains($u, '?') ? '&' : '?') . '__frame=1';
    echo '<!doctype html><html><head><meta charset="utf-8"></head><body style="margin:0"><iframe id="f" src="' . htmlspecialchars($u) . '" style="border:0;width:' . $w . 'px;height:1400px" title="page"></iframe><script src="/__frame.js"></script></body></html>';
    return true;
}
if ($path === '/__frame.js') {
    header('Content-Type: application/javascript');
    echo "var f=document.getElementById('f');f.addEventListener('load',function(){var t=0,iv=setInterval(function(){try{var a=f.contentDocument.documentElement.getAttribute('data-probe');if(a||++t>40){clearInterval(iv);document.documentElement.setAttribute('data-probe',a||'');}}catch(e){clearInterval(iv);document.documentElement.setAttribute('data-probe','');}},100);});";
    return true;
}
if ($path === '/__spacing.css') {   // WCAG 1.4.12 text spacing overrides
    header('Content-Type: text/css');
    echo '* { line-height: 1.5 !important; letter-spacing: .12em !important; word-spacing: .16em !important; } p { margin-bottom: 2em !important; }';
    return true;
}
if (isset($q['__frame'])) {
    unset($q['__frame']);
    ob_start(static function ($html) { header_remove('X-Frame-Options'); header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; form-action 'self'; base-uri 'self'"); return $html; });
}
if (isset($q['__spacing'])) {
    unset($q['__spacing']);
    ob_start(static function ($html) { header_remove('Content-Length'); return str_replace('</head>', '<link rel="stylesheet" href="/__spacing.css"></head>', $html); });
}
if ($path === '/__menu.js') { header('Content-Type: application/javascript'); echo "window.addEventListener('load',function(){var b=document.querySelector('.nav-toggle');if(b)b.click();});"; return true; }
if (isset($q['__probe'])) {
    $axe = $q['__probe'] === 'axe'; unset($q['__probe']);
    // Care Core sends a Content-Length for the page as it made it: drop it, or the browser cuts off what is added here.
    ob_start(static function ($html) use ($axe) { header_remove('Content-Length'); return str_replace('</body>', ($axe ? '<script src="/__axe.js"></script>' : '') . '<script src="/__probe.js?axe=' . ($axe ? '1' : '0') . '"></script></body>', $html); });
}
if (isset($q['__menu'])) {   // open the phone menu, so that what is inside it is checked too. Added after the probe, so it is pressed before the page is measured
    unset($q['__menu']);
    ob_start(static function ($html) { header_remove('Content-Length'); return str_replace('</body>', '<script src="/__menu.js"></script></body>', $html); });
}
if (isset($q['__rect'])) {
    $sel = (string) $q['__rect']; unset($q['__rect']);
    ob_start(static fn($html) => str_replace('</body>', '<script src="/__rect.js?sel=' . rawurlencode($sel) . '"></script></body>', $html));
}
if (isset($q['__as'])) {
    $pdo = new PDO('mysql:host=' . getenv('DB_HOST') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . getenv('DB_NAME') . ';charset=utf8mb4', getenv('DB_USER'), getenv('DB_PASS'));
    $st = $pdo->prepare('SELECT id, password_changed_at FROM users WHERE email = ?'); $st->execute([$q['__as'] . '@demo.lochview.test']);
    $u = $st->fetch(PDO::FETCH_ASSOC); $id = $u['id'] ?? null;
    session_name('carecore'); session_start();
    if ($id && isset($q['__2fa'])) { $_SESSION['pending_2fa'] = ['uid' => (int) $id, 'next' => '/', 'at' => time()]; unset($q['__2fa']); }   // half-way through signing in, to see the second-step page
    elseif ($id) { $_SESSION['user_id'] = (int) $id; $_SESSION['auth_time'] = time(); $_SESSION['auth_amr'] = 'pwd'; $_SESSION['pw_at'] = (string) ($u['password_changed_at'] ?? ''); }
    session_write_close();
    unset($q['__as']);
    $_SERVER['REQUEST_URI'] = $path . ($q ? '?' . http_build_query($q) : '');
    $_GET = $q;
}
if ($path === '/__result') {   // screens that only appear after a form is sent (or in the middle of signing in), shown with invented data so the audit can read them
    require CC_TOOLS_ROOT . '/app/bootstrap.php';
    App\Core\Session::start(false);
    $page = (string) ($q['page'] ?? '');
    $org = App\Core\Database::one('SELECT * FROM organisations ORDER BY id LIMIT 1');
    if ($page === 'codes') echo App\Core\View::render('auth/twofactor-codes', ['title' => 'Save your recovery codes', 'codes' => array_map(static fn(int $i): string => sprintf('abcd%d-efgh%d', $i, $i), range(1, 8))]);
    elseif ($page === 'applied') echo App\Core\View::render('careers/applied', ['title' => 'Application received', 'org' => $org, 'v' => App\Core\Database::one("SELECT * FROM vacancies WHERE status = 'open' ORDER BY id LIMIT 1")], 'layout_public');
    elseif ($page === 'continue') echo preg_replace('~<meta http-equiv="refresh"[^>]*>~', '', App\Core\View::render('oidc/continue', ['title' => 'Signing you in', 'product' => 'Policy Core', 'to' => '/__result?page=none', 'who' => 'staff@demo.lochview.test'], ''));   // without the instant redirect, so the page stays long enough to be read
    elseif ($page === 'import' || $page === 'imported') {
        $bundle = App\Modules\Import\Bundle::normalise(['format' => 'carecore-import', 'version' => 1, 'teams' => [['ref' => 't1', 'name' => 'An imported team with a long name']], 'people' => [['ref' => 'p1', 'first_name' => 'Imogen', 'last_name' => 'Import', 'email' => 'imogen.import@example.test'], ['ref' => 'p2', 'first_name' => '', 'last_name' => '']]]);
        $done = $page === 'imported';
        $report = (new App\Modules\Import\Importer((int) $org['id'], true, true))->run($bundle, 'audit.json');
        echo App\Core\View::render('admin/import-report', ['title' => $done ? 'Import result' : 'Import: what would happen', 'report' => $report, 'bundle' => $bundle, 'token' => $done ? '' : str_repeat('a', 32), 'label' => 'audit.json', 'done' => $done]);
    } else { echo '<!doctype html><title>none</title>'; }
    return true;
}
chdir(CC_TOOLS_ROOT . '/public');
require CC_TOOLS_ROOT . '/public/index.php';
