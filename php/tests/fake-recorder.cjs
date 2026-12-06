process.on('SIGINT', () => process.exit(0));
if (process.env.TELEBOT_TEST_SHOW_EMAIL === '1') console.log('TEST_EMAIL=' + (process.env.BOT_EMAIL ?? ''));
console.log('TEST_TIMEOUT=' + (process.argv.find(arg => arg.startsWith('--timeout=')) ?? ''));
console.log('Запись: /recordings/test.mp3. Для остановки нажмите Ctrl+C.');
setInterval(() => {}, 1000);
