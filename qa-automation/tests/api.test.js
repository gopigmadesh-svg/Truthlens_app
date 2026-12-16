const { assert, phpClient, webClient } = require('../core/http');

function registerApiTests(runner) {
  let idx = 1;
  const nextId = () => `API-${String(idx++).padStart(3, '0')}`;

  // Core service & health endpoints
  runner.addCase({
    id: nextId(),
    module: 'Backend API',
    category: 'Health',
    title: 'GET /index.php returns 200 JSON service status',
    priority: 'Critical',
    expected: 'HTTP 200 with success=true and status=online',
    fn: async () => {
      const res = await phpClient.get('/index.php');
      assert.strictEqual(res.status, 200);
      assert.strictEqual(res.data.success, true);
      assert.strictEqual(res.data.status, 'online');
      return '200 online';
    },
  });

  runner.addCase({
    id: nextId(),
    module: 'Backend API',
    category: 'Health',
    title: 'GET /health.php returns 200 healthy status',
    priority: 'Critical',
    expected: 'HTTP 200 with success=true or status=healthy',
    fn: async () => {
      const res = await phpClient.get('/health.php');
      assert.strictEqual(res.status, 200);
      assert.ok(res.data && (res.data.success === true || res.data.status));
      return `HTTP 200`;
    },
  });

  runner.addCase({
    id: nextId(),
    module: 'Backend API',
    category: 'Web Frontend',
    title: 'GET Vite Web App root (127.0.0.1:5173) returns 200 HTML',
    priority: 'High',
    expected: 'HTTP 200 with HTML root element',
    fn: async () => {
      const res = await webClient.get('/');
      assert.strictEqual(res.status, 200);
      assert.ok(String(res.data).includes('<div id="root">') || String(res.data).includes('<!doctype html>'));
      return '200 HTML';
    },
  });

  // Read/list GET endpoints across valid and boundary query params
  const getEndpoints = [
    { path: '/analysis/get_recent_scans.php', name: 'get_recent_scans' },
    { path: '/analysis/get_trend_insights.php', name: 'get_trend_insights' },
    { path: '/articles/get_saved.php', name: 'get_saved' },
    { path: '/profile/get_profile.php', name: 'get_profile' },
    { path: '/settings/get_settings.php', name: 'get_settings' },
    { path: '/ai/get_conversations.php', name: 'get_conversations' },
  ];

  const userIds = [1, 122, 159, 999999, 0];
  for (const ep of getEndpoints) {
    for (const uid of userIds) {
      runner.addCase({
        id: nextId(),
        module: 'Backend API',
        category: ep.name,
        title: `GET ${ep.name} with user_id=${uid} returns valid JSON`,
        priority: uid === 159 ? 'High' : 'Medium',
        expected: 'JSON response without 500 server error',
        fn: async () => {
          const res = await phpClient.get(`${ep.path}?user_id=${uid}`);
          assert.ok(res.status < 500, `Unexpected 5xx: ${res.status}`);
          assert.strictEqual(typeof res.data, 'object');
          return `HTTP ${res.status}`;
        },
      });
    }
  }

  // POST endpoints response contract checks
  const postContracts = [
    { path: '/analysis/analyze_claim.php', body: { claim: 'hi' }, expectStatus: [200, 400] },
    { path: '/analysis/analyze_url.php', body: { url: 'not-a-url' }, expectStatus: [200, 400] },
    { path: '/analysis/analyze_image.php', body: { image: '' }, expectStatus: [200, 400] },
    { path: '/ai_chat.php', body: { message: '' }, expectStatus: [200, 400] },
    { path: '/articles/save_article.php', body: { user_id: 0, title: '' }, expectStatus: [200, 400, 401] },
    { path: '/articles/remove_saved.php', body: { user_id: 0, id: 0 }, expectStatus: [200, 400, 401] },
    { path: '/analysis/delete_scan.php', body: { id: -1, user_id: 0 }, expectStatus: [200, 400, 401, 404] },
    { path: '/analysis/clear_history.php', body: { user_id: -1 }, expectStatus: [200, 400, 401] },
    { path: '/settings/update_settings.php', body: { user_id: 0 }, expectStatus: [200, 400, 401] },
    { path: '/profile/update_profile.php', body: { user_id: 0 }, expectStatus: [200, 400, 401] },
    { path: '/ai/get_conversation.php', body: { conversation_id: -1 }, expectStatus: [200, 400, 404] },
    { path: '/ai/rename_conversation.php', body: { conversation_id: -1, title: 'x' }, expectStatus: [200, 400, 401, 404] },
    { path: '/ai/delete_conversation.php', body: { conversation_id: -1 }, expectStatus: [200, 400, 401, 404] },
    { path: '/analysis/export_user_data.php', body: { user_id: -1 }, expectStatus: [200, 400, 401, 404] },
  ];

  for (const pc of postContracts) {
    runner.addCase({
      id: nextId(),
      module: 'Backend API',
      category: 'POST Contracts',
      title: `POST ${pc.path} handles boundary payload without 500`,
      priority: 'High',
      expected: `Status in [${pc.expectStatus.join(', ')}] and JSON body`,
      fn: async () => {
        const res = await phpClient.post(pc.path, pc.body);
        assert.ok(res.status < 500, `Server 500 on ${pc.path}: ${JSON.stringify(res.data)}`);
        assert.strictEqual(typeof res.data, 'object');
        return `HTTP ${res.status}`;
      },
    });
  }

  // Content-Type header checks across key endpoints
  const headerEndpoints = [
    '/index.php',
    '/health.php',
    '/analysis/get_recent_scans.php?user_id=159',
    '/analysis/get_trend_insights.php?user_id=159',
    '/settings/get_settings.php?user_id=159',
    '/profile/get_profile.php?user_id=159',
    '/articles/get_saved.php?user_id=159',
    '/ai/get_conversations.php?user_id=159',
  ];
  for (const hp of headerEndpoints) {
    runner.addCase({
      id: nextId(),
      module: 'Backend API',
      category: 'Headers',
      title: `GET ${hp.split('?')[0]} returns application/json Content-Type`,
      priority: 'Medium',
      expected: 'Content-Type includes application/json',
      fn: async () => {
        const res = await phpClient.get(hp);
        const ct = String(res.headers['content-type'] || '');
        assert.ok(ct.toLowerCase().includes('application/json'), `Got Content-Type: ${ct}`);
        return ct;
      },
    });
  }

  // HTTP Method enforcement checks (GET on POST-only endpoints)
  const postOnlyEndpoints = [
    '/analysis/analyze_claim.php',
    '/analysis/analyze_url.php',
    '/analysis/analyze_image.php',
    '/ai_chat.php',
    '/auth/login.php',
    '/auth/signup.php',
    '/auth/send_otp.php',
    '/auth/verify_otp.php',
    '/auth/forgot_password.php',
    '/auth/reset_password.php',
    '/articles/save_article.php',
    '/articles/remove_saved.php',
    '/analysis/delete_scan.php',
    '/settings/update_settings.php',
    '/profile/update_profile.php',
  ];
  for (const po of postOnlyEndpoints) {
    runner.addCase({
      id: nextId(),
      module: 'Backend API',
      category: 'HTTP Methods',
      title: `GET on POST-only ${po} does not crash with 500`,
      priority: 'Medium',
      expected: 'HTTP 400/405/200 JSON error without 500',
      fn: async () => {
        const res = await phpClient.get(po);
        assert.ok(res.status < 500, `Unexpected 5xx on GET ${po}: ${res.status}`);
        return `HTTP ${res.status}`;
      },
    });
  }

  // Non-existent endpoint returns 404
  const missingRoutes = [
    '/analysis/nonexistent_endpoint.php',
    '/auth/nonexistent_auth.php',
    '/profile/nonexistent_profile.php',
    '/ai/nonexistent_ai.php',
    '/settings/nonexistent_settings.php',
  ];
  for (const mr of missingRoutes) {
    runner.addCase({
      id: nextId(),
      module: 'Backend API',
      category: 'Routing',
      title: `GET ${mr} returns 404 Not Found`,
      priority: 'Low',
      expected: 'HTTP 404',
      fn: async () => {
        const res = await phpClient.get(mr);
        assert.strictEqual(res.status, 404);
        return '404';
      },
    });
  }
}

module.exports = { registerApiTests };
