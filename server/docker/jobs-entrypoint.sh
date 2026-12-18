#!/bin/sh
# Starts the jobs container: gathers the supervisor programs of the features that are open NOW, then runs supervisord.
# The switch file changes while the stack runs (feature:install / open / close), so this cannot be done at build time. To make a change take
# effect: docker compose restart appgo-jobs (this script runs again).
# The switch file is the one the app reads: MODULES_STATUSES_FILE when the container sets it (the example compose points it at the storage
# volume), else /app/modules_statuses.json. This script sets NO default and exports nothing (a default here made an install whose
# switch file is /app/modules_statuses.json gather no worker and run its workers with every feature off).
set -e
php /app/docker/collect-module-supervisor.php jobs /etc/supervisor/conf.d/modules /app
exec /usr/bin/supervisord -n -c /etc/supervisor/conf.d/supervisord.conf
