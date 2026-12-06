import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { chromium, type Browser, type Page } from 'playwright';
import { joinTeleboss } from './teleboss';
import { initializeRuntimeEnvironment } from './runtime';

let browser: Browser;
let page: Page;

before(async () => { await initializeRuntimeEnvironment(); browser = await chromium.launch({ headless: true }); });
after(async () => { await browser.close(); });

test('заполняет имя гостя до входа через браузер', async () => {
  page = await browser.newPage();
  try {
    await page.setContent(`
      <form onsubmit="event.preventDefault(); document.body.innerHTML='<div>Ожидание начала встречи</div>'">
        <label>Имя <input name="name" required></label>
        <button type="submit">Продолжить в браузере</button>
      </form>`);
    await joinTeleboss(page, { name: 'Бот записи', setupTimeoutMs: 100 });
    assert.match(await page.textContent('body') ?? '', /Ожидание начала встречи/);
  } finally { await page.close(); }
});

test('сообщает о требуемой почте, не выдумывая её', async () => {
  page = await browser.newPage();
  try {
    await page.setContent(`
      <input name="name" required>
      <input type="email" required>
      <button>Продолжить в браузере</button>`);
    await assert.rejects(joinTeleboss(page, { name: 'Бот записи' }), /BOT_EMAIL/);
  } finally { await page.close(); }
});

test('передаёт заданную почту, если комната её требует', async () => {
  page = await browser.newPage();
  try {
    await page.setContent(`
      <form onsubmit="event.preventDefault(); document.body.textContent=document.querySelector('input[type=email]').value">
        <input name="name" required>
        <input type="email" required>
        <button type="submit">Продолжить в браузере</button>
      </form>`);
    await joinTeleboss(page, { name: 'Бот', email: 'bot@example.com', setupTimeoutMs: 100 });
    assert.equal(await page.textContent('body'), 'bot@example.com');
  } finally { await page.close(); }
});


test('обрабатывает англоязычную форму TeleBoss', async () => {
  page = await browser.newPage();
  try {
    await page.setContent(`
      <form onsubmit="event.preventDefault(); document.body.textContent=document.querySelector('input[name=userName]').value">
        <input type="text" name="userName" placeholder="Enter your name or continue as Guest">
        <input type="email" name="email" required>
        <button type="submit">Join</button>
      </form>`);
    await joinTeleboss(page, { name: 'Бот записи', email: 'bot@example.com', setupTimeoutMs: 100 });
    assert.equal(await page.textContent('body'), 'Бот записи');
  } finally { await page.close(); }
});
