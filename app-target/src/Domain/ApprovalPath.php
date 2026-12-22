<?php
declare(strict_types=1);

namespace Wf\Domain;

/** Le due strade di un'operazione distruttiva. */
enum ApprovalPath: string
{
    case SecondConsent = 'second_consent';
    case Reinforced = 'reinforced';
}
