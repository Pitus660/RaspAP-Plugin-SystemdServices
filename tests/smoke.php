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
    use RaspAP\Plugins\SystemdServices\PluginSettings;
    use RaspAP\Plugins\SystemdServices\Updates;
    use RaspAP\UI\Sidebar;

    require_once __DIR__ . '/../SystemdServices.php';

    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $calls = [];
    $systemd = new Systemd(static function (int $timeout, array $command, ?string $input = null) use (&$calls): array {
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
                '{"__REALTIME_TIMESTAMP":"1700000001000000","PRIORITY":"4","MESSAGE":"Latest message\\ncontinued"}',
            ]];
        }
        if ($command === ['/usr/bin/sudo', '-n', '/usr/local/libexec/raspap-systemd-services-journal']) {
            check(in_array($input, ["bravo.service\n", 'worker@disk\x2d0.service' . "\n"], true), 'The log reader must receive only the exact unit over standard input.');
            return [0, ['{"__REALTIME_TIMESTAMP":"1700000001000000","PRIORITY":"6","MESSAGE":"System journal entry"}']];
        }
        if (in_array('show', $command, true)) {
            return end($command) === 'alias.service'
                ? [0, ['Id=bravo.service', 'LoadState=loaded', 'FragmentPath=/usr/lib/systemd/system/bravo.service']]
                : [1, ['LoadState=not-found']];
        }
        if (in_array('/usr/local/libexec/raspap-systemd-services-access', $command, true)) {
            check($input === "bravo.service\n", 'Only the reviewed unit may be passed to the host helper.');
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
    $filtered = SystemdServices::tableRows($units, 'charlie', 'active', 'service', 'desc', true);
    check(array_keys($filtered) === ['charlie@main.service'], 'Search and status filtering must combine before sorting.');
    check(array_key_first(SystemdServices::tableRows($units, '', '', 'service', 'desc', true)) === 'delta.service', 'Service names must sort in descending order.');
    check(array_key_first(SystemdServices::tableRows($units, '', '', 'status', 'desc', true)) === 'charlie@.service', 'Services must sort by status with a consistent name tie-break.');
    check(array_key_first(SystemdServices::tableRows($units, '', '', 'startup', 'asc', true)) === 'bravo.service', 'Services must sort by startup state.');
    check(array_key_first(SystemdServices::tableRows($units, '', '', 'actions', 'desc', true)) === 'alpha.service', 'Managed services must sort by their action count.');
    check(Updates::result('1.3.0', '1.4.0', 0, [])[0] === 'success', 'An activated newer version must be reported as installed.');
    check(Updates::result('1.3.0', '1.3.0', 0, ['Unverified result'])[0] === 'warning', 'A zero exit code alone must not indicate success.');
    check(Updates::result('1.3.0', '1.3.0', 0, ['No newer version is available.'])[0] === 'info', 'An already current version must not be reported as updated.');
    check(Updates::result('1.3.0', '1.3.0', 1, ['Download failed'])[0] === 'danger', 'A failed update must expose its error.');

    $approved = ['alpha.service' => true];
    check($systemd->change('alpha.service', 'disable', $approved)[0] === 0, 'Expected a successful action.');
    check($calls[2] === [12, ['/usr/bin/sudo', '-n', '/usr/bin/systemctl', '--system', '--no-ask-password', '--no-pager', 'disable', '--', 'alpha.service']], 'The command must match the narrow sudoers rule.');
    check($systemd->change('bravo.service', 'start', $approved)[0] !== 0, 'Unapproved units must be rejected.');
    check($systemd->change('alpha.service', 'edit', $approved)[0] !== 0, 'Unapproved actions must be rejected.');
    check($systemd->change('*.service', 'stop', ['*.service' => true])[0] !== 0, 'Patterns must never become writable units.');
    check(count($calls) === 3, 'Rejected requests must not invoke a command.');
    check($systemd->journal('alpha.service', 1, $approved) === [[
        'timestamp' => 1700000001000, 'priority' => 4, 'message' => "Latest message\ncontinued",
    ]], 'The journal must expose the timestamp, severity and full message for each entry.');
    check($calls[3] === [5, ['/usr/bin/sudo', '-n', '/usr/bin/journalctl', '--no-pager', '--quiet', '--output=json', '--output-fields=MESSAGE,PRIORITY', '--lines=500', '--unit', 'alpha.service']], 'The journal command must match the exact sudoers entry.');
    foreach ([['bravo.service', 1], ['alpha.service', 501]] as [$unit, $limit]) {
        try {
            $systemd->journal($unit, $limit, $approved);
            throw new LogicException('An invalid journal request was accepted.');
        } catch (RuntimeException $exception) {
            check($exception->getMessage() === 'This service or log limit is not allowed.', 'Unexpected journal validation error.');
        }
    }
    check(count($calls) === 4, 'Invalid journal requests must not invoke journalctl.');
    check($systemd->systemJournal('bravo.service', 1, $approved)[0]['message'] === 'System journal entry', 'The System tab must read logs for a unit outside the host allowlist.');
    check($systemd->systemJournal('worker@disk\x2d0.service', 1, $approved)[0]['priority'] === 6, 'The System journal must support escaped instance names.');
    check($systemd->systemJournal('alpha.service', 1, $approved)[0]['priority'] === 4, 'An already authorized service must work with existing journal permissions.');
    $journalCalls = count($calls);
    foreach ([['*.service', 1], ['bravo.service', 501], ["bravo.service\nalpha.service", 1]] as [$unit, $limit]) {
        try {
            $systemd->systemJournal($unit, $limit, $approved);
            throw new LogicException('An invalid system journal request was accepted.');
        } catch (RuntimeException $exception) {
            check($exception->getMessage() === 'This service or log limit is not allowed.', 'Unexpected system journal validation error.');
        }
    }
    check(count($calls) === $journalCalls, 'Invalid System log requests must be rejected before invoking the host helper.');
    check($systemd->findInstalled('alias') === 'bravo.service', 'Lookup must accept a name without the suffix and use the canonical systemd unit.');
    try {
        $systemd->findInstalled('missing.service');
        throw new LogicException('A missing service was accepted.');
    } catch (RuntimeException $exception) {
        check(str_contains($exception->getMessage(), 'Service not found'), 'Missing services must give a clear error.');
    }
    $systemd->addService('bravo.service');
    $settings = PluginSettings::fromForm(['services' => ['alpha.service']], $approved);
    check($settings === ['services' => ['alpha.service']], 'Settings must preserve the chosen services.');
    check(PluginSettings::selected(['services' => []], $approved) === [], 'An empty saved selection must stay empty.');
    check(PluginSettings::selected($settings, []) === [], 'A service removed from the host allowlist must lose access.');
    try {
        PluginSettings::fromForm(['services' => ['bravo.service']], $approved);
        throw new LogicException('Settings accepted a service outside the host allowlist.');
    } catch (RuntimeException $exception) {
        check(str_contains($exception->getMessage(), 'approved by the host'), 'Unexpected settings validation error.');
    }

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
    $_GET = ['tab' => 'about'];
    $_POST = ['operation' => 'update', 'update_response' => 'fragment'];
    ob_start();
    $plugin->handlePageAction('/plugin__SystemdServices');
    $updateDenied = ob_get_clean();
    check(str_contains($updateDenied, 'systemd-services-update') && str_contains($updateDenied, 'not authorized'), 'An unauthenticated update must be refused and return a usable response.');
    $_GET = ['tab' => 'system', 'journal' => 'bravo.service'];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    $plugin->handlePageAction('/plugin__SystemdServices');
    $systemJournalDenied = ob_get_clean();
    check(str_contains($systemJournalDenied, 'systemd-services-journal') && str_contains($systemJournalDenied, 'not allowed'), 'Anonymous requests must not see the System journal.');

    $data = [
        'route' => 'plugin__SystemdServices', 'canView' => true, 'canControl' => true, 'message' => null,
        'error' => null, 'units' => $units, 'allowlist' => $approved, 'query' => '', 'tab' => 'managed',
        'position' => 1, 'pages' => 1, 'count' => count($units),
        'status' => 'active', 'statuses' => ['active', 'failed'], 'sort' => 'status', 'direction' => 'asc',
        'hostAllowlist' => $approved, 'canSaveSettings' => true, 'canAddServices' => true, 'review' => null, 'newService' => '',
    ];
    $html = $plugin->renderTemplate('main', $data);
    check(str_contains($html, 'Bravo &lt;service&gt;'), 'Service descriptions must be HTML-escaped.');
    check(substr_count($html, 'name="csrf_token"') === 1, 'Only the approved service should render a protected form.');
    check(str_contains($html, 'value="disable"'), 'The active service should expose a separate disable action.');
    check(!str_contains($html, 'value="bravo.service"'), 'No controls should be rendered for unapproved services.');
    check(str_contains($html, 'data-journal-unit="alpha.service"') && !str_contains($html, 'data-journal-unit="bravo.service"'), 'Only approved services may expose log controls.');
    check(!str_contains($html, '<summary'), 'The row actions must be visible without expanding a menu.');
    check(str_contains($html, 'status=active&amp;sort=status&amp;direction=desc') && str_contains($html, 'aria-sort="ascending"'), 'Sort links must toggle direction and preserve the selected status.');
    check(str_contains($html, 'name="status"') && str_contains($html, 'value="active" selected'), 'The status filter must reflect the current selection.');
    $hostApproved = $approved + ['bravo.service' => true];
    $selected = PluginSettings::selected($settings, $hostApproved);
    $systemUnits = SystemdServices::tabInventory($units, $selected, 'system');
    $managedUnits = SystemdServices::tabInventory($units, $selected, 'managed');
    check(array_keys($managedUnits) === ['alpha.service'], 'Managed must contain just the selected services.');
    check(!isset($systemUnits['alpha.service']) && isset($systemUnits['bravo.service']), 'System must exclude selected services and include deselected host-approved services.');
    check(array_keys(SystemdServices::tableRows($systemUnits, '', 'active', 'service', 'asc', true)) === ['charlie@main.service'], 'Filtering System by status must not show a matching managed service.');
    $system = $plugin->renderTemplate('main', array_replace($data, ['tab' => 'system', 'units' => $systemUnits]));
    check(str_contains($system, 'Bravo &lt;service&gt;') && str_contains($system, 'data-journal-unit="bravo.service"') && str_contains($system, 'data-journal-tab="system"'), 'The System tab must expose the shared log viewer for services outside Managed.');
    check(!str_contains($system, 'alpha.service'), 'Managed services must stay out of the System table.');
    check(!str_contains($system, 'name="operation"'), 'The System log button must not enable service management.');
    $monitor = $plugin->renderTemplate('main', array_replace($data, ['tab' => 'system', 'canControl' => false]));
    check(!str_contains($monitor, 'data-journal-unit='), 'Monitor mode must hide System journal controls.');
    $about = $plugin->renderTemplate('main', array_replace($data, ['tab' => 'about', 'versions' => [
        'installed' => '1.0.0', 'latest' => '1.1.0', 'configured' => true, 'available' => true,
    ]]));
    check(str_contains($about, '1.0.0') && str_contains($about, '1.1.0'), 'About must display both versions.');
    check(str_contains($about, 'value="update" class="btn btn-primary">Update plugin'), 'A newer version must enable the update button for administrators.');
    $custom = $plugin->renderTemplate('main', array_replace($data, ['tab' => 'settings']));
    check(str_contains($custom, '>Managed</a>') && str_contains($custom, '>System</a>') && str_contains($custom, '>Settings</a>'), 'The four tabs must keep their fixed labels.');
    check(strpos($custom, '>Settings</a>') < strpos($custom, '>About</a>'), 'About must be the last tab.');
    check(str_contains($custom, 'name="new_service"') && !str_contains($custom, 'name="title"'), 'Settings must allow adding a service and omit the tab name field.');
    check(str_contains($custom, 'value="review-settings"') && !str_contains($custom, 'value="save-settings"'), 'The first step must only allow review.');
    $review = $plugin->renderTemplate('main', array_replace($data, ['tab' => 'settings', 'review' => ['settings' => $settings, 'addition' => 'bravo.service', 'token' => 'review-token']]));
    check(str_contains($review, 'alert-warning') && str_contains($review, 'name="acknowledge"') && str_contains($review, 'value="review-token"'), 'Saving must present the warning and require acknowledgement.');
    check(str_contains($review, 'Adding <strong>bravo.service</strong>'), 'The warning must name the service being added.');
    echo "Systemd Services smoke checks passed.\n";
}
