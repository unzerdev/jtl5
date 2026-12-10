<?php

declare(strict_types=1);

namespace Plugin\s360_unzer_shop5\src\Exceptions;

final class ExpressCheckoutError extends \Exception
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
        public readonly ?string $redirectUrl = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    public static function withRedirect(
        string $message,
        string $redirectUrl,
        int $code = 0,
        ?\Throwable $previous = null
    ): self {
        return new self($message, $code, $previous, $redirectUrl);
    }

    public function hasRedirectUrl(): bool
    {
        return $this->redirectUrl !== null && $this->redirectUrl !== '';
    }
}
