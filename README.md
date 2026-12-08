# Systemd Services for RaspAP

View and manage systemd service units from the RaspAP sidebar. The dashboard lists installed and loaded services, including stopped and failed units. Search by unit name or description, or select **Managed only** to show units you can control.

| Control | Effect |
| --- | --- |
| Start, stop or restart | Change the service's current runtime state. |
| Enable at boot | Configure the service to start automatically where its systemd unit supports enablement. |
| Disable at boot | Remove persistent enablement. A running service keeps running, and dependencies or triggers can still start it. |

## Install

Use a native [RaspAP](https://raspap.com/) installation on Raspberry Pi OS or Debian with systemd, PHP 8.1+ with `exec` available, and RaspAP running as `www-data`. Use an authenticated RaspAP session to view services, and an administrator session with monitor mode disabled to change them.

```bash
git clone https://github.com/Pitus660/RaspAP-Plugin-SystemdServices.git SystemdServices
cd SystemdServices
sudo bash install.sh
```

Refresh RaspAP and open **Systemd Services**. The first install starts in read-only mode. If RaspAP is installed somewhere other than `/var/www/html`, pass `--webroot /path/to/raspap`.

### Enable management for selected services

1. Find the exact unit names on the host with `systemctl list-unit-files --type=service`.
2. Copy `config/units.example` to a file outside the RaspAP web root. Add one unit name per line, such as `example.service` or `example-worker@main.service`, replacing these examples with units on your host.
3. Apply the list with `sudo bash install.sh --allowlist /path/to/units.txt`. Refresh the dashboard and select **Manage** beside an allowed unit.

The installer stores the list at `/etc/raspap-systemd-services/units.allowlist` and writes exact `systemctl` permissions to `/etc/sudoers.d/091_raspap_systemd_services`. Use canonical names for trusted system services. Changes to a unit can affect its dependencies, so review what a service controls before allowing it. Run the installer again with an updated list to add or remove permissions. A run without `--allowlist` keeps the installed list. An empty list returns all units to read-only.

The **Startup** column reports the unit-file state from systemd. Static and masked units have limited or unavailable controls. Automatic activation through dependencies, timers or sockets can still occur after a unit is disabled.

### Update or remove

Pull updates in the original clone and run `sudo bash install.sh` again. To remove the plugin, remove the dedicated sudoers file, allowlist and installed `plugins/SystemdServices` directory. Removing the plugin does not change any service's current state or startup settings.

## Development

The plugin follows the [RaspAP custom plugin documentation](https://docs.raspap.com/features-core/custom-plugins/). The folder, entry point, namespace and class are all named `SystemdServices`. The manifest describes the plugin. The host-specific permissions are configured through the installer. This is a standalone plugin installed manually.

```bash
php tests/smoke.php
bash -n install.sh
```

Licensed under [GPL-3.0-only](LICENSE).
