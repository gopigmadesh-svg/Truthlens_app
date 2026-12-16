const mysql = require('mysql2/promise');
const { assert, phpClient } = require('../core/http');
const env = require('../config/env');

function registerReliabilityTests(runner) {
  let idx = 1;
  const nextId = () => `REL-${String(idx++).padStart(3, '0')}`;

  runner.addCase({
    id: nextId(),
    module: 'Reliability & Integration',
    category: 'E2E Persistence',
    title: 'analyze_claim persists record to MySQL scans table and matches response ID',
    priority: 'Critical',
    expected: 'Returned data.id exists in scans table with matching verdict and original_explanation',
    fn: async () => {
      const claim = 'Water boils at 100 degrees Celsius at standard atmospheric pressure.';
      const res = await phpClient.post('/analysis/analyze_claim.php', { claim });
      assert.strictEqual(res.status, 200);
      const id = res.data.data.id;
      assert.ok(id > 0, `Invalid scan id: ${id}`);

      const conn = await mysql.createConnection(env.db);
      try {
        const [rows] = await conn.query('SELECT id, verdict, reasoning FROM scans WHERE id = ?', [id]);
        assert.strictEqual(rows.length, 1);
        assert.strictEqual(rows[0].verdict, res.data.data.verdict);
        const reasoning = JSON.parse(rows[0].reasoning || '{}');
        assert.ok(String(reasoning.original_explanation || '').includes('Core Finding:'));
        await conn.query('DELETE FROM scans WHERE id = ?', [id]);
      } finally {
        await conn.end();
      }
      return `Persisted & verified scan #${id}`;
    },
  });

  // Response schema consistency checks across repeated endpoints
  const schemaChecks = [
    { path: '/index.php', keys: ['success', 'service', 'status'] },
    { path: '/health.php', keys: ['status'] },
    { path: '/analysis/get_recent_scans.php?user_id=159', keys: ['success'] },
    { path: '/analysis/get_trend_insights.php?user_id=159', keys: ['success'] },
    { path: '/settings/get_settings.php?user_id=159', keys: ['success'] },
    { path: '/profile/get_profile.php?user_id=159', keys: ['success'] },
    { path: '/articles/get_saved.php?user_id=159', keys: ['success'] },
    { path: '/ai/get_conversations.php?user_id=159', keys: ['success'] },
  ];

  for (const sc of schemaChecks) {
    runner.addCase({
      id: nextId(),
      module: 'Reliability & Integration',
      category: 'Schema Contract',
      title: `Endpoint ${sc.path.split('?')[0]} includes required keys [${sc.keys.join(', ')}]`,
      priority: 'High',
      expected: 'All expected top-level JSON keys present',
      fn: async () => {
        const res = await phpClient.get(sc.path);
        assert.strictEqual(res.status, 200);
        for (const k of sc.keys) {
          assert.ok(Object.prototype.hasOwnProperty.call(res.data, k), `Missing key ${k}`);
        }
        return 'Schema valid';
      },
    });
  }

  // Repeated deterministic ML /predict consistency
  for (let i = 1; i <= 10; i++) {
    runner.addCase({
      id: nextId(),
      module: 'Reliability & Integration',
      category: 'Determinism',
      title: `Repeated claim normalization/JSON contract stability run #${i}`,
      priority: 'Medium',
      expected: 'Empty/short claim consistently returns deterministic safe response',
      fn: async () => {
        const res = await phpClient.post('/analysis/analyze_claim.php', { claim: 'hi' });
        assert.strictEqual(res.status, 200);
        assert.strictEqual(res.data.data.trust_score, null);
        assert.strictEqual(res.data.data.verdict, 'Needs Further Verification');
        return 'Deterministic N/A';
      },
    });
  }
}

module.exports = { registerReliabilityTests };
