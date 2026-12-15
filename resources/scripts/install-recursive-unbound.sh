#!/bin/sh
set -eu

fail() {
    printf 'unbound-install:%s\n' "$1"
    exit 1
}

[ "$(id -u)" -eq 0 ] || fail permission
exec 9>/run/lock/dns-recursivo-unbound.lock
flock -n 9 || fail busy

os_id=$(sed -n 's/^ID=//p' /etc/os-release | tr -d '"')
os_version=$(sed -n 's/^VERSION_ID=//p' /etc/os-release | tr -d '"')
[ "$os_id:$os_version" = debian:13 ] || fail platform

if command -v unbound >/dev/null 2>&1 || [ -x /usr/sbin/unbound ] ||
    [ -e /etc/unbound ] || [ "$(dpkg-query -W -f='${db:Status-Status}' unbound 2>/dev/null || true)" = installed ]; then
    fail existing
fi

systemctl show-environment >/dev/null 2>&1 || fail systemd
command -v ss >/dev/null 2>&1 || fail sockets
sockets=$(ss -H -lntu 'sport = :53') || fail sockets
[ -z "$sockets" ] || fail port
if [ -x /sbin/resolvconf ]; then
    case "$(readlink /sbin/resolvconf || true)" in
        *resolvectl) ;;
        *) fail resolvconf ;;
    esac
fi

cpu=$(getconf _NPROCESSORS_ONLN)
memory=$(awk '/^MemTotal:/ {print int($2/1024)}' /proc/meminfo)
[ "$1" -le "$cpu" ] || fail resources

memory_limit=${4:-0}
memory_required=$(( (($2 + $3) * 5 + 1) / 2 ))
dropin=/etc/systemd/system/unbound.service.d/55-dns-recursivo-memory.conf
if [ "$memory_limit" -gt 0 ]; then
    [ "$memory_limit" -ge 256 ] && [ "$memory_limit" -ge "$memory_required" ] &&
        [ "$memory_limit" -le "$(( memory * 3 / 4 ))" ] || fail resources
    [ ! -e "$dropin" ] && [ ! -L "$dropin" ] || fail existing
else
    [ "$memory_required" -le "$(( memory * 3 / 4 ))" ] || fail resources
fi

if [ "${5:-legacy}" = prefer_ipv6 ] || [ "${5:-legacy}" = auto ]; then
    __IPV6_PROBE__
    dns_ipv6_root_responds || fail ipv6
fi

if [ -n "${6:-}" ]; then
    active_ips=$(ip -o addr show scope global up | awk '$3 == "inet" || $3 == "inet6" { if ($0 !~ / (tentative|dadfailed|deprecated)( |$)/) { sub(/\/.*/, "", $4); print $4 } }')
    for address in $6; do
        printf '%s\n' "$active_ips" | grep -Fxq -- "$address" || fail listen
    done
fi

printf 'unbound-progress:10\n'
export DEBIAN_FRONTEND=noninteractive
apt-get -q -o DPkg::Lock::Timeout=0 -o Acquire::Retries=0 -o Acquire::http::Timeout=8 -o Acquire::https::Timeout=8 update || fail packages
apt-get -qy -o DPkg::Lock::Timeout=0 -o Acquire::Retries=0 -o Acquire::http::Timeout=8 -o Acquire::https::Timeout=8 install --no-install-recommends unbound unbound-anchor dnsutils dns-root-data curl ca-certificates || fail packages
printf 'unbound-progress:35\n'
/usr/libexec/unbound-helper root_trust_anchor_update || fail trust
unbound-control-setup -d /etc/unbound || fail control
for key in unbound_server.key unbound_server.pem unbound_control.key unbound_control.pem; do
    [ -s "/etc/unbound/$key" ] || fail control
done

