<?php
declare(strict_types=1);

namespace Wf\Core;

/** Le due forme della configurazione: sigillata o in chiaro. */
enum ConfigurationForm: string
{
    case Sealed = 'sealed';
    case Plain = 'plain';
}
