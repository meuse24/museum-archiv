#!/bin/bash
set -e

echo "=== HTTPS Fix ==="
echo ""

# 1. ports.conf aktualisieren
echo "1. Konfiguriere Port 443..."
if ! grep -q "Listen 443" /etc/apache2/ports.conf; then
    echo "" >> /etc/apache2/ports.conf
    echo "<IfModule ssl_module>" >> /etc/apache2/ports.conf
    echo "    Listen 443" >> /etc/apache2/ports.conf
    echo "</IfModule>" >> /etc/apache2/ports.conf
    echo "" >> /etc/apache2/ports.conf
    echo "<IfModule mod_gnutls.c>" >> /etc/apache2/ports.conf
    echo "    Listen 443" >> /etc/apache2/ports.conf
    echo "</IfModule>" >> /etc/apache2/ports.conf
fi

# 2. Berechtigungen der SSL-Config korrigieren
echo "2. Korrigiere Berechtigungen..."
chmod 644 /etc/apache2/sites-available/museum-archiv-ssl.conf

# 3. Apache Konfiguration testen
echo "3. Teste Apache-Konfiguration..."
apache2ctl configtest

# 4. Apache neu starten
echo "4. Starte Apache neu..."
systemctl restart apache2

echo ""
echo "=== Fix abgeschlossen! ==="
echo ""
echo "Teste jetzt:"
echo "  HTTP:  http://museum-archiv.local  (sollte zu HTTPS umleiten)"
echo "  HTTPS: https://museum-archiv.local"
echo ""