target=/etc/unbound/unbound.conf.d/55-dns-recursivo.conf
[ ! -e "$target" ] || fail existing
candidate=$(mktemp "$target.XXXXXX")
applied=0
limit_applied=0
limit_candidate=
hints_target=/etc/unbound/root.hints
hints_candidate=
hints_applied=0
anchor_candidate=
complete=0
cleanup() {
    rm -f "$candidate"
    if [ -n "$limit_candidate" ]; then
        rm -f "$limit_candidate"
    fi
    if [ -n "$hints_candidate" ]; then
        rm -f "$hints_candidate"
    fi
    if [ -n "$anchor_candidate" ]; then
        rm -f "$anchor_candidate"
    fi
    if [ "$hints_applied" -eq 1 ] && [ "$complete" -eq 0 ]; then
        rm -f "$hints_target"
    fi
    if [ "$applied" -eq 1 ] && [ "$complete" -eq 0 ]; then
        rm -f "$target"
        if [ "$limit_applied" -eq 1 ]; then
            rm -f "$dropin"
            systemctl daemon-reload || printf 'unbound-install:restore\n'
        fi
        systemctl restart unbound || printf 'unbound-install:restore\n'
    fi
}
trap cleanup EXIT
trap 'exit 1' HUP INT TERM
__ROOT_HINTS_FETCH__
hints_candidate=$(mktemp "$hints_target.XXXXXX") || fail hints
fetch_root_hints "$hints_candidate" || fail hints
chmod 0644 "$hints_candidate" || fail hints
ln "$hints_candidate" "$hints_target" || fail hints
hints_applied=1

anchor=/var/lib/unbound/root.key
anchor_candidate=$(mktemp "$anchor.XXXXXX") || fail trust
cp "$anchor" "$anchor_candidate" || fail trust
chown unbound:unbound "$anchor_candidate" || fail trust
anchor_status=0
runuser -u unbound -- timeout 8s unbound-anchor -a "$anchor_candidate" -v || anchor_status=$?
case "$anchor_status" in
    0|1)
        [ -s "$anchor_candidate" ] || fail trust
        mv -f "$anchor_candidate" "$anchor" || fail trust
        ;;
esac

printf 'unbound-progress:55\n'
cat > "$candidate" <<'UNBOUND_CONFIGURATION'
__UNBOUND_CONFIGURATION__
UNBOUND_CONFIGURATION
chmod 0644 "$candidate"
mv "$candidate" "$target"
applied=1

unbound-checkconf /etc/unbound/unbound.conf || fail config
[ -s /var/lib/unbound/root.key ] || fail trust
[ "$(unbound-checkconf -o auto-trust-anchor-file /etc/unbound/unbound.conf)" = /var/lib/unbound/root.key ] || fail trust
[ "$(unbound-checkconf -o control-interface /etc/unbound/unbound.conf)" = /run/unbound.ctl ] || fail config
[ "$(unbound-checkconf -o num-threads /etc/unbound/unbound.conf)" = "$1" ] || fail config
if [ "$memory_limit" -gt 0 ]; then
    mkdir -p "$(dirname "$dropin")" || fail memory
    limit_candidate=$(mktemp "$dropin.XXXXXX") || fail memory
    printf '[Service]\nMemoryMax=%sM\nLimitNOFILE=131072\n' "$memory_limit" > "$limit_candidate" || fail memory
    chmod 0644 "$limit_candidate" || fail memory
    ln "$limit_candidate" "$dropin" || fail memory
    limit_applied=1
    systemctl daemon-reload || fail memory
    [ "$(systemctl show -p MemoryMax --value unbound.service)" = "$(( memory_limit * 1024 * 1024 ))" ] || fail memory
    [ "$(systemctl show -p LimitNOFILE --value unbound.service)" = 131072 ] || fail config
fi
printf 'unbound-progress:70\n'
systemctl restart unbound || fail service
systemctl is-active --quiet unbound || fail service
printf 'unbound-progress:85\n'
dns_query_ok() {
    answer=$(dig -b "$1" "@$2" debian.org. A "$3" +ignore +noall +answer +time=3 +tries=1) || return 1
    printf '%s\n' "$answer" | awk '$4 == "A" { found=1 } END { exit !found }'
}

listeners="127.0.0.1 ${6:-}"
if [ "$(unbound-checkconf -o do-ip6 /etc/unbound/unbound.conf)" = yes ]; then
    listeners="$listeners ::1"
fi
for address in $listeners; do
    case "$address" in *:*) source=::1 ;; *) source=127.0.0.1 ;; esac
    dns_query_ok "$source" "$address" +notcp || fail query
    dns_query_ok "$source" "$address" +tcp || fail query
done

signed=$(dig @127.0.0.1 . SOA +dnssec +adflag +noall +comments +answer +time=3 +tries=2) || fail dnssec
printf '%s\n' "$signed" | awk '
    /^;; flags:/ && $0 ~ /[[:space:]]ad([[:space:];]|$)/ { authenticated=1 }
    $1 == "." && $4 == "SOA" { answer=1 }
    END { exit !(authenticated && answer) }
' || fail dnssec
printf 'unbound-progress:95\n'
systemctl enable unbound || fail service

complete=1
printf 'unbound-install:ok\n'
