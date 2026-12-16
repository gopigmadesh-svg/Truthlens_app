const { assert, phpClient } = require('../core/http');

function registerValidationTests(runner) {
  let idx = 1;
  const nextId = () => `VAL-${String(idx++).padStart(3, '0')}`;

  // Claim input validation matrix
  const invalidClaims = [
    { label: 'empty object', body: {} },
    { label: 'empty string claim', body: { claim: '' } },
    { label: 'spaces only', body: { claim: '     ' } },
    { label: 'tabs and newlines only', body: { claim: '\t\n\r' } },
    { label: 'null claim', body: { claim: null } },
    { label: 'zero-width chars only', body: { claim: '\u200B\u200C\u200D' } },
    { label: 'single character', body: { claim: 'a' } },
    { label: 'two-word fragment', body: { claim: 'breaking news' } },
    { label: 'punctuation only', body: { claim: '!!! ??? ...' } },
    { label: 'numbers only', body: { claim: '12345 67890' } },
    { label: 'emojis only', body: { claim: '🔥🚀🌍' } },
    { label: 'array claim type', body: { claim: ['hello', 'world'] } },
    { label: 'boolean claim type', body: { claim: true } },
    { label: 'numeric claim type', body: { claim: 42 } },
    { label: '3-word vague phrase', body: { claim: 'someone said something' } },
  ];

  for (const ic of invalidClaims) {
    runner.addCase({
      id: nextId(),
      module: 'Validation & Boundary',
      category: 'Claim Input',
      title: `analyze_claim handles ${ic.label}`,
      priority: 'Medium',
      expected: 'HTTP 400 or safe N/A response, never 500',
      fn: async () => {
        const res = await phpClient.post('/analysis/analyze_claim.php', ic.body);
        assert.ok(res.status < 500, `500 error on ${ic.label}`);
        if (res.status === 200 && res.data && res.data.data) {
          assert.strictEqual(res.data.data.trust_score, null);
        }
        return `HTTP ${res.status}`;
      },
    });
  }

  // URL input validation matrix
  const invalidUrls = [
    '',
    '   ',
    'not-a-url',
    'ftp://example.com/file',
    'file:///etc/passwd',
    'javascript:alert(1)',
    'data:text/html,<script>alert(1)</script>',
    'http://',
    'https://',
    'http://localhost/secret',
    'http://127.0.0.1/admin',
    'http://169.254.169.254/latest/meta-data/',
    'http://10.0.0.1/',
    'http://192.168.1.1/',
    'https://nonexistent-domain-truthlens-998877.invalid/',
  ];

  for (const iu of invalidUrls) {
    runner.addCase({
      id: nextId(),
      module: 'Validation & Boundary',
      category: 'URL Input',
      title: `analyze_url rejects/handles invalid/SSRF URL: ${iu || '(empty)'}`,
      priority: 'High',
      expected: 'Blocked or safe N/A without 500',
      fn: async () => {
        const res = await phpClient.post('/analysis/analyze_url.php', { url: iu });
        assert.ok(res.status < 500, `500 error on URL ${iu}`);
        if (res.status === 200 && res.data && res.data.data) {
          assert.notStrictEqual(res.data.data.verdict, 'Verified / True');
        }
        return `HTTP ${res.status}`;
      },
    });
  }

  // Image input validation matrix
  const invalidImages = [
    { label: 'empty body', body: {} },
    { label: 'empty image string', body: { image: '' } },
    { label: 'invalid base64', body: { image: '!!!not_base64!!!' } },
    { label: 'tiny non-image bytes', body: { image: Buffer.from('hello world').toString('base64') } },
    { label: 'invalid mime_type', body: { image: 'AAAA', mime_type: 'application/x-msdownload' } },
    { label: 'null image', body: { image: null } },
    { label: 'SVG script payload', body: { image: Buffer.from('<svg onload=alert(1)></svg>').toString('base64'), mime_type: 'image/svg+xml' } },
    { label: 'whitespace image', body: { image: '   ' } },
    { label: 'oversized claim with empty image', body: { image: '', claim: 'X'.repeat(500) } },
    { label: 'numeric image', body: { image: 999 } },
  ];

  for (const ii of invalidImages) {
    runner.addCase({
      id: nextId(),
      module: 'Validation & Boundary',
      category: 'Image Input',
      title: `analyze_image rejects ${ii.label}`,
      priority: 'Medium',
      expected: 'HTTP 400 or safe error JSON without 500',
      fn: async () => {
        const res = await phpClient.post('/analysis/analyze_image.php', ii.body);
        assert.ok(res.status < 500, `500 error on image ${ii.label}`);
        return `HTTP ${res.status}`;
      },
    });
  }

  // Malformed JSON raw string tests
  const rawMalformedPayloads = [
    '{bad json',
    '{"claim": "test"',
    '[]',
    '"just a string"',
    'null',
    '',
    '{"claim": "\u0000\u0001"}',
    '{"url": "https://example.com",}',
    'TRUE',
    '<!-- xml -->',
  ];

  for (const raw of rawMalformedPayloads) {
    runner.addCase({
      id: nextId(),
      module: 'Validation & Boundary',
      category: 'Malformed JSON',
      title: `analyze_claim handles malformed raw payload (${raw.slice(0, 18) || 'empty'})`,
      priority: 'Medium',
      expected: 'HTTP 400 JSON error without 500',
      fn: async () => {
        const res = await phpClient.post('/analysis/analyze_claim.php', raw, {
          headers: { 'Content-Type': 'application/json' },
        });
        assert.ok(res.status < 500, `500 on malformed JSON: ${raw}`);
        return `HTTP ${res.status}`;
      },
    });
  }

  // Boundary user_id & pagination inputs
  const boundaryParams = [
    '/analysis/get_recent_scans.php?user_id=-1&limit=10',
    '/analysis/get_recent_scans.php?user_id=abc',
    '/analysis/get_recent_scans.php?user_id=1&limit=0',
    '/analysis/get_recent_scans.php?user_id=1&limit=9999',
    '/analysis/get_trend_insights.php?user_id=abc',
    '/profile/get_profile.php?user_id=-99',
    '/settings/get_settings.php?user_id=abc',
    '/articles/get_saved.php?user_id=-5',
    '/ai/get_conversations.php?user_id=abc',
    '/ai/get_conversation.php?conversation_id=abc',
  ];

  for (const bp of boundaryParams) {
    runner.addCase({
      id: nextId(),
      module: 'Validation & Boundary',
      category: 'Query Parameters',
      title: `GET ${bp} handles boundary query safely`,
      priority: 'Medium',
      expected: 'HTTP < 500 and valid JSON',
      fn: async () => {
        const res = await phpClient.get(bp);
        assert.ok(res.status < 500, `500 on ${bp}`);
        assert.strictEqual(typeof res.data, 'object');
        return `HTTP ${res.status}`;
      },
    });
  }
}

module.exports = { registerValidationTests };
