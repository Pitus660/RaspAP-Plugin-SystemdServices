#!/bin/bash
set -euo pipefail
export PATH=/usr/sbin:/usr/bin:/sbin:/bin LC_ALL=C SYSTEMD_COLORS=0

unit_pattern='^([a-zA-Z0-9_.:@-]|\\x[0-9a-fA-F]{2})+\.service$'
if [[ $EUID -ne 0 || $# -ne 0 ]] || ! IFS= read -r -t 2 -n 256 unit || [[ ${#unit} -gt 255 || ! $unit =~ $unit_pattern ]]; then
    echo 'Enter an exact systemd service unit name.' >&2
    exit 1
fi

exec /usr/bin/journalctl --system --no-pager --quiet --output=json --output-fields=MESSAGE,PRIORITY --lines=500 --unit="$unit"
