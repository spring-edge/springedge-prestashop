#!/bin/sh
# Dev helper: copy the module folder into a running shop container ($1 = container name) and fix ownership.
docker exec "$1" rm -rf /var/www/html/modules/springedgesms
docker cp "$(dirname "$0")/../../springedgesms" "$1:/var/www/html/modules/springedgesms"
docker exec "$1" sh -c 'chown -R www-data:www-data /var/www/html/modules/springedgesms; rm -rf /var/www/html/var/cache/*'
