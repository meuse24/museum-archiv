# Nachgebauter Webspace fuer src/scripts/test-deployment.ps1: SSH und Apache mit HTTPS.
FROM museum-archiv-backend

RUN apt-get update \
    && apt-get install -y --no-install-recommends openssh-server openssl \
    && rm -rf /var/lib/apt/lists/* \
    && mkdir -p /run/sshd \
    && a2enmod ssl \
    && useradd -m -s /bin/sh deploy

COPY start.sh /usr/local/bin/deploy-test-start

# PHP und SSH laufen wie beim Provider unter demselben Konto.
ENV APACHE_RUN_USER=deploy APACHE_RUN_GROUP=deploy
ENTRYPOINT ["sh", "/usr/local/bin/deploy-test-start"]
