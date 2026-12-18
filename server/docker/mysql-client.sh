#!/bin/sh
# The `mysql` command of the images (copied to /usr/local/bin/mysql, before the real one in the PATH). The first `php artisan migrate` of a new install loads
# database/schema/mysql-schema.sql with it. The real command is MariaDB's client: it checks the certificate of the server, and MySQL 8 makes a self-signed one, so
# that migrate stopped with "ERROR 2026 self-signed certificate in certificate chain".
# The check is left out ONLY for the database of the same compose network: a host without a dot (a service name, localhost) and no certificate authority given
# (--ssl-ca, MYSQL_ATTR_SSL_CA in .env). Any other server is checked as before. The connection is encrypted in every case.
real="${MYSQL_CLIENT:-/usr/bin/mysql}"
host=localhost
ca=
before=
for arg in "$@"; do
    case "$before" in
        --host | -h) host="$arg" ;;
        --ssl-ca) ca="$arg" ;;
    esac
    case "$arg" in
        --host=*) host="${arg#--host=}" ;;
        -h?*) host="${arg#-h}" ;;
        --ssl-ca=*) ca="${arg#--ssl-ca=}" ;;
    esac
    before="$arg"
done
case "$host" in
    *.* | *:*) ;;
    *) [ -n "$ca" ] || exec "$real" "$@" --skip-ssl-verify-server-cert ;;
esac
exec "$real" "$@"
