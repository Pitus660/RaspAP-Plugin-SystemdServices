<?php

declare(strict_types=1);

namespace RaspAP\Plugins\SystemdServices;

final class Updates
{
    public const REPOSITORY = 'https://github.com/Pitus660/RaspAP-Plugin-SystemdServices';
    private const MANIFEST_URL = 'https://raw.githubusercontent.com/Pitus660/RaspAP-Plugin-SystemdServices/main/manifest.json';
    private const HELPER = '/usr/local/libexec/raspap-systemd-services-update';
    private const INSTALLED = '/usr/local/share/raspap-systemd-services/current/manifest.json';

    public static function info(): array
    {
        $installed = self::installedVersion();
        [$code, $lines] = Systemd::runCommand(5, [
            '/usr/bin/curl', '--disable', '--proto', '=https', '--fail', '--silent', '--show-error',
            '--max-time', '4', '--max-filesize', '32768', self::MANIFEST_URL,
        ]);
        $latest = $code === 0 ? self::version(implode("\n", $lines)) : null;
        return [
            'installed' => $installed,
            'latest' => $latest,
            'available' => $installed !== null && $latest !== null && version_compare($latest, $installed, '>'),
            'configured' => is_executable(self::HELPER),
        ];
    }

    public static function install(): array
    {
        $before = self::installedVersion();
        [$code, $lines] = Systemd::runCommand(23, ['/usr/bin/sudo', '-n', self::HELPER]);
        return self::result($before, self::installedVersion(), $code, $lines);
    }

    public static function result(?string $before, ?string $after, int $code, array $lines): array
    {
        if ($before !== null && $after !== null && version_compare($after, $before, '>')) {
            return ['success', "Systemd Services $after installed."];
        }
        if ($code !== 0) {
            return ['danger', 'The update did not complete. Check the installed version.', substr(implode("\n", $lines), 0, 1500)];
        }
        if ($before !== null && $after === $before && str_starts_with($lines[0] ?? '', 'No newer version is available.')) {
            return ['info', "No newer version was installed. Version $after is active."];
        }
        return ['warning', 'The updater finished, but a newer installed version could not be verified.', substr(implode("\n", $lines), 0, 1500)];
    }

    private static function installedVersion(): ?string
    {
        clearstatcache(true);
        $path = is_readable(self::INSTALLED) ? self::INSTALLED : __DIR__ . '/../manifest.json';
        return self::version((string) @file_get_contents($path));
    }

    private static function version(string $json): ?string
    {
        $version = json_decode($json, true)['version'] ?? null;
        if (!is_string($version) || !preg_match('/\Av?(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\z/', $version)) {
            return null;
        }
        return ltrim($version, 'v');
    }
}
