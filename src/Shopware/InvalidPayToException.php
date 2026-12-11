<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Shopware;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

final class InvalidPayToException extends HttpException
{
    public function __construct()
    {
        parent::__construct(
            Response::HTTP_BAD_REQUEST,
            'DHYABI_NANO_UCP__INVALID_PAY_TO',
            'The Nano pay_to address is not a checksum-valid nano_ account.',
        );
    }
}
