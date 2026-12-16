require('dotenv').config();

module.exports = {
  phpBaseUrl: process.env.TRUTHLENS_PHP_URL || 'http://127.0.0.1/Truthlense_backened',
  mlBaseUrl: process.env.TRUTHLENS_ML_URL || 'http://127.0.0.1:5000',
  slmBaseUrl: process.env.TRUTHLENS_SLM_URL || 'http://127.0.0.1:5001',
  webBaseUrl: process.env.TRUTHLENS_WEB_URL || 'http://127.0.0.1:5173',
  db: {
    host: process.env.TRUTHLENS_DB_HOST || '127.0.0.1',
    port: Number(process.env.TRUTHLENS_DB_PORT || 3306),
    user: process.env.TRUTHLENS_DB_USER || 'root',
    password: process.env.TRUTHLENS_DB_PASSWORD || '',
    database: process.env.TRUTHLENS_DB_NAME || 'truthlense',
  },
  timeouts: {
    fastMs: 5000,
    aiMs: 35000,
  },
  runWebSelenium: process.env.RUN_WEB_SELENIUM === 'true',
  runAndroidAppium: process.env.RUN_ANDROID_APPIUM === 'true',
};
