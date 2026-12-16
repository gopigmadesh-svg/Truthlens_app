# MASTER PROMPT
## COMPLETE FULL STACK SOFTWARE TESTING, QUALITY ASSURANCE AND CI/CD AUTOMATION

### 1. ROLE AND OBJECTIVE

Act as a Senior Software Quality Assurance Engineer, Software Development Engineer in Test (SDET), Performance Testing Engineer, Application Security Engineer and DevOps Engineer.

My existing workspace contains multiple folders belonging to a completed software application, including:

- Android application.
- Web application.
- Backend API application.
- Database configuration and schema.

The Android and web applications communicate with the same backend and database.

Your responsibility is to analyse the entire workspace and implement a complete, professional, automated software testing framework using Node.js and JavaScript.

The framework must contain a minimum of 400 unique, meaningful and project-specific test cases.

Use Selenium WebDriver for web automation and Appium for Android automation.

You must implement, configure, execute, analyse and document the tests. Do not stop after providing explanations, sample code or a testing plan.

Proceed through all the following phases.

---

## PHASE 1 — COMPLETE PROJECT ANALYSIS

Read and understand the existing workspace before implementing tests.

Identify:

- Android project folder.
- Web application folder.
- Backend folder.
- Database schema.
- Application architecture.
- Technologies and frameworks.
- Application modules.
- User roles.
- Authentication mechanisms.
- Android package name and main activity.
- Android SDK and Gradle configuration.
- Web application routes.
- Backend API endpoints.
- Request and response formats.
- Database tables and relationships.
- Business logic.
- Third-party integrations.
- AI, SLM and RAG features, if available.
- Existing Git repositories.
- Existing GitHub workflows.
- Environment configurations.

Trace the complete data flow between Android, web, backend and database.

Generate:

- PROJECT_ANALYSIS.md
- ARCHITECTURE_ANALYSIS.md
- FEATURE_INVENTORY.md
- API_INVENTORY.md
- DATABASE_INVENTORY.md
- TEST_PLAN.md
- REQUIREMENTS_TRACEABILITY.md

Do not assume features or endpoints that are not implemented in the project.

---

## PHASE 2 — CENTRALIZED TESTING FRAMEWORK

Create a new folder named `testing` inside the existing workspace.

Maintain the following structure while preserving the original application folder names.

```text
Project-Workspace/
├── android/
├── web/
├── backend/
├── testing/
│   ├── config/
│   ├── fixtures/
│   ├── test-data/
│   ├── page-objects/
│   │   ├── web/
│   │   └── android/
│   ├── tests/
│   │   ├── web/
│   │   ├── android/
│   │   ├── api/
│   │   ├── database/
│   │   ├── integration/
│   │   ├── validation/
│   │   ├── authentication/
│   │   ├── security/
│   │   ├── performance/
│   │   ├── accessibility/
│   │   ├── reliability/
│   │   └── ai/
│   ├── utilities/
│   ├── scripts/
│   ├── reports/
│   │   ├── excel/
│   │   ├── html/
│   │   ├── json/
│   │   ├── junit/
│   │   ├── screenshots/
│   │   │   ├── web/
│   │   │   └── android/
│   │   ├── logs/
│   │   ├── performance/
│   │   └── security/
│   ├── documentation/
│   ├── package.json
│   ├── package-lock.json
│   ├── .env.example
│   ├── .gitignore
│   ├── .mocharc.json
│   ├── wdio.conf.js
│   └── README.md
└── .github/
    └── workflows/
```

Initialize a separate Node.js project.

Install compatible versions of:

- selenium-webdriver
- appium
- Appium UiAutomator2 driver
- webdriverio
- mocha
- chai
- axios
- exceljs
- dotenv
- mochawesome
- mysql2
- autocannon
- axe-core
- Appropriate JUnit reporting packages

Verify Node.js, Java, Android SDK, browser and dependency compatibility before installation.

Use a lockfile for reproducible installations.

