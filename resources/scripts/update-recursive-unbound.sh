#!/bin/sh
set -eu

fail() { printf 'unbound-update:%s\n' "$1"; exit 1; }
checksum() { sha256sum < "$1" | cut -d' ' -f1; }
replace() {
    candidate=$(mktemp "$2.XXXXXX") || return 1
    if ! cp -p "$1" "$candidate" || ! mv -fT "$candidate" "$2"; then
        rm -f "$candidate"
        return 1
    fi
}

[ "$(id -u)" -eq 0 ] || fail permission
exec 9>/run/lock/dns-recursivo-unbound.lock
flock -n 9 || fail busy
config=/etc/unbound/unbound.conf.d/55-dns-recursivo.conf
dropin=/etc/systemd/system/unbound.service.d/55-dns-recursivo-memory.conf
[ -f "$config" ] && [ ! -L "$config" ] && [ ! -L "$dropin" ] || fail stale
[ "$(checksum "$config")" = "$1" ] || fail stale
current_dropin=absent
if [ -f "$dropin" ]; then current_dropin=$(checksum "$dropin"); fi
[ "$current_dropin" = "$2" ] || fail stale
systemctl is-active --quiet unbound.service || fail stale

memory=$3
if [ "$memory" -gt 0 ]; then
    ram=$(awk '/^MemTotal:/ {print int($2/1024)}' /proc/meminfo)
    [ "$memory" -le "$((ram * 3 / 4))" ] || fail stale
fi
backup=$(mktemp -d /run/dns-recursivo-update.XXXXXX)
changed_config=0
changed_memory=0
restarted=0
complete=0
cleanup() {
    status=$?
    trap - EXIT HUP INT TERM
    if [ "$complete" -eq 0 ] && { [ "$changed_config" -eq 1 ] || [ "$changed_memory" -eq 1 ]; }; then
        restored=1
        if [ "$changed_config" -eq 1 ]; then replace "$backup/config" "$config" || restored=0; fi
        if [ "$changed_memory" -eq 1 ]; then
            if [ "$current_dropin" = absent ]; then rm -f "$dropin" || restored=0
            else replace "$backup/dropin" "$dropin" || restored=0
            fi
            systemctl daemon-reload || restored=0
        fi
        if [ "$restored" -eq 1 ] && [ "$restarted" -eq 1 ]; then
            systemctl restart unbound.service && systemctl is-active --quiet unbound.service || restored=0
        fi
        if [ "$restored" -eq 0 ]; then fail restore; fi
        printf 'unbound-update:rolled-back\n'
    fi
    rm -rf "$backup"
    exit "$status"
}
trap cleanup EXIT
trap 'exit 1' HUP INT TERM

if [ -n "$4" ]; then
    cp -p "$config" "$backup/config"
    cp -p "$config" "$backup/new-config"
    printf '%s' "$4" > "$backup/new-config"
    changed_config=1
    replace "$backup/new-config" "$config"
fi
unbound-checkconf /etc/unbound/unbound.conf
if [ "$memory" -gt 0 ]; then
    mkdir -p "$(dirname "$dropin")"
    if [ "$current_dropin" != absent ]; then cp -p "$dropin" "$backup/dropin"; fi
    {
        if [ -f "$backup/dropin" ]; then
            awk -v limit="$memory" '/^MemoryMax=/ {$0="MemoryMax=" limit "M"; found=1} {print} END {if (!found) exit 1}' "$backup/dropin"
        else
            printf '[Service]\nMemoryMax=%sM\n' "$memory"
        fi
    } > "$backup/new-dropin"
    chmod 0644 "$backup/new-dropin"
    changed_memory=1
    replace "$backup/new-dropin" "$dropin"
    systemctl daemon-reload
    [ "$(systemctl show -p MemoryMax --value unbound.service)" = "$((memory * 1048576))" ]
fi

restarted=1
systemctl restart unbound.service
systemctl is-active --quiet unbound.service
for transport in +notcp +tcp; do
    answer=$(dig @127.0.0.1 . SOA "$transport" +dnssec +adflag +noall +comments +answer +time=3 +tries=2)
    printf '%s\n' "$answer" | awk '
        /^;; flags:/ && $0 ~ /[[:space:]]ad([[:space:];]|$)/ { authenticated=1 }
        $1 == "." && $4 == "SOA" { answer=1 }
        END { exit !(authenticated && answer) }
    '
done
complete=1
printf 'unbound-update:ok\n'
