import { web } from '@e2e-dev/web';

// Local, manually started test server only. No AI provider or cloud browser.
export default {
    tests: ['tests/e2e/**/*.e2e.js'],
    targets: [{ engine: web(), app: { url: 'http://127.0.0.1:8000' } }],
    workers: 1,
    trace: 'off',
    video: 'off',
};
