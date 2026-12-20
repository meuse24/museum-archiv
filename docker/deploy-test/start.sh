#!/bin/sh
set -e

openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj /CN=localhost \
    -keyout /etc/ssl/private/test.key -out /etc/ssl/certs/test.crt 2>/dev/null
cat > /etc/apache2/sites-enabled/000-default.conf <<'EOF'
<VirtualHost *:443>
    DocumentRoot /srv/web
    SSLEngine on
    SSLCertificateFile /etc/ssl/certs/test.crt
    SSLCertificateKeyFile /etc/ssl/private/test.key
    <Directory /srv/web>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
EOF
mkdir -p /srv/web/archiv/config
install -d -m 700 /home/deploy/.ssh
printf '%s\n' "$DEPLOY_TEST_KEY" > /home/deploy/.ssh/authorized_keys
chmod 600 /home/deploy/.ssh/authorized_keys
chown -R deploy:deploy /srv/web /home/deploy
/usr/sbin/sshd
exec apache2-foreground
