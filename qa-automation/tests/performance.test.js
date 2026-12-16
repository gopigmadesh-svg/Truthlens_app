const { assert, phpClient, mlClient, slmClient, webClient } = require('../core/http');

function registerPerformanceTests(runner) {
  let idx = 1;
  const nextId = () => `PERF-${String(idx++).padStart(3, '0')}`;

  const fastTargets = [
    { client: phpClient, path: '/index.php', maxMs: 1000, label: 'PHP /index.php' },
    { client: phpClient, path: '/health.php', maxMs: 1000, label: 'PHP /health.php' },
    { client: phpClient, path: '/analysis/get_recent_scans.php?user_id=159', maxMs: 1200, label: 'PHP get_recent_scans' },
    { client: phpClient, path: '/analysis/get_trend_insights.php?user_id=159', maxMs: 1200, label: 'PHP get_trend_insights' },
    { client: phpClient, path: '/settings/get_settings.php?user_id=159', maxMs: 1000, label: 'PHP get_settings' },
    { client: phpClient, path: '/profile/get_profile.php?user_id=159', maxMs: 1000, label: 'PHP get_profile' },
    { client: phpClient, path: '/articles/get_saved.php?user_id=159', maxMs: 1000, label: 'PHP get_saved' },
    { client: mlClient, path: '/health', maxMs: 1000, label: 'ML /health' },
    { client: slmClient, path: '/health', maxMs: 1000, label: 'SLM /health' },
    { client: webClient, path: '/', maxMs: 1500, label: 'Web App /' },
  ];

  // 2 samples each = 20 latency threshold checks
  for (let sample = 1; sample <= 2; sample++) {
    for (const ft of fastTargets) {
      runner.addCase({
        id: nextId(),
        module: 'Performance',
        category: 'Response Time',
        title: `${ft.label} latency < ${ft.maxMs}ms (sample ${sample})`,
        priority: 'Medium',
        expected: `HTTP 200 within ${ft.maxMs}ms`,
        fn: async () => {
          const t0 = Date.now();
          const res = await ft.client.get(ft.path);
          const ms = Date.now() - t0;
          assert.strictEqual(res.status, 200);
          assert.ok(ms < ft.maxMs, `Slow response: ${ms}ms >= ${ft.maxMs}ms`);
          return `${ms}ms`;
        },
      });
    }
  }

  // ML /predict latency checks (5 samples)
  for (let i = 1; i <= 5; i++) {
    runner.addCase({
      id: nextId(),
      module: 'Performance',
      category: 'ML Inference Latency',
      title: `ML /predict responds < 1000ms (sample ${i})`,
      priority: 'Medium',
      expected: 'HTTP 200 within 1000ms',
      fn: async () => {
        const t0 = Date.now();
        const res = await mlClient.post('/predict', { text: `Sample headline number ${i} from Reuters news desk.` });
        const ms = Date.now() - t0;
        assert.strictEqual(res.status, 200);
        assert.ok(ms < 1000, `Slow ML predict: ${ms}ms`);
        return `${ms}ms`;
      },
    });
  }

  // Concurrent load burst checks
  const burstSizes = [5, 10, 15, 20, 25];
  for (const n of burstSizes) {
    runner.addCase({
      id: nextId(),
      module: 'Performance',
      category: 'Concurrency',
      title: `PHP /index.php handles ${n} concurrent requests with 100% 200 OK`,
      priority: 'High',
      expected: `All ${n} requests return HTTP 200`,
      fn: async () => {
        const t0 = Date.now();
        const responses = await Promise.all(
          Array.from({ length: n }, () => phpClient.get('/index.php'))
        );
        const ms = Date.now() - t0;
        for (const r of responses) {
          assert.strictEqual(r.status, 200);
        }
        return `${n} reqs in ${ms}ms`;
      },
    });
  }

  for (const n of [5, 10, 15, 20, 25]) {
    runner.addCase({
      id: nextId(),
      module: 'Performance',
      category: 'ML Concurrency',
      title: `ML /health handles ${n} concurrent requests cleanly`,
      priority: 'Medium',
      expected: `All ${n} requests return HTTP 200`,
      fn: async () => {
        const t0 = Date.now();
        const responses = await Promise.all(
          Array.from({ length: n }, () => mlClient.get('/health'))
        );
        const ms = Date.now() - t0;
        for (const r of responses) {
          assert.strictEqual(r.status, 200);
        }
        return `${n} reqs in ${ms}ms`;
      },
    });
  }
}

module.exports = { registerPerformanceTests };
