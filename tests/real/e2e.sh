#!/bin/sh
# Full run against a started shop (see up.sh): $1 = version tag as used by up.sh (e.g. 8.2), $2 = host port.
# Needs docker; uses the Playwright image. Output is the evidence listed in ../../README.md.
set -e
V=$1; P=$2; N=se-ps-$(echo "$V" | tr -d .); TAG=$(echo "$V" | tr -d .)
HERE="$(cd "$(dirname "$0")" && pwd)"; cd "$HERE"
ADMIN=$(docker exec $N-shop sh -c 'ls /var/www/html | grep -E "^admin([a-z0-9]{10,})?$"')
PW="docker run --rm --network host -v $HERE:/w -w /w -v $HERE/../../dist:/zip mcr.microsoft.com/playwright:v1.56.0-noble env TAG=$TAG BASE=http://localhost:$P ADMIN=$ADMIN"
SQL="docker exec $N-db mariadb -uroot -prootpw prestashop"
[ -d node_modules ] || docker run --rm -v "$HERE":/w -w /w node:22-alpine npm i --no-audit --no-fund >/dev/null
echo "== $N admin folder: $ADMIN"
echo "== 1. install through Modules > Upload a module"; $PW node install.js
$SQL -e "update ps_country set id_zone=1 where iso_code='IN'; update ps_state set id_zone=1 where id_country=(select id_country from ps_country where iso_code='IN');"
echo "== 2. settings: connect to the stand-in, header, templates, rows, test SMS"; $PW env STANDIN=http://$N-standin/api node cfg2.js
echo "== 3. customer registers, adds address, buys, pays by cheque"; $PW node front.js
ORDER=$($SQL -N -e "select max(id_order) from ps_orders")
$SQL -e "update ps_order_carrier set tracking_number='TRK12345' where id_order=$ORDER"
echo "== 4. back office: order $ORDER to Shipped, manual send, log, refresh"; $PW env ORDER=$ORDER STATUS=Shipped node bo.js
echo "== 5. delivery callback"
SEC=$($SQL -N -e "select value from ps_configuration where name='SPRINGEDGESMS_SECRET'")
LID=$($SQL -N -e "select max(id_springedgesms_log) from ps_springedgesms_log where event='state_4'")
for q in "token=$SEC&status=DELIVRD&label=$LID" "token=bad&status=DELIVRD&label=$LID" "token=$SEC&status=DELIVRD" "token=$SEC&status=DELIVRD&label=99999"; do
  printf '%s -> ' "$(echo "$q" | sed "s/$SEC/SECRET/")"; curl -s -w ' [%{http_code}]\n' "http://localhost:$P/module/springedgesms/callback?$q"; done
$SQL -e "select id_springedgesms_log id, event, id_order, status, left(response,40) note from ps_springedgesms_log order by 1"
echo "== 6. what reached the stand-in (sends only)"
grep 'web\\/send' /tmp/$N-standin/springedge-ps.log | python3 -c "
import sys,json
for l in sys.stdin:
    d=json.loads(l)['post']; print(d['sender'], d['to'], repr(d['message']), 'label='+d['label'], 'unicode='+d.get('unicode','-'), 'callbackurl' in d)"

echo "== 7. SpringEdge unreachable: a new order must still go through"
BEFORE=$($SQL -N -e "select count(*) from ps_orders")
$SQL -e "update ps_configuration set value='http://127.0.0.1:1/api' where name='SPRINGEDGESMS_BASE_URL'"
$PW node front.js | grep -E "registered|after order|CONFIRMED"
echo "orders before/after: $BEFORE / $($SQL -N -e 'select count(*) from ps_orders')"
$SQL -e "select id_springedgesms_log id, event, status, left(response,90) note from ps_springedgesms_log order by 1 desc limit 4"
$SQL -e "update ps_configuration set value='http://$N-standin/api' where name='SPRINGEDGESMS_BASE_URL'"
echo "== 8. uninstall with the PrestaShop console (the Module Manager list is paged, so the UI uninstall was not scripted); tables and settings removed"
docker exec -u www-data $N-shop php bin/console prestashop:module uninstall springedgesms
$SQL -e "show tables like 'ps_springedgesms%'; select count(*) settings_left from ps_configuration where name like 'SPRINGEDGESMS%'; select count(*) tabs_left from ps_tab where class_name='AdminSpringedgeSmsLog'; select count(*) hooks_left from ps_hook_module hm join ps_module m using(id_module) where m.name='springedgesms'"
echo "== 9. install again from the zip through the uploader"
$PW node install.js
$SQL -e "show tables like 'ps_springedgesms%'; select name, active from ps_module where name='springedgesms'; select count(*) hooks from ps_hook_module hm join ps_module m using(id_module) where m.name='springedgesms'; select count(*) from ps_configuration where name='SPRINGEDGESMS_SECRET'"
