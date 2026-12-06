<?php
declare(strict_types=1);

require_once __DIR__ . '/../Controller.php';
require_once __DIR__ . '/../cli.php';

function checkInteractive(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function inputStream(string $content)
{
    $stream = fopen('php://temp', 'w+');
    fwrite($stream, $content);
    rewind($stream);
    return $stream;
}

function streamContents($stream): string
{
    rewind($stream);
    return stream_get_contents($stream);
}

$base = '/tmp/telebot-interactive-test-' . bin2hex(random_bytes(8));
$controller = new TelebotController($base, $base . '/record.lock', __DIR__ . '/fake-recorder.cjs');
$input = inputStream("\nhttps://a.teleboss.ru/room/test\nnot-an-email\nbot@example.com\n\n");
$output = fopen('php://temp', 'w+');
$errors = fopen('php://temp', 'w+');
putenv('TELEBOT_TEST_SHOW_EMAIL=1');

try {
    $result = runTelebotCli(['telebot.php'], $input, $output, $errors, $controller);
    $messages = streamContents($output);
    checkInteractive($result === 0, 'Интерактивный запуск не удался: ' . streamContents($errors));
    checkInteractive(strpos($messages, 'ссылку на конференцию') < strpos($messages, 'Введите email'), 'Неверный порядок вопросов.');
    checkInteractive(str_contains($messages, 'Ссылка не должна быть пустой.'), 'Пустая ссылка не отклонена.');
    checkInteractive(str_contains($messages, 'Некорректный email.'), 'Некорректный email не отклонён.');
    $state = json_decode(file_get_contents($base . '/control.json'), true, flags: JSON_THROW_ON_ERROR);
    $log = '';
    for ($i = 0; $i < 30 && !str_contains($log, 'TEST_EMAIL=bot@example.com'); $i++) {
        usleep(100000);
        $log = file_get_contents($state['logPath']);
    }
    checkInteractive(str_contains($log, 'TEST_EMAIL=bot@example.com'), 'Email не передан процессу записи.');
    checkInteractive(str_contains($controller->stop(), '/recordings/test.mp3'), 'Процесс не остановился.');
} finally {
    $controller->stop();
    putenv('TELEBOT_TEST_SHOW_EMAIL');
    putenv('BOT_EMAIL');
    fclose($input);
    fclose($output);
    fclose($errors);
}

$input = inputStream("https://a.teleboss.ru/room/test\n\n");
$output = fopen('php://temp', 'w+');
$errors = fopen('php://temp', 'w+');
putenv('BOT_EMAIL=old@example.com');
putenv('TELEBOT_TEST_SHOW_EMAIL=1');
try {
    $result = runTelebotCli(['telebot.php', '--email='], $input, $output, $errors, $controller);
    checkInteractive($result === 0, 'Запуск с пустым email не удался.');
    $state = json_decode(file_get_contents($base . '/control.json'), true, flags: JSON_THROW_ON_ERROR);
    $log = '';
    for ($i = 0; $i < 30 && !str_contains($log, "TEST_EMAIL=\n"); $i++) {
        usleep(100000);
        $log = file_get_contents($state['logPath']);
    }
    checkInteractive(str_contains($log, "TEST_EMAIL=\n"), 'Пустой email не передан корректно.');
} finally {
    $controller->stop();
    putenv('TELEBOT_TEST_SHOW_EMAIL');
    putenv('BOT_EMAIL');
    fclose($input);
    fclose($output);
    fclose($errors);
}

$input = inputStream("https://a.teleboss.ru/room/test\n");
$output = fopen('php://temp', 'w+');
$errors = fopen('php://temp', 'w+');
try {
    $result = runTelebotCli(['telebot.php'], $input, $output, $errors, $controller);
    checkInteractive($result === 1 && str_contains(streamContents($errors), 'Ввод прерван'), 'Прерванный ввод обработан неверно.');
} finally {
    fclose($input);
    fclose($output);
    fclose($errors);
}


$cases = [
    [
        'name' => 'почта из окружения и отсутствующая ссылка',
        'args' => ['telebot.php'],
        'env' => 'bot@example.com',
        'input' => "https://a.teleboss.ru/room/test\n",
        'urlPrompt' => true,
        'emailPrompt' => false,
        'email' => 'bot@example.com',
    ],
    [
        'name' => 'неверная ссылка и заданная почта',
        'args' => ['telebot.php', 'start', 'не-ссылка', '--email=bot@example.com'],
        'env' => null,
        'input' => "https://a.teleboss.ru/room/test\n",
        'urlPrompt' => true,
        'emailPrompt' => false,
        'email' => 'bot@example.com',
    ],
    [
        'name' => 'заданная ссылка и отсутствующая почта',
        'args' => ['telebot.php', 'start', 'https://a.teleboss.ru/room/test'],
        'env' => null,
        'input' => "bot@example.com\n",
        'urlPrompt' => false,
        'emailPrompt' => true,
        'email' => 'bot@example.com',
    ],
    [
        'name' => 'заданы ссылка и почта',
        'args' => ['telebot.php', 'start', '--url=https://a.teleboss.ru/room/test', '--email=bot@example.com'],
        'env' => null,
        'input' => '',
        'urlPrompt' => false,
        'emailPrompt' => false,
        'email' => 'bot@example.com',
    ],
    [
        'name' => 'неверная почта из окружения',
        'args' => ['telebot.php', 'start', 'https://a.teleboss.ru/room/test'],
        'env' => 'bad-email',
        'input' => "bot@example.com\n",
        'urlPrompt' => false,
        'emailPrompt' => true,
        'email' => 'bot@example.com',
    ],
    [
        'name' => 'почта отдельным аргументом',
        'args' => ['telebot.php', 'start', 'bot@example.com'],
        'env' => null,
        'input' => "https://a.teleboss.ru/room/test\n",
        'urlPrompt' => true,
        'emailPrompt' => false,
        'email' => 'bot@example.com',
    ],
    [
        'name' => 'таймаут задан вместе с остальными данными',
        'args' => ['telebot.php', 'start', 'https://a.teleboss.ru/room/test', '--email=bot@example.com', '--timeout=45'],
        'env' => null,
        'input' => '',
        'urlPrompt' => false,
        'emailPrompt' => false,
        'timeout' => 45,
        'email' => 'bot@example.com',
    ],
    [
        'name' => 'некорректный таймаут запрашивается повторно',
        'args' => ['telebot.php', 'start', 'https://a.teleboss.ru/room/test', '--email=bot@example.com', '--timeout=0'],
        'env' => null,
        'input' => "5\n",
        'urlPrompt' => false,
        'emailPrompt' => false,
        'timeoutPrompt' => true,
        'timeout' => 5,
        'email' => 'bot@example.com',
    ],
    [
        'name' => 'таймаут по умолчанию при завершении ввода',
        'args' => ['telebot.php', '--email=bot@example.com'],
        'env' => null,
        'input' => "https://a.teleboss.ru/room/test\n",
        'urlPrompt' => true,
        'emailPrompt' => false,
        'eofTimeout' => true,
        'email' => 'bot@example.com',
    ],
];

foreach ($cases as $case) {
    $input = inputStream($case['input'] . (($case['urlPrompt'] || $case['emailPrompt']) && !($case['eofTimeout'] ?? false) ? "\n" : ''));
    $output = fopen('php://temp', 'w+');
    $errors = fopen('php://temp', 'w+');
    putenv($case['env'] === null ? 'BOT_EMAIL' : 'BOT_EMAIL=' . $case['env']);
    putenv('TELEBOT_TEST_SHOW_EMAIL=1');
    try {
        $result = runTelebotCli($case['args'], $input, $output, $errors, $controller);
        $messages = streamContents($output);
        checkInteractive($result === 0, $case['name'] . ': ' . streamContents($errors));
        checkInteractive(str_contains($messages, 'Введите ссылку') === $case['urlPrompt'], $case['name'] . ': неверный запрос ссылки.');
        checkInteractive(str_contains($messages, 'Введите email') === $case['emailPrompt'], $case['name'] . ': неверный запрос email.');
        $state = json_decode(file_get_contents($base . '/control.json'), true, flags: JSON_THROW_ON_ERROR);
        $log = '';
        for ($i = 0; $i < 30 && (!str_contains($log, 'TEST_EMAIL=' . $case['email']) || !str_contains($log, 'TEST_TIMEOUT=')); $i++) {
            usleep(100000);
            $log = file_get_contents($state['logPath']);
        }
        checkInteractive(str_contains($log, 'TEST_EMAIL=' . $case['email']), $case['name'] . ': email не передан.');
        $expectedTimeout = $case['timeout'] ?? 120;
        checkInteractive(str_contains($log, 'TEST_TIMEOUT=--timeout=' . $expectedTimeout), $case['name'] . ': неверный таймаут.');
        $expectedPrompt = $case['timeoutPrompt'] ?? ($case['urlPrompt'] || $case['emailPrompt']);
        checkInteractive(str_contains($messages, 'Таймаут в минутах') === $expectedPrompt, $case['name'] . ': неверный запрос таймаута.');
    } finally {
        $controller->stop();
        putenv('BOT_EMAIL');
        putenv('TELEBOT_TEST_SHOW_EMAIL');
        fclose($input);
        fclose($output);
        fclose($errors);
    }
}

echo "PHP: интерактивный ввод и передача email проверены.\n";
