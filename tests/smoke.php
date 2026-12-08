<?php

declare(strict_types=1);

namespace RaspAP\UI {
    final class Sidebar
    {
        public array $item = [];

        public function addItem(string $label, string $icon, string $route, int $priority): void
        {
            $this->item = [$label, $icon, $route, $priority];
        }
    }
}

namespace RaspAP\Plugins {
    interface PluginInterface
    {
        public function initialize(\RaspAP\UI\Sidebar $sidebar): void;

        public function renderTemplate(string $templateName, array $__data = []): string;
    }
}

namespace RaspAP\Tokens {
    final class CSRF
    {
        public static function hiddenField(): string
        {
            return '<input type="hidden" name="csrf_token" value="test-token">';
        }
    }
}

namespace {
    use RaspAP\Plugins\SystemdServices\Systemd;
    use RaspAP\Plugins\SystemdServices\SystemdServices;
    use RaspAP\UI\Sidebar;

    require_once __DIR__ . '/../SystemdServices.php';

    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $calls = [];
    $systemd = new Systemd(static function (int $timeout, array $command) use (&$calls): array {
        $calls[] = [$timeout, $command];
        if (in_array('list-unit-files', $command, true)) {
            return [0, [
                'alpha.service enabled disabled',
                'bravo.service disabled enabled',
                'charlie@.service static -',
                'delta.service masked enabled',
            ]];
        }
        if (in_array('list-units', $command, true)) {
            return [0, [
                'alpha.service loaded active running A & B',
                'bravo.service loaded failed failed Bravo <service>',
                'charlie@main.service loaded active running Instance of Charlie',
            ]];
        }
        if (in_array('/usr/bin/journalctl', $command, true)) {
            return [0, [
                '{"__REALTIME_TIMESTAMP":"1700000000000000","MESSAGE":"Older message"}',
                '{"__REALTIME_TIMESTAMP":"1700000001000000","MESSAGE":"Latest message\\ncontinued"}',
            ]];
        }
        return [0, []];
    });
    $units = $systemd->inventory();
    check(count($calls) === 2, 'The inventory should use two systemctl calls.');
    check(count($units) === 5, 'The inventory should include installed and loaded services.');
    check($units['alpha.service']['boot'] === 'enabled', 'Unit file state must come from the file inventory.');
    check($units['bravo.service']['active'] === 'failed', 'Failed units must be included.');
    check($units['charlie@.service']['active'] === 'not loaded', 'Unloaded templates must be distinguished from inactive services.');
    check($units['charlie@main.service']['description'] === 'Instance of Charlie', 'The full description must be retained.');
    check(Systemd::actionsFor($units['alpha.service']) === ['stop', 'restart', 'disable'], 'Unexpected actions for an active, enabled service.');
    check(Systemd::actionsFor($units['bravo.service']) === ['start', 'enable'], 'Unexpected actions for a failed, disabled service.');
    check(Systemd::actionsFor($units['delta.service']) === [], 'Masked units must not offer start or boot actions.');

    $approved = ['alpha.service' => true];
    check($systemd->change('alpha.service', 'disable', $approved)[0] === 0, 'Expected a successful action.');
    check($calls[2] === [12, ['/usr/bin/sudo', '-n', '/usr/bin/systemctl', '--system', '--no-ask-password', '--no-pager', 'disable', '--', 'alpha.service']], 'The command must match the narrow sudoers rule.');
    check($systemd->change('bravo.service', 'start', $approved)[0] !== 0, 'Unapproved units must be rejected.');
    check($systemd->change('alpha.service', 'edit', $approved)[0] !== 0, 'Unapproved actions must be rejected.');
    check($systemd->change('*.service', 'stop', ['*.service' => true])[0] !== 0, 'Patterns must never become writable units.');
    check(count($calls) === 3, 'Rejected requests must not invoke a command.');
    check($systemd->journal('alpha.service', 1, $approved) === "2023-11-14 22:13:21 UTC  Latest message\ncontinued", 'The limit must count journal entries rather than lines of text.');
    check($calls[3] === [5, ['/usr/bin/sudo', '-n', '/usr/bin/journalctl', '--no-pager', '--quiet', '--output=json', '--output-fields=MESSAGE', '--lines=500', '--unit', 'alpha.service']], 'The journal command must match the exact sudoers entry.');
    foreach ([['bravo.service', 1], ['alpha.service', 501]] as [$unit, $limit]) {
        try {
            $systemd->journal($unit, $limit, $approved);
            throw new LogicException('An invalid journal request was accepted.');
        } catch (RuntimeException $exception) {
            check($exception->getMessage() === 'This service or log limit is not allowed.', 'Unexpected journal validation error.');
        }
    }
    check(count($calls) === 4, 'Invalid journal requests must not invoke journalctl.');

    define('RASPI_AUTH_ENABLED', false);
    define('RASPI_MONITOR_ENABLED', false);
    $plugin = new SystemdServices('plugins', 'SystemdServices');
    $sidebar = new Sidebar();
    $plugin->initialize($sidebar);
    check($sidebar->item[2] === 'plugin__SystemdServices', 'The sidebar must target the plugin route.');
    check(!$plugin->handlePageAction('/plugin__AnotherPlugin'), 'Other plugin routes must be ignored.');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['unit' => 'alpha.service', 'operation' => 'stop'];
    ob_start();
    check($plugin->handlePageAction('/plugin__SystemdServices'), 'The documented plugin route must be handled.');
    $readOnly = ob_get_clean();
    check(str_contains($readOnly, 'sign in to view system services'), 'Anonymous requests must not see the inventory.');
    check(!str_contains($readOnly, 'alpha.service'), 'Anonymous requests must not see submitted unit names.');

    $data = [
        'route' => 'plugin__SystemdServices', 'canView' => true, 'canControl' => true, 'message' => null,
        'error' => null, 'units' => $units, 'allowlist' => $approved, 'query' => '', 'tab' => 'managed',
        'position' => 1, 'pages' => 1, 'count' => count($units),
    ];
    $html = $plugin->renderTemplate('main', $data);
    check(str_contains($html, 'Bravo &lt;service&gt;'), 'Service descriptions must be HTML-escaped.');
    check(substr_count($html, 'name="csrf_token"') === 1, 'Only the approved service should render a protected form.');
    check(str_contains($html, 'value="disable"'), 'The active service should expose a separate disable action.');
    check(!str_contains($html, 'value="bravo.service"'), 'No controls should be rendered for unapproved services.');
    check(str_contains($html, 'data-journal-unit="alpha.service"') && !str_contains($html, 'data-journal-unit="bravo.service"'), 'Only approved services may expose log controls.');
    $system = $plugin->renderTemplate('main', array_replace($data, ['tab' => 'system']));
    check(str_contains($system, 'Bravo &lt;service&gt;') && !str_contains($system, 'data-journal-unit='), 'The system tab must show inventory without management controls.');
    $about = $plugin->renderTemplate('main', array_replace($data, ['tab' => 'about', 'versions' => [
        'installed' => '1.0.0', 'latest' => '1.1.0', 'configured' => true, 'available' => true,
    ]]));
    check(str_contains($about, '1.0.0') && str_contains($about, '1.1.0'), 'About must display both versions.');
    check(str_contains($about, 'value="update" class="btn btn-primary">Update plugin'), 'A newer version must enable the update button for administrators.');
    echo "Systemd Services smoke checks passed.\n";
}
