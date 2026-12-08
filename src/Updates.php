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
        clearstatcache(true);
        $path = is_readable(self::INSTALLED) ? self::INSTALLED : __DIR__ . '/../manifest.json';
        $installed = self::version((string) file_get_contents($path));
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
        [$code, $lines] = Systemd::runCommand(23, ['/usr/bin/sudo', '-n', self::HELPER]);
        if ($code !== 0) {
            return ['danger', 'The update did not complete. Check the installed version.', substr(implode("\n", $lines), 0, 1500)];
        }
        return ['success', implode(' ', $lines)];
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
