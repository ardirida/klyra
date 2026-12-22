<?php
declare(strict_types=1);

namespace Wf\Data;

/** Sorteggia gli identificativi pubblici con il generatore crittografico. */
final class RandomPublicIds implements PublicIdSource
{
    /** Un identificativo nuovo, sorteggiato. */
    public function next(): string
    {
        return PublicId::next();
    }
}
