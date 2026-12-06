<?php
declare(strict_types=1);

final class TelebotController
{
    private string $statePath;
    private string $controlLockPath;

    public function __construct(
        private string $runtimePath = '/tmp/telebot-runtime',
        private string $recordLockPath = '/tmp/telebot-record.lock',
        private string $workerPath = '/app/dist/main.js',
    ) {
        if (!is_dir($this->runtimePath) && !mkdir($this->runtimePath, 0700, true) && !is_dir($this->runtimePath)) {
            throw new RuntimeException('Не удалось создать каталог состояния.');
        }
        $this->statePath = $this->runtimePath . '/control.json';
        $this->controlLockPath = $this->runtimePath . '/control.lock';
    }

    public function start(string $url, int $timeoutMinutes = 120): string
    {
        $this->validateUrl($url);
        if ($timeoutMinutes < 1 || $timeoutMinutes > 35791) {
            throw new InvalidArgumentException('Timeout должен быть целым числом от 1 до 35791 минут.');
        }
        return $this->withControlLock(function () use ($url, $timeoutMinutes): string {
            $state = $this->readState();
            if ($state !== null && $this->isRunning($state)) {
                throw new RuntimeException('Бот уже запущен.');
            }

            $recordLock = fopen($this->recordLockPath, 'c');
            if ($recordLock === false) {
                throw new RuntimeException('Не удалось проверить блокировку записи.');
            }
            try {
                if (!flock($recordLock, LOCK_EX | LOCK_NB)) {
                    throw new RuntimeException('Другая запись уже запущена.');
                }
                flock($recordLock, LOCK_UN);
            } finally {
                fclose($recordLock);
            }

            $runId = bin2hex(random_bytes(16));
            $logPath = $this->runtimePath . '/record-' . $runId . '.log';
            $arguments = [
                'flock', '--no-fork', '-n', $this->recordLockPath,
                'node', $this->workerPath, $url, '--timeout=' . $timeoutMinutes, '--telebot-run-id=' . $runId,
            ];
            $command = 'nohup ' . implode(' ', array_map('escapeshellarg', $arguments))
                . ' >> ' . escapeshellarg($logPath) . ' 2>&1 < /dev/null & echo $!';
            $output = shell_exec($command);
            $pid = is_string($output) ? (int) trim($output) : 0;
            if ($pid <= 0) {
                throw new RuntimeException('Не удалось запустить процесс записи.');
            }

            $state = ['pid' => $pid, 'runId' => $runId, 'logPath' => $logPath];
            for ($attempt = 0; $attempt < 20 && !$this->isRunning($state); $attempt++) {
                usleep(100000);
            }
            if (!$this->isRunning($state)) {
                throw new RuntimeException('Процесс не запустился. ' . $this->readLog($logPath));
            }
            usleep(200000);
            if (!$this->isRunning($state)) {
                throw new RuntimeException('Процесс завершился при запуске. ' . $this->readLog($logPath));
            }

            $json = json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if (file_put_contents($this->statePath, $json, LOCK_EX) === false) {
                posix_kill($pid, SIGINT);
                throw new RuntimeException('Не удалось сохранить состояние процесса.');
            }
            return 'Запуск начат. Таймаут: ' . $timeoutMinutes . ' мин. Проверьте подключение командой status.';
        });
    }

    public function status(): string
    {
        return $this->withControlLock(function (): string {
            $state = $this->readState();
            if ($state === null || !$this->isRunning($state)) {
                if ($this->isRecordLocked()) {
                    return 'Идёт запись, запущенная другой командой. PHP не может ею управлять.';
                }
                $log = $state === null ? '' : $this->readLog($state['logPath']);
                $file = $this->findRecordPath($log);
                $fileMessage = $file === null ? '' : "\n" . $this->formatRecordPath($file)
                    . (is_file($file) ? '' : "\nФайл не обнаружен внутри контейнера.");
                return 'Бот не запущен.' . $fileMessage . ($log !== '' ? "\nПоследний журнал:\n" . $log : '');
            }

            $log = $this->readLog($state['logPath']);
            $file = $this->findRecordPath($log);
            if ($file !== null) {
                $message = is_file($file) ? 'Запись запущена.' : 'Бот запущен; файл ещё не обнаружен.';
                return $message . "\n" . $this->formatRecordPath($file)
                    . "\nПроверьте, что бот допущен и звук записывается.";
            }
            return 'Бот запускается или подключается к встрече.';
        });
    }

