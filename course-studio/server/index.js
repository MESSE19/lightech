import { resolve } from 'node:path';
import { createStudioApp } from './app.js';
import { providerFromEnvironment } from './resources.js';
import { publishDue } from './studio.js';

const demo = process.env.STUDIO_DEMO === '1';
const database = resolve(process.env.STUDIO_DATABASE || (demo ? 'data/demo.sqlite' : 'data/studio.sqlite'));
const { app, db } = createStudioApp({
  database, demo, secureCookies: process.env.STUDIO_SECURE_COOKIES === '1',
  administer: { email: process.env.STUDIO_ADMIN_EMAIL, password: process.env.STUDIO_ADMIN_PASSWORD, name: process.env.STUDIO_ADMIN_NAME },
  provider: providerFromEnvironment(process.env),
  lms: {
    url: process.env.STUDIO_LMS_URL,
    // Shared with Moodle (Site administration → Local plugins → LightYears portal addresses).
    secret: (process.env.STUDIO_LMS_SECRET || '').length >= 32 ? process.env.STUDIO_LMS_SECRET : '',
  },
});
if (process.env.STUDIO_LMS_SECRET && process.env.STUDIO_LMS_SECRET.length < 32) console.warn('STUDIO_LMS_SECRET must be at least 32 characters; LMS sign-in is off.');
const port = Number(process.env.PORT || 3000);
const scheduler = setInterval(() => {
  try { publishDue(db); } catch (error) { console.error('Scheduled publishing failed:', error.message); }
}, 5000);
scheduler.unref();
const server = app.listen(port, '0.0.0.0', error => {
  if (error) {
    console.error(error.message);
    clearInterval(scheduler);
    db.close();
    process.exitCode = 1;
    return;
  }
  console.log(`Course Studio listening on port ${port}${demo ? ' (demo mode)' : ''}.`);
});
for (const signal of ['SIGINT', 'SIGTERM']) {
  process.on(signal, () => {
    clearInterval(scheduler);
    server.close(() => { db.close(); process.exit(0); });
  });
}
