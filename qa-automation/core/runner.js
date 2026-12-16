const fs = require('fs');
const path = require('path');

class QARunner {
  constructor() {
    this.cases = [];
    this.defects = [];
  }

  addCase({
    id,
    module,
    category,
    title,
    priority = 'Medium',
    expected,
    fn,
    skipReason = null,
  }) {
    this.cases.push({
      id,
      module,
      category,
      title,
      priority,
      expected,
      fn,
      skipReason,
    });
  }

  async runAll() {
    const startedAt = new Date().toISOString();
    const results = [];

    for (const tc of this.cases) {
      if (tc.skipReason) {
        results.push({
          id: tc.id,
          module: tc.module,
          category: tc.category,
          title: tc.title,
          priority: tc.priority,
          expected: tc.expected,
          status: 'SKIPPED',
          durationMs: 0,
          actual: tc.skipReason,
          error: null,
        });
        continue;
      }

      const t0 = Date.now();
      try {
        const actual = await tc.fn();
        const durationMs = Date.now() - t0;
        results.push({
          id: tc.id,
          module: tc.module,
          category: tc.category,
          title: tc.title,
          priority: tc.priority,
          expected: tc.expected,
          status: 'PASS',
          durationMs,
          actual: typeof actual === 'string' ? actual : JSON.stringify(actual ?? 'OK'),
          error: null,
        });
      } catch (err) {
        const durationMs = Date.now() - t0;
        const msg = err && err.message ? err.message : String(err);
        results.push({
          id: tc.id,
          module: tc.module,
          category: tc.category,
          title: tc.title,
          priority: tc.priority,
          expected: tc.expected,
          status: 'FAIL',
          durationMs,
          actual: `FAILED: ${msg}`,
          error: msg,
        });
        this.defects.push({
          defectId: `DEF-${String(this.defects.length + 1).padStart(3, '0')}`,
          testCaseId: tc.id,
          module: tc.module,
          severity: tc.priority === 'Critical' ? 'Critical' : (tc.priority === 'High' ? 'High' : 'Medium'),
          summary: tc.title,
          expected: tc.expected,
          actual: msg,
        });
      }
    }

    const finishedAt = new Date().toISOString();
    const total = results.length;
    const executed = results.filter((r) => r.status === 'PASS' || r.status === 'FAIL').length;
    const passed = results.filter((r) => r.status === 'PASS').length;
    const failed = results.filter((r) => r.status === 'FAIL').length;
    const skipped = results.filter((r) => r.status === 'SKIPPED').length;

    const summary = {
      startedAt,
      finishedAt,
      totalCases: total,
      executed,
      passed,
      failed,
      skipped,
      passRateExecuted: executed > 0 ? Number(((passed / executed) * 100).toFixed(2)) : 0,
      coverageRate: total > 0 ? Number(((executed / total) * 100).toFixed(2)) : 0,
    };

    const outDir = path.join(__dirname, '..', 'reports');
    if (!fs.existsSync(outDir)) fs.mkdirSync(outDir, { recursive: true });
    fs.writeFileSync(
      path.join(outDir, 'results.json'),
      JSON.stringify({ summary, results, defects: this.defects }, null, 2),
      'utf8'
    );

    return { summary, results, defects: this.defects };
  }
}

module.exports = { QARunner };
