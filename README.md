# Systemd Services for RaspAP

View and manage systemd service units from the RaspAP sidebar.

- **Managed** shows selected services with their available actions and **Logs** in the same row. The log viewer shows local time, severity and message, supports filtering the latest 1–500 entries and can refresh every three seconds.
- **System** shows all installed and loaded services, including stopped and failed units. Use **Logs** to open the journal viewer for any of those services without adding it to **Managed**.
- **Settings** adds installed services by name and selects which services appear under **Managed**. Changes take effect after you review the selection and acknowledge the warning.
- **About** shows the GitHub repository, the installed version, and the version on the repository’s `main` branch. **Update plugin** installs a newer version on the Pi and reloads the page after the new version is active.

In **Managed** and **System**, use the **Status** filter alongside the text search. Select a column heading to sort the whole filtered list before pagination. In **Managed**, **Actions** sorts by the number of available controls.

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

1. In **Settings**, enter an installed service name, such as `example.service`, and select **Review changes**. The `.service` suffix is optional.
2. Check the service name and warning. Acknowledge it and select **Confirm and save**.
3. Open **Managed** to use the service controls. To hide them, deselect the service in **Settings** and save again.

The host helper accepts existing system services with root-owned unit files and drop-ins in standard system unit directories. It stores approved units at `/etc/raspap-systemd-services/units.allowlist` and writes exact `systemctl` and `journalctl` permissions to `/etc/sudoers.d/091_raspap_systemd_services`. The selection shown under **Managed** is stored separately under `/var/lib/raspap-systemd-services`. Adding or deselecting a service does not change its running or startup state.

For host-side configuration, copy `config/units.example` and enter one exact unit name per line. Run `sudo bash install.sh --allowlist /path/to/units.txt` to replace the host allowlist. A run without `--allowlist` keeps the installed list.

The **Startup** column reports the unit-file state from systemd. Static and masked units have limited or unavailable controls. Automatic activation through dependencies, timers or sockets can still occur after a unit is disabled.

### Update or remove

When upgrading an installation from before 1.5, run `git pull` and `sudo bash install.sh` from the plugin clone once to install the read-only System journal helper. The installer preserves the current allowlist. **About → Update plugin** updates the plugin interface and application files when the Pi can reach GitHub.

The host updater stages the plugin files and switches the active version after the copy completes. The UI checks the active manifest before reporting success. Plugin settings, the host allowlist and systemd service state are retained. If the updater was never installed on the host, run the installer once to enable it. Installations from before 1.3 also need that release’s host helper to add new services from Settings.

To remove the plugin, remove the dedicated sudoers file, the `/etc/raspap-systemd-services` allowlist directory, the installed `plugins/SystemdServices` directory, the `raspap-systemd-services-update`, `raspap-systemd-services-access` and `raspap-systemd-services-journal` helpers under `/usr/local/libexec`, and the staged runtimes under `/usr/local/share/raspap-systemd-services`. Remove `/var/lib/raspap-systemd-services` to discard the saved settings.

## Development

The plugin follows the [RaspAP custom plugin documentation](https://docs.raspap.com/features-core/custom-plugins/). The folder, entry point, namespace and class are all named `SystemdServices`. The manifest describes the plugin. The host-specific permissions are configured through the installer. This is a standalone plugin installed manually.

```bash
php tests/smoke.php
bash -n install.sh
```

Licensed under [GPL-3.0-only](LICENSE).
