<?php
declare(strict_types=1);

function readTelebotInput($input, $output, string $prompt, bool $allowEmpty): string
{
    while (true) {
        fwrite($output, $prompt);
        $line = fgets($input);
        if ($line === false) {
            throw new RuntimeException('Ввод прерван. Запись не запущена.');
        }
        $value = trim($line);
        if ($value !== '' || $allowEmpty) {
            return $value;
        }
        fwrite($output, "Ссылка не должна быть пустой.\n");
    }
}

function parseTelebotStartArguments(array $arguments): array
{
    $tokens = array_slice($arguments, 1);
    if (($tokens[0] ?? '') === 'start') {
        array_shift($tokens);
    }

    $url = null;
    $email = null;
    $timeout = null;
    $positional = [];
    for ($i = 0; $i < count($tokens); $i++) {
        $token = $tokens[$i];
        if ($token === '--url' || $token === '--email' || $token === '--timeout') {
            $value = isset($tokens[$i + 1]) && !str_starts_with($tokens[$i + 1], '--')
                ? $tokens[++$i] : null;
            if ($token === '--url') {
                $url = $value;
            } elseif ($token === '--email') {
                $email = $value;
            } else {
                $timeout = $value;
            }
        } elseif (str_starts_with($token, '--url=')) {
            $url = substr($token, strlen('--url='));
        } elseif (str_starts_with($token, '--email=')) {
            $email = substr($token, strlen('--email='));
        } elseif (str_starts_with($token, '--timeout=')) {
            $timeout = substr($token, strlen('--timeout='));
        } elseif (str_starts_with($token, '--')) {
            throw new InvalidArgumentException('Неизвестный параметр: ' . $token);
        } else {
            $positional[] = $token;
        }
    }

    foreach ($positional as $value) {
        if ($email === null && filter_var($value, FILTER_VALIDATE_EMAIL) !== false) {
            $email = $value;
        } elseif ($url === null) {
            $url = $value;
        } elseif ($email === null) {
            $email = $value;
        } else {
            throw new InvalidArgumentException('Передано слишком много параметров.');
        }
    }

    if ($email === null) {
        $environmentEmail = getenv('BOT_EMAIL');
        if ($environmentEmail !== false) {
            $email = $environmentEmail;
        }
    }

    return [
        $url === null ? null : trim($url),
        $email === null ? null : trim($email),
        $timeout === null ? null : trim($timeout),
    ];
}

function runTelebotCli(
    array $arguments,
    $input,
    $output,
    $errorOutput,
    TelebotController $controller,
): int {
    try {
        $action = $arguments[1] ?? '';
        if (($action === 'status' || $action === 'stop') && count($arguments) === 2) {
            fwrite($output, ($action === 'status' ? $controller->status() : $controller->stop()) . PHP_EOL);
            return 0;
        }
        if ($action === 'status' || $action === 'stop') {
            throw new InvalidArgumentException('Команды status и stop не принимают параметры.');
        }

        [$url, $email, $timeout] = parseTelebotStartArguments($arguments);
        $askedForDetails = false;
        while (true) {
            if ($url === null || $url === '') {
                $askedForDetails = true;
                $url = readTelebotInput($input, $output, 'Введите ссылку на конференцию: ', false);
            }
            try {
                $controller->validateUrl($url);
                break;
            } catch (InvalidArgumentException $error) {
                fwrite($output, $error->getMessage() . " Попробуйте ещё раз.\n");
                $url = null;
            }
        }

        while ($email === null || ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            if ($email !== null) {
                fwrite($output, "Некорректный email. Попробуйте ещё раз.\n");
            }
            $askedForDetails = true;
            $email = readTelebotInput($input, $output, 'Введите email (если не нужен, нажмите Enter): ', true);
        }

        if ($timeout === null && $askedForDetails) {
            fwrite($output, 'Таймаут в минутах (по умолчанию 120, нажмите Enter): ');
            $line = fgets($input);
            $timeout = $line === false ? '' : trim($line);
        }
        if ($timeout === null || $timeout === '') {
            $timeout = '120';
        }
        while (!preg_match('/^[0-9]+$/D', $timeout) || (int) $timeout < 1 || (int) $timeout > 35791) {
            fwrite($output, "Timeout должен быть целым числом от 1 до 35791 минут.\n");
            $timeout = readTelebotInput($input, $output, 'Таймаут в минутах (по умолчанию 120, нажмите Enter): ', true);
            if ($timeout === '') $timeout = '120';
        }

        putenv('BOT_EMAIL=' . $email);
        fwrite($output, $controller->start($url, (int) $timeout) . PHP_EOL);
        return 0;
    } catch (Throwable $error) {
        fwrite($errorOutput, $error->getMessage() . PHP_EOL);
        return 1;
    }
}
