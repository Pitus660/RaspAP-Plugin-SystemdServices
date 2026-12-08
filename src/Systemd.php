<?php

declare(strict_types=1);

namespace RaspAP\Plugins\SystemdServices;

use Closure;
use RuntimeException;

final class Systemd
{
    public const MAX_LOG_ENTRIES = 500;
    public const OPERATIONS = [
        'start' => 'Start',
        'stop' => 'Stop',
        'restart' => 'Restart',
        'enable' => 'Enable at boot',
        'disable' => 'Disable at boot',
    ];

    private const ALLOWLIST = '/etc/raspap-systemd-services/units.allowlist';
    private const UNIT_NAME = '/\A[a-zA-Z0-9][a-zA-Z0-9_.-]*(?:@[a-zA-Z0-9_][a-zA-Z0-9_.-]*)?\.service\z/';
    private const SYSTEMCTL = '/usr/bin/systemctl';
    private const SERVICE_ACCESS = '/usr/local/libexec/raspap-systemd-services-access';
    private const SYSTEM_JOURNAL = '/usr/local/libexec/raspap-systemd-services-journal';
    private const JOURNAL_UNIT_NAME = '~\A(?:[a-zA-Z0-9_.:@-]|\\\\x[0-9a-fA-F]{2})+\.service\z~';
    private Closure $run;

    public function __construct(?Closure $run = null)
    {
        $this->run = $run ?? self::runCommand(...);
    }

