<?php

declare(strict_types=1);

if (!interface_exists(\RaspAP\Plugins\PluginInterface::class)) {
    http_response_code(404);
    return;
}

$runtime = readlink('/usr/local/share/raspap-systemd-services/current');
if ($runtime !== false) {
    require_once $runtime . '/SystemdServices.php';
}