Do not replace Selenium with Playwright or Cypress.

---

## PHASE 3 — TEST ENVIRONMENT CONFIGURATION

Create an isolated testing environment with synthetic data.

Configure environment variables for:

```text
WEB_BASE_URL
API_BASE_URL
ANDROID_APP_PATH
ANDROID_PACKAGE
ANDROID_ACTIVITY
APPIUM_SERVER_URL
ANDROID_DEVICE_NAME
ANDROID_PLATFORM_VERSION
TEST_USER_EMAIL
TEST_USER_PASSWORD
TEST_ADMIN_EMAIL
TEST_ADMIN_PASSWORD
TEST_DB_HOST
TEST_DB_PORT
TEST_DB_NAME
TEST_DB_USER
TEST_DB_PASSWORD
TEST_TIMEOUT
BROWSER
HEADLESS
```

Requirements:

- Use a separate testing database.
- Use synthetic user accounts.
- Provide repeatable database seed scripts.
- Provide test data cleanup scripts.
- Never use production customer information.
- Never commit passwords, tokens or API keys.
- Use sandbox or mock integrations for SMS, OTP, email, payments and external AI services where necessary.
- Bind performance and security checks to the isolated local test environment.
- Verify the target environment before executing tests.
- Stop execution if the target is a production environment.

Create a preflight verification script to check all required services and software.

---

## PHASE 4 — MINIMUM 400 UNIQUE TEST CASES

Implement the following minimum test distribution.

| Category | Minimum |
|---|---:|
| Web functional tests | 80 |
| Android functional tests | 80 |
| Backend API tests | 70 |
| Database tests | 25 |
| Cross-platform integration tests | 30 |
| Input validation and boundary tests | 30 |
| Authentication and authorization tests | 20 |
| Defensive security checks | 25 |
| Performance and load tests | 15 |
| Responsive and accessibility tests | 15 |
| Reliability and recovery tests | 10 |
| Total | 400 |

Increase the number of tests beyond 400 wherever the application supports additional meaningful scenarios.

Every test must have a unique identifier.

Use the following prefixes:

```text
WEB-001
AND-001
API-001
DB-001
INT-001
VAL-001
AUTH-001
SEC-001
PERF-001
ACC-001
REL-001
AI-001
```

Include:

- Positive testing.
- Negative testing.
- Boundary value analysis.
- Equivalence partitioning.
- Decision table testing.
- State transition testing.
- End-to-end testing.
- Regression testing.
- Smoke testing.
- Sanity testing.
- Functional testing.
- Non-functional testing.
- Integration testing.
- System testing.

Do not create duplicate test cases merely to increase the test count.

Running the same test on multiple browsers must not be counted as multiple unique test cases unless it validates genuinely different requirements.

Implement a test inventory verification script that checks the total unique test count.

---

## PHASE 5 — WEB APPLICATION TESTING USING SELENIUM

Implement a minimum of 80 web functional tests using Selenium WebDriver, JavaScript and Mocha.

Use the Page Object Model design pattern.

Perform actual browser-based automated interactions.

Test all applicable application features:

- Website launch.
- Home page rendering.
- Page titles.
- Navigation menus.
- Navigation links.
- Header and footer.
- Registration.
- Login.
- Invalid login.
- Logout.
- Password visibility.
- Password reset.
- Dashboard.
- User profile.
- Profile editing.
- Search.
- Sorting.
- Filtering.
- Pagination.
- Form submissions.
- Required fields.
- Buttons.
- Dropdown menus.
- Checkboxes.
- Radio buttons.
- Modal windows.
- Confirmation dialogs.
- Image uploads.
- File uploads.
- File downloads.
- Data creation.
- Data retrieval.
- Data modification.
- Data deletion.
- Notifications.
- Browser refresh.
- Browser back navigation.
- Browser forward navigation.
- Direct URL navigation.
- Protected routes.
- Session persistence.
- Loading indicators.
- Empty states.
- Error states.
- Broken internal links.
- Duplicate submission prevention.
- Role-based dashboards.
- Application-specific business workflows.

