const { assert, phpClient, mlClient, slmClient } = require('../core/http');

function registerAiSlmTests(runner) {
  let idx = 1;
  const nextId = () => `AI-${String(idx++).padStart(3, '0')}`;

  // 1. ML Engine (:5000) & SLM Engine (:5001) Health
  runner.addCase({
    id: nextId(),
    module: 'AI & SLM',
    category: 'Service Health',
    title: 'ML Engine (:5000) /health returns healthy',
    priority: 'Critical',
    expected: 'HTTP 200 and Logistic Regression + TF-IDF loaded',
    fn: async () => {
      const res = await mlClient.get('/health');
      assert.strictEqual(res.status, 200);
      assert.strictEqual(res.data.status, 'healthy');
      return `${res.data.model_type || 'healthy'}`;
    },
  });

  runner.addCase({
    id: nextId(),
    module: 'AI & SLM',
    category: 'Service Health',
    title: 'SLM Engine (:5001) /health returns healthy with Qwen 2.5 1.5B loaded',
    priority: 'Critical',
    expected: 'HTTP 200 and model_loaded=true',
    fn: async () => {
      const res = await slmClient.get('/health');
      assert.strictEqual(res.status, 200);
      assert.strictEqual(res.data.status, 'healthy');
      assert.strictEqual(res.data.model_loaded, true);
      return `${res.data.model}`;
    },
  });

  // 2. ML Stylistic /predict tests
  const mlTexts = [
    'NASA confirmed the Apollo 11 mission landed on the Moon in July 1969.',
    'SHOCKING SECRET!! Doctors hate this one miracle cure for all diseases 100% guaranteed!!',
    'Reuters reported quarterly central bank interest rate decisions on Tuesday.',
    'CLICK NOW before government deletes this hidden truth about 5G microchips!!',
    'Water boils at 100 degrees Celsius at standard atmospheric pressure.',
    'The Large Hadron Collider at CERN operates on the France-Switzerland border.',
    'BREAKING: Aliens landed in secret underground base yesterday!!',
    'World Health Organization released updated global immunization data.',
    'India and England played a five-match Test series in England in 2025.',
    'Share this immediately with 10 friends or your account will be banned.',
  ];

  for (const txt of mlTexts) {
    runner.addCase({
      id: nextId(),
      module: 'AI & SLM',
      category: 'ML Stylistic Classifier',
      title: `ML /predict classifies sample: ${txt.slice(0, 42)}`,
      priority: 'Medium',
      expected: 'HTTP 200 with prediction REAL/FAKE and numeric confidence',
      fn: async () => {
        const res = await mlClient.post('/predict', { text: txt });
        assert.strictEqual(res.status, 200);
        const pred = res.data.prediction || res.data.label;
        assert.ok(pred === 'REAL' || pred === 'FAKE', `Unexpected pred: ${JSON.stringify(res.data)}`);
        return `${pred}`;
      },
    });
  }

  // ML /predict negative cases
  const badMlInputs = [{}, { text: '' }, { text: '   ' }, { wrong_field: 'abc' }, { text: null }];
  for (const bm of badMlInputs) {
    runner.addCase({
      id: nextId(),
      module: 'AI & SLM',
      category: 'ML Validation',
      title: `ML /predict rejects invalid body (${JSON.stringify(bm)})`,
      priority: 'Medium',
      expected: 'HTTP 400/422 without 500',
      fn: async () => {
        const res = await mlClient.post('/predict', bm);
        assert.ok(res.status < 500);
        return `HTTP ${res.status}`;
      },
    });
  }

  // 3. Direct SLM /verify grounded NLI unit tests (fast local inference, no external network)
  const slmVerifyCases = [
    {
      title: 'SLM /verify supports corroborating source',
      claim: 'The Moon is Earth\'s only natural satellite.',
      sources: [{ title: 'Moon', publisher: 'Wikipedia', domain: 'en.wikipedia.org', url: 'https://en.wikipedia.org/wiki/Moon', snippet: 'The Moon is Earth\'s only natural satellite.' }],
      expectVerdicts: ['TRUE'],
    },
    {
      title: 'SLM /verify rejects permanent multi-moon claim vs temporary quasi-moon',
      claim: 'NASA officially confirmed in 2026 that the Earth has two natural moons orbiting permanently.',
      sources: [{ title: 'Claimed moons of Earth', publisher: 'Wikipedia', domain: 'en.wikipedia.org', url: 'https://en.wikipedia.org/wiki/Claimed_moons_of_Earth', snippet: 'Earth has only one natural satellite, the Moon. Temporary quasi-moons and mini-moons are asteroids.' }],
      expectVerdicts: ['FALSE'],
    },
    {
      title: 'SLM /verify returns NULL when sources array is empty (strict evidence-bound)',
      claim: 'My neighbour won the lottery yesterday.',
      sources: [],
      expectVerdicts: ['NULL'],
    },
    {
      title: 'SLM /verify handles Unicode en-dash 2025–2027 normalization',
      claim: 'The series was part of the World Test Championship 2025–2027 cycle.',
      sources: [{ title: '2025–2027 World Test Championship', publisher: 'Wikipedia', domain: 'en.wikipedia.org', url: 'https://en.wikipedia.org/wiki/2025-2027_World_Test_Championship', snippet: 'The 2025-2027 ICC World Test Championship is the fourth edition of the ICC World Test Championship.' }],
      expectVerdicts: ['TRUE', 'NULL'],
    },
    {
      title: 'SLM /verify includes 3-line original_explanation',
      claim: 'Water boils at 100 degrees Celsius at standard atmospheric pressure.',
      sources: [{ title: 'Boiling point', publisher: 'Wikipedia', domain: 'en.wikipedia.org', url: 'https://en.wikipedia.org/wiki/Boiling_point', snippet: 'The boiling point of water is 100 degrees Celsius at standard atmospheric pressure.' }],
      expectVerdicts: ['TRUE'],
      check3Lines: true,
    },
    {
      title: 'SLM /verify detects date contradiction',
      claim: 'Apollo 11 landed on the Moon in 1975.',
      sources: [{ title: 'Apollo 11', publisher: 'NASA', domain: 'nasa.gov', url: 'https://www.nasa.gov/', snippet: 'Apollo 11 landed humans on the Moon in July 1969.' }],
      expectVerdicts: ['FALSE', 'NULL'],
    },
  ];

  for (const sv of slmVerifyCases) {
    runner.addCase({
      id: nextId(),
      module: 'AI & SLM',
      category: 'SLM Grounded NLI',
      title: sv.title,
      priority: 'Critical',
      expected: `Verdict in [${sv.expectVerdicts.join(', ')}]`,
      fn: async () => {
        const res = await slmClient.post('/verify', { claim: sv.claim, sources: sv.sources });
        assert.strictEqual(res.status, 200);
        assert.strictEqual(res.data.success, true);
        assert.ok(sv.expectVerdicts.includes(res.data.verdict), `Got ${res.data.verdict}: ${res.data.explanation}`);
        if (sv.check3Lines) {
          const lines = String(res.data.original_explanation || '').split('\n').filter(Boolean);
          assert.strictEqual(lines.length, 3, `Expected 3 lines, got ${lines.length}`);
        }
        return `${res.data.verdict} (${res.data.trust_score})`;
      },
    });
  }

  // SLM /verify negative cases
  const badSlmVerify = [{}, { claim: '' }, { claim: 'test', sources: 'not-a-list' }];
  for (const bsv of badSlmVerify) {
    runner.addCase({
      id: nextId(),
      module: 'AI & SLM',
      category: 'SLM Validation',
      title: `SLM /verify rejects invalid input (${JSON.stringify(bsv)})`,
      priority: 'Medium',
      expected: 'HTTP 400',
      fn: async () => {
        const res = await slmClient.post('/verify', bsv);
        assert.strictEqual(res.status, 400);
        return '400';
      },
    });
  }

  // 4. SLM /chat & ai_chat.php tests
  const chatPrompts = [
    'What can TruthLens verify?',
    'How does TruthLens calculate Trust Score?',
    'Explain why AI-generated images are flagged.',
  ];
  for (const cp of chatPrompts) {
    runner.addCase({
      id: nextId(),
      module: 'AI & SLM',
      category: 'AI Chat',
      title: `ai_chat.php responds to: ${cp}`,
      priority: 'High',
      expected: 'HTTP 200, success=true, non-empty reply',
      fn: async () => {
        const res = await phpClient.post('/ai_chat.php', { message: cp });
        assert.strictEqual(res.status, 200);
        assert.strictEqual(res.data.success, true);
        assert.ok(String(res.data.reply || '').trim().length > 10);
        return `replyLen=${res.data.reply.length}`;
      },
    });
  }

  // 5. Live End-to-End RAG Verification Suite via analyze_claim.php (covering all verdict types)
  const e2eClaims = [
    {
      title: 'E2E Verified True: NASA Moon satellite fact',
      claim: "The Moon is Earth's only natural satellite.",
      expectVerdict: ['Verified / True'],
      expectScoreNotNull: true,
    },
    {
      title: 'E2E False: NASA 2026 two permanent moons',
      claim: 'NASA officially confirmed in 2026 that the Earth has two natural moons orbiting permanently.',
      expectVerdict: ['False', 'Needs Further Verification'],
      forbidVerdict: 'Verified / True',
    },
    {
      title: 'E2E False: Flat Earth claim',
      claim: 'The Earth is flat',
      expectVerdict: ['False'],
      expectScoreNotNull: true,
    },
    {
      title: 'E2E N/A: Speculative private rumor',
      claim: 'My neighbour won the lottery yesterday',
      expectVerdict: ['Needs Further Verification'],
      expectScoreNull: true,
    },
    {
      title: 'E2E Verified True: Multi-sentence CERN LHC claim',
      claim: "The Large Hadron Collider at CERN is the world's largest and highest-energy particle accelerator, located near Geneva on the France-Switzerland border. It was built between 1998 and 2008 and helped confirm the existence of the Higgs boson in 2012.",
      expectVerdict: ['Verified / True'],
      expectScoreNotNull: true,
    },
    {
      title: 'E2E Verified True: Giant anaconda 2024 discovery',
      claim: 'Scientists discovered a new species of giant anaconda in the Amazon rainforest in 2024.',
      expectVerdict: ['Verified / True'],
      expectScoreNotNull: true,
    },
    {
      title: 'E2E Verified True: Multi-sentence India-England Test series with en-dash',
      claim: 'India and England played a five-match Test series in England in 2025. The series was part of the World Test Championship 2025–2027 cycle. They competed across five Test matches.',
      expectVerdict: ['Verified / True'],
      expectScoreNotNull: true,
    },
    {
      title: 'E2E Verified True: Virat Kohli 50 ODI centuries (quoted)',
      claim: '"Virat Kohli became the first Indian cricketer to score 50 centuries in One Day International (ODI) cricket."',
      expectVerdict: ['Verified / True'],
      expectScoreNotNull: true,
    },
    {
      title: 'E2E URL Verified True: Apollo 11 Wikipedia',
      claim: 'https://en.wikipedia.org/wiki/Apollo_11',
      scan_type: 'url',
      expectVerdict: ['Verified / True'],
      expectScoreNotNull: true,
    },
    {
      title: 'E2E URL Tier-1 Official: nasa.gov',
      claim: 'https://www.nasa.gov/',
      scan_type: 'url',
      expectVerdict: ['Verified / True'],
      expectScoreNotNull: true,
    },
  ];

  for (const ec of e2eClaims) {
    runner.addCase({
      id: nextId(),
      module: 'AI & SLM',
      category: 'E2E Verification',
      title: ec.title,
      priority: 'Critical',
      expected: `Verdict in [${ec.expectVerdict.join(', ')}] + 3-line original_explanation`,
      fn: async () => {
        const res = await phpClient.post('/analysis/analyze_claim.php', {
          claim: ec.claim,
          scan_type: ec.scan_type || 'news',
        });
        assert.strictEqual(res.status, 200);
        assert.strictEqual(res.data.success, true);
        const d = res.data.data;
        assert.ok(ec.expectVerdict.includes(d.verdict), `Expected ${ec.expectVerdict}, got ${d.verdict}`);
        if (ec.forbidVerdict) {
          assert.notStrictEqual(d.verdict, ec.forbidVerdict);
        }
        if (ec.expectScoreNotNull) {
          assert.strictEqual(typeof d.trust_score, 'number', `Expected numeric score, got ${d.trust_score}`);
        }
        if (ec.expectScoreNull) {
          assert.strictEqual(d.trust_score, null, `Expected null score, got ${d.trust_score}`);
        }
        const lines = String(d.original_explanation || '').split('\n').filter(Boolean);
        assert.strictEqual(lines.length, 3, `Expected 3-line original_explanation, got ${lines.length}`);
        return `${d.verdict} (${d.trust_score})`;
      },
    });
  }
}

module.exports = { registerAiSlmTests };
