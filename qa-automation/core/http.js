const axios = require('axios');
const assert = require('assert');
const env = require('../config/env');

const phpClient = axios.create({
  baseURL: env.phpBaseUrl,
  timeout: env.timeouts.aiMs,
  validateStatus: () => true,
});

const mlClient = axios.create({
  baseURL: env.mlBaseUrl,
  timeout: env.timeouts.fastMs,
  validateStatus: () => true,
});

const slmClient = axios.create({
  baseURL: env.slmBaseUrl,
  timeout: env.timeouts.aiMs,
  validateStatus: () => true,
});

const webClient = axios.create({
  baseURL: env.webBaseUrl,
  timeout: env.timeouts.fastMs,
  validateStatus: () => true,
});

module.exports = {
  assert,
  phpClient,
  mlClient,
  slmClient,
  webClient,
};
