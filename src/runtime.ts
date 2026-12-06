import { existsSync, readFileSync } from 'node:fs';
import { createConnection } from 'node:net';

const SESSION_FILE = '/tmp/telebot-runtime/sessions.log';

function socketReady(path: string): Promise<boolean> {
  return new Promise((resolve) => {
    const socket = createConnection(path);
    socket.once('connect', () => { socket.destroy(); resolve(true); });
    socket.once('error', () => resolve(false));
  });
}

export async function initializeRuntimeEnvironment(): Promise<void> {
  if (!existsSync('/.dockerenv')) return;
  for (let attempt = 0; attempt < 100; attempt++) {
    if (existsSync(SESSION_FILE)) {
      const line = readFileSync(SESSION_FILE, 'utf8').trim().split('\n').at(-1) ?? '';
      const match = /^(\d+) (\/tmp\/telebot-runtime\/session\.[a-zA-Z0-9]+)$/.exec(line);
      if (match) {
        const display = match[1];
        const runtime = match[2];
        if (await socketReady(`/tmp/.X11-unix/X${display}`) &&
            await socketReady(`${runtime}/pulse/native`)) {
          process.env.DISPLAY = `:${display}`;
          process.env.XDG_RUNTIME_DIR = runtime;
          return;
        }
      }
    }
    await new Promise((resolve) => setTimeout(resolve, 100));
  }
  throw new Error('Виртуальный экран или звук не готовы. Проверьте журнал контейнера.');
}
