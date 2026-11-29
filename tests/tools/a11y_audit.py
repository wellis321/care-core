#!/usr/bin/env python3
"""Accessibility and layout audit of every kind of page, as every role, at a normal width and at 320 CSS pixels (400% zoom),
with the WCAG 2.2 AA rules of axe-core, best-practice rules, the enhanced (AAA) contrast rule, target sizes, focus indicators,
horizontal scrolling, and text-spacing overrides. Needs a local copy of axe-core (AXE_PATH, default ../suite-design/tools/axe.min.js).
No automation library: it drives headless Chrome directly and reads the result the page writes about itself.
    python3 tests/tools/a11y_audit.py            # the whole matrix
    python3 tests/tools/a11y_audit.py --quick    # one width
Exit status 1 when anything fails AA."""
import html, json, os, re, subprocess, sys, time, urllib.parse, urllib.request

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
CHROME = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'
env_file = dict(l.split('=', 1) for l in open(os.path.join(ROOT, '.env')).read().splitlines() if '=' in l and not l.startswith('#'))
ENV = {**os.environ, 'DB_HOST': env_file.get('DB_HOST', '127.0.0.1'), 'DB_PORT': env_file.get('DB_PORT', '3306'), 'DB_USER': env_file.get('DB_USER', ''), 'DB_PASS': env_file.get('DB_PASS', ''),
       'DB_NAME': 'care_core_audit_demo', 'DEMO_MODE': 'true', 'CC_DEV_ROUTER': '1', 'APP_URL': 'http://localhost:8098'}
for k in ('DEMO_CARE_CORE_URL', 'DEMO_LINK_TOKEN', 'DEMO_POLICY_URL', 'DEMO_ENGAGE_URL', 'UPLOAD_DIR'): ENV.pop(k, None)
BASE = 'http://localhost:8098'
QUICK = '--quick' in sys.argv

def php(code): return subprocess.run(['php', '-r', 'require "app/bootstrap.php"; ' + code], cwd=ROOT, env=ENV, capture_output=True, text=True).stdout.strip()

def pages(ids):
    i = ids
    return [  # (who, path)
        (None, '/'), (None, '/about'), (None, '/features'), (None, '/security'), (None, '/privacy'), (None, '/terms'), (None, '/login'), (None, '/forgot'), (None, '/reset/' + 'a' * 64), (None, '/invite/' + 'a' * 64), (None, '/no-such-page'),
        (None, '/docs'),
        (None, '/careers/' + i['org']), (None, '/careers/' + i['org'] + '/' + i['vacancy_public']), (None, '/interview/' + i['interview']),
        ('staff', '/login/2fa?__2fa=1'),
        ('staff', '/'), ('staff', '/me'), ('staff', '/account'), ('staff', '/leave'), ('staff', '/leave/swap'), ('staff', '/my-work'), ('staff', '/tasks'), ('staff', '/documents'), ('staff', '/search?q=an'), ('staff', '/people'),
        ('manager', '/'), ('manager', '/people'), ('manager', '/people?kind=supported'), ('manager', '/people?q=nobody-is-called-this'), ('manager', '/people/' + i['staff']), ('manager', '/people/' + i['staff'] + '/edit'),
        ('manager', '/people/' + i['staff'] + '/record'), ('manager', '/people/' + i['supported']), ('manager', '/people/' + i['supported'] + '/edit'), ('manager', '/staff/join'), ('manager', '/staff/' + i['staff'] + '/move'),
        ('manager', '/staff/' + i['staff'] + '/leave'), ('manager', '/care/new'), ('manager', '/teams'), ('manager', '/teams/' + i['team']), ('manager', '/tasks'), ('manager', '/my-work'), ('manager', '/approvals'),
        ('manager', '/leave'), ('manager', '/leave/team'), ('manager', '/evidence'), ('manager', '/documents'), ('manager', '/activity'), ('manager', '/search?q=an'),
        ('manager', '/recruitment'), ('manager', '/recruitment/vacancies/' + i['vacancy']), ('manager', '/recruitment/applications/' + i['application']), ('manager', '/recruitment/roles'), ('manager', '/recruitment/roles/' + i['role']),
        ('manager', '/referrals'), ('manager', '/referrals/' + i['referral']), ('manager', '/account'),
        ('admin', '/'), ('admin', '/admin'), ('admin', '/admin/users'), ('admin', '/admin/integrations'), ('admin', '/admin/import'), ('admin', '/admin/checklists'), ('admin', '/admin/reconcile'), ('admin', '/admin/email'),
        ('admin', '/admin/signin-security'), ('admin', '/admin/single-sign-on'), ('admin', '/admin/my-work'), ('admin', '/admin/modules'), ('admin', '/people/' + i['staff']), ('admin', '/activity'),
        ('staff', '/admin'),   # a page they may not open: the "no access" page
        ('staff', '/?__menu=1'), ('manager', '/people?__menu=1'), ('admin', '/admin?__menu=1'), (None, '/docs?__menu=1'),   # the phone menu, open
        ('admin', '/__result?page=codes'), (None, '/__result?page=applied'), ('staff', '/__result?page=continue'), ('admin', '/__result?page=import'), ('admin', '/__result?page=imported'),   # screens that follow a form
    ] + [(None, '/docs/' + slug) for slug in sorted(f[:-4] for f in os.listdir(os.path.join(ROOT, 'app/Views/docs/pages')) if f.endswith('.php'))] + [   # every documentation page
    ]

