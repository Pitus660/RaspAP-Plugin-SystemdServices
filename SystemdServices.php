<?php

declare(strict_types=1);

namespace RaspAP\Plugins\SystemdServices;

use RaspAP\Auth\HTTPAuth;
use RaspAP\Plugins\PluginInterface;
use RaspAP\Tokens\CSRF;
use RaspAP\UI\Sidebar;
use RuntimeException;

if (!interface_exists(PluginInterface::class)) {
    http_response_code(404);
    return;
}

require_once __DIR__ . '/src/Systemd.php';
require_once __DIR__ . '/src/Updates.php';

final class SystemdServices implements PluginInterface
{
    private const ROUTE = 'plugin__SystemdServices';
    private const PAGE_SIZE = 30;
    private const SETTINGS_REVIEW = 'systemd_services_settings_review';
    public const COLUMNS = ['service' => 'Service', 'status' => 'Status', 'startup' => 'Startup', 'actions' => 'Actions'];

    public function initialize(Sidebar $sidebar): void
    {
        $sidebar->addItem('Systemd Services', 'fas fa-sliders', self::ROUTE, 65);
    }

    public function handlePageAction(string $page): bool
    {
        if ($page !== '/' . self::ROUTE) {
            return false;
        }

        $auth = RASPI_AUTH_ENABLED ? new HTTPAuth() : null;
        $canView = $auth !== null && $auth->isLogged();
        $canControl = $canView && !RASPI_MONITOR_ENABLED
            && (!method_exists($auth, 'isNonPrivileged') || !$auth->isNonPrivileged());

        $route = self::ROUTE;
        $systemd = new Systemd();
        $message = null;
        $error = null;
        $units = [];
        $hostAllowlist = $canView ? $systemd->allowlist() : [];
        $settings = PluginSettings::load();
        $allowlist = PluginSettings::selected($settings, $hostAllowlist);
        $canSaveSettings = $canControl && PluginSettings::isWritable();
        $canAddServices = $canSaveSettings && Systemd::canAddServices();
        $newService = '';
        $review = null;
        $tab = $_GET['tab'] ?? 'managed';
        if (!in_array($tab, ['managed', 'system', 'settings', 'about'], true)) {
            $tab = 'managed';
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['journal'])) {
            $this->renderJournal($systemd, $tab === 'system' ? $hostAllowlist : $allowlist, $canControl, $tab);
            return true;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (!$canControl || !is_string($_POST['csrf_token'] ?? null) || !CSRF::verify()) {
                $message = ['danger', 'The action was not authorized.'];
            } elseif ($tab === 'about' && ($_POST['operation'] ?? null) === 'update') {
                $message = Updates::install();
            } elseif ($tab === 'settings') {
                try {
                    if (!$canSaveSettings) {
                        throw new RuntimeException('Run the plugin installer to enable saving settings.');
                    }
                    if (($_POST['operation'] ?? null) === 'review-settings') {
                        $candidate = PluginSettings::fromForm($_POST, $hostAllowlist);
                        $newService = is_string($_POST['new_service'] ?? null) ? trim($_POST['new_service']) : '';
                        $addition = null;
                        if ($newService !== '') {
                            if (!$canAddServices) {
                                throw new RuntimeException('Run the plugin installer to enable adding services.');
                            }
                            $addition = $systemd->findInstalled($newService);
                        }
                        $review = ['settings' => $candidate, 'addition' => $addition, 'token' => bin2hex(random_bytes(24)), 'expires' => time() + 300];
                        $_SESSION[self::SETTINGS_REVIEW] = $review;
                    } elseif (($_POST['operation'] ?? null) === 'save-settings' && ($_POST['acknowledge'] ?? null) === '1') {
                        $pending = $_SESSION[self::SETTINGS_REVIEW] ?? null;
                        $token = $_POST['review_token'] ?? null;
                        if ($pending === null || $pending['expires'] < time() || !is_string($token) || !hash_equals($pending['token'], $token)) {
                            throw new RuntimeException('The settings review has expired. Review your changes again.');
                        }
                        $candidate = PluginSettings::fromForm($pending['settings'], $hostAllowlist);
                        $addition = $pending['addition'] ?? null;
                        if ($addition !== null) {
                            if (!isset($hostAllowlist[$addition])) {
                                $systemd->addService($addition);
                                $hostAllowlist = $systemd->allowlist();
                            }
                            $candidate = PluginSettings::fromForm([
                                'services' => array_values(array_unique([...$candidate['services'], $addition])),
                            ], $hostAllowlist);
                        }
                        PluginSettings::save($candidate);
                        unset($_SESSION[self::SETTINGS_REVIEW]);
                        $settings = $candidate;
                        $allowlist = PluginSettings::selected($settings, $hostAllowlist);
                        $message = ['success', $addition === null ? 'Settings saved.' : "$addition was added to Managed."];
                    } else {
                        throw new RuntimeException('Review the settings and acknowledge the warning before saving.');
                    }
                } catch (RuntimeException $exception) {
                    $message = ['danger', $exception->getMessage()];
                }
            } elseif ($tab === 'managed') {
                $message = $this->handleOperation($systemd, $allowlist);
            }
            if ($tab === 'about' && ($_POST['update_response'] ?? null) === 'fragment') {
                $this->renderPayload('update', $message ?? ['danger', 'The update request was invalid.']);
                return true;
            }
        }
        $versions = $canView && $tab === 'about' ? Updates::info() : null;
        if ($canView && in_array($tab, ['managed', 'system'], true)) {
            try {
                $units = $systemd->inventory();
            } catch (RuntimeException $exception) {
                $error = $exception->getMessage();
            }
        }

