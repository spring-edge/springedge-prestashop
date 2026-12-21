#!/bin/sh
# WhatsApp (0.2.0) run against a started shop (see up.sh) with the module installed (e2e.sh ends with a fresh install).
# $1 = version tag as used by up.sh (e.g. 9.0), $2 = host port. Starts the SpringEdge API stand-in (tests/wa-mock) on the shop's network.
set -e
V=$1; P=$2; N=se-ps-$(echo "$V" | tr -d .); TAG=$(echo "$V" | tr -d .)
HERE="$(cd "$(dirname "$0")" && pwd)"; cd "$HERE"
MOCKSRC="$(cd "$HERE/../wa-mock" && pwd)/server.mjs"
ADMIN=$(docker exec $N-shop sh -c 'ls /var/www/html | grep -E "^admin([a-z0-9]{10,})?$"')
PW="docker run --rm --network host -v $HERE:/w -w /w -v $HERE/../../dist:/zip mcr.microsoft.com/playwright:v1.56.0-noble env TAG=$TAG BASE=http://localhost:$P ADMIN=$ADMIN"
SQL="docker exec $N-db mariadb -uroot -prootpw prestashop"
docker rm -f $N-wamock >/dev/null 2>&1 || true
docker run -d --name $N-wamock --network $N -p 127.0.0.1:18787:8787 -v "$MOCKSRC":/m/server.mjs:ro node:22-alpine node /m/server.mjs 8787 >/dev/null
for i in $(seq 1 50); do curl -s -o /dev/null http://127.0.0.1:18787/v1/__mock/stats && break; sleep 0.2; done
WA() { curl -s "http://127.0.0.1:18787/v1/__mock/$1" ${2:+-H content-type:application/json -d "$2"}; }
LOG() { $SQL -e "select id_springedgesms_log id, event, id_order, phone, status, left(message_id,24) msg, left(response,70) note from ps_springedgesms_log where id_springedgesms_log > ${1:-0} order by 1"; }
SMSN() { grep -c 'web\\/send' /tmp/$N-standin/springedge-ps.log || true; }
WALAST() { WA stats | python3 -c "import sys,json; d=json.load(sys.stdin); l=d['last'] or {}; t=l.get('template') or {}; print('sends', d['sends'], '| last:', l.get('to'), t.get('name'), json.dumps(t.get('components')))"; }

echo "== 1. WhatsApp settings, channels and test WhatsApp in the back office"
$PW env STANDIN=http://$N-standin/api WAMOCK=http://$N-wamock:8787/v1 node wa.js
$SQL -e "select name, value from ps_configuration where name like 'SPRINGEDGESMS_WA%'"
WALAST
S0=$(SMSN); M0=$($SQL -N -e "select coalesce(max(id_springedgesms_log),0) from ps_springedgesms_log")

echo "== 2. customer registers and orders: welcome (WhatsApp, SMS if refused), order placed (both), admin alert (SMS)"
$PW node front.js | grep -E "registered|after order|CONFIRMED"
ORDER=$($SQL -N -e "select max(id_order) from ps_orders")
LOG $M0; WALAST; echo "SMS sends since step 1: $(( $(SMSN) - S0 ))"
M1=$($SQL -N -e "select max(id_springedgesms_log) from ps_springedgesms_log")

echo "== 3. back office: order $ORDER to Shipped (WhatsApp only), log, Refresh status"
$PW env ORDER=$ORDER STATUS=Shipped node bo.js | grep -E "panel present|panel rows|flash|refresh|log rows"
LOG $M1; WALAST

echo "== 4. WhatsApp refuses (131026, not on WhatsApp): welcome falls back to SMS; WhatsApp unclear (500): nothing else sent"
S1=$(SMSN); M2=$($SQL -N -e "select max(id_springedgesms_log) from ps_springedgesms_log")
WA fail-next '{"status":400,"body":{"error":{"message":"Message undeliverable","type":"OAuthException","code":131026}}}' >/dev/null
$PW node front.js | grep -E "registered|CONFIRMED"
LOG $M2; echo "SMS sends in step 4: $(( $(SMSN) - S1 )) (welcome fallback + new-order SMS part + admin alert)"
S2=$(SMSN); M3=$($SQL -N -e "select max(id_springedgesms_log) from ps_springedgesms_log")
WA fail-next '{"status":500,"body":{"error":{"message":"Internal error","code":1}}}' >/dev/null
$PW node front.js | grep -E "registered|CONFIRMED"
LOG $M3; echo "SMS sends in the 500 case: $(( $(SMSN) - S2 )) (no fallback for an unclear answer; new-order SMS part + admin alert still go)"

echo "== 5. WhatsApp unreachable: the order still goes through"
BEFORE=$($SQL -N -e "select count(*) from ps_orders"); M4=$($SQL -N -e "select max(id_springedgesms_log) from ps_springedgesms_log")
$SQL -e "update ps_configuration set value='http://127.0.0.1:1/v1' where name='SPRINGEDGESMS_WA_BASE_URL'"
$PW node front.js | grep -E "registered|CONFIRMED"
echo "orders before/after: $BEFORE / $($SQL -N -e 'select count(*) from ps_orders')"
LOG $M4
$SQL -e "update ps_configuration set value='http://$N-wamock:8787/v1' where name='SPRINGEDGESMS_WA_BASE_URL'"
docker rm -f $N-wamock >/dev/null
