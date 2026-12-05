#!/bin/sh
set -eu

mkdir -p "$XDG_RUNTIME_DIR"
chmod 700 "$XDG_RUNTIME_DIR"
Xvfb "$DISPLAY" -screen 0 1280x720x24 -nolisten tcp &
pulseaudio --start --exit-idle-time=-1
pactl load-module module-null-sink sink_name=telebot >/dev/null
pactl set-default-sink telebot

echo 'Сервис готов. Запустите запись командой из README.md.'
exec sleep infinity
