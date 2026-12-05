<?php

namespace App\Exceptions;

use DomainException;

final class MileageWentBackwards extends DomainException
{
    public function __construct(public readonly int $current, public readonly int $given)
    {
        parent::__construct(sprintf(
            'A quilometragem informada (%s km) é menor que a última registrada (%s km). Confirme se o hodômetro foi trocado ou se houve erro de digitação.',
            number_format($given, 0, ',', '.'),
            number_format($current, 0, ',', '.'),
        ));
    }
}
