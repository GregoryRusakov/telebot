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

test('принимает ссылку на комнату TeleBoss с параметрами', () => {
  assert.equal(parseMeetingUrl('https://a.teleboss.ru/room/abc123?key=1'),
    'https://a.teleboss.ru/room/abc123?key=1');
});

test('отклоняет посторонние и некомнатные ссылки TeleBoss', () => {
  for (const value of ['https://a.teleboss.ru.example.com/room/abc',
    'http://a.teleboss.ru/room/abc', 'https://a.teleboss.ru/play/abc',
    'https://a.teleboss.ru/room/', 'https://user@a.teleboss.ru/room/abc']) {
    assert.throws(() => parseMeetingUrl(value));
  }
});
