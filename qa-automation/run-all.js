const { QARunner } = require('./core/runner');
const { registerApiTests } = require('./tests/api.test');
const { registerAuthTests } = require('./tests/auth.test');
const { registerValidationTests } = require('./tests/validation.test');
const { registerSecurityTests } = require('./tests/security.test');
const { registerDatabaseTests } = require('./tests/database.test');
const { registerAiSlmTests } = require('./tests/ai_slm.test');
const { registerPerformanceTests } = require('./tests/performance.test');
const { registerReliabilityTests } = require('./tests/reliability.test');
const { registerUiAutomationPlans } = require('./tests/ui_automation_plan');
const { generateExcelReport } = require('./reports/generate_excel');
const { generateHtmlReport } = require('./reports/generate_html');

async function main() {
  const runner = new QARunner();
  registerApiTests(runner);
  registerAuthTests(runner);
  registerValidationTests(runner);
  registerSecurityTests(runner);
  registerDatabaseTests(runner);
  registerAiSlmTests(runner);
  registerPerformanceTests(runner);
  registerReliabilityTests(runner);
  registerUiAutomationPlans(runner);

  console.log(`Registered ${runner.cases.length} unique test cases. Executing live suites...`);
  const report = await runner.runAll();

  const excelPath = await generateExcelReport(report);
  const htmlPath = generateHtmlReport(report);

  console.log('=== EXECUTION SUMMARY ===');
  console.log(JSON.stringify(report.summary, null, 2));
  console.log(`Excel Report: ${excelPath}`);
  console.log(`HTML Report:  ${htmlPath}`);

  if (report.defects.length > 0) {
    console.log(`Defects Found (${report.defects.length}):`);
    for (const d of report.defects.slice(0, 15)) {
      console.log(`  [${d.defectId}] ${d.testCaseId} (${d.module}) - ${d.summary}: ${d.actual}`);
    }
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
