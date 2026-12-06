export function parseMeetingUrl(value: string | undefined): string {
  if (!value) {
    throw new Error('Укажите ссылку на встречу.');
  }
  let url: URL;
  try {
    url = new URL(value);
  } catch {
    throw new Error('Некорректная ссылка на встречу.');
  }
  const telemost = url.hostname === 'telemost.yandex.ru' &&
    /^\/j\/[a-zA-Z0-9_-]+\/?$/.test(url.pathname);
  const teleboss = url.hostname === 'a.teleboss.ru' &&
    /^\/room\/[a-zA-Z0-9_-]+\/?$/.test(url.pathname);
  if (url.protocol !== 'https:' || url.port !== '' || url.username !== '' ||
      url.password !== '' || (!telemost && !teleboss)) {
    throw new Error('Нужна ссылка на встречу Телемоста или комнату TeleBoss.');
  }
  return url.toString();
}
