<?php
declare(strict_types=1);

namespace Wf\Core;

/**
 * Gli ambiti di sola lettura dell'API pubblica.
 */
enum ApiScope: string
{
    case Accounts = 'accounts:read';
    case Movements = 'movements:read';
    case Goals = 'goals:read';
}