Support Chrome, Firefox and Edge wherever available.

Run headless browser tests in CI.

Use explicit waits and reliable element locators.

Avoid unnecessary hardcoded delays.

Capture screenshots when tests fail and for important successful business workflows.

Close browser sessions after execution.

---

## PHASE 6 — ANDROID APPLICATION TESTING USING APPIUM

Implement a minimum of 80 Android functional tests using Appium, UiAutomator2, WebdriverIO and JavaScript.

Inspect the existing Android project.

Identify:

- Package name.
- Main activity.
- Build variant.
- Minimum SDK.
- Target SDK.
- Gradle configuration.
- APK output path.
- Required permissions.

Build the debug APK using the existing Gradle wrapper.

Verify Android SDK and ADB availability.

Configure an Android emulator or dedicated test device.

Install and launch the actual APK.

Implement applicable tests for:

- APK installation.
- Application launch.
- Splash screen.
- Onboarding.
- Registration.
- Login.
- Invalid login.
- Logout.
- Password reset.
- Dashboard.
- Bottom navigation.
- Screen transitions.
- Back button.
- Navigation drawer.
- Profile.
- Profile editing.
- Search.
- Filtering.
- Sorting.
- Forms.
- Text fields.
- Buttons.
- Dialogs.
- Dropdown menus.
- Toast messages.
- Snackbar messages.
- Loading indicators.
- Scrolling.
- Swiping.
- Long press.
- Keyboard behaviour.
- Image selection.
- Camera permission.
- Storage permission.
- Notification permission.
- File selection.
- CRUD operations.
- Pull-to-refresh.
- Application restart.
- Background and foreground transitions.
- Session persistence.
- Network unavailability.
- Network recovery.
- Screen rotation, where supported.
- Different screen sizes.
- Empty states.
- API error handling.
- Application-specific workflows.

Use resource IDs, accessibility identifiers and stable semantic selectors.

For Jetpack Compose applications, expose appropriate test identifiers to UI automation where necessary without altering application functionality.

Capture:

- Android screenshots.
- Relevant ADB logs.
- Appium logs.
- Failure descriptions.
- Execution duration.

If the device or emulator is unavailable, mark affected tests as BLOCKED and clearly identify the missing requirement.

Do not report unexecuted Android tests as passed.

---

## PHASE 7 — BACKEND API TESTING

Implement a minimum of 70 backend API tests using Node.js, Axios, Mocha and assertions.

Inspect the actual backend source code.

Generate an API inventory containing:

- Endpoint.
- HTTP method.
- Authentication requirement.
- Required parameters.
- Optional parameters.
- Response format.
- Expected status codes.
- Associated application feature.

Test applicable scenarios for:

- GET requests.
- POST requests.
- PUT requests.
- PATCH requests.
- DELETE requests.
- Successful responses.
- Required parameter validation.
- Optional parameter handling.
- Invalid data types.
- Missing request bodies.
- Empty responses.
- JSON response validation.
- Response schema validation.
- HTTP status codes.
- Pagination.
- Filtering.
- Sorting.
- Search.
- Duplicate records.
- Record creation.
- Record modification.
- Record deletion.
- Nonexistent records.
- Expired test sessions.
- Error response consistency.
- File upload requirements.
- File size restrictions.
- Content type validation.
- Transaction consistency.
- Business rule validation.
- Response time measurement.

Test only documented application behaviour using the isolated test backend.

Mock external services that could send real messages, charge money or create external side effects.

---

## PHASE 8 — DATABASE TESTING

Implement a minimum of 25 database test cases.

Use MySQL2 if the application uses MySQL. Otherwise, use an appropriate database client.

Test:

