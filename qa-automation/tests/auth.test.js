const { assert, phpClient } = require('../core/http');

function registerAuthTests(runner) {
  let idx = 1;
  const nextId = () => `AUTH-${String(idx++).padStart(3, '0')}`;

  // Login negative / boundary matrix
  const badLogins = [
    { label: 'empty body', payload: {} },
    { label: 'missing password', payload: { email: 'qa_nonexistent@example.com' } },
    { label: 'missing email', payload: { password: 'Password123!' } },
    { label: 'whitespace email', payload: { email: '   ', password: 'Password123!' } },
    { label: 'invalid email syntax', payload: { email: 'not-an-email', password: 'Password123!' } },
    { label: 'non-existent account', payload: { email: 'nobody_998877@example.com', password: 'WrongPassword1!' } },
    { label: 'very short password', payload: { email: 'nobody_998877@example.com', password: '1' } },
    { label: 'null password', payload: { email: 'nobody_998877@example.com', password: null } },
    { label: 'numeric email type', payload: { email: 12345, password: 'Password123!' } },
    { label: 'array password type', payload: { email: 'nobody@example.com', password: ['a'] } },
  ];

  for (const bl of badLogins) {
    runner.addCase({
      id: nextId(),
      module: 'Authentication',
      category: 'Login',
      title: `Login rejects ${bl.label}`,
      priority: 'High',
      expected: 'success=false and HTTP < 500',
      fn: async () => {
        const res = await phpClient.post('/auth/login.php', bl.payload);
        assert.ok(res.status < 500, `Server 500 on login (${bl.label})`);
        assert.strictEqual(res.data.success, false);
        return `HTTP ${res.status} (${res.data.message || 'rejected'})`;
      },
    });
  }

  // Signup negative / boundary matrix
  const badSignups = [
    { label: 'empty body', payload: {} },
    { label: 'missing name', payload: { email: 'qa1@example.com', password: 'Password123!' } },
    { label: 'missing email', payload: { name: 'QA User', password: 'Password123!' } },
    { label: 'missing password', payload: { name: 'QA User', email: 'qa1@example.com' } },
    { label: 'invalid email format', payload: { name: 'QA User', email: 'bad@@email', password: 'Password123!' } },
    { label: 'weak password (<6 chars)', payload: { name: 'QA User', email: 'qa_weak@example.com', password: '123' } },
    { label: 'whitespace name', payload: { name: '   ', email: 'qa_ws@example.com', password: 'Password123!' } },
    { label: 'oversized name (>200 chars)', payload: { name: 'A'.repeat(250), email: 'qa_long@example.com', password: 'Password123!' } },
    { label: 'null fields', payload: { name: null, email: null, password: null } },
    { label: 'boolean email', payload: { name: 'QA', email: true, password: 'Password123!' } },
  ];

  for (const bs of badSignups) {
    runner.addCase({
      id: nextId(),
      module: 'Authentication',
      category: 'Signup',
      title: `Signup rejects ${bs.label}`,
      priority: 'High',
      expected: 'success=false and HTTP < 500',
      fn: async () => {
        const res = await phpClient.post('/auth/signup.php', bs.payload);
        assert.ok(res.status < 500, `Server 500 on signup (${bs.label})`);
        assert.strictEqual(res.data.success, false);
        return `HTTP ${res.status}`;
      },
    });
  }

  // OTP & Password Reset negative matrix
  const otpCases = [
    { path: '/auth/send_otp.php', label: 'send_otp empty email', payload: { email: '' } },
    { path: '/auth/send_otp.php', label: 'send_otp invalid email', payload: { email: 'bad-email' } },
    { path: '/auth/send_otp.php', label: 'send_otp missing body', payload: {} },
    { path: '/auth/verify_otp.php', label: 'verify_otp empty body', payload: {} },
    { path: '/auth/verify_otp.php', label: 'verify_otp wrong 6-digit code', payload: { email: 'nobody@example.com', otp: '000000' } },
    { path: '/auth/verify_otp.php', label: 'verify_otp non-numeric code', payload: { email: 'nobody@example.com', otp: 'abcdef' } },
    { path: '/auth/verify_otp.php', label: 'verify_otp short code', payload: { email: 'nobody@example.com', otp: '12' } },
    { path: '/auth/forgot_password.php', label: 'forgot_password empty email', payload: { email: '' } },
    { path: '/auth/forgot_password.php', label: 'forgot_password invalid email', payload: { email: 'invalid' } },
    { path: '/auth/forgot_password.php', label: 'forgot_password unknown email', payload: { email: 'nonexistent_qa@example.com' } },
    { path: '/auth/reset_password.php', label: 'reset_password empty body', payload: {} },
    { path: '/auth/reset_password.php', label: 'reset_password invalid otp', payload: { email: 'nobody@example.com', otp: '000000', new_password: 'Password123!' } },
    { path: '/auth/reset_password.php', label: 'reset_password weak new password', payload: { email: 'nobody@example.com', otp: '000000', new_password: '12' } },
    { path: '/auth/reset_password.php', label: 'reset_password missing new_password', payload: { email: 'nobody@example.com', otp: '000000' } },
    { path: '/auth/reset_password.php', label: 'reset_password null otp', payload: { email: 'nobody@example.com', otp: null, new_password: 'Password123!' } },
  ];

  for (const oc of otpCases) {
    runner.addCase({
      id: nextId(),
      module: 'Authentication',
      category: 'OTP & Reset',
      title: `${oc.label} fails gracefully`,
      priority: 'High',
      expected: 'success=false and HTTP < 500',
      fn: async () => {
        const res = await phpClient.post(oc.path, oc.payload);
        assert.ok(res.status < 500, `Server 500 on ${oc.label}`);
        assert.strictEqual(res.data.success, false);
        return `HTTP ${res.status}`;
      },
    });
  }

  // Authorization checks on protected/user-scoped endpoints with invalid Bearer tokens
  const invalidTokens = [
    'invalid.jwt.token',
    'Bearer ',
    'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJ1c2VyX2lkIjoxfQ.invalidsignature',
    'null',
    '1234567890',
  ];
  const authTargets = [
    { path: '/analysis/delete_scan.php', body: { id: 1 } },
    { path: '/articles/save_article.php', body: { title: 'Test', url: 'https://example.com' } },
  ];
  for (const tok of invalidTokens) {
    for (const at of authTargets) {
      runner.addCase({
        id: nextId(),
        module: 'Authentication',
        category: 'Authorization',
        title: `POST ${at.path} rejects forged token (${tok.slice(0, 14)})`,
        priority: 'Critical',
        expected: 'Rejects unauthorized mutation without crashing',
        fn: async () => {
          const res = await phpClient.post(at.path, at.body, {
            headers: { Authorization: `Bearer ${tok}` },
          });
          assert.ok(res.status < 500);
          assert.strictEqual(res.data.success, false);
          return `HTTP ${res.status}`;
        },
      });
    }
  }
}

module.exports = { registerAuthTests };
