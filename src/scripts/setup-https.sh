#!/bin/bash
set -e

echo "=== Museum-Archiv HTTPS Setup ==="
echo ""

# 1. SSL-Module aktivieren
echo "1. Aktiviere SSL-Module..."
a2enmod ssl
a2enmod headers

# 2. SSL-Verzeichnis erstellen
echo "2. Erstelle SSL-Verzeichnis..."
mkdir -p /etc/apache2/ssl

# 3. Selbstsigniertes Zertifikat erstellen
echo "3. Erstelle selbstsigniertes SSL-Zertifikat (mit SAN)..."
openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
  -keyout /etc/apache2/ssl/museum-archiv.key \
  -out /etc/apache2/ssl/museum-archiv.crt \
  -subj "/C=DE/ST=NRW/L=City/O=Museum/CN=museum-archiv.local" \
  -addext "subjectAltName=DNS:museum-archiv.local,IP:127.0.0.1,IP:::1"

# 4. Berechtigungen setzen
echo "4. Setze Berechtigungen..."
chmod 600 /etc/apache2/ssl/museum-archiv.key
chmod 644 /etc/apache2/ssl/museum-archiv.crt

# 5. Alte HTTP-only Config deaktivieren
echo "5. Deaktiviere alte HTTP-Config..."
a2dissite museum-archiv.conf 2>/dev/null || true

# 6. SSL Config kopieren und aktivieren
echo "6. Aktiviere HTTPS-Config..."
cp /var/www/museum-archiv/museum-archiv-ssl.conf /etc/apache2/sites-available/
a2ensite museum-archiv-ssl.conf

# 7. Apache Konfiguration testen
echo "7. Teste Apache-Konfiguration..."
apache2ctl configtest

# 8. Apache neu starten
echo "8. Starte Apache neu..."
systemctl restart apache2

echo ""
echo "=== HTTPS Setup abgeschlossen! ==="
echo ""
echo "Zugriff über: https://museum-archiv.local"
echo ""
echo "Hinweis: Der Browser wird eine Sicherheitswarnung anzeigen,"
echo "da das Zertifikat selbstsigniert ist. Einfach fortfahren."
echo ""
