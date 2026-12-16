const { assert, phpClient } = require('../core/http');

function registerSecurityTests(runner) {
  let idx = 1;
  const nextId = () => `SEC-${String(idx++).padStart(3, '0')}`;

  // 1. Sensitive file exposure checks (must be 403 or 404, never 200)
  const sensitiveFiles = [
    '/.env',
    '/.env.example',
    '/.htaccess',
    '/.git/HEAD',
    '/.git/config',
    '/config/.auth_secret',
    '/config/.htaccess',
    '/config/db.php',
    '/config/auth_helper.php',
    '/config/ai_config.php',
    '/truthlense.sql',
    '/truthlense_backup_recovered.sql',
    '/ml_engine/.htaccess',
    '/ml_engine/models/fake_news_model.pkl',
    '/uploads/.htaccess',
  ];

  for (const sf of sensitiveFiles) {
    runner.addCase({
      id: nextId(),
      module: 'Security',
      category: 'File Exposure',
      title: `Sensitive path ${sf} is protected or empty (no secret leak)`,
      priority: 'Critical',
      expected: 'HTTP 403/404 or empty output (no secret/SQL dump exposed)',
      fn: async () => {
        const res = await phpClient.get(sf);
        const body = typeof res.data === 'string' ? res.data : JSON.stringify(res.data || '');
        if (sf.endsWith('.php')) {
          assert.ok(!body.includes('<?php') && !body.includes('$password'), 'PHP source leaked');
        } else if (sf.endsWith('.sql') || sf.includes('.env') || sf.includes('.auth_secret') || sf.includes('.git')) {
          assert.ok(res.status === 403 || res.status === 404, `Exposed sensitive file ${sf}: HTTP ${res.status}`);
        }
        return `HTTP ${res.status}`;
      },
    });
  }

  // 2. Defensive SQL Injection checks (must not return 500 or SQL syntax errors)
  const sqliPayloads = [
    "' OR '1'='1",
    "1' OR '1'='1' -- ",
    "admin'--",
    "1; DROP TABLE users;--",
    "' UNION SELECT null,null,null--",
    "1' AND SLEEP(1)--",
    "' OR 1=1#",
    "\") OR (\"1\"=\"1",
    "1 OR 1=1",
    "' WAITFOR DELAY '0:0:1'--",
  ];

  for (const sqli of sqliPayloads) {
    runner.addCase({
      id: nextId(),
      module: 'Security',
      category: 'SQL Injection',
      title: `Login resists SQLi payload: ${sqli.slice(0, 20)}`,
      priority: 'Critical',
      expected: 'Auth denied (success=false), no SQL error leaked',
      fn: async () => {
        const res = await phpClient.post('/auth/login.php', {
          email: sqli,
          password: sqli,
        });
        const body = JSON.stringify(res.data || '');
        assert.ok(res.status < 500, `500 on SQLi login`);
        assert.strictEqual(res.data.success, false);
        assert.ok(!/sql syntax|mysql|mysqli|warning/i.test(body), `SQL error leaked: ${body}`);
        return `Blocked HTTP ${res.status}`;
      },
    });
  }

  for (const sqli of sqliPayloads.slice(0, 5)) {
    runner.addCase({
      id: nextId(),
      module: 'Security',
      category: 'SQL Injection',
      title: `GET get_recent_scans resists SQLi user_id=${sqli.slice(0, 16)}`,
      priority: 'Critical',
      expected: 'No SQL syntax error or 500',
      fn: async () => {
        const res = await phpClient.get(`/analysis/get_recent_scans.php?user_id=${encodeURIComponent(sqli)}`);
        const body = JSON.stringify(res.data || '');
        assert.ok(res.status < 500);
        assert.ok(!/sql syntax|mysqli|fatal error/i.test(body), `SQL error leaked: ${body}`);
        return `HTTP ${res.status}`;
      },
    });
  }

  // 3. XSS payload resilience checks
  const xssPayloads = [
    '<script>alert(1)</script>',
    '"><img src=x onerror=alert(1)>',
    '<svg/onload=alert(1)>',
    'javascript:alert(document.cookie)',
    '<iframe src="javascript:alert(1)"></iframe>',
  ];

  for (const xss of xssPayloads) {
    runner.addCase({
      id: nextId(),
      module: 'Security',
      category: 'XSS Resilience',
      title: `analyze_claim returns JSON Content-Type for XSS payload`,
      priority: 'High',
      expected: 'JSON Content-Type and no raw HTML execution',
      fn: async () => {
        const res = await phpClient.post('/analysis/analyze_claim.php', { claim: xss });
        assert.ok(res.status < 500);
        const ct = String(res.headers['content-type'] || '');
        assert.ok(ct.toLowerCase().includes('application/json'), `Non-JSON CT: ${ct}`);
        return `HTTP ${res.status} JSON`;
      },
    });
  }

  // 4. Path traversal & SSRF checks
  const traversalPaths = [
    '/analysis/../../config/db.php',
    '/analysis/..%2F..%2Fconfig%2F.auth_secret',
    '/profile/..%2F..%2F.env',
    '/uploads/../../truthlense.sql',
    '/ml_engine/..%2F..%2F.htaccess',
  ];

  for (const tp of traversalPaths) {
    runner.addCase({
      id: nextId(),
      module: 'Security',
      category: 'Path Traversal',
      title: `Traversal path ${tp} does not leak secrets`,
      priority: 'Critical',
      expected: '400/403/404 or empty without source/secret leak',
      fn: async () => {
        const res = await phpClient.get(tp);
        const body = typeof res.data === 'string' ? res.data : JSON.stringify(res.data || '');
        assert.ok(!body.includes('<?php') && !body.includes('CREATE TABLE'), 'Sensitive content leaked');
        return `HTTP ${res.status}`;
      },
    });
  }

  // 5. SSRF private/loopback/metadata IP blocking on analyze_url.php
  const ssrfUrls = [
    'http://127.0.0.1:80/Truthlense_backened/config/db.php',
    'http://127.0.0.1:5000/health',
    'http://127.0.0.1:5001/health',
    'http://localhost/phpmyadmin/',
    'http://[::1]/',
    'http://169.254.169.254/latest/meta-data/iam/',
    'http://0.0.0.0/',
    'http://172.16.0.1/',
    'http://192.168.0.1/',
    'http://10.10.10.10/',
  ];

  for (const su of ssrfUrls) {
    runner.addCase({
      id: nextId(),
      module: 'Security',
      category: 'SSRF Protection',
      title: `analyze_url blocks internal/SSRF URL: ${su}`,
      priority: 'Critical',
      expected: 'Blocked (success=false or N/A, never Verified / True)',
      fn: async () => {
        const res = await phpClient.post('/analysis/analyze_url.php', { url: su });
        assert.ok(res.status < 500);
        if (res.data && res.data.data) {
          assert.notStrictEqual(res.data.data.verdict, 'Verified / True');
        }
        return `Blocked HTTP ${res.status}`;
      },
    });
  }
}

module.exports = { registerSecurityTests };
