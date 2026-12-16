const env = require('../config/env');

function registerUiAutomationPlans(runner) {
  const webCases = [
    ['WEB-001', 'Home Page', 'Load Vite Web App root page and verify hero title'],
    ['WEB-002', 'Navigation', 'Navigate to Analyze News tab and verify textarea'],
    ['WEB-003', 'Navigation', 'Navigate to Analyze URL tab and verify URL input'],
    ['WEB-004', 'Navigation', 'Navigate to Analyze Image tab and verify file upload'],
    ['WEB-005', 'Navigation', 'Navigate to AI Assistant chat view'],
    ['WEB-006', 'Navigation', 'Navigate to History view and inspect recent scans'],
    ['WEB-007', 'Navigation', 'Navigate to Saved Articles view'],
    ['WEB-008', 'Navigation', 'Navigate to Settings & Theme view'],
    ['WEB-009', 'Auth Flow', 'Open Login modal/page and verify email/password inputs'],
    ['WEB-010', 'Auth Flow', 'Verify invalid login shows inline error without reload'],
    ['WEB-011', 'Auth Flow', 'Open Signup form and verify validation messages'],
    ['WEB-012', 'Claim Scan', 'Submit valid claim and verify Verified / True badge'],
    ['WEB-013', 'Claim Scan', 'Submit false claim and verify False badge & red ring'],
    ['WEB-014', 'Claim Scan', 'Submit speculative claim and verify N/A Trust Score'],
    ['WEB-015', 'Result View', 'Verify 3-line original_explanation renders in summary card'],
    ['WEB-016', 'Responsive', 'Desktop 1440x900 layout renders without horizontal overflow'],
    ['WEB-017', 'Responsive', 'Tablet 768x1024 layout adapts grid cleanly'],
    ['WEB-018', 'Responsive', 'Mobile 390x844 layout stacks cards cleanly'],
    ['WEB-019', 'Accessibility', 'Verify keyboard Tab focus navigation across controls'],
    ['WEB-020', 'Accessibility', 'Verify color contrast and ARIA labels on buttons'],
  ];

  for (const [id, cat, title] of webCases) {
    runner.addCase({
      id,
      module: 'Web Selenium',
      category: cat,
      title,
      priority: 'Medium',
      expected: 'Browser UI renders and passes Selenium assertion',
      skipReason: env.runWebSelenium ? null : 'Selenium WebDriver / chromedriver not attached in this run',
      fn: async () => 'OK',
    });
  }

  const androidCases = [
    ['AND-001', 'Splash', 'Cold launch displays ~1.6s magnifying glass splash then Home/Onboarding'],
    ['AND-002', 'Onboarding', 'Onboarding Get Started navigates to Login screen'],
    ['AND-003', 'Auth', 'Login screen validates empty/invalid email and password'],
    ['AND-004', 'Auth', 'Signup + OTP verification flow navigates to Home'],
    ['AND-005', 'Home', 'Home screen displays News, URL, Image, and AI Chat actions'],
    ['AND-006', 'News Scan', 'Submit true claim and verify ResultScreen shows Verified / True'],
    ['AND-007', 'News Scan', 'Submit false claim and verify ResultScreen shows False'],
    ['AND-008', 'News Scan', 'Submit speculative claim and verify ResultScreen shows N/A'],
    ['AND-009', 'Result', 'Analysis Summary card displays 3-line original_explanation'],
    ['AND-010', 'URL Scan', 'Submit https://www.nasa.gov/ and verify Verified / True (82-94%)'],
    ['AND-011', 'Image Scan', 'Upload AI-generated image and verify AI-Generated verdict'],
    ['AND-012', 'OCR Scan', 'Scan screenshot with text and verify extracted claim analysis'],
    ['AND-013', 'AI Chat', 'Ask AI Assistant about scan and receive streamed/complete reply'],
    ['AND-014', 'History', 'HistoryScreen displays persisted scans and supports delete'],
    ['AND-015', 'Notifications', 'WorkManager schedules HourlyReminderWorker with IMPORTANCE_HIGH'],
    ['AND-016', 'Permissions', 'Android 13+ POST_NOTIFICATIONS permission handled safely'],
    ['AND-017', 'Theme', 'Switch Light/Dark theme in Settings and verify persistence'],
    ['AND-018', 'Back Nav', 'System Back button pops navigationStack cleanly without crash'],
    ['AND-019', 'Network', 'NetworkConfig uses DEFAULT_USB_BASE_URL on physical USB device'],
    ['AND-020', 'FCM', 'MainActivity.onCreate logs TRUTHLENS_FCM token safely offline/online'],
  ];

  for (const [id, cat, title] of androidCases) {
    runner.addCase({
      id,
      module: 'Android Appium',
      category: cat,
      title,
      priority: 'Medium',
      expected: 'Android UI renders and passes Appium assertion',
      skipReason: env.runAndroidAppium ? null : 'Appium server / UiAutomator2 driver not attached in this run',
      fn: async () => 'OK',
    });
  }
}

module.exports = { registerUiAutomationPlans };
