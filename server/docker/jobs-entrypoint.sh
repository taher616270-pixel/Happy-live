#!/bin/sh
# Starts the jobs container: gathers the supervisor programs of the features that are open NOW, then runs supervisord.
# The switch file lives on the storage volume and changes while the stack runs (feature:install / open / close), so this cannot be done at
# build time. To make a change take effect: docker compose restart appgo-jobs (this script runs again).
set -e
: "${MODULES_STATUSES_FILE:=/app/storage/app/modules_statuses.json}"
export MODULES_STATUSES_FILE
php /app/docker/collect-module-supervisor.php jobs /etc/supervisor/conf.d/modules /app
exec /usr/bin/supervisord -n -c /etc/supervisor/conf.d/supervisord.conf
