export function parseMeetingUrl(value: string | undefined): string {
  if (!value) {
    throw new Error('Укажите ссылку на встречу Телемоста.');
  }
  let url: URL;
  try {
    url = new URL(value);
  } catch {
    throw new Error('Некорректная ссылка на встречу.');
  }
  if (url.protocol !== 'https:' || url.hostname !== 'telemost.yandex.ru' ||
      url.port !== '' || url.username !== '' || url.password !== '' ||
      !/^\/j\/[a-zA-Z0-9_-]+\/?$/.test(url.pathname)) {
    throw new Error('Нужна ссылка вида https://telemost.yandex.ru/j/...');
  }
  return url.toString();
}
