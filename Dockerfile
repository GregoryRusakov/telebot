FROM mcr.microsoft.com/playwright:v1.52.0-noble

RUN apt-get update && apt-get install -y --no-install-recommends \
    ffmpeg pulseaudio xvfb util-linux php-cli

WORKDIR /app
COPY package.json tsconfig.json ./
RUN npm install --no-audit --no-fund
COPY src ./src
COPY php ./php
RUN npm run build
COPY entrypoint.sh ./entrypoint.sh
RUN chmod +x ./entrypoint.sh && mkdir -p /recordings && chown -R pwuser:pwuser /app /recordings

USER pwuser
ENV DISPLAY=:99
ENV XDG_RUNTIME_DIR=/tmp/telebot-runtime
ENTRYPOINT ["/app/entrypoint.sh"]
