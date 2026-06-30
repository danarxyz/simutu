FROM pgbouncer/pgbouncer:latest
USER root
COPY entrypoint.sh /opt/pgbouncer/entrypoint.sh
RUN chmod +x /opt/pgbouncer/entrypoint.sh
USER postgres
