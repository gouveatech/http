<?php

declare(strict_types=1);

namespace GouveaTech\Http\Routing;

use InvalidArgumentException;

/** An explicit container service ID and public method selected during route registration. */
final class ControllerAction
{
    public function __construct(
        public readonly string $serviceId,
        public readonly string $method,
    ) {
        if (trim($serviceId) === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $method) !== 1) {
            throw new InvalidArgumentException('Controller actions require an explicit service ID and public method name.');
        }
    }
}