    public function stop(): string
    {
        return $this->withControlLock(function (): string {
            $state = $this->readState();
            if ($state === null || !$this->isRunning($state)) {
                return $this->isRecordLocked()
                    ? 'Идёт запись, запущенная другой командой. Остановите её той же командой.'
                    : 'Бот не запущен.';
            }
            if (!function_exists('posix_kill') || !posix_kill($state['pid'], SIGINT)) {
                throw new RuntimeException('Не удалось отправить сигнал остановки.');
            }
            for ($attempt = 0; $attempt < 150 && $this->isRunning($state); $attempt++) {
                usleep(100000);
            }
            if ($this->isRunning($state)) {
                throw new RuntimeException('Бот ещё завершает запись. Проверьте status.');
            }

            $log = $this->readLog($state['logPath']);
            $file = $this->findRecordPath($log);
            if ($file !== null) {
                $message = is_file($file) ? 'Бот остановлен.' : 'Бот остановлен; файл не обнаружен.';
                return $message . "\n" . $this->formatRecordPath($file);
            }
            return 'Бот остановлен до начала записи.';
        });
    }

    public function validateUrl(string $url): void
    {
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Укажите ссылку HTTPS на встречу.');
        }

        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        $allowed = ($host === 'telemost.yandex.ru' && preg_match('~^/j/[a-zA-Z0-9_-]+/?$~D', $path))
            || ($host === 'a.teleboss.ru' && preg_match('~^/room/[a-zA-Z0-9_-]+/?$~D', $path));
        if (!$allowed) {
            throw new InvalidArgumentException('Нужна ссылка на встречу Телемоста или комнату TeleBoss.');
        }
    }

    private function findRecordPath(string $log): ?string
    {
        if (preg_match('~Запись:\s*(/recordings/[a-zA-Z0-9._-]+\.(?:mp3|mp4))(?=\.?(?:\s|$))~u', $log, $match) !== 1) {
            return null;
        }
        return $match[1];
    }

    private function formatRecordPath(string $containerPath): string
    {
        $hostDirectory = getenv('HOST_AUDIO_DIR');
        $absoluteUnix = is_string($hostDirectory) && str_starts_with($hostDirectory, '/');
        $absoluteWindows = is_string($hostDirectory)
            && (preg_match('~^[a-zA-Z]:[\\\\/]~', $hostDirectory) === 1
                || str_starts_with($hostDirectory, '\\\\'));
        if (!$absoluteUnix && !$absoluteWindows) {
            return 'Файл в контейнере: ' . $containerPath
                . "\nПолный путь на сервере неизвестен: задайте AUDIO_DIR абсолютным путём и пересоздайте контейнер.";
        }
        $separator = $absoluteWindows && str_contains($hostDirectory, '\\') ? '\\' : '/';
        return 'Файл на сервере: ' . rtrim($hostDirectory, '/\\') . $separator . basename($containerPath);
    }

    private function isRecordLocked(): bool
    {
        $lock = fopen($this->recordLockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('Не удалось проверить блокировку записи.');
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return true;
            }
            flock($lock, LOCK_UN);
            return false;
        } finally {
            fclose($lock);
        }
    }

    private function withControlLock(callable $action): string
    {
        $lock = fopen($this->controlLockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('Не удалось открыть блокировку управления.');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Не удалось заблокировать управление.');
            }
            return $action();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function readState(): ?array
    {
        if (!is_file($this->statePath)) {
            return null;
        }
        $content = file_get_contents($this->statePath);
        $state = $content === false ? null : json_decode($content, true);
        if (!is_array($state) || !isset($state['pid'], $state['runId'], $state['logPath'])
            || !is_int($state['pid']) || $state['pid'] <= 0
            || !is_string($state['runId']) || !preg_match('/^[a-f0-9]{32}$/D', $state['runId'])
            || $state['logPath'] !== $this->runtimePath . '/record-' . $state['runId'] . '.log') {
            throw new RuntimeException('Повреждено состояние управления ботом.');
        }
        return $state;
    }

    private function isRunning(array $state): bool
    {
        $path = '/proc/' . $state['pid'] . '/cmdline';
        if (!is_readable($path)) {
            return false;
        }
        $command = file_get_contents($path);
        return is_string($command) && str_contains($command, "\0--telebot-run-id=" . $state['runId'] . "\0");
    }

    private function readLog(string $path): string
    {
        if (!is_readable($path)) {
            return '';
        }
        $stream = fopen($path, 'r');
        if ($stream === false) {
            return '';
        }
        try {
            $size = filesize($path);
            if ($size !== false && $size > 16384) {
                fseek($stream, -16384, SEEK_END);
            }
            $content = stream_get_contents($stream);
            return is_string($content) ? trim($content) : '';
        } finally {
            fclose($stream);
        }
    }
}
