<?php
declare(strict_types=1);

namespace Wf\Data;

/** Chi sorteggia gli identificativi pubblici: un'interfaccia, così le prove possono fissarli. */
interface PublicIdSource
{
    /** Un identificativo nuovo, nella forma di PublicId::SHAPE. */
    public function next(): string;
}
