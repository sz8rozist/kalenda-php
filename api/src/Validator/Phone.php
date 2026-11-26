<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/** Telefonszám: számjegyek, szóköz, kötőjel, zárójel, elöl egy "+"; 7–15 számjeggyel. Az üres érték érvényes. */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class Phone extends Constraint
{
}