    public static function runCommand(int $timeout, array $arguments, ?string $input = null): array
    {
        if (!is_callable('exec')) {
            return [126, ['The PHP exec function is disabled.']];
        }
        $command = array_merge(['/usr/bin/timeout', '--kill-after=1s', "{$timeout}s"], $arguments);
        $prefix = $input === null ? '' : '/usr/bin/printf %s ' . escapeshellarg($input) . ' | ';
        exec($prefix . 'LC_ALL=C SYSTEMD_COLORS=0 ' . implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1', $output, $code);
        return [$code, $output];
    }

    public function inventory(): array
    {
        $command = [self::SYSTEMCTL, '--system', '--no-pager', '--no-legend', '--full', '--type=service'];
        $files = $this->list(array_merge($command, ['list-unit-files']));
        $loaded = $this->list(array_merge($command, ['--plain', '--all', 'list-units']));
        $units = [];
        foreach ($files as $line) {
            $fields = preg_split('/\s+/', trim($line), 3);
            if (count($fields) >= 2 && str_ends_with($fields[0], '.service')) {
                $units[$fields[0]] = ['boot' => $fields[1], 'active' => 'not loaded', 'sub' => '', 'description' => ''];
            }
        }
        foreach ($loaded as $line) {
            $fields = preg_split('/\s+/', trim($line), 5);
            if (count($fields) < 4 || !str_ends_with($fields[0], '.service')) {
                continue;
            }
            [$name, $load, $active, $sub] = $fields;
            $units[$name] = [
                'boot' => $units[$name]['boot'] ?? '',
                'active' => $active,
                'sub' => $sub,
                'description' => $fields[4] ?? '',
                'load' => $load,
            ];
        }
        uksort($units, 'strnatcasecmp');
        return $units;
    }

    public function allowlist(): array
    {
        $units = [];
        $lines = is_readable(self::ALLOWLIST) ? file(self::ALLOWLIST, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        foreach ($lines ?: [] as $line) {
            $unit = trim($line);
            if (preg_match(self::UNIT_NAME, $unit)) {
                $units[$unit] = true;
            }
        }
        return $units;
    }

    public static function canAddServices(): bool
    {
        return is_executable(self::SERVICE_ACCESS);
    }

    public function findInstalled(string $input): string
    {
        $unit = trim($input);
        if (!str_ends_with($unit, '.service')) {
            $unit .= '.service';
        }
        if (strlen($unit) > 255 || !preg_match(self::UNIT_NAME, $unit)) {
            throw new RuntimeException('Enter an exact systemd service name, such as example.service.');
        }
        [$code, $lines] = ($this->run)(4, [
            self::SYSTEMCTL, '--system', '--no-pager', 'show', '--property=Id,LoadState,FragmentPath', '--', $unit,
        ]);
        $properties = [];
        foreach ($lines as $line) {
            $pair = explode('=', $line, 2);
            if (count($pair) === 2) {
                $properties[$pair[0]] = $pair[1];
            }
        }
        $canonical = $properties['Id'] ?? '';
        if (($properties['LoadState'] ?? '') === 'not-found') {
            throw new RuntimeException("Service not found: $unit.");
        }
        if ($code !== 0) {
            throw new RuntimeException("Could not look up $unit in systemd. " . substr(implode(' ', $lines), 0, 250));
        }
        if (($properties['LoadState'] ?? '') !== 'loaded' || ($properties['FragmentPath'] ?? '') === ''
            || !preg_match(self::UNIT_NAME, $canonical)) {
            throw new RuntimeException("$unit does not have a loaded system service file that can be added.");
        }
        return $canonical;
    }

    public function addService(string $unit): void
    {
        if (!preg_match(self::UNIT_NAME, $unit)) {
            throw new RuntimeException('Invalid service name.');
        }
        [$code, $output] = ($this->run)(10, ['/usr/bin/sudo', '-n', self::SERVICE_ACCESS], $unit . "\n");
        if ($code !== 0) {
            throw new RuntimeException('Could not add the service. ' . substr(implode(' ', $output), 0, 400));
        }
    }

    public function change(string $unit, string $operation, array $allowlist): array
    {
        if (!isset($allowlist[$unit], self::OPERATIONS[$operation]) || !preg_match(self::UNIT_NAME, $unit)) {
            return [126, ['This service or action is not allowed.']];
        }
        return ($this->run)(12, [
            '/usr/bin/sudo', '-n', self::SYSTEMCTL, '--system', '--no-ask-password', '--no-pager', $operation, '--', $unit,
        ]);
    }

    public function journal(string $unit, int $count, array $allowlist): array
    {
        if (!isset($allowlist[$unit]) || !preg_match(self::UNIT_NAME, $unit)
            || $count < 1 || $count > self::MAX_LOG_ENTRIES) {
            throw new RuntimeException('This service or log limit is not allowed.');
        }

        $command = [
            '/usr/bin/sudo', '-n', '/usr/bin/journalctl', '--no-pager', '--quiet', '--output=json',
            '--output-fields=MESSAGE,PRIORITY', '--lines=' . self::MAX_LOG_ENTRIES, '--unit', $unit,
        ];
        [$code, $lines] = ($this->run)(5, $command);
        if ($code !== 0 && str_starts_with($lines[0] ?? '', 'sudo:')) {
            // Version 1.1 grants access to MESSAGE only until the installer refreshes sudoers.
            $command[6] = '--output-fields=MESSAGE';
            [$code, $lines] = ($this->run)(5, $command);
        }
        if ($code !== 0) {
            throw new RuntimeException('Could not read the journal. ' . substr(implode(' ', $lines), 0, 300));
        }

        return self::journalEntries($lines, $count);
    }

    public function systemJournal(string $unit, int $count, array $hostAllowlist): array
    {
        if (strlen($unit) > 255 || !preg_match(self::JOURNAL_UNIT_NAME, $unit)
            || $count < 1 || $count > self::MAX_LOG_ENTRIES) {
            throw new RuntimeException('This service or log limit is not allowed.');
        }
        if (isset($hostAllowlist[$unit])) {
            return $this->journal($unit, $count, $hostAllowlist);
        }

        [$code, $lines] = ($this->run)(5, ['/usr/bin/sudo', '-n', self::SYSTEM_JOURNAL], $unit . "\n");
        if ($code !== 0) {
            if (str_starts_with($lines[0] ?? '', 'sudo:')) {
                throw new RuntimeException('System log access is unavailable. Run the plugin installer to enable it.');
            }
            throw new RuntimeException('Could not read the journal. ' . substr(implode(' ', $lines), 0, 300));
        }
        return self::journalEntries($lines, $count);
    }

    private static function journalEntries(array $lines, int $count): array
    {
        $entries = [];
        foreach (array_slice($lines, -$count) as $line) {
            $entry = json_decode($line, true, 512, JSON_INVALID_UTF8_SUBSTITUTE);
            if (!is_array($entry)) {
                continue;
            }
            $timestamp = (int) ($entry['__REALTIME_TIMESTAMP'] ?? 0);
            $priority = filter_var($entry['PRIORITY'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 7]]);
            $entries[] = [
                'timestamp' => $timestamp > 0 ? intdiv($timestamp, 1000) : null,
                'priority' => $priority === false ? null : $priority,
                'message' => is_string($entry['MESSAGE'] ?? null) ? $entry['MESSAGE'] : '[Non-text or oversized journal entry]',
            ];
        }
        return $entries;
    }

    public static function actionsFor(array $unit): array
    {
        $actions = [];
        $active = $unit['active'];
        $boot = $unit['boot'];
        $canStart = ($unit['load'] ?? 'loaded') === 'loaded' && !in_array($boot, ['masked', 'masked-runtime'], true);
        if ($canStart && in_array($active, ['inactive', 'failed', 'not loaded'], true)) {
            $actions[] = 'start';
        }
        if (in_array($active, ['active', 'activating', 'reloading', 'refreshing'], true)) {
            $actions[] = 'stop';
            if ($canStart && $active === 'active') {
                $actions[] = 'restart';
            }
        }
        if (in_array($boot, ['disabled', 'enabled-runtime', 'linked', 'linked-runtime', 'indirect'], true)) {
            $actions[] = 'enable';
        } elseif ($boot === 'enabled') {
            $actions[] = 'disable';
        }
        return $actions;
    }

    private function list(array $command): array
    {
        [$code, $lines] = ($this->run)(4, $command);
        if ($code !== 0) {
            $details = trim(implode(' ', $lines));
            throw new RuntimeException('Could not read the systemd service inventory.' . ($details === '' ? '' : ' ' . substr($details, 0, 300)));
        }
        return $lines;
    }
}