        $query = is_string($_GET['q'] ?? null) ? trim(substr($_GET['q'], 0, 120)) : '';
        $units = self::tabInventory($units, $allowlist, $tab);
        $status = is_string($_GET['status'] ?? null) && preg_match('/\A[a-z][a-z -]{0,31}\z/', $_GET['status']) ? $_GET['status'] : '';
        $statuses = array_unique(array_column($units, 'active'));
        if ($status !== '' && !in_array($status, $statuses, true)) {
            $statuses[] = $status;
        }
        natcasesort($statuses);
        $sort = is_string($_GET['sort'] ?? null) && isset(self::COLUMNS[$_GET['sort']]) ? $_GET['sort'] : 'service';
        if ($sort === 'actions' && $tab !== 'managed') {
            $sort = 'service';
        }
        $direction = ($_GET['direction'] ?? null) === 'desc' ? 'desc' : 'asc';
        $units = self::tableRows($units, $query, $status, $sort, $direction, $canControl);
        $count = count($units);
        $pages = max(1, (int) ceil($count / self::PAGE_SIZE));
        $position = filter_var($_GET['p'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $position = min($pages, $position);
        $units = array_slice($units, ($position - 1) * self::PAGE_SIZE, self::PAGE_SIZE, true);

        echo $this->renderTemplate('main', compact(
            'route', 'canView', 'canControl', 'message', 'error', 'units', 'allowlist',
            'query', 'status', 'statuses', 'sort', 'direction', 'tab', 'versions', 'position', 'pages', 'count',
            'hostAllowlist', 'canSaveSettings', 'canAddServices', 'newService', 'review'
        ));
        return true;
    }

    public function renderTemplate(string $templateName, array $__data = []): string
    {
        if ($templateName !== 'main') {
            return '';
        }
        extract($__data, EXTR_SKIP);
        ob_start();
        require __DIR__ . '/templates/main.php';
        return ob_get_clean();
    }

    public static function tabInventory(array $units, array $managed, string $tab): array
    {
        return match ($tab) {
            'managed' => array_intersect_key($units, $managed),
            'system' => array_diff_key($units, $managed),
            default => [],
        };
    }

    public static function tableRows(array $units, string $query, string $status, string $sort, string $direction, bool $canControl): array
    {
        $units = array_filter($units, static function (array $unit, string $name) use ($query, $status): bool {
            return ($status === '' || $unit['active'] === $status)
                && ($query === '' || stripos($name, $query) !== false || stripos($unit['description'], $query) !== false);
        }, ARRAY_FILTER_USE_BOTH);
        $keys = [];
        foreach ($units as $name => $unit) {
            $keys[$name] = match ($sort) {
                'status' => $unit['active'],
                'startup' => $unit['boot'] ?: 'unknown',
                'actions' => $canControl ? (string) (count(Systemd::actionsFor($unit)) + 1) : '0',
                default => $name,
            };
        }
        uksort($units, static function (string $left, string $right) use ($keys, $direction): int {
            $comparison = strnatcasecmp($keys[$left], $keys[$right]);
            return $comparison === 0 ? strcmp($left, $right) : ($direction === 'desc' ? -$comparison : $comparison);
        });
        return $units;
    }

    private function renderJournal(Systemd $systemd, array $allowlist, bool $canControl, string $tab): void
    {
        $unit = $_GET['journal'];
        $count = filter_var($_GET['lines'] ?? 100, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => Systemd::MAX_LOG_ENTRIES],
        ]);
        try {
            if (!$canControl || !in_array($tab, ['managed', 'system'], true) || !is_string($unit) || $count === false) {
                throw new RuntimeException('This service or log limit is not allowed.');
            }
            $result = ['entries' => $tab === 'system'
                ? $systemd->systemJournal($unit, $count, $allowlist)
                : $systemd->journal($unit, $count, $allowlist)];
        } catch (RuntimeException $exception) {
            $result = ['error' => $exception->getMessage()];
        }
        $this->renderPayload('journal', $result);
    }

    private function renderPayload(string $name, array $data): void
    {
        // The RaspAP front controller owns the response. A template carries the payload without executable markup.
        echo '<template id="systemd-services-', $name, '">', htmlspecialchars(
            json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'
        ), '</template>';
    }

    private function handleOperation(Systemd $systemd, array $allowlist): array
    {
        $unit = $_POST['unit'] ?? null;
        $operation = $_POST['operation'] ?? null;
        if (!is_string($unit) || !is_string($operation) || !isset($allowlist[$unit], Systemd::OPERATIONS[$operation])) {
            return ['danger', 'This service or action is not allowed.'];
        }

        [$exitCode, $output] = $systemd->change($unit, $operation, $allowlist);
        $label = Systemd::OPERATIONS[$operation];
        if ($exitCode === 124 || $exitCode === 137) {
            return ['warning', "$label timed out for $unit. Refresh to check the current status."];
        }
        if ($exitCode !== 0) {
            return ['danger', "$label failed for $unit.", substr(implode("\n", $output), 0, 1500)];
        }
        return ['success', "$label completed for $unit."];
    }
}

