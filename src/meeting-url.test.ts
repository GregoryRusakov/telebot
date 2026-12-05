import assert from 'node:assert/strict';
import { test } from 'node:test';
import { parseMeetingUrl } from './meeting-url';

test('принимает ссылку на встречу с параметрами', () => {
  assert.equal(parseMeetingUrl('https://telemost.yandex.ru/j/123?utm=1'),
    'https://telemost.yandex.ru/j/123?utm=1');
});

test('отклоняет чужие сайты и другие адреса', () => {
  for (const value of [undefined, 'bad', 'http://telemost.yandex.ru/j/123',
    'https://telemost.yandex.ru.example.com/j/123',
    'https://telemost.yandex.ru/other', 'https://user@telemost.yandex.ru/j/123']) {
    assert.throws(() => parseMeetingUrl(value));
  }
});