- Database connectivity.
- Required tables.
- Table structure.
- Primary key constraints.
- Foreign key constraints.
- Unique constraints.
- NOT NULL constraints.
- Default values.
- Data type consistency.
- Data insertion.
- Data retrieval.
- Data modification.
- Data deletion.
- Duplicate record prevention.
- Referential integrity.
- Relationship consistency.
- Transaction commit.
- Transaction rollback.
- Timestamp consistency.
- Data persistence.
- Record count consistency.
- Seed data correctness.
- Test data cleanup.
- Application and database consistency.

Use only the dedicated test database.

Do not modify or delete production data.

---

## PHASE 9 — CROSS-PLATFORM INTEGRATION TESTING

Implement a minimum of 30 cross-platform integration tests.

The web and Android applications use the same backend and database.

Validate synchronization across platforms.

Example scenarios:

1. Register a synthetic user on the web application and verify login on Android.
2. Create a record on Android and verify that it appears on the website.
3. Update a profile on the website and verify the updated profile on Android.
4. Create a record using the web application and retrieve it through the backend API.
5. Modify a record using Android and verify the database changes.
6. Delete a disposable test record and verify that both platforms reflect the change.
7. Validate consistent search results on both platforms.
8. Validate consistent role-based features.
9. Verify consistent business rules.
10. Verify that application updates persist after restarting both applications.

Create project-specific integration scenarios for all major business modules.

Use isolated test accounts and records.

---

## PHASE 10 — INPUT VALIDATION AND BOUNDARY TESTING

Implement a minimum of 30 test cases.

Test all applicable input fields using:

- Empty values.
- Null values.
- Minimum accepted length.
- Maximum accepted length.
- Values below minimum limits.
- Values above maximum limits.
- Whitespace.
- Leading and trailing spaces.
- Unicode characters.
- Tamil characters.
- Uppercase and lowercase text.
- Invalid email formats.
- Invalid phone number formats.
- Invalid date formats.
- Past and future dates.
- Zero values.
- Negative numbers.
- Decimal numbers.
- Invalid selection values.
- Duplicate submissions.
- Unsupported file formats.
- File size limits.

Validate both client-side and server-side requirements.

Verify that error messages are meaningful and consistent.

---

## PHASE 11 — AUTHENTICATION AND AUTHORIZATION TESTING

Implement a minimum of 20 test cases using predefined synthetic user accounts.

Verify:

- Valid credentials.
- Invalid credentials.
- Empty credentials.
- Registration requirements.
- Password policy enforcement.
- Password confirmation.
- Session creation.
- Session expiry.
- Logout.
- Session invalidation.
- Protected page behaviour.
- Protected API behaviour.
- User role separation.
- Administrator permissions.
- Standard user permissions.
- Documented resource ownership rules.
- Password reset workflow.
- OTP workflow using a sandbox or mock provider.
- Consistent authentication between web and Android.
- Secure storage configuration for authentication credentials.

Do not perform password guessing, brute-force attempts or attacks against real accounts.

---

## PHASE 12 — DEFENSIVE BACKEND SECURITY ASSESSMENT

Implement a minimum of 25 documented defensive security checks.

Inspect the backend, web and Android source code, dependencies and configurations.

Use appropriate tools:

- Semgrep for static source code analysis.
- npm Audit for Node.js dependencies.
- Composer Audit for PHP dependencies.
- Local secret detection.
- Configuration review.
- Dependency version review.

Assess:

- Hardcoded credentials.
- Exposed API keys.
- Sensitive configuration committed to Git.
- Database connection configuration.
- Password hashing implementation.
- Parameterized database queries.
- Server-side input validation.
- Authentication middleware.
- Authorization middleware.
- Resource ownership checks.
- Session configuration.
- Token expiration configuration.
- CORS configuration.
- Security headers.
- Cookie security configuration.
- HTTPS configuration.
- File upload validation.
- File storage configuration.
- Error message disclosure.
- Debug mode configuration.
- Logging of sensitive information.
- Android credential storage.
- Dependency vulnerabilities.
- Backup file exposure risks.
- Least-privilege database configuration.

Use code review, static analysis, configuration inspection and normal functional assertions in the isolated test environment.

