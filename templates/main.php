<?php

use RaspAP\Plugins\SystemdServices\Systemd;
use RaspAP\Plugins\SystemdServices\SystemdServices;
use RaspAP\Plugins\SystemdServices\Updates;
use RaspAP\Tokens\CSRF;

if (!isset($route, $canView, $canControl, $units)) {
    http_response_code(404);
    return;
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$pageUrl = static function (int $number, array $overrides = []) use ($route, $query, $tab, $status, $sort, $direction): string {
    return $route . '?' . http_build_query(array_replace([
        'tab' => $tab, 'q' => $query, 'status' => $status, 'sort' => $sort, 'direction' => $direction, 'p' => $number,
    ], $overrides));
};
$statusColors = [
    'active' => 'success',
    'failed' => 'danger',
    'activating' => 'info text-dark',
    'deactivating' => 'warning text-dark',
    'reloading' => 'info text-dark',
    'refreshing' => 'info text-dark',
];
$bootLabels = [
    'enabled' => 'Enabled',
    'disabled' => 'Disabled',
    'enabled-runtime' => 'Enabled (runtime only)',
    'masked' => 'Masked',
    'masked-runtime' => 'Masked (runtime only)',
    'linked-runtime' => 'Linked (runtime only)',
];
?>

<section class="card shadow" aria-labelledby="systemd-services-title">
  <div class="card-header page-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <h1 class="h5 mb-0" id="systemd-services-title"><i class="fas fa-sliders me-2" aria-hidden="true"></i>Systemd Services</h1>
    <?php if ($canView): ?>
      <a class="btn btn-outline-secondary btn-sm" href="<?= $escape($pageUrl($position)) ?>"><i class="fas fa-rotate me-1" aria-hidden="true"></i> Refresh</a>
    <?php endif; ?>
  </div>
  <div class="card-body">
    <?php if (!$canView): ?>
      <p class="mb-0">Enable RaspAP authentication and sign in to view system services.</p>
    <?php else: ?>
      <nav class="nav nav-tabs mb-3" aria-label="Systemd Services">
        <?php foreach (['managed' => 'Managed', 'system' => 'System', 'settings' => 'Settings', 'about' => 'About'] as $name => $label): ?>
          <a class="nav-link<?= $tab === $name ? ' active' : '' ?>"<?= $tab === $name ? ' aria-current="page"' : '' ?> href="<?= $escape($route . '?tab=' . $name) ?>"><?= $escape($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <?php if ($message !== null): ?>
        <div class="alert alert-<?= $escape($message[0]) ?>" role="status">
          <?= $escape($message[1]) ?>
          <?php if (!empty($message[2])): ?>
            <pre class="text-wrap mt-2 mb-0"><?= $escape($message[2]) ?></pre>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if ($tab === 'about'): ?>
        <dl class="row">
          <dt class="col-sm-4">Repository</dt>
          <dd class="col-sm-8 text-break"><a href="<?= $escape(Updates::REPOSITORY) ?>">Pitus660/RaspAP-Plugin-SystemdServices</a></dd>
          <dt class="col-sm-4">Installed version</dt>
          <dd class="col-sm-8"><?= $escape($versions['installed'] ?? 'Unknown') ?></dd>
          <dt class="col-sm-4">Repository version</dt>
          <dd class="col-sm-8"><?= $escape($versions['latest'] ?? 'Unavailable') ?></dd>
        </dl>
        <?php if ($versions['latest'] === null): ?>
          <p>Could not check the repository version. Refresh to try again.</p>
        <?php elseif ($versions['available']): ?>
          <p>A newer version is available.</p>
        <?php elseif ($versions['installed'] === $versions['latest']): ?>
          <p>You are up to date.</p>
        <?php endif; ?>
        <?php if (!$versions['configured']): ?>
          <p>Run the plugin installer on the host to enable updates from this page.</p>
        <?php endif; ?>
        <form id="systemd-plugin-update" action="<?= $escape($route . '?tab=about') ?>" method="post">
          <?= CSRF::hiddenField() ?>
          <button type="submit" name="operation" value="update" class="btn btn-primary"<?= $canControl && $versions['configured'] && $versions['available'] ? '' : ' disabled' ?>>Update plugin</button>
        </form>
        <div id="systemd-plugin-update-status" class="mt-3" role="status" hidden></div>
        <script>
          (() => {
            const form = document.getElementById('systemd-plugin-update');
            const button = form.querySelector('button');
            const status = document.getElementById('systemd-plugin-update-status');
            form.addEventListener('submit', async event => {
              event.preventDefault();
              if (button.disabled) return;
              button.disabled = true;
              const body = new FormData(form);
              body.set('operation', 'update');
              body.set('update_response', 'fragment');
              status.hidden = false;
              status.className = 'alert alert-info mt-3';
              status.textContent = 'Installing the update…';
              try {
                const response = await fetch(form.action, { method: 'POST', body });
                const html = new DOMParser().parseFromString(await response.text(), 'text/html');
                const payload = html.getElementById('systemd-services-update');
                if (!response.ok || !payload) throw new Error('Could not verify the update. Refresh About to check the installed version.');
                const [level, message, details] = JSON.parse(payload.content.textContent);
                status.className = `alert alert-${level} mt-3`;
                status.textContent = details ? `${message} ${details}` : message;
                if (level === 'success') {
                  window.location.assign(form.action);
                  return;
                }
              } catch (error) {
                status.className = 'alert alert-danger mt-3';
                status.textContent = error.message || 'Could not verify the update.';
              }
              button.disabled = false;
            });
          })();
        </script>
      <?php elseif ($tab === 'settings'): ?>
        <?php if (!$canSaveSettings): ?>
          <p class="alert alert-info"><?= $canControl ? 'Run the plugin installer to enable saving settings.' : 'Only an administrator can edit settings.' ?></p>
        <?php endif; ?>
        <?php if ($review !== null): ?>
          <?php
          $addition = $review['addition'];
          $services = $review['settings']['services'];
          if ($addition !== null && !in_array($addition, $services, true)) {
              $services[] = $addition;
          }
          ?>
          <div class="alert alert-warning" role="alert">
            <h2 class="h6">Confirm changes</h2>
            <?php if ($addition !== null): ?>
              <p>Adding <strong><?= $escape($addition) ?></strong> lets RaspAP administrators view its logs, start it, stop it, restart it or change its startup settings.</p>
            <?php endif; ?>
            <p class="mb-0">Service actions can interrupt networking or access to the router. Saving this list does not start or stop services.</p>
          </div>
          <dl>
            <dt>Services with controls</dt>
            <dd><?= $services ? $escape(implode(', ', $services)) : 'None' ?></dd>
          </dl>
          <form action="<?= $escape($route . '?tab=settings') ?>" method="post">
            <?= CSRF::hiddenField() ?>
            <input type="hidden" name="review_token" value="<?= $escape($review['token']) ?>">
            <div class="form-check mb-3">
              <input class="form-check-input" type="checkbox" id="systemd-settings-acknowledge" name="acknowledge" value="1" required>
              <label class="form-check-label" for="systemd-settings-acknowledge">I have reviewed the selected services and accept the risk.</label>
            </div>
            <button type="submit" name="operation" value="save-settings" class="btn btn-warning">Confirm and save</button>
            <a class="btn btn-link" href="<?= $escape($route . '?tab=settings') ?>">Cancel</a>
          </form>
        <?php else: ?>
          <form action="<?= $escape($route . '?tab=settings') ?>" method="post">
            <?= CSRF::hiddenField() ?>
            <fieldset<?= $canSaveSettings ? '' : ' disabled' ?>>
              <div class="mb-4" style="max-width: 28rem">
                <label class="form-label" for="systemd-new-service">Add service</label>
                <input class="form-control" id="systemd-new-service" name="new_service" maxlength="255" placeholder="example.service" value="<?= $escape($newService) ?>" aria-describedby="systemd-new-service-help"<?= $canAddServices ? '' : ' disabled' ?>>
                <div class="form-text" id="systemd-new-service-help"><?= $canAddServices ? 'Enter the name of an installed service, then select Review changes.' : 'Run the plugin installer to enable adding services here.' ?></div>
              </div>
              <fieldset class="mb-3">
                <legend class="h6">Services with controls</legend>
                <?php if (!$hostAllowlist): ?>
                  <p>No services have been added yet.</p>
                <?php endif; ?>
                <?php $option = 0; foreach ($hostAllowlist as $unit => $approved): ?>
                  <?php $id = 'systemd-settings-unit-' . $option++; ?>
                  <div class="form-check mb-1">
                    <input class="form-check-input" type="checkbox" id="<?= $id ?>" name="services[]" value="<?= $escape($unit) ?>"<?= isset($allowlist[$unit]) ? ' checked' : '' ?>>
                    <label class="form-check-label text-break" for="<?= $id ?>"><?= $escape($unit) ?></label>
                  </div>
                <?php endforeach; ?>
              </fieldset>
              <button type="submit" name="operation" value="review-settings" class="btn btn-primary">Review changes</button>
            </fieldset>
          </form>
        <?php endif; ?>
      <?php elseif ($error !== null): ?>
        <p class="alert alert-danger mb-0" role="alert"><?= $escape($error) ?></p>
      <?php else: ?>
        <?php if ($tab === 'managed' && !$canControl): ?>
          <p class="alert alert-info">Sign in as a RaspAP administrator with monitor mode disabled to manage services or view their logs.</p>
        <?php elseif ($tab === 'managed' && !$allowlist): ?>
          <p class="alert alert-info">Add services to control in <a class="alert-link" href="<?= $escape($route . '?tab=settings') ?>">Settings</a>.</p>
        <?php endif; ?>
        <form action="<?= $escape($route) ?>" method="get" class="d-flex flex-wrap align-items-end gap-3 mb-3">
          <input type="hidden" name="tab" value="<?= $escape($tab) ?>">
          <input type="hidden" name="sort" value="<?= $escape($sort) ?>">
          <input type="hidden" name="direction" value="<?= $escape($direction) ?>">
          <div>
            <label for="systemd-services-query" class="form-label">Search services</label>
            <input id="systemd-services-query" type="search" class="form-control" name="q" value="<?= $escape($query) ?>" maxlength="120">
          </div>
          <div>
            <label for="systemd-services-status" class="form-label">Status</label>
            <select id="systemd-services-status" name="status" class="form-select">
              <option value="">All statuses</option>
              <?php foreach ($statuses as $state): ?>
                <option value="<?= $escape($state) ?>"<?= $state === $status ? ' selected' : '' ?>><?= $escape(ucfirst($state)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn btn-outline-primary">Filter</button>
          <?php if ($query !== '' || $status !== ''): ?>
            <a class="btn btn-link" href="<?= $escape($pageUrl(1, ['q' => '', 'status' => ''])) ?>">Clear</a>
          <?php endif; ?>
        </form>

        <?php if (!$units): ?>
          <p class="mb-0">No services match these filters.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead>
                <tr>
                  <?php foreach (SystemdServices::COLUMNS as $column => $label): ?>
                    <?php if ($column === 'actions' && $tab !== 'managed') continue; ?>
                    <?php
                    $current = $sort === $column;
                    $nextDirection = $current && $direction === 'asc' ? 'desc' : 'asc';
                    $indicator = $current ? ($direction === 'asc' ? 'up' : 'down') : null;
                    $sortLabel = $column === 'actions' ? 'Sort by number of available actions' : 'Sort by ' . $label;
                    ?>
                    <th scope="col"<?= $current ? ' aria-sort="' . ($direction === 'asc' ? 'ascending' : 'descending') . '"' : '' ?>>
                      <a class="text-decoration-none text-nowrap" href="<?= $escape($pageUrl(1, ['sort' => $column, 'direction' => $nextDirection])) ?>" title="<?= $escape($sortLabel) ?>">
                        <?= $escape($label) ?><i class="fas fa-sort<?= $indicator === null ? '' : '-' . $indicator ?> ms-1" aria-hidden="true"></i>
                      </a>
                    </th>
                  <?php endforeach; ?>
                  <?php if ($tab === 'system' && $canControl): ?><th scope="col">Logs</th><?php endif; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($units as $name => $unit): ?>
                  <?php
                  $managed = isset($allowlist[$name]);
                  $actions = $tab === 'managed' && $canControl && $managed ? Systemd::actionsFor($unit) : [];
                  ?>
                  <tr>
                    <th scope="row" class="fw-normal text-break">
                      <strong><?= $escape($name) ?></strong>
                      <?php if ($unit['description'] !== ''): ?>
                        <div class="small text-muted"><?= $escape($unit['description']) ?></div>
                      <?php endif; ?>
                    </th>
                    <td>
                      <span class="badge bg-<?= $escape($statusColors[$unit['active']] ?? 'secondary') ?>"><?= $escape(ucfirst($unit['active'])) ?></span>
                      <?php if ($unit['sub'] !== '' && $unit['sub'] !== $unit['active']): ?>
                        <div class="small text-muted"><?= $escape($unit['sub']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td><?= $escape($bootLabels[$unit['boot']] ?? ucfirst($unit['boot'] ?: 'Unknown')) ?></td>
                    <?php if ($tab === 'managed'): ?>
                      <td>
                        <?php if ($canControl && $managed): ?>
                          <form action="<?= $escape($pageUrl($position)) ?>" method="post" class="d-flex flex-wrap align-items-center gap-1">
                            <?= CSRF::hiddenField() ?>
                            <input type="hidden" name="unit" value="<?= $escape($name) ?>">
                            <?php foreach ($actions as $action): ?>
                              <button type="submit" name="operation" value="<?= $escape($action) ?>" class="btn btn-outline-<?= $action === 'stop' || $action === 'disable' ? 'danger' : 'primary' ?> btn-sm">
                                <?= $escape(Systemd::OPERATIONS[$action]) ?>
                              </button>
                            <?php endforeach; ?>
                            <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#systemd-journal-modal" data-journal-unit="<?= $escape($name) ?>" aria-label="Logs for <?= $escape($name) ?>">Logs</button>
                          </form>
                        <?php else: ?>
                          <span class="small text-muted">Read only</span>
                        <?php endif; ?>
                      </td>
                    <?php elseif ($tab === 'system' && $canControl): ?>
                      <td><button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#systemd-journal-modal" data-journal-unit="<?= $escape($name) ?>" aria-label="Logs for <?= $escape($name) ?>">Logs</button></td>
                    <?php endif; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
            <span class="small text-muted"><?= $count ?> <?= $count === 1 ? 'service' : 'services' ?><?php if ($pages > 1): ?> · Page <?= $position ?> of <?= $pages ?><?php endif; ?></span>
            <?php if ($pages > 1): ?>
              <nav class="d-flex gap-2" aria-label="Services pages">
                <?php if ($position > 1): ?>
                  <a class="btn btn-outline-secondary btn-sm" href="<?= $escape($pageUrl($position - 1)) ?>">Previous</a>
                <?php endif; ?>
                <?php if ($position < $pages): ?>
                  <a class="btn btn-outline-secondary btn-sm" href="<?= $escape($pageUrl($position + 1)) ?>">Next</a>
                <?php endif; ?>
              </nav>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<?php if ($canControl && in_array($tab, ['managed', 'system'], true) && $units): ?>
  <style>
    #systemd-journal-modal .systemd-log-row { display: grid; grid-template-columns: 10rem 5.5rem minmax(0, 1fr); gap: .75rem; align-items: start; }
    #systemd-journal-modal .systemd-log-message { white-space: pre-wrap; overflow-wrap: anywhere; }
    #systemd-journal-modal .systemd-log-entry:nth-child(even) { background: var(--bs-tertiary-bg, rgba(127, 127, 127, .08)); }
    @media (max-width: 575.98px) {
      #systemd-journal-modal .systemd-log-row { grid-template-columns: 1fr auto; gap: .35rem; }
      #systemd-journal-modal .systemd-log-message { grid-column: 1 / -1; }
    }
  </style>
  <div class="modal fade" id="systemd-journal-modal" tabindex="-1" aria-labelledby="systemd-journal-title" aria-hidden="true" data-journal-route="<?= $escape($route) ?>" data-journal-tab="<?= $escape($tab) ?>">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title h5 text-break" id="systemd-journal-title">Service logs</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <form id="systemd-journal-controls" class="d-flex flex-wrap align-items-end gap-3 mb-3">
            <div style="max-width: 8rem">
              <label class="form-label" for="systemd-journal-lines">Recent entries</label>
              <input class="form-control" id="systemd-journal-lines" type="number" min="1" max="<?= Systemd::MAX_LOG_ENTRIES ?>" value="100" required>
            </div>
            <div class="flex-grow-1">
              <label class="form-label" for="systemd-journal-filter">Filter logs</label>
              <input class="form-control" id="systemd-journal-filter" type="search" placeholder="Search messages or levels">
            </div>
            <button type="submit" class="btn btn-outline-primary">Refresh</button>
            <div class="form-check form-switch mb-2">
              <input class="form-check-input" id="systemd-journal-live" type="checkbox" role="switch">
              <label class="form-check-label" for="systemd-journal-live">Live refresh</label>
            </div>
          </form>
          <p class="small text-muted mb-2" id="systemd-journal-status" role="status"></p>
          <div class="border rounded overflow-hidden">
            <div class="systemd-log-row d-none d-sm-grid px-3 py-2 border-bottom small fw-semibold" aria-hidden="true">
              <span>Local time</span><span>Level</span><span>Message</span>
            </div>
            <ol class="list-unstyled overflow-auto mb-0" style="max-height: 55vh" id="systemd-journal-output" tabindex="0" aria-label="Log entries in local time"></ol>
          </div>
        </div>
      </div>
    </div>
  </div>
  <script><?php require __DIR__ . '/../assets/journal.js'; ?></script>
<?php endif; ?>
