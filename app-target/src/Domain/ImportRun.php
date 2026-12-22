<?php
declare(strict_types=1);

namespace Wf\Domain;

/** I due modi di eseguire un caricamento: provare o fare. */
enum ImportRun: string
{
    case Preview = 'preview';
    case Apply = 'apply';
}