Do not conduct exploit execution, credential attacks, external target scanning or automated exploitation.

For every finding, record:

- Finding ID.
- Component.
- Source file.
- Description.
- Severity.
- Evidence.
- Potential impact.
- Recommended remediation.
- Verification status.

Generate a SECURITY_ASSESSMENT report with confirmed findings separated from potential findings and false positives.

---

## PHASE 13 — BACKEND PERFORMANCE AND LOAD TESTING

Implement a minimum of 15 performance scenarios using Node.js and Autocannon.

Run only against a dedicated local test server using synthetic data.

Start with a single connection and small request volume.

Use bounded concurrency, short test durations, predefined resource limits and automatic stop conditions.

Do not execute load tests against production websites, external services or shared infrastructure.

Test applicable scenarios:

- Backend response time.
- Health endpoint performance.
- Read-only endpoint performance.
- Small concurrent request workload.
- Controlled workload increase.
- Repeated data retrieval.
- Pagination performance.
- Search response time.
- Filter response time.
- Large response serialization.
- Database query execution time.
- Cold-start response time.
- Warm response time.
- Resource utilization.
- Recovery after a controlled workload.

Measure:

- Total requests.
- Successful requests.
- Failed requests.
- Requests per second.
- Average response time.
- Minimum response time.
- Maximum response time.
- P50 latency.
- P95 latency.
- P99 latency.
- CPU utilization, where measurable.
- Memory utilization, where measurable.
- Error percentage.
- Throughput.

Define reasonable performance thresholds based on the project and available environment.

Stop automatically when configured safety thresholds are exceeded.

Generate performance JSON, HTML and Excel reports.

---

## PHASE 14 — RESPONSIVE, COMPATIBILITY AND ACCESSIBILITY TESTING

Implement a minimum of 15 test cases.

For the website, use Selenium to validate viewport sizes such as:

```text
1920 × 1080
1366 × 768
1024 × 768
768 × 1024
390 × 844
360 × 800
```

Test:

- Responsive navigation.
- Mobile menu.
- Horizontal overflow.
- Text visibility.
- Button visibility.
- Form responsiveness.
- Image responsiveness.
- Modal responsiveness.
- Keyboard navigation.
- Focus visibility.
- Accessible form labels.
- Alternative image text.
- Accessible button names.
- Colour contrast.
- Heading structure.

Use Axe-core with Selenium for automated accessibility checks.

For Android, inspect screen layout, accessible labels, font scaling and supported orientation behaviour.

Do not claim full accessibility compliance based solely on automated testing.

---

## PHASE 15 — RELIABILITY AND RECOVERY TESTING

Implement a minimum of 10 test cases.

Test applicable scenarios:

- Local backend unavailable.
- Backend recovery.
- Network interruption.
- Network reconnection.
- Application restart.
- Browser refresh.
- Session expiration.
- Invalid local configuration.
- Controlled API timeout.
- Recovery from server errors.
- Duplicate submission prevention.
- Data consistency after an interrupted operation.

Use controlled test fixtures and local service simulations.

Verify that applications display appropriate error messages instead of crashing.

---

## PHASE 16 — AI, SLM AND RAG FEATURE TESTING

If the project contains AI, SLM, chatbot or RAG functionality, create additional automated test cases.

These are additional to the minimum 400 wherever applicable.

Test:

- Valid AI queries.
- Empty queries.
- Unsupported queries.
- Response structure.
- Relevant response generation.
- Context retention.
- Retrieval relevance.
- Document ingestion.
- Source attribution.
- Grounded responses.
- Missing information handling.
- Multilingual queries.
- Repeated queries.
- AI service unavailability.
- Response timeout.
- Sensitive data handling.
- Separation of instructions from retrieved content.
- Hallucination evaluation using predefined reference answers.

Use synthetic documents, fixed evaluation datasets and mocked providers when required.

Do not rely entirely on another AI model to determine whether all tests pass.

