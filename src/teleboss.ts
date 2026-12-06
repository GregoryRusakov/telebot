import type { Locator, Page } from 'playwright';

export interface TelebossOptions {
  name: string;
  email?: string;
  phone?: string;
  setupTimeoutMs?: number;
  isStopped?: () => boolean;
}

async function visibleInputs(page: Page, selector: string): Promise<Locator[]> {
  const inputs = await page.locator(selector).all();
  const visible: Locator[] = [];
  for (const input of inputs) {
    if (await input.isVisible()) visible.push(input);
  }
  return visible;
}

async function fillContactField(
  page: Page, selector: string, value: string | undefined, variable: string,
): Promise<void> {
  const inputs = await visibleInputs(page, selector);
  for (const input of inputs) {
    if (value) {
      await input.fill(value);
    } else {
      const required = await input.evaluate((element) =>
        (element as HTMLInputElement).required || element.getAttribute('aria-required') === 'true');
      if (required) throw new Error(`TeleBoss требует ${variable}. Укажите эту настройку при запуске.`);
    }
  }
}

async function disableIfEnabled(page: Page, name: RegExp): Promise<void> {
  const button = page.getByRole('button', { name }).first();
  if (await button.isVisible()) await button.click();
}

export async function joinTeleboss(page: Page, options: TelebossOptions): Promise<void> {
  const browserButton = page.getByRole('button', { name: /^(продолжить в браузере|join)$/i }).first();
  await browserButton.waitFor({ state: 'visible', timeout: 30000 });

  let names = await visibleInputs(page,
    'input[placeholder*="имя" i], input[aria-label*="имя" i], input[name="name"], input[name="username"], input[name="userName"], input[placeholder*="your name" i]');
  if (names.length === 0) {
    const labelled = page.getByLabel(/имя/i);
    const candidates = await labelled.all();
    for (const candidate of candidates) if (await candidate.isVisible()) names.push(candidate);
  }
  if (names.length === 0) {
    const textInputs = await visibleInputs(page, 'input[type="text"], input:not([type])');
    if (textInputs.length === 1) names = textInputs;
  }
  if (names.length !== 1) throw new Error('Не удалось однозначно определить поле имени TeleBoss.');
  await names[0].fill(options.name);

  await fillContactField(page,
    'input[type="email"], input[name*="email" i], input[placeholder*="почт" i], input[aria-label*="почт" i]',
    options.email, 'BOT_EMAIL');
  await fillContactField(page,
    'input[type="tel"], input[name*="phone" i], input[placeholder*="телефон" i], input[aria-label*="телефон" i]',
    options.phone, 'BOT_PHONE');

  const invalid = await visibleInputs(page, 'input:required:invalid');
  if (invalid.length > 0) throw new Error('TeleBoss требует дополнительные данные. Проверьте настройки комнаты.');

  if (options.isStopped?.()) return;
  await browserButton.click();
  try {
    await browserButton.waitFor({ state: 'hidden', timeout: 10000 });
  } catch {
    throw new Error('TeleBoss не принял данные для входа. Проверьте обязательные поля и настройки комнаты.');
  }

  const setupButton = page.getByRole('button', { name: /^(продолжить|присоединиться|войти|continue|join|join meeting)$/i }).first();
  try {
    await setupButton.waitFor({ state: 'visible', timeout: options.setupTimeoutMs ?? 5000 });
  } catch {
    return;
  }
  await disableIfEnabled(page, /выключить микрофон|отключить микрофон|mute microphone|turn off microphone/i);
  await disableIfEnabled(page, /выключить камеру|отключить камеру|turn off camera/i);
  if (options.isStopped?.()) return;
  await setupButton.click();
}
