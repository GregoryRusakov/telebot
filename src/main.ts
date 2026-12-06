import { spawn, type ChildProcess } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { join } from 'node:path';
import { chromium, type Browser, type Page } from 'playwright';
import { parseMeetingUrl } from './meeting-url';
import { joinTeleboss } from './teleboss';
import { armTimeout, parseTimeoutMinutes, stopContainer } from './timeout';
import { initializeRuntimeEnvironment } from './runtime';

async function clickIfVisible(page: Page, selector: string, timeout = 2000): Promise<boolean> {
  const element = page.locator(selector).first();
  try {
    await element.waitFor({ state: 'visible', timeout });
  } catch {
    return false;
  }
  await element.click();
  return true;
}

async function joinTelemost(page: Page, botName: string, isStopped: () => boolean): Promise<void> {
  await clickIfVisible(page, 'button:has-text("Продолжить в браузере")', 5000);

  const joinButton = page.locator('[data-testid="enter-conference-button"], button:has-text("Подключиться")').first();
  await joinButton.waitFor({ state: 'visible', timeout: 30000 });
  let name = page.locator('input[placeholder*="имя" i], input[aria-label*="имя" i], input[name*="name" i]').first();
  if (!(await name.isVisible())) {
    const inputs = await page.locator('input[type="text"], input:not([type])').all();
    const visibleInputs = [];
    for (const input of inputs) if (await input.isVisible()) visibleInputs.push(input);
    if (visibleInputs.length !== 1) throw new Error('Не удалось определить поле имени гостя.');
    name = visibleInputs[0];
  }
  await name.fill(botName);
  await clickIfVisible(page, '[data-testid="turn-off-mic-button"]');
  await clickIfVisible(page, '[data-testid="turn-off-camera-button"]');
  if (isStopped()) return;
  await joinButton.click();
}

async function stopRecording(process: ChildProcess): Promise<void> {
  if (process.exitCode !== null || process.signalCode !== null) return;
  await new Promise<void>((resolve) => {
    const timer = setTimeout(() => process.kill('SIGTERM'), 10000);
    process.once('close', () => { clearTimeout(timer); resolve(); });
    process.stdin?.write('q\n');
  });
}

async function main(): Promise<void> {
  const url = parseMeetingUrl(process.argv[2]);
  const timeoutMinutes = parseTimeoutMinutes(process.argv.slice(3));
  const botName = (process.env.BOT_NAME ?? 'Бот записи').trim();
  if (!botName) throw new Error('Имя бота BOT_NAME не должно быть пустым.');
  let stopped = false;
  let resolveStop: () => void = () => {};
  const stop = new Promise<void>((resolve) => { resolveStop = resolve; });
  const requestStop = () => { stopped = true; resolveStop(); };
  process.on('SIGINT', requestStop);
  process.on('SIGTERM', requestStop);

  let browser: Browser | undefined;
  let recorder: ChildProcess | undefined;
  let timedOut = false;
  const deadline = armTimeout(timeoutMinutes, () => {
    timedOut = true;
    console.log('Время записи истекло. Завершаю запись и контейнер.');
    requestStop();
    if (browser && !recorder) void browser.close().catch(() => {});
  });

  try {
    await initializeRuntimeEnvironment();
    if (stopped) return;
    browser = await chromium.launch({
      headless: false,
      handleSIGINT: false,
      handleSIGTERM: false,
      args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream',
        '--autoplay-policy=no-user-gesture-required'],
    });
    if (stopped) return;
    const context = await browser.newContext({ permissions: ['microphone', 'camera'] });
    const page = await context.newPage();
    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 });
    if (new URL(url).hostname === 'a.teleboss.ru') {
      await joinTeleboss(page, {
        name: botName,
        email: process.env.BOT_EMAIL?.trim() || undefined,
        phone: process.env.BOT_PHONE?.trim() || undefined,
        isStopped: () => stopped,
      });
    } else {
      await joinTelemost(page, botName, () => stopped);
    }
    if (stopped) return;

    const filename = `${new Date().toISOString().replace(/[:.]/g, '-')}-${randomUUID().slice(0, 8)}.mp3`;
    const output = join('/recordings', filename);
    recorder = spawn('ffmpeg', ['-hide_banner', '-loglevel', 'warning', '-n', '-f', 'pulse',
      '-i', 'telebot.monitor', '-vn', '-c:a', 'libmp3lame', '-b:a', '128k', output],
      { detached: true, stdio: ['pipe', 'inherit', 'inherit'] });
    const ended = new Promise<void>((resolve, reject) => {
      recorder!.once('error', reject);
      recorder!.once('close', (code) => {
        if (!stopped && code !== 0) reject(new Error(`ffmpeg завершился с кодом ${code}`));
        else resolve();
      });
    });
    console.log('Запрос на вход отправлен. Если включена комната ожидания, организатор должен впустить бота.');
    console.log(`Запись: ${output}`);
    console.log('Для остановки используйте команду stop или Ctrl+C.');
    await Promise.race([stop, ended, new Promise<void>((resolve) => page.once('close', () => resolve()))]);
  } catch (error) {
    if (!timedOut) throw error;
  } finally {
    clearTimeout(deadline);
    try {
      if (recorder) await stopRecording(recorder);
    } finally {
      try {
        if (browser) await browser.close();
      } finally {
        process.off('SIGINT', requestStop);
        process.off('SIGTERM', requestStop);
        if (timedOut) {
          try {
            stopContainer();
          } catch (error) {
            console.error(error instanceof Error ? error.message : String(error));
            process.exitCode = 1;
          }
        }
      }
    }
  }
}

main().catch((error: unknown) => {
  console.error(error instanceof Error ? error.message : String(error));
  process.exitCode = 1;
});