Define deterministic assertions wherever possible.

Document subjective evaluation criteria separately.

---

## PHASE 17 — CENTRALIZED TEST EXECUTION

Create npm scripts to execute individual testing categories.

Required commands:

```bash
npm run setup
npm run preflight
npm run seed
npm run test:smoke
npm run test:web
npm run test:android
npm run test:api
npm run test:database
npm run test:integration
npm run test:validation
npm run test:auth
npm run test:security
npm run test:performance
npm run test:accessibility
npm run test:reliability
npm run test:ai
npm run test:regression
npm run test:all
npm run test:failed
npm run report
npm run report:excel
npm run report:html
npm run verify:coverage
npm run cleanup
```

The `npm run test:all` command must coordinate all available testing categories.

Requirements:

- Continue executing independent test suites even when individual tests fail.
- Prevent conflicting tests from modifying the same records simultaneously.
- Generate reports even when some suites fail.
- Return an appropriate nonzero exit code if mandatory tests fail.
- Record skipped and blocked tests separately.
- Clean up test resources after execution.
- Preserve evidence and reports.
- Support rerunning failed tests.
- Record initial failures even when a retry succeeds.

---

## PHASE 18 — EXCEL TEST REPORT GENERATION

Use ExcelJS to automatically generate a professional Excel workbook named:

```text
MASTER_SOFTWARE_TEST_REPORT.xlsx
```

The workbook must contain the following worksheets:

1. Executive Dashboard
2. Project Information
3. Master Test Cases
4. Web Testing
5. Android Testing
6. API Testing
7. Database Testing
8. Integration Testing
9. Validation Testing
10. Authentication Testing
11. Security Assessment
12. Performance Testing
13. Accessibility Testing
14. Reliability Testing
15. AI Testing, if applicable
16. Failed Test Cases
17. Blocked Test Cases
18. Defect Register
19. Requirements Traceability
20. Execution History
21. Final Quality Summary

Every test case record must contain:

- Serial number.
- Test case ID.
- Module.
- Platform.
- Test category.
- Test scenario.
- Preconditions.
- Test data.
- Execution steps.
- Expected result.
- Actual result.
- Status.
- Priority.
- Severity.
- Execution duration.
- Execution date and time.
- Evidence path.
- Defect reference.
- Remarks.

Use the following status formatting:

- Green: PASSED.
- Red: FAILED.
- Yellow: BLOCKED.
- Orange: SKIPPED.
- Blue: NOT EXECUTED.

The Excel dashboard must automatically calculate:

- Total test cases.
- Total executed.
- Passed tests.
- Failed tests.
- Blocked tests.
- Skipped tests.
- Not executed tests.
- Pass percentage.
- Failure percentage.
- Execution coverage percentage.
- Module-wise pass rate.
- Platform-wise pass rate.
- Average execution time.
- Security findings by severity.
- Performance threshold results.

Include charts for:

- Overall test execution status.
- Platform-wise results.
- Module-wise results.
- Defect severity distribution.
- Performance response times.
- Execution history.

Apply:

- Professional formatting.
- Freeze panes.
- Auto filters.
- Appropriate column widths.
- Wrapped text.
- Conditional formatting.
- Excel formulas.
- Hyperlinks to available evidence.

The workbook must be generated from actual execution results.

Do not manually fabricate test results.

---

## PHASE 19 — HTML REPORTING AND EVIDENCE COLLECTION

Use Mochawesome or an appropriate HTML reporting framework.

Generate:

```text
reports/html/index.html
reports/json/master-results.json
reports/junit/test-results.xml
```

Collect evidence including:

- Selenium screenshots.
- Appium screenshots.
- Browser logs.
- Android logs.
- Backend logs.
- Sanitized API responses.
- Database validation results.
- Security assessment output.
- Performance metrics.

Use meaningful filenames containing test case IDs.

Example:

```text
WEB-001-home-page.png
AND-015-login-screen.png
API-023-response.json
PERF-005-results.json
SEC-012-review.json
```

