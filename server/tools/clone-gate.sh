#!/bin/bash
# usage: tools/clone-gate.sh <tag> <port>   - export -> git init/commit -> clone -> install from the clone -> smoke assets
export PATH="/e/DevTools/php83:$PATH"
export BROADCAST_DRIVER=null
T=$1; PORT=${2:-8121}
S="${GATE_WORK:-$HOME/clone-gate}"; mkdir -p "$S"
W="$(cd "$(dirname "$0")/.." && pwd)"
rm -rf "$S/gh_$T" "$S/cl_$T"
cd "$W" && php tools/export-base.php "$S/gh_$T" || exit 1
cd "$S/gh_$T" && git init -q && git add -A && git -c user.name=g -c user.email=g@g commit -q -m export || exit 1
echo "exported files in git: $(git ls-files | wc -l)  ignored-but-present: $(git status --ignored --short | grep -c '^!!')"
git ls-files -ci --exclude-standard | head
git clone -q "$S/gh_$T" "$S/cl_$T" || exit 1
cd "$S/cl_$T" && php /c/Users/LENOVO/bin/composer install --no-interaction -q || exit 1
php -r '$p=new PDO("mysql:host=127.0.0.1","root","");$p->exec("DROP DATABASE IF EXISTS clonegate_$argv[1]");$p->exec("CREATE DATABASE clonegate_$argv[1]");' $T || exit 1
cat .env.example > .env
sed -i "s/^CACHE_DRIVER=.*/CACHE_DRIVER=file/;s/^QUEUE_CONNECTION=.*/QUEUE_CONNECTION=sync/;s/^REDIS_CLIENT=.*/REDIS_CLIENT=predis/;s/^DB_HOST=.*/DB_HOST=127.0.0.1/;s/^DB_DATABASE=.*/DB_DATABASE=clonegate_$T/;s/^DB_PASSWORD=.*/DB_PASSWORD=/;s/^APP_ENV=.*/APP_ENV=local/;s#^APP_URL=.*#APP_URL=http://127.0.0.1:$PORT#" .env
php artisan key:generate -q; php artisan storage:link -q
php artisan migrate --force 2>&1 | tail -2
php artisan db:seed --force 2>&1 | tail -3
(php artisan serve --port=$PORT >"$S/serve_$T.log" 2>&1 &) ; sleep 4
for u in /admin/login /js/laravel_admin.js /js/panel-kit.js /images/brand-placeholder.svg; do echo "$u $(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:$PORT$u)"; done
# every asset the login page asks for
curl -s http://127.0.0.1:$PORT/admin/login | grep -oE '(src|href)="[^"]+\.(js|css|svg|png|jpg)[^"]*"' | sed -E 's/^[a-z]+="//;s/"$//' | sort -u | while read a; do p=${a#http*://127.0.0.1:$PORT}; case "$p" in /*) echo "$p $(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:$PORT$p)";; esac; done
