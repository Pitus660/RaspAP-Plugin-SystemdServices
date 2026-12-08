#!/usr/bin/env bash
set -euo pipefail

usage() {
    echo 'Usage: sudo bash install.sh [--webroot /var/www/html] [--allowlist FILE]'
}

source_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)
allowlist_dir=/etc/raspap-systemd-services
allowlist_path=$allowlist_dir/units.allowlist
settings_dir=/var/lib/raspap-systemd-services
systemctl_path=/usr/bin/systemctl
update_helper=/usr/local/libexec/raspap-systemd-services-update
access_helper=/usr/local/libexec/raspap-systemd-services-access
journal_helper=/usr/local/libexec/raspap-systemd-services-journal
webroot=/var/www/html
allowlist=''
export LC_ALL=C

while [[ $# -gt 0 ]]; do
    case "$1" in
        --webroot|--allowlist)
            if [[ $# -lt 2 || -z $2 || $2 == --* ]]; then
                usage >&2
                exit 2
            fi
            if [[ $1 == --webroot ]]; then webroot=$2; else allowlist=$2; fi
            shift 2
            ;;
        -h|--help) usage; exit 0 ;;
        *) usage >&2; exit 2 ;;
    esac
done

if [[ $EUID -ne 0 ]]; then
    echo 'Run this installer with sudo on the RaspAP host.' >&2
    exit 1
fi
if [[ ! -f $webroot/src/RaspAP/Plugins/PluginInterface.php || ! -f $webroot/includes/CSRF.php ]]; then
    printf 'A compatible RaspAP installation was not found in %s.\n' "$webroot" >&2
    exit 1
fi
if [[ ! -x $systemctl_path || ! -x /usr/bin/journalctl || ! -x /usr/bin/timeout || ! -x /usr/bin/curl || ! -x /usr/bin/git ]] ||
    ! command -v flock >/dev/null || ! command -v visudo >/dev/null || ! id www-data >/dev/null 2>&1; then
    echo 'Native systemd, curl, Git, flock, GNU timeout, visudo and the www-data account are required.' >&2
    exit 1
fi
plugin_dir=$webroot/plugins/SystemdServices
if [[ $source_dir -ef $plugin_dir || -L $plugin_dir ]]; then
    echo 'Clone the source outside the RaspAP web root and run the installer from that clone.' >&2
    exit 1
fi
if [[ -L $settings_dir ]]; then
    echo 'The plugin settings directory must not be a symbolic link.' >&2
    exit 1
fi
if [[ -z $allowlist ]]; then
    allowlist=$source_dir/config/units.example
    if [[ -f $allowlist_path ]]; then allowlist=$allowlist_path; fi
fi

install -d -o root -g www-data -m 2770 "$settings_dir"
install -D -o root -g root -m 0755 "$source_dir/libexec/update.sh" "$update_helper"
install -D -o root -g root -m 0755 "$source_dir/libexec/service-access.sh" "$access_helper"
install -D -o root -g root -m 0755 "$source_dir/libexec/system-journal.sh" "$journal_helper"
"$access_helper" --install-allowlist "$allowlist"
"$update_helper" --install-local "$source_dir"
install -D -o root -g root -m 0644 "$source_dir/libexec/loader.php" "$plugin_dir/SystemdServices.php"
ln -sfn -- /usr/local/share/raspap-systemd-services/current/manifest.json "$plugin_dir/manifest.json"

echo 'Open Systemd Services from the RaspAP sidebar.'
