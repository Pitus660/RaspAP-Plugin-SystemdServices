# Systemd Services for RaspAP

View and manage systemd service units from the RaspAP sidebar.

- **Managed** shows selected services with their available actions and **Logs** in the same row. The log viewer shows local time, severity and message, supports filtering the latest 1–500 entries and can refresh every three seconds.
- **System** shows all installed and loaded services, including stopped and failed units. Search by unit name or description.
- **About** shows the GitHub repository, the installed version, and the version on the repository’s `main` branch. Use **Update plugin** when a newer version is available.
- **Settings** changes the **Managed** tab name and selects which host-approved services can be controlled. Changes take effect after you review the selection and acknowledge the warning.

| Control | Effect |
| --- | --- |
| Start, stop or restart | Change the service's current runtime state. |
| Enable at boot | Configure the service to start automatically where its systemd unit supports enablement. |
| Disable at boot | Remove persistent enablement. A running service keeps running, and dependencies or triggers can still start it. |

## Install

Use a native [RaspAP](https://raspap.com/) installation on Raspberry Pi OS or Debian with systemd, Git, curl, PHP 8.1+ with `exec` available, and RaspAP running as `www-data`. Use an authenticated RaspAP session to view services. Service controls, journal access and updates require a RaspAP administrator session with monitor mode disabled. Clone the source outside the RaspAP web root.

```bash
git clone https://github.com/Pitus660/RaspAP-Plugin-SystemdServices.git SystemdServices
cd SystemdServices
sudo bash install.sh
```

Refresh RaspAP and open **Systemd Services**. The first install starts in read-only mode. If RaspAP is installed somewhere other than `/var/www/html`, pass `--webroot /path/to/raspap`.

### Enable management for selected services

1. Find the exact unit names on the host with `systemctl list-unit-files --type=service`.
2. Copy `config/units.example` to a file outside the RaspAP web root. Add one unit name per line, such as `example.service` or `example-worker@main.service`, replacing these examples with units on your host.
3. Apply the list with `sudo bash install.sh --allowlist /path/to/units.txt`. Refresh the dashboard to see the actions beside approved units. Use **Settings** to narrow the selection or re-enable a previously deselected unit.

The installer stores the host-approved list at `/etc/raspap-systemd-services/units.allowlist` and writes exact `systemctl` and `journalctl` permissions to `/etc/sudoers.d/091_raspap_systemd_services`. Use canonical names for trusted system services. Changes to a unit can affect its dependencies, so review what a service controls before allowing it. Run the installer again with an updated list to add or remove host permissions. A run without `--allowlist` keeps the installed list. An empty list returns all units to read-only. The tab name and selected units are stored separately under `/var/lib/raspap-systemd-services`.

The **Startup** column reports the unit-file state from systemd. Static and masked units have limited or unavailable controls. Automatic activation through dependencies, timers or sockets can still occur after a unit is disabled.

### Update or remove

When upgrading from a version before 1.2, run `git pull` and `sudo bash install.sh` from the clone. This enables saving settings and lets the log viewer read severity. Subsequent plugin updates are available from **About** when the Pi can reach GitHub.

The updater stages only the plugin runtime files and switches the active version after the copy completes. The host allowlist and existing service state are retained. Run the installer again to refresh the root-owned helper and sudoers rules when a release requires it.

To remove the plugin, remove the dedicated sudoers file, the `/etc/raspap-systemd-services` allowlist directory, the installed `plugins/SystemdServices` directory, `/usr/local/libexec/raspap-systemd-services-update`, and the staged runtimes under `/usr/local/share/raspap-systemd-services`. Remove `/var/lib/raspap-systemd-services` to discard the saved settings.

## Development

The plugin follows the [RaspAP custom plugin documentation](https://docs.raspap.com/features-core/custom-plugins/). The folder, entry point, namespace and class are all named `SystemdServices`. The manifest describes the plugin. The host-specific permissions are configured through the installer. This is a standalone plugin installed manually.

```bash
php tests/smoke.php
bash -n install.sh
```

Licensed under [GPL-3.0-only](LICENSE).