Mask credentials, authentication tokens and sensitive data before storing evidence.

---

## PHASE 20 — DEFECT MANAGEMENT

Automatically generate a defect register from failed tests.

Each defect must contain:

- Defect ID.
- Related test case ID.
- Defect title.
- Application module.
- Platform.
- Steps to reproduce.
- Expected behaviour.
- Actual behaviour.
- Severity.
- Priority.
- Evidence.
- Suspected source file, if identifiable.
- Recommended correction.
- Defect status.
- Retest result.

Use severity levels:

- Critical.
- High.
- Medium.
- Low.

Do not automatically change application business logic to make a failing test pass.

First verify whether the failure originates from:

- An actual application defect.
- An incorrect test assertion.
- An unstable test script.
- An environment configuration issue.
- Missing test data.
- An unavailable dependency.

Document application defects separately from test framework defects.

---

## PHASE 21 — GITHUB ACTIONS WORKFLOWS

Inspect the existing Git repository structure.

If Android, web and backend are separate repositories, configure workflows in the appropriate repository or an authorized centralized testing repository.

Do not create nested Git repositories unnecessarily.

Create GitHub Actions workflows such as:

```text
.github/workflows/
├── smoke-tests.yml
├── web-selenium-tests.yml
├── android-appium-tests.yml
├── backend-api-tests.yml
├── database-integration-tests.yml
├── security-assessment.yml
├── performance-tests.yml
├── full-regression-tests.yml
└── consolidated-report.yml
```

### Web testing workflow

- Checkout source code.
- Configure Node.js.
- Install dependencies.
- Start the local backend.
- Start the test database.
- Start the web application.
- Wait for application readiness.
- Configure headless Selenium.
- Execute web tests.
- Upload reports and screenshots.

### Android testing workflow

- Checkout source code.
- Configure Java and Node.js.
- Configure Android SDK.
- Build debug APK.
- Start an Android emulator.
- Configure Appium.
- Install UiAutomator2.
- Start the test backend.
- Execute Android tests.
- Upload screenshots, logs and reports.

Use a runner with appropriate emulator acceleration support.

### Backend testing workflow

- Configure backend runtime.
- Configure an isolated database service.
- Import database schema.
- Seed synthetic records.
- Start backend services.
- Execute API tests.
- Execute database tests.
- Upload test results.

### Security assessment workflow

- Perform static analysis.
- Audit dependencies.
- Review tracked configuration.
- Generate security assessment results.
- Upload sanitized reports.

### Performance testing workflow

- Start an isolated local test backend.
- Verify resource limits.
- Execute bounded performance scenarios.
- Generate performance reports.
- Upload results.

Run performance workflows through controlled manual or scheduled triggers rather than every ordinary push.

### Full regression workflow

- Execute all applicable testing categories.
- Collect individual reports.
- Consolidate results.
- Generate the master Excel workbook.
- Generate the final HTML report.
- Publish artifacts.
- Return the correct final workflow status.

Configure appropriate triggers:

- Push.
- Pull request.
- Manual workflow dispatch.
- Scheduled regression testing.

Use minimum required GitHub permissions.

Store sensitive configurations in GitHub Secrets where necessary.

Ensure reporting and artifact upload steps execute even when tests fail.

Do not automatically deploy to production.

Do not push changes to remote repositories without explicit permission.

---

## PHASE 22 — QUALITY GATES

Implement the following quality targets:

- Minimum 400 unique test cases.
- 100% of applicable critical business workflows covered.
- At least 95% overall pass rate as a project quality target.
- 100% pass rate for critical business scenarios.
- No unresolved critical defects.
- No unresolved confirmed critical security findings.
- No production data used during testing.
- All failures documented.
- All blocked tests explained.
- All mandatory reports generated.

Calculate pass percentage using executed passed and failed tests.

Calculate execution coverage separately using the total designed test cases.

Never hide failed tests to achieve a higher pass percentage.