final class PluginSettings
{
    private const DIRECTORY = '/var/lib/raspap-systemd-services';
    private const FILE = self::DIRECTORY . '/settings.json';

    public static function load(): array
    {
        if (!is_file(self::FILE)) {
            return ['services' => null];
        }
        $data = json_decode((string) @file_get_contents(self::FILE), true);
        return [
            'services' => is_array($data['services'] ?? null) ? array_values(array_filter($data['services'], 'is_string')) : [],
        ];
    }

    public static function selected(array $settings, array $hostAllowlist): array
    {
        return $settings['services'] === null ? $hostAllowlist : array_intersect_key($hostAllowlist, array_flip($settings['services']));
    }

    public static function isWritable(): bool
    {
        return is_dir(self::DIRECTORY) && is_writable(self::DIRECTORY);
    }

    public static function fromForm(array $input, array $hostAllowlist): array
    {
        $services = $input['services'] ?? [];
        if (!is_array($services) || count($services) > count($hostAllowlist)) {
            throw new RuntimeException('The selected services are invalid.');
        }
        foreach ($services as $unit) {
            if (!is_string($unit) || !isset($hostAllowlist[$unit])) {
                throw new RuntimeException('Only services approved by the host administrator can be selected.');
            }
        }
        return ['services' => array_values(array_unique($services))];
    }

    public static function save(array $settings): void
    {
        $temporary = @tempnam(self::DIRECTORY, '.settings-');
        if ($temporary === false) {
            throw new RuntimeException('Could not write settings. Check the settings directory permissions.');
        }
        try {
            $json = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (dirname($temporary) !== self::DIRECTORY || @file_put_contents($temporary, $json) !== strlen($json)
                || !@rename($temporary, self::FILE)) {
                throw new RuntimeException('Could not save settings. Check the settings directory permissions.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
