<?php
declare(strict_types=1);

require_once __DIR__ . '/../Controller.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$base = '/tmp/telebot-php-test-' . bin2hex(random_bytes(8));
$lockPath = $base . '/record.lock';
$controller = new TelebotController($base, $lockPath, __DIR__ . '/fake-recorder.cjs');
check($controller->status() === 'Бот не запущен.', 'Статус до запуска неверен.');

try {
    $controller->start('https://example.com/room/abc');
    throw new RuntimeException('Посторонняя ссылка была принята.');
} catch (InvalidArgumentException $expected) {
    // Ожидаем отказ до запуска процесса.
}

$lock = fopen($lockPath, 'c');
check($lock !== false && flock($lock, LOCK_EX | LOCK_NB), 'Не удалось подготовить тест блокировки.');
try {
    check(str_contains($controller->status(), 'другой командой'), 'Не обнаружена запись, запущенная напрямую.');
    check(str_contains($controller->stop(), 'другой командой'), 'Прямая запись ошибочно остановлена.');
    $controller->start('https://a.teleboss.ru/room/test');
    throw new RuntimeException('Запуск при занятой блокировке был разрешён.');
} catch (RuntimeException $error) {
    check(str_contains($error->getMessage(), 'Другая запись'), 'Неверная ошибка блокировки.');
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}

try {
    $controller->start('https://a.teleboss.ru/room/test');
    for ($i = 0; $i < 30 && !str_contains($controller->status(), '/recordings/test.mp3'); $i++) {
        usleep(100000);
    }
    check(str_contains($controller->status(), '/recordings/test.mp3'), 'Работающий процесс не найден.');
    try {
        $controller->start('https://telemost.yandex.ru/j/123');
        throw new RuntimeException('Повторный запуск был разрешён.');
    } catch (RuntimeException $error) {
        check(str_contains($error->getMessage(), 'уже запущен'), 'Неверная ошибка повторного запуска.');
    }
    check(str_contains($controller->stop(), '/recordings/test.mp3'), 'Остановка не вернула имя записи.');
    check(str_starts_with($controller->status(), 'Бот не запущен.'), 'Статус после остановки неверен.');
} finally {
    $controller->stop();
}


putenv('HOST_AUDIO_DIR=/var/telebot/audio/');
try {
    $controller->start('https://a.teleboss.ru/room/test', 37);
    for ($i = 0; $i < 30 && !str_contains($controller->status(), '/var/telebot/audio/test.mp3'); $i++) {
        usleep(100000);
    }
    $status = $controller->status();
    check(str_contains($status, 'Файл на сервере: /var/telebot/audio/test.mp3'), 'Путь сервера показан неверно.');
    check(!str_contains($status, '/test.mp3.'), 'Лишняя точка попала в имя файла.');
    check(str_contains($status, 'файл ещё не обнаружен'), 'Не указано отсутствие файла.');
    $state = json_decode(file_get_contents($base . '/control.json'), true, flags: JSON_THROW_ON_ERROR);
    $log = file_get_contents($state['logPath']);
    check(str_contains($log, 'TEST_TIMEOUT=--timeout=37'), 'Заданный таймаут не передан процессу.');
    $stopped = $controller->stop();
    check(str_contains($stopped, 'Файл на сервере: /var/telebot/audio/test.mp3'), 'Путь после остановки неверен.');
    check(!str_contains($stopped, '/test.mp3.'), 'Лишняя точка попала в имя файла после остановки.');
} finally {
    $controller->stop();
    putenv('HOST_AUDIO_DIR');
}


putenv('HOST_AUDIO_DIR=Q:\\Projects\\Telebot\\recordings');
try {
    $controller->start('https://a.teleboss.ru/room/test');
    for ($i = 0; $i < 30 && !str_contains($controller->status(), 'Q:\\Projects\\Telebot\\recordings\\test.mp3'); $i++) {
        usleep(100000);
    }
    check(str_contains($controller->status(), 'Q:\\Projects\\Telebot\\recordings\\test.mp3'), 'Путь Windows показан неверно.');
} finally {
    $controller->stop();
    putenv('HOST_AUDIO_DIR');
}

echo "PHP: проверки запуска, блокировки, статуса и остановки пройдены.\n";
