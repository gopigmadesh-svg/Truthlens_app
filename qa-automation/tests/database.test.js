const mysql = require('mysql2/promise');
const { assert } = require('../core/http');
const env = require('../config/env');

function registerDatabaseTests(runner) {
  let idx = 1;
  const nextId = () => `DB-${String(idx++).padStart(3, '0')}`;

  async function withDb(fn) {
    const conn = await mysql.createConnection(env.db);
    try {
      return await fn(conn);
    } finally {
      await conn.end();
    }
  }

  runner.addCase({
    id: nextId(),
    module: 'Database',
    category: 'Connectivity',
    title: 'MySQL connection & ping succeeds on truthlense database',
    priority: 'Critical',
    expected: 'Connection active and ping succeeds',
    fn: async () => withDb(async (conn) => {
      await conn.ping();
      const [rows] = await conn.query('SELECT DATABASE() AS db');
      assert.strictEqual(rows[0].db, env.db.database);
      return `Connected to ${rows[0].db}`;
    }),
  });

  const requiredTables = [
    'users',
    'scans',
    'saved_articles',
    'user_settings',
    'ai_conversations',
    'ai_messages',
    'password_resets',
  ];

  for (const tbl of requiredTables) {
    runner.addCase({
      id: nextId(),
      module: 'Database',
      category: 'Schema',
      title: `Table '${tbl}' exists in truthlense`,
      priority: 'Critical',
      expected: `SHOW TABLES LIKE '${tbl}' returns 1 row`,
      fn: async () => withDb(async (conn) => {
        const [rows] = await conn.query('SHOW TABLES LIKE ?', [tbl]);
        assert.strictEqual(rows.length, 1, `Missing table ${tbl}`);
        return `${tbl} exists`;
      }),
    });

    runner.addCase({
      id: nextId(),
      module: 'Database',
      category: 'Integrity',
      title: `Table '${tbl}' supports SELECT COUNT(*) cleanly`,
      priority: 'Medium',
      expected: 'Non-negative row count returned',
      fn: async () => withDb(async (conn) => {
        const [rows] = await conn.query(`SELECT COUNT(*) AS cnt FROM \`${tbl}\``);
        assert.ok(rows[0].cnt >= 0);
        return `rows=${rows[0].cnt}`;
      }),
    });

    runner.addCase({
      id: nextId(),
      module: 'Database',
      category: 'Charset',
      title: `Table '${tbl}' uses utf8mb4 collation`,
      priority: 'Medium',
      expected: 'Table collation starts with utf8mb4',
      fn: async () => withDb(async (conn) => {
        const [rows] = await conn.query('SHOW TABLE STATUS LIKE ?', [tbl]);
        assert.strictEqual(rows.length, 1);
        assert.ok(String(rows[0].Collation || '').startsWith('utf8mb4'), `Collation: ${rows[0].Collation}`);
        return rows[0].Collation;
      }),
    });
  }

  // Column checks for core tables
  const expectedColumns = [
    { table: 'scans', col: 'id' },
    { table: 'scans', col: 'user_id' },
    { table: 'scans', col: 'title' },
    { table: 'scans', col: 'content' },
    { table: 'scans', col: 'scan_type' },
    { table: 'scans', col: 'trust_score' },
    { table: 'scans', col: 'verdict' },
    { table: 'scans', col: 'reasoning' },
    { table: 'scans', col: 'source_credibility' },
    { table: 'scans', col: 'created_at' },
    { table: 'users', col: 'id' },
    { table: 'users', col: 'email' },
    { table: 'users', col: 'password' },
    { table: 'saved_articles', col: 'user_id' },
    { table: 'user_settings', col: 'user_id' },
    { table: 'ai_conversations', col: 'id' },
    { table: 'ai_messages', col: 'conversation_id' },
    { table: 'password_resets', col: 'email' },
  ];

  for (const ec of expectedColumns) {
    runner.addCase({
      id: nextId(),
      module: 'Database',
      category: 'Columns',
      title: `Column '${ec.table}.${ec.col}' exists`,
      priority: 'High',
      expected: `SHOW COLUMNS returns ${ec.col}`,
      fn: async () => withDb(async (conn) => {
        const [rows] = await conn.query(`SHOW COLUMNS FROM \`${ec.table}\` LIKE ?`, [ec.col]);
        assert.strictEqual(rows.length, 1, `Missing column ${ec.table}.${ec.col}`);
        return `${ec.col} (${rows[0].Type})`;
      }),
    });
  }
}

module.exports = { registerDatabaseTests };
