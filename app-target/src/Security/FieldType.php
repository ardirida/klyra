<?php
declare(strict_types=1);

namespace Wf\Security;

/** I tipi che un campo di uno schema può dichiarare. */
enum FieldType: string
{
    case Text = 'text';
    case Block = 'block';
    case Email = 'email';
    case Secret = 'secret';
    case Decimal = 'decimal';
    case Number = 'number';
    case Date = 'date';
    case Code = 'code';
    case Choice = 'choice';
    case Pattern = 'pattern';
    case Encoded = 'encoded';
    case Decoy = 'decoy';
    case File = 'file';
}
