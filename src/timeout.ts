import { existsSync } from 'node:fs';

export const DEFAULT_TIMEOUT_MINUTES = 120;
export const MAX_TIMEOUT_MINUTES = Math.floor(2_147_483_647 / 60_000);

export function parseTimeoutMinutes(args: string[]): number {
  let value: string | undefined;
  for (let index = 0; index < args.length; index++) {
    const argument = args[index];
    if (argument === '--timeout' || argument.startsWith('--timeout=')) {
      if (value !== undefined) throw new Error('Параметр timeout указан более одного раза.');
      value = argument === '--timeout' ? args[++index] : argument.slice('--timeout='.length);
      if (value === undefined || value.startsWith('--')) throw new Error('Укажите timeout в минутах.');
    }
  }
  if (value === undefined || value === '') return DEFAULT_TIMEOUT_MINUTES;
  const minutes = Number(value);
  if (!/^[0-9]+$/.test(value) || !Number.isSafeInteger(minutes) ||
      minutes < 1 || minutes > MAX_TIMEOUT_MINUTES) {
    throw new Error(`Timeout должен быть целым числом от 1 до ${MAX_TIMEOUT_MINUTES} минут.`);
  }
  return minutes;
}

export function armTimeout(minutes: number, onTimeout: () => void): NodeJS.Timeout {
  return setTimeout(onTimeout, minutes * 60_000);
}

export function stopContainer(): void {
  if (!existsSync('/.dockerenv') || process.pid === 1) {
    throw new Error('Не удалось определить контейнер Docker для остановки.');
  }
  process.kill(1, 'SIGTERM');
}
