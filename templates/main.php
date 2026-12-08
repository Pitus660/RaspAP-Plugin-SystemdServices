<?php

use RaspAP\Plugins\SystemdServices\Systemd;
use RaspAP\Plugins\SystemdServices\Updates;
use RaspAP\Tokens\CSRF;

if (!isset($route, $canView, $canControl, $units)) {
    http_response_code(404);
    return;
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$pageUrl = static function (int $number) use ($route, $query, $tab): string {
    return $route . '?' . http_build_query(['tab' => $tab, 'q' => $query, 'p' => $number]);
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
        <?php foreach (['managed' => 'Managed services', 'system' => 'System services', 'about' => 'About'] as $name => $label): ?>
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
        <form action="<?= $escape($route . '?tab=about') ?>" method="post">
          <?= CSRF::hiddenField() ?>
          <button type="submit" name="operation" value="update" class="btn btn-primary"<?= $canControl && $versions['configured'] && $versions['available'] ? '' : ' disabled' ?>>Update plugin</button>
        </form>
      <?php elseif ($error !== null): ?>
        <p class="alert alert-danger mb-0" role="alert"><?= $escape($error) ?></p>
      <?php else: ?>
        <?php if ($tab === 'managed' && !$canControl): ?>
          <p class="alert alert-info">Sign in as a RaspAP administrator with monitor mode disabled to manage services or view their logs.</p>
        <?php elseif ($tab === 'managed' && !$allowlist): ?>
          <p class="alert alert-info">To manage services, add them to the host allowlist using the plugin installer.</p>
        <?php endif; ?>
        <form action="<?= $escape($route) ?>" method="get" class="d-flex flex-wrap align-items-end gap-3 mb-3">
          <input type="hidden" name="tab" value="<?= $escape($tab) ?>">
          <div>
            <label for="systemd-services-query" class="form-label">Search services</label>
            <input id="systemd-services-query" type="search" class="form-control" name="q" value="<?= $escape($query) ?>" maxlength="120">
          </div>
          <button type="submit" class="btn btn-outline-primary">Filter</button>
          <?php if ($query !== ''): ?>
            <a class="btn btn-link" href="<?= $escape($route . '?tab=' . $tab) ?>">Clear</a>
          <?php endif; ?>
        </form>

        <?php if (!$units): ?>
          <p class="mb-0">No services match these filters.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead>
                <tr>
                  <th scope="col">Service</th>
                  <th scope="col">Status</th>
                  <th scope="col">Startup</th>
                  <?php if ($tab === 'managed'): ?><th scope="col">Actions</th><?php endif; ?>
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
                    <?php if ($tab === 'managed'): ?><td>
                      <?php if ($canControl && $managed): ?>
                        <button class="btn btn-outline-secondary btn-sm mb-1" type="button" data-bs-toggle="modal" data-bs-target="#systemd-journal-modal" data-journal-unit="<?= $escape($name) ?>" aria-label="Logs for <?= $escape($name) ?>">Logs</button>
                      <?php endif; ?>
                      <?php if ($actions): ?>
                        <details>
                          <summary class="text-primary" aria-label="Actions for <?= $escape($name) ?>">Manage</summary>
                          <form action="<?= $escape($pageUrl($position)) ?>" method="post" class="d-flex flex-wrap gap-1 mt-2">
                            <?= CSRF::hiddenField() ?>
                            <input type="hidden" name="unit" value="<?= $escape($name) ?>">
                            <?php foreach ($actions as $action): ?>
                              <button type="submit" name="operation" value="<?= $escape($action) ?>" class="btn btn-outline-<?= $action === 'stop' || $action === 'disable' ? 'danger' : 'primary' ?> btn-sm">
                                <?= $escape(Systemd::OPERATIONS[$action]) ?>
                              </button>
                            <?php endforeach; ?>
                          </form>
                        </details>
                      <?php else: ?>
                        <span class="small text-muted"><?= $managed && $canControl ? 'No actions available' : 'Read only' ?></span>
                      <?php endif; ?>
                    </td><?php endif; ?>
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

<?php if ($canControl && $tab === 'managed' && $units): ?>
  <div class="modal fade" id="systemd-journal-modal" tabindex="-1" aria-labelledby="systemd-journal-title" aria-hidden="true" data-journal-route="<?= $escape($route) ?>">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title h5 text-break" id="systemd-journal-title">Service logs</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <form id="systemd-journal-controls" class="d-flex flex-wrap align-items-end gap-3 mb-3">
            <div>
              <label class="form-label" for="systemd-journal-lines">Latest entries</label>
              <input class="form-control" id="systemd-journal-lines" type="number" min="1" max="<?= Systemd::MAX_LOG_ENTRIES ?>" value="100" required>
            </div>
            <button type="submit" class="btn btn-outline-primary">Refresh logs</button>
            <div class="form-check form-switch mb-2">
              <input class="form-check-input" id="systemd-journal-live" type="checkbox" role="switch">
              <label class="form-check-label" for="systemd-journal-live">Live refresh</label>
            </div>
          </form>
          <p class="small text-muted" id="systemd-journal-status" role="status"></p>
          <pre class="border rounded p-3 text-wrap text-break overflow-auto" style="max-height: 55vh" id="systemd-journal-output" tabindex="0" aria-label="Log entries"></pre>
        </div>
      </div>
    </div>
  </div>
  <script><?php require __DIR__ . '/../assets/journal.js'; ?></script>
<?php endif; ?>
