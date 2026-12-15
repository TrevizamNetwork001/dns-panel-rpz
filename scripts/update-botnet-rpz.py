#!/usr/bin/env python3
"""Atualiza uma zona RPZ com os endereços C2 do botnet.cl."""

import argparse
import fcntl
import ipaddress
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import time
from urllib.request import Request, urlopen

FEED = "https://botnet.cl/api/v2/c2"
ZONE = "botnet-c2.rpz"
MAX_BYTES = 8 * 1024 * 1024


def load_feed():
    request = Request(FEED, headers={"User-Agent": "botnet-cl-rpz/1.0"})
    with urlopen(request, timeout=20) as response:
        payload = response.read(MAX_BYTES + 1)
    if len(payload) > MAX_BYTES:
        raise ValueError("JSON excede o limite de tamanho")
    feed = json.loads(payload)
    if not isinstance(feed, dict) or feed.get("schema_version") != 2:
        raise ValueError("versão inesperada do JSON")
    entries = feed.get("entries")
    if not isinstance(entries, list) or not entries or feed.get("count") != len(entries):
        raise ValueError("lista de C2 vazia ou incompleta")

    addresses = set()
    for entry in entries:
        ip = entry.get("ip") if isinstance(entry, dict) else None
        if not isinstance(ip, str) or "%" in ip:
            raise ValueError("entrada de C2 sem endereço válido")
        addresses.add(ipaddress.ip_address(ip))
    return sorted(addresses, key=lambda ip: (ip.version, int(ip)))


def rule(ip):
    if ip.version == 4:
        labels = reversed(str(ip).split("."))
    else:
        labels = reversed(ip.compressed.replace("::", ":zz:").strip(":").split(":"))
    return f"{ip.max_prefixlen}.{'.'.join(labels)}.rpz-ip IN CNAME .\n"


def update(output, checkzone):
    with output.with_suffix(output.suffix + ".lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        addresses = load_feed()
        previous = output.read_text(encoding="ascii") if output.exists() else ""
        old_serial = re.search(r"^@ IN SOA \S+ \S+ \( (\d+) ", previous, re.MULTILINE)
        if previous and old_serial is None:
            raise ValueError("arquivo existente não foi gerado pelo atualizador")

        previous_rules = {line for line in previous.splitlines(keepends=True)
                          if line.endswith(".rpz-ip IN CNAME .\n")}
        rules = [rule(ip) for ip in addresses]
        current_rules = set(rules)
        serial = int(old_serial[1]) if old_serial else 0
        if previous_rules == current_rules:
            print(f"Zona sem alterações ({len(addresses)} IPs).")
            return

        now = int(time.time())
        recent = now - 31 * 86400
        changes = [line for line in previous.splitlines(keepends=True)
                   if (event := re.fullmatch(r"; change (\d+) \d+ \d+\n", line))
                   and int(event[1]) >= recent]
        if previous:
            changes.append(f"; change {now} {len(current_rules - previous_rules)} "
                           f"{len(previous_rules - current_rules)}\n")

        next_serial = max(serial + 1, now) % (2**32)
        zone = (
            f"$ORIGIN {ZONE}.\n"
            "$TTL 60\n"
            f"@ IN SOA localhost. hostmaster.invalid. ( {next_serial} 300 60 86400 60 )\n"
            "@ IN NS localhost.\n"
            + "".join(changes)
            + "".join(rules)
        )
        with tempfile.NamedTemporaryFile(
            mode="w", encoding="ascii", dir=output.parent, delete=False
        ) as candidate:
            path = Path(candidate.name)
            try:
                candidate.write(zone)
                candidate.flush()
                if checkzone:
                    subprocess.run([checkzone, ZONE, str(path)], check=True, timeout=30)
                path.chmod(0o644)
                os.replace(path, output)
            finally:
                path.unlink(missing_ok=True)
        print(f"Zona atualizada com {len(addresses)} IPs. Serial {next_serial}.")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", type=Path, required=True)
    parser.add_argument("--checkzone", help="Executável named-checkzone para validar antes de publicar")
    args = parser.parse_args()
    try:
        update(args.output, args.checkzone)
    except (ValueError, OSError, subprocess.SubprocessError) as error:
        print(f"Falha ao atualizar a RPZ: {error}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
