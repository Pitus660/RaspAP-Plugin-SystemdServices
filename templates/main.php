<?php

use RaspAP\Plugins\SystemdServices\Systemd;
use RaspAP\Tokens\CSRF;

if (!isset($route, $canView, $canControl, $units)) {
    http_response_code(404);
    return;
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$pageUrl = static function (int $number) use ($route, $query, $managedOnly): string {
    return $route . '?' . http_build_query(['q' => $query, 'managed' => $managedOnly ? '1' : '0', 'p' => $number]);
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
      <?php if (!$canControl): ?>
        <p class="alert alert-info">Read-only access. Sign in as a RaspAP administrator with monitor mode disabled to change services.</p>
      <?php elseif (!$allowlist): ?>
        <p class="alert alert-info">To manage services, add them to the host allowlist using the plugin installer.</p>
      <?php endif; ?>
      <?php if ($message !== null): ?>
        <div class="alert alert-<?= $escape($message[0]) ?>" role="status">
          <?= $escape($message[1]) ?>
          <?php if (!empty($message[2])): ?>
            <pre class="text-wrap mt-2 mb-0"><?= $escape($message[2]) ?></pre>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if ($error !== null): ?>
        <p class="alert alert-danger mb-0" role="alert"><?= $escape($error) ?></p>
      <?php else: ?>
        <form action="<?= $escape($route) ?>" method="get" class="d-flex flex-wrap align-items-end gap-3 mb-3">
          <div>
            <label for="systemd-services-query" class="form-label">Search services</label>
            <input id="systemd-services-query" type="search" class="form-control" name="q" value="<?= $escape($query) ?>" maxlength="120">
          </div>
          <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="systemd-services-managed" name="managed" value="1"<?= $managedOnly ? ' checked' : '' ?>>
            <label class="form-check-label" for="systemd-services-managed">Managed only</label>
          </div>
          <button type="submit" class="btn btn-outline-primary">Filter</button>
          <?php if ($query !== '' || $managedOnly): ?>
            <a class="btn btn-link" href="<?= $escape($route) ?>">Clear</a>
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
                  <th scope="col">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($units as $name => $unit): ?>
                  <?php
                  $managed = isset($allowlist[$name]);
                  $actions = $canControl && $managed ? Systemd::actionsFor($unit) : [];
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
                    <td>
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
                    </td>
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
