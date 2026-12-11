<?php

declare(strict_types=1);

/**
 * webhooks — manifest hook for the "file.beforeDelete" event.
 * Returns the shared listener closure (lib/listener.php); the manager
 * registers and detaches it (deactivation stays inert, C46).
 */
require_once __DIR__ . '/../lib/bootstrap.php';

return \Webhooks\webhooks_listener('file.beforeDelete');
