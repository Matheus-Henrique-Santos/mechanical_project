<?php

namespace App\Documents;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** The PDF could not be produced; the person sees a 503 and can try again. */
final class DocumentRenderingFailed extends HttpException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self(503, "Não foi possível gerar o PDF agora ({$reason}). Tente de novo em instantes.", $previous);
    }
}
