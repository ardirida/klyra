<?php
declare(strict_types=1);

namespace Wf\Security;

/** I tipi di soggetto per cui si conta, ciascuno per conto proprio. */
enum SubjectType: string
{
    case Origin = 'origin';
    case Identity = 'identity';
    case Network = 'network';
    case Proof = 'proof';
}
