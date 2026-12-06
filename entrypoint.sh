#!/bin/sh
set -eu

runtime_base=/tmp/telebot-runtime
mkdir -p "$runtime_base"
chmod 700 "$runtime_base"
runtime_dir="$(mktemp -d "$runtime_base/session.XXXXXXXX")"

while :; do
  display_number="$(od -An -N4 -tu4 /dev/urandom | tr -d ' ')"
  display_number=$((100 + display_number % 50000))
  if [ ! -e "/tmp/.X${display_number}-lock" ] && [ ! -e "/tmp/.X11-unix/X${display_number}" ]; then
    break
  fi
done

DISPLAY=":$display_number"
XDG_RUNTIME_DIR="$runtime_dir"
export DISPLAY XDG_RUNTIME_DIR
printf '%s %s\n' "$display_number" "$runtime_dir" >> "$runtime_base/sessions.log"

Xvfb "$DISPLAY" -screen 0 1280x720x24 -nolisten tcp &
pulseaudio --start --exit-idle-time=-1
pactl load-module module-null-sink sink_name=telebot >/dev/null
pactl set-default-sink telebot

echo 'Сервис готов. Запустите запись командой из README.md.'
exec sleep infinity
