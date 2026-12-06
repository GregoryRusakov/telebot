import assert from 'node:assert/strict';
import { test } from 'node:test';
import { armTimeout, DEFAULT_TIMEOUT_MINUTES, parseTimeoutMinutes } from './timeout';

test('таймаут по умолчанию составляет два часа', () => {
  assert.equal(parseTimeoutMinutes([]), DEFAULT_TIMEOUT_MINUTES);
  assert.equal(parseTimeoutMinutes([]), 120);
});

test('принимает целое число минут в обоих форматах', () => {
  assert.equal(parseTimeoutMinutes(['--timeout=5', '--telebot-run-id=abc']), 5);
  assert.equal(parseTimeoutMinutes(['--timeout', '180']), 180);
});

test('отклоняет некорректный таймаут', () => {
  for (const args of [['--timeout=0'], ['--timeout=-1'], ['--timeout=1.5'],
    ['--timeout=999999'], ['--timeout'], ['--timeout=5', '--timeout=10']]) {
    assert.throws(() => parseTimeoutMinutes(args));
  }
});

test('таймер срабатывает после заданного числа минут', (context) => {
  context.mock.timers.enable({ apis: ['setTimeout'] });
  let elapsed = false;
  armTimeout(2, () => { elapsed = true; });
  context.mock.timers.tick(119_999);
  assert.equal(elapsed, false);
  context.mock.timers.tick(1);
  assert.equal(elapsed, true);
});
