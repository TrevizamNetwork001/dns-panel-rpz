#!/bin/sh
set -u

raw=$(/usr/bin/sudo -n /usr/sbin/unbound-control stats_noreset 2>/dev/null) || {
    printf '%s\n' '{"_collector_ok":0}'
    exit 0
}

printf '%s\n' "$raw" | awk -F= '
BEGIN { printf "{\"_collector_ok\":1" }
$1 ~ /^[a-zA-Z0-9._-]+$/ && $2 ~ /^-?[0-9]+([.][0-9]+)?([eE][+-]?[0-9]+)?$/ && NF == 2 {
    printf ",\"%s\":%s", $1, $2
}
END { print "}" }
'
