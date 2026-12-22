<?php
declare(strict_types=1);

namespace Wf\Http;

/** Perché una schermata non mostra un numero, quando il motivo non viene dal modello previsionale. */
enum ScreenReason: string
{
    case Notpursued = 'notPursued';
    case Nogoal = 'noGoal';
    case Othercurrency = 'otherCurrency';
}