def run(role, path, width, spacing=False):
    q = []
    if role: q.append('__as=' + role)
    q.append('__probe=axe')
    if spacing: q.append('__spacing=1')
    url = BASE + path + ('&' if '?' in path else '?') + '&'.join(q)
    if width < 500:   # a headless window cannot be narrower than 500, so the page is shown in a frame of the exact width
        url = BASE + '/__frame.html?w=%d&u=%s' % (width, urllib.parse.quote(url, safe=''))
    out = subprocess.run([CHROME, '--headless=new', '--disable-gpu', '--force-prefers-reduced-motion', '--window-size=%d,1400' % max(width, 500), '--virtual-time-budget=9000', '--dump-dom', url], capture_output=True, text=True, timeout=90).stdout
    m = re.search(r'data-probe="([^"]*)"', out)
    if not m or not m.group(1): return None
    return json.loads(html.unescape(m.group(1)))

def main():
    subprocess.run(['php', '-r', 'new PDO("mysql:host=" . getenv("DB_HOST") . ";port=" . getenv("DB_PORT"), getenv("DB_USER"), getenv("DB_PASS"))->exec("CREATE DATABASE IF NOT EXISTS `care_core_audit_demo` CHARACTER SET utf8mb4");'], env=ENV, check=True)
    r = subprocess.run(['php', 'scripts/demo-reset.php'], cwd=ROOT, env=ENV, capture_output=True, text=True)
    if r.returncode != 0: print(r.stdout[-600:], r.stderr[-600:]); sys.exit(2)
    v = lambda sql: php('echo App\\Core\\Database::value(%s);' % json.dumps(sql))
    ids = {'org': v("SELECT slug FROM organisations ORDER BY id LIMIT 1"),
           'staff': v("SELECT p.uuid FROM persons p JOIN users u ON u.person_id = p.id WHERE u.email = 'staff@demo.lochview.test'"),
           'supported': v("SELECT p.uuid FROM persons p JOIN support_episodes s ON s.person_id = p.id ORDER BY p.id LIMIT 1"),
           'team': v("SELECT uuid FROM teams ORDER BY id LIMIT 1"), 'vacancy': v("SELECT uuid FROM vacancies ORDER BY id LIMIT 1"),
           'vacancy_public': v("SELECT uuid FROM vacancies WHERE advertise = 1 AND status = 'open' ORDER BY id LIMIT 1"), 'application': v("SELECT uuid FROM applications ORDER BY id LIMIT 1"),
           'role': v("SELECT uuid FROM job_roles ORDER BY id LIMIT 1"), 'referral': v("SELECT uuid FROM referrals ORDER BY id LIMIT 1"), 'interview': v("SELECT public_token FROM interviews ORDER BY id LIMIT 1")}
    if not all(ids.values()): print('the demonstration data is not what this audit expects:', ids); sys.exit(2)
    fails = 0; aaa = {}; notes = []; total = 0
    # Twice: as the demonstration, every page and role; then as a REAL installation, the pages a stranger sees before signing in (they differ: no demo sign-in buttons, no sales page).
    # As a REAL installation: every signed-in page again (the demonstration hides some sections and disables some forms), and the signed-out pages as they differ there.
    real = [(who, path) for who, path in pages(ids) if who] + [(None, '/login'), (None, '/forgot'), (None, '/security'), (None, '/privacy'), (None, '/terms'), (None, '/docs'), (None, '/no-such-page')]   # '/' sends a stranger to /login there
    for label, env, todo in (('demo', ENV, pages(ids)), ('real', {**ENV, 'DEMO_MODE': 'false'}, real)):
      srv = subprocess.Popen(['php', '-S', 'localhost:8098', '-t', 'public', 'tests/tools/dev-session-router.php'], cwd=ROOT, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
      try:
          for _ in range(40):
              try: urllib.request.urlopen(BASE + '/login', timeout=2); break
              except Exception: time.sleep(.25)
          widths = [1280] if QUICK else [1280, 320]
          for role, path in todo:
              for w in widths:
                  for spacing in ([False] if QUICK or w == 1280 else [False, True]):
                      res = run(role, path, w, spacing)
                      total += 1
                      tag = f"{label} {role or 'guest':16} {path[:58]:58} {w}px{' +spacing' if spacing else ''}"
                      if res is None: print('NO RESULT ', tag); fails += 1; continue
                      ax = res.get('axe') or {}
                      v = ax.get('violations', []); problems = []
                      for x in v: problems.append(f"{x['impact']} {x['id']} x{x['n']}: " + ' || '.join(x['sel'][:2]))
                      if res.get('overflowX') and w <= 320: problems.append(f"horizontal scroll: page is {res['scrollWidth']}px wide in a {res['innerWidth']}px frame; widest: " + ', '.join(f"{x['s']} to {x['r']}px" for x in res.get('wide', [])))
                      for t in res.get('smallTargets', []): problems.append('target smaller than 24x24 CSS px: ' + t)
                      for t in res.get('under44', []): problems.append('button or field shorter than 44px (AAA target size): ' + t)
                      for t in res.get('weakFocus', []): problems.append('focus indicator under 2px: ' + t)
                      for t in res.get('clipped', []):
                          if 'sr-only' not in t and not t.endswith('.sr'): problems.append('text clipped: ' + t)   # .sr is Care Core's class for text meant only for screen readers
                      if not res.get('lang'): problems.append('no page language')
                      if ax.get('error'): problems.append('axe error ' + ax['error'])
                      for x in ax.get('enhancedContrast', []): aaa.setdefault(path, (x['n'], x['sel'][:3]))
                      for x in ax.get('incomplete', []):
                          if x['id'] not in ('color-contrast',): notes.append(f"{tag}: needs a human look: {x['id']} x{x['n']}")
                      if problems:
                          fails += 1; print('FAIL ', tag)
                          for pr in problems[:8]: print('        ', pr)
                      else: print('ok   ', tag)
      finally:
        srv.terminate(); srv.wait()
    print(f'\n{total} page checks, {fails} with problems')
    if aaa:
        print(f'\nEnhanced (AAA 7:1) text contrast not met on {len(aaa)} page/rule combinations; first few:')
        pairs = {}
        for k, (n, sel) in aaa.items():
            for one in sel:
                m = re.search(r'contrast of ([0-9.]+) \(foreground color: (#\w+), background color: (#\w+)', one)
                key = (m.group(2), m.group(3), m.group(1)) if m else ('?', '?', '?')
                pairs.setdefault(key, [0, k, one.split(' ::')[0]]); pairs[key][0] += 1
        for (fg, bg, ratio), (count, page, where) in sorted(pairs.items(), key=lambda kv: -kv[1][0])[:25]: print(f'    {fg} on {bg} = {ratio}:1, seen on {count} pages, for example {page}  {where}')
    if notes:
        print('\nNeeds a human look (axe could not decide):'); [print('   ', n) for n in sorted(set(notes))[:12]]
    sys.exit(1 if fails else 0)

if __name__ == '__main__': main()
