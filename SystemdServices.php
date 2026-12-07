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

final class SystemdServices implements PluginInterface
{
    private const ROUTE = 'plugin__SystemdServices';
    private const PAGE_SIZE = 30;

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
        $allowlist = $canView ? $systemd->allowlist() : [];

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $message = $this->handleOperation($systemd, $allowlist, $canControl);
        }
        if ($canView) {
            try {
                $units = $systemd->inventory();
            } catch (RuntimeException $exception) {
                $error = $exception->getMessage();
            }
        }

        $query = is_string($_GET['q'] ?? null) ? trim(substr($_GET['q'], 0, 120)) : '';
        $managedOnly = ($_GET['managed'] ?? null) === '1';
        $units = array_filter($units, static function (array $unit, string $name) use ($query, $managedOnly, $allowlist): bool {
            return (!$managedOnly || isset($allowlist[$name]))
                && ($query === '' || stripos($name, $query) !== false || stripos($unit['description'], $query) !== false);
        }, ARRAY_FILTER_USE_BOTH);
        $count = count($units);
        $pages = max(1, (int) ceil($count / self::PAGE_SIZE));
        $position = filter_var($_GET['p'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $position = min($pages, $position);
        $units = array_slice($units, ($position - 1) * self::PAGE_SIZE, self::PAGE_SIZE, true);

        echo $this->renderTemplate('main', compact(
            'route', 'canView', 'canControl', 'message', 'error', 'units', 'allowlist',
            'query', 'managedOnly', 'position', 'pages', 'count'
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

    private function handleOperation(Systemd $systemd, array $allowlist, bool $canControl): array
    {
        if (!$canControl || !is_string($_POST['csrf_token'] ?? null) || !CSRF::verify()) {
            return ['danger', 'The service action was not authorized.'];
        }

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
