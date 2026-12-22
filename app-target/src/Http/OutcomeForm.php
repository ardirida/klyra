<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\Response;
use Wf\Core\Routes;

/** La schermata con un solo modulo e l'avviso dell'invio precedente. */
trait OutcomeForm
{
    /** La schermata, con l'avviso dell'invio precedente. */
    public function form(): Response
    {
        return Response::html(Response::STATUS_OK, $this->page(
            $this->noticeFor($this->context->query(Routes::OUTCOME)),
        ));
    }
}
