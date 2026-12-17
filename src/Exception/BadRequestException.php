<?php

declare(strict_types=1);

namespace GouveaTech\Http\Exception;

final class BadRequestException extends HttpException
{
    public function __construct(string $publicMessage = 'Bad Request')
    {
        parent::__construct(400, $publicMessage);
    }
}
