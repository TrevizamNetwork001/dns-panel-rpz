# Probe DNS over UDP using tools available on a base Debian installation.
dns_ipv6_root_responds() {
    for root in 2001:503:ba3e::2:30 2801:1b8:10::b; do
        header=$(timeout 2s bash -c '
            exec 3<>"/dev/udp/$1/53" || exit 1
            printf "\144\123\000\000\000\001\000\000\000\000\000\000\000\000\002\000\001" >&3
            od -An -v -tu1 -N12 <&3
        ' dns-probe "$root" 2>/dev/null) || continue
        read -r id_high id_low flags status qd_high qd_low an_high an_low rest <<EOF
$header
EOF
        [ "$id_high" = 100 ] && [ "$id_low" = 83 ] &&
            [ "$(( flags & 132 ))" -eq 132 ] && [ "$(( status & 15 ))" -eq 0 ] &&
            [ "$(( an_high * 256 + an_low ))" -gt 0 ] && return 0
    done
    return 1
}
