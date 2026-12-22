FROM alpine:3.21

RUN apk add --no-cache \
    pgbouncer \
    postgresql16-client \
    gettext \
    su-exec

RUN (getent group pgbouncer >/dev/null || addgroup -S pgbouncer) \
    && (id -u pgbouncer >/dev/null 2>&1 || adduser -S -D -H -G pgbouncer pgbouncer) \
    && mkdir -p /etc/pgbouncer /var/run/pgbouncer /var/log/pgbouncer \
    && chown -R pgbouncer:pgbouncer /etc/pgbouncer /var/run/pgbouncer /var/log/pgbouncer

COPY pgbouncer.ini /etc/pgbouncer/pgbouncer.ini.template
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 6432

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
