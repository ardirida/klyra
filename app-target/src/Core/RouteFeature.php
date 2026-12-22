<?php
declare(strict_types=1);

namespace Wf\Core;

/** Le funzioni che accendono o spengono rotte, ognuna con la sua chiave di configurazione. */
enum RouteFeature: string
{
    case Registrations = 'registrations';
    case Library = 'library';
    case Import = 'import';
    case Invitations = 'invitations';
    case Projections = 'projections';

    /** La chiave di configurazione che accende la funzione. */
    public function configKey(): string
    {
        return match ($this) {
            self::Registrations => Features::REGISTRATIONS,
            self::Library => Features::DEVELOPMENT,
            self::Import => Features::IMPORT,
            self::Invitations => Features::INVITATIONS,
            self::Projections => Features::PROJECTIONS,
        };
    }
}
