<?php

declare(strict_types=1);

namespace GouveaTech\Http\Exception;

final class PayloadTooLargeException extends HttpException
{
    public function __construct()
    {
        parent::__construct(413, 'Payload Too Large');
    }
}
