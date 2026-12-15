root_hints_are_valid() {
    awk '
        /^[[:space:]]*;/ || NF < 3 { next }
        {
            owner = tolower($1)
            type = toupper($(NF - 1))
            data = tolower($NF)
            if (owner == "." && type == "NS" && data ~ /^[a-m][.]root-servers[.]net[.]$/) names[data] = 1
            if (owner ~ /^[a-m][.]root-servers[.]net[.]$/) {
                if (type == "A") ipv4[owner] = 1
                if (type == "AAAA") ipv6[owner] = 1
            }
        }
        END {
            for (name in names) if (ipv4[name] && ipv6[name]) count++
            exit count != 13
        }' "$1"
}

fetch_root_hints() {
    if curl --fail --silent --show-error --proto '=https' --connect-timeout 4         --max-time 10 --max-filesize 65536 --output "$1"         'https://www.internic.net/domain/named.root' && root_hints_are_valid "$1"; then
        return 0
    fi

    cp /usr/share/dns/root.hints "$1" && root_hints_are_valid "$1"
}
