<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

final class PhoneValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Phone || $value === null || $value === '') {
            return;
        }

        if (preg_match('/^\+?[0-9\s\-()]*[0-9][0-9\s\-()]*$/', (string) $value) !== 1) {
            $this->context->buildViolation('A telefonszám csak számjegyeket, szóközt, kötőjelet, zárójelet és elöl egy "+" jelet tartalmazhat.')->addViolation();

            return;
        }

        $digits = strlen(preg_replace('/\D/', '', (string) $value) ?? '');
        if ($digits < 7 || $digits > 15) {
            $this->context->buildViolation('A telefonszám formátuma nem érvényes.')->addViolation();
        }
    }
}
