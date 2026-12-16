#!/bin/zsh
# Запуск сайта на этом компьютере: двойной щелчок по файлу. Откроется окно Терминала и браузер с сайтом.
cd "$(dirname "$0")/frontend"
# Astro нужен Node.js не старше 22.23.4; если установлен fnm — берём версию из файла .node-version
if command -v fnm >/dev/null 2>&1; then eval "$(fnm env 2>/dev/null)"; fnm use --install-if-missing >/dev/null 2>&1 || fnm use 22 >/dev/null 2>&1; fi
if ! command -v node >/dev/null 2>&1; then echo "Не найден Node.js. Установите его с https://nodejs.org и запустите файл ещё раз."; read -k 1; exit 1; fi
if ! node -e 'const [a,b,c]=process.versions.node.split(".").map(Number);process.exit(a>22||(a===22&&(b>23||(b===23&&c>=4)))?0:1)'; then
  echo "Нужен Node.js 22.23.4 или новее, сейчас $(node -v). Обновите: fnm install 22 && fnm default 22 (или установщик с https://nodejs.org)."; read -k 1; exit 1
fi
[ -d node_modules ] || npm install --no-audit --no-fund
(sleep 3; open "http://localhost:4321/") &
npm run dev
