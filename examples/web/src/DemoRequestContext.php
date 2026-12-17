<?php

declare(strict_types=1);

namespace GouveaTech\Http\Examples\Web;

final class DemoRequestContext
{
    public readonly string $id;

    public function __construct()
    {
        $this->id = bin2hex(random_bytes(8));
    }
}
