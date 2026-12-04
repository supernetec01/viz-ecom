FROM ubuntu:24.04@sha256:9c7f200c07e3d4a03e7249d2c16bf66a51120fb876aa2242cf31451412543289
RUN apt-get update && apt-get install --no-install-recommends -y clamav-freshclam ca-certificates \
    && rm -rf /var/lib/apt/lists/*
RUN printf 'DatabaseDirectory /database\nDatabaseOwner clamav\nDatabaseMirror database.clamav.net\nChecks 12\nForeground true\n' > /etc/clamav/freshclam.conf
COPY docker/demo/update-definitions.sh /usr/local/bin/update-definitions
RUN chmod 0755 /usr/local/bin/update-definitions
ENTRYPOINT ["/usr/local/bin/update-definitions"]
CMD ["--stdout"]