A project that does not meet quality targets must be reported as requiring further improvements.

---

## PHASE 23 — ACTUAL TEST EXECUTION

After implementing the framework:

1. Verify all prerequisites.
2. Start the test database.
3. Seed synthetic test records.
4. Start the backend.
5. Start the web application.
6. Build the Android APK.
7. Start the emulator or connect the test device.
8. Start Appium.
9. Run smoke tests.
10. Execute Selenium web tests.
11. Execute Appium Android tests.
12. Execute API tests.
13. Execute database tests.
14. Execute integration tests.
15. Execute validation tests.
16. Execute authentication tests.
17. Execute defensive security checks.
18. Execute bounded performance tests.
19. Execute accessibility tests.
20. Execute reliability tests.
21. Execute applicable AI tests.
22. Consolidate results.
23. Generate Excel reports.
24. Generate HTML reports.
25. Generate defect reports.
26. Verify the minimum test case count.
27. Validate GitHub Actions workflow configuration.
28. Clean up temporary test data.

Do not stop after creating the test scripts.

Execute every test that the available environment supports.

When an environment requirement is missing, record the affected tests as BLOCKED, explain the requirement and continue with other executable suites.

Never generate fake screenshots, fake logs or fabricated successful execution results.

---

## PHASE 24 — FINAL DOCUMENTATION

Generate:

```text
PROJECT_ANALYSIS.md
TEST_PLAN.md
TEST_CASE_DOCUMENTATION.md
REQUIREMENTS_TRACEABILITY.md
TEST_EXECUTION_GUIDE.md
SELENIUM_TESTING_GUIDE.md
APPIUM_TESTING_GUIDE.md
API_TESTING_GUIDE.md
DATABASE_TESTING_GUIDE.md
PERFORMANCE_TESTING_GUIDE.md
SECURITY_ASSESSMENT.md
DEFECT_REPORT.md
GITHUB_ACTIONS_GUIDE.md
FINAL_TEST_SUMMARY.md
```

The README must explain:

- Testing framework architecture.
- Installation prerequisites.
- Environment setup.
- Starting the backend.
- Starting the web application.
- Building the Android application.
- Emulator configuration.
- Starting Appium.
- Executing individual test suites.
- Executing all tests.
- Generating reports.
- Viewing Excel reports.
- Viewing HTML reports.
- Running GitHub Actions.
- Troubleshooting common failures.

Write documentation suitable for a student who needs to demonstrate the project during an academic review or viva examination.

---

## PHASE 25 — FINAL DELIVERY SUMMARY

After completing execution, provide a final summary using this format:

```text
PROJECT NAME:

Total unique test cases:
Total executed:
Total passed:
Total failed:
Total blocked:
Total skipped:
Total not executed:
Overall pass percentage:
Execution coverage percentage:

Web Selenium tests:
Android Appium tests:
Backend API tests:
Database tests:
Integration tests:
Validation tests:
Authentication tests:
Security checks:
Performance tests:
Accessibility tests:
Reliability tests:
AI tests:

Critical defects:
High severity defects:
Medium severity defects:
Low severity defects:

Confirmed security findings:
Performance threshold results:

Excel report location:
HTML report location:
Screenshots location:
GitHub workflow location:

Final quality status:
Outstanding requirements:
```

Populate the summary using actual execution results.

### FINAL INSTRUCTIONS

- Analyse the project before writing tests.
- Preserve existing application functionality.
- Use Selenium for website automation.
- Use Appium for Android automation.
- Use Node.js and JavaScript for the centralized framework.
- Implement at least 400 unique, meaningful test cases.
- Test every applicable application feature.
- Execute all possible tests.
- Generate evidence automatically.
- Generate comprehensive Excel reports.
- Generate HTML reports.
- Configure GitHub Actions.
- Document all failures and limitations.
- Use isolated testing infrastructure.
- Do not fabricate results.
- Do not stop at the planning stage.

Begin with complete workspace analysis and proceed systematically through every phase.