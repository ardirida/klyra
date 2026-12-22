<?php
declare(strict_types=1);

namespace Wf\Core\Mail;

use RuntimeException;

/** Il fallimento di una consegna; il messaggio è la causa e non porta mai corpo né indirizzo. */
final class DeliveryFailure extends RuntimeException
{
}
