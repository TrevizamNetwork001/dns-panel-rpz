#!/bin/sh
set -eu

fail() { printf 'zabbix-install:%s\n' "$1"; exit 1; }

[ "$(id -u)" -eq 0 ] || fail permission
exec 9>/run/lock/dns-recursivo-zabbix.lock
flock -n 9 || fail busy
. /etc/os-release
[ "$ID:$VERSION_ID" = debian:13 ] || fail platform
systemctl is-active --quiet unbound.service && unbound-control status >/dev/null 2>&1 || fail unbound

config=/etc/zabbix/zabbix_agent2.conf
collector=/usr/local/bin/dns-recursivo-unbound-stats
sudoers=/etc/sudoers.d/dns-recursivo-zabbix
if command -v zabbix_agent2 >/dev/null 2>&1 || [ -e "$config" ] || [ -e "$collector" ] || [ -e "$sudoers" ]; then
    fail existing
fi

export DEBIAN_FRONTEND=noninteractive
apt-get -q -o Acquire::Retries=0 -o Acquire::http::Timeout=8 update || fail packages
apt-get -qy -o DPkg::Lock::Timeout=0 -o Acquire::Retries=0 -o Acquire::http::Timeout=8 install --no-install-recommends zabbix-agent2 sudo || fail packages

backup=$(mktemp -d)
complete=0
cleanup() {
    if [ "$complete" -eq 0 ]; then
        systemctl disable --now zabbix-agent2.service >/dev/null 2>&1 || true
        if [ -f "$backup/original.conf" ]; then
            cp -p "$backup/original.conf" "$config"
        fi
        rm -f "$collector" "$sudoers"
    fi
    rm -rf "$backup"
}
trap cleanup EXIT
trap 'exit 1' HUP INT TERM
cp -p "$config" "$backup/original.conf" || fail config

cat > "$backup/collector" <<'UNBOUND_STATS'
__UNBOUND_STATS__
UNBOUND_STATS
install -m 0750 -o root -g zabbix "$backup/collector" "$collector" || fail config
printf '%s\n' 'zabbix ALL=(root) NOPASSWD: /usr/sbin/unbound-control stats_noreset' > "$backup/sudoers"
visudo -cf "$backup/sudoers" >/dev/null || fail config
install -m 0440 -o root -g root "$backup/sudoers" "$sudoers" || fail config

sed -E '/^[[:space:]]*(Server|ServerActive|Hostname)[[:space:]]*=/d' "$config" > "$backup/agent.conf"
printf '\nServerActive=%s\nHostname=%s\nUserParameter=unbound.stats,%s\n' "$1" "$2" "$collector" >> "$backup/agent.conf"
install -m 0644 -o root -g root "$backup/agent.conf" "$config" || fail config
zabbix_agent2 -T -c "$config" >/dev/null || fail config
result=$(runuser -u zabbix -- zabbix_agent2 -t unbound.stats -c "$config" 2>/dev/null) || fail collector
printf '%s\n' "$result" | grep -q '"_collector_ok":1' || fail collector
systemctl enable zabbix-agent2.service || fail service
systemctl restart zabbix-agent2.service || fail service
systemctl is-active --quiet zabbix-agent2.service || fail service
complete=1
printf 'zabbix-install:ok\n'
