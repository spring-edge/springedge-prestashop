#!/bin/sh
# Starts a real PrestaShop (version tag $1, host port $2) with MariaDB and the SpringEdge stand-in on a Docker network.
# Usage: ./up.sh 9.0 8090      Login: admin@example.com / Passw0rd!2026 at http://localhost:8090/ADMINDIR/
set -e
V=$1; P=$2; N=se-ps-$(echo "$V" | tr -d .)
HERE="$(cd "$(dirname "$0")" && pwd)"
docker network create $N >/dev/null 2>&1 || true
docker rm -f $N-db $N-standin $N-shop >/dev/null 2>&1 || true
docker run -d --name $N-db --network $N -e MARIADB_ROOT_PASSWORD=rootpw -e MARIADB_DATABASE=prestashop mariadb:11 >/dev/null
mkdir -p /tmp/$N-standin && chmod 777 /tmp/$N-standin
docker run -d --name $N-standin --network $N -e SE_TEST_DIR=/data -v /tmp/$N-standin:/data -v "$HERE/../server.php":/app/server.php:ro -w /app php:8.4-cli php -S 0.0.0.0:80 server.php >/dev/null
docker run -d --name $N-shop --network $N -p $P:80 \
  -e DB_SERVER=$N-db -e DB_NAME=prestashop -e DB_USER=root -e DB_PASSWD=rootpw \
  -e PS_DOMAIN=localhost:$P \
  -e PS_INSTALL_AUTO=1 -e PS_LANGUAGE=en -e PS_COUNTRY=IN -e PS_ENABLE_SSL=0 -e PS_DEV_MODE=1 \
  -e ADMIN_MAIL=admin@example.com -e ADMIN_PASSWD='Passw0rd!2026' \
  prestashop/prestashop:$V >/dev/null
echo "started $N; install takes a few minutes: docker logs -f $N-shop"
