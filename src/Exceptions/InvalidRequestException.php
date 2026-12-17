<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Exceptions;

/** Bad HMAC, stale timestamp, unknown/expired state, missing parameter. */
class InvalidRequestException extends ShopifyException
{
}
