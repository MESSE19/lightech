import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { chromium, expect } from '@playwright/test';
import { createStudioApp } from '../server/app.js';

let browser, base, server, db, directory;
const demoLesson = 'Introduction to Binary Numbers';
const courseTitle = 'Browser Course';

before(async () => {
  directory = await mkdtemp(join(tmpdir(), 'studio-browser-'));
  const studio = createStudioApp({ database: join(directory, 'course.sqlite'), demo: true });
  db = studio.db;
  await new Promise((resolve, reject) => { server = studio.app.listen(0, '127.0.0.1', error => error ? reject(error) : resolve()); });
  base = `http://127.0.0.1:${server.address().port}`;
  browser = await chromium.launch({
    executablePath: process.env.STUDIO_CHROMIUM || undefined,
    headless: true,
  });
});
after(async () => {
  await browser?.close();
  if (server) await new Promise(resolve => server.close(resolve));
  db?.close();
  if (directory) await rm(directory, { recursive: true, force: true });
});

test('author creates, orders, autosaves, previews, publishes and enrols a learner who receives a grade', { timeout: 65_000 }, async () => {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  const button = name => page.getByRole('button', { name, exact: true });
  const dialog = () => page.getByRole('dialog');
  async function saved() { await expect(page.getByText('All changes saved', { exact: true })).toBeVisible(); }
  async function add(kind, title) {
    await dialog().getByLabel(`${kind} title`, { exact: true }).fill(title);
    await dialog().getByRole('button', { name: `Add ${kind.toLowerCase()}`, exact: true }).click();
  }
  await page.goto(base + '/');
  await expect(page.getByRole('heading', { name: demoLesson, exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Learning objectives', exact: true })).toBeVisible();
  if (process.env.STUDIO_DESKTOP_CAPTURE) await page.screenshot({ path: process.env.STUDIO_DESKTOP_CAPTURE });

  await button('Courses').click();
  await button('New course').click();
  await dialog().getByLabel('Course title', { exact: true }).fill(courseTitle);
  await button('Create course').click();
  await page.getByRole('main').getByRole('button', { name: 'Add module', exact: true }).click();
  await add('Module', 'Module A');
  await page.getByRole('main').getByRole('button', { name: 'Add item', exact: true }).last().click();
  await add('Lesson', 'Lesson A');
  await expect(page.getByRole('heading', { name: 'Lesson A', exact: true })).toBeVisible();

  await button('Add block').click();
  await dialog().getByRole('button', { name: 'Text', exact: true }).click();
  await dialog().getByLabel('Title', { exact: true }).fill('Practice instructions');
  await dialog().getByRole('textbox', { name: 'Block text', exact: true }).fill('Practice the binary number.');
  await dialog().getByRole('textbox', { name: 'Block text', exact: true }).press('Control+a');
  await dialog().getByRole('button', { name: 'Bold', exact: true }).click();
  await button('Save block').click();
  await button('Add block').click();
  await dialog().getByRole('button', { name: 'Binary converter', exact: true }).click();
  await dialog().getByRole('spinbutton').fill('13');
  await button('Save block').click();
  const text = page.getByRole('article', { name: 'Text', exact: true });
  const binary = page.getByRole('article', { name: 'Binary converter', exact: true });
  await binary.hover();
  await binary.getByRole('button', { name: 'Drag block to reorder', exact: true }).dragTo(text);
  await expect(page.locator('.block-card').first()).toHaveAttribute('aria-label', 'Binary converter');
  await saved();
  await page.reload();
  await expect(page.getByRole('heading', { name: 'Practice instructions', exact: true })).toBeVisible();
  await expect(page.locator('.block-card').first()).toHaveAttribute('aria-label', 'Binary converter');
  await expect(text.locator('strong')).toHaveText('Practice the binary number.');
  await text.hover();
  await text.getByRole('button', { name: 'Edit Text', exact: true }).click();
  await text.getByRole('textbox', { name: 'Block text', exact: true }).fill('Updated directly in the lesson.');
  await text.getByRole('button', { name: 'Done editing', exact: true }).click();
  await page.getByRole('complementary', { name: 'Properties inspector' }).getByRole('button', { name: 'Lesson', exact: true }).click();

  await page.getByRole('textbox', { name: 'Lesson title', exact: true }).fill('Recovered lesson title');
  await page.reload();
  await expect(page.getByRole('heading', { name: 'Recovered lesson title', exact: true })).toBeVisible();
  await saved();

  await button('Assessment Studio').click();
  await button('New assessment').click();
  await dialog().getByLabel('Assessment title', { exact: true }).fill('Binary knowledge check');
  await dialog().getByLabel('Question prompt', { exact: true }).fill('What is the first binary digit?');
  await dialog().getByLabel('Option 1', { exact: true }).fill('0');
  await dialog().getByLabel('Option 2', { exact: true }).fill('2');
  await button('Save assessment').click();
  await button('Close dialog').click();

  await button('Preview').click();
  await expect(page.getByText('Learner preview', { exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Binary knowledge check', exact: true })).toBeVisible();
  await button('Back to editor').click();
  await button('Publish').click();
  await button('Submit for review').click();
  await button('Approve').click();
  await button('Publish course').click();
  await expect(dialog().getByText('Learners currently have access to version 1.', { exact: true })).toBeVisible();
  await button('Close dialog').click();
  await button('Course tools').click();
  await button('Learners & grades').click();
  await dialog().getByRole('textbox', { name: 'Learner email', exact: true }).fill('learner@example.test');
  await button('Enrol learner').click();
  await expect(dialog().getByText('Tariro Ncube', { exact: true })).toBeVisible();
  await button('Close dialog').click();

  await button('Account menu').click();
  await button('Switch to demo learner').click();
  await page.getByRole('button', { name: new RegExp(courseTitle) }).click();
  await expect(page.getByRole('heading', { name: 'Recovered lesson title', exact: true })).toBeVisible();
  await button('Toggle bit 0').click();
  await expect(page.getByRole('textbox', { name: 'Decimal value', exact: true })).toHaveValue('12');
  await button('Mark lesson complete').click();
  await expect(button('Lesson completed')).toBeDisabled();
  await button('Start assessment').click();
  await button('Begin assessment').click();
  await dialog().getByRole('radio', { name: '0', exact: true }).check();
  await button('Submit assessment').click();
  await expect(dialog().getByRole('heading', { name: '1 / 1 marks', exact: true })).toBeVisible();
  await button('Done').click();

  await button('Account menu').click();
  await button('Switch to demo administrator').click();
  await button('Courses').click();
  await page.getByRole('button', { name: new RegExp(courseTitle) }).click();
  await button('Course tools').click();
  await button('Learners & grades').click();
  await expect(dialog().getByText('1 / 1', { exact: true })).toBeVisible();
  assert.deepEqual(errors, []);
  await context.close();
});

test('mobile editor fits the viewport and both side panels open and close', { timeout: 25_000 }, async () => {
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
  await page.goto(base + '/');
  await expect(page.getByRole('heading', { name: demoLesson, exact: true })).toBeVisible();
  const widths = await page.evaluate(() => ({ document: document.documentElement.scrollWidth, viewport: innerWidth }));
  assert.equal(widths.document, widths.viewport);
  await page.getByRole('button', { name: 'Show course outline', exact: true }).click();
  await expect(page.getByRole('complementary', { name: 'Curriculum navigator' })).toBeVisible();
  await page.getByRole('button', { name: 'Collapse course outline', exact: true }).click();
  await page.getByRole('button', { name: 'Show properties', exact: true }).click();
  await expect(page.getByRole('complementary', { name: 'Properties inspector' })).toBeVisible();
  await page.getByRole('button', { name: 'Collapse properties', exact: true }).click();
  await expect(page.getByRole('heading', { name: demoLesson, exact: true })).toBeVisible();
  if (process.env.STUDIO_MOBILE_CAPTURE) await page.screenshot({ path: process.env.STUDIO_MOBILE_CAPTURE });
  await page.close();
});
