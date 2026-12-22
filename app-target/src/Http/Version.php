<?php
declare(strict_types=1);

namespace Wf\Http;

use Wf\Core\NotFoundError;
use Wf\Core\Release;
use Wf\Core\Response;
use Wf\Core\Routes;

/** La versione in servizio, letta dal manifesto: serve davanti a un guasto per sapere quale codice risponde. */
final class Version
{
    /** Riceve il contesto della richiesta e la versione in servizio, null se manca il suo manifesto. */
    public function __construct(
        private readonly Context $context,
        private readonly ?Release $release,
    ) {
    }

    /** Il controller con la versione in servizio, letta una volta. */
    public static function from(Context $context): self
    {
        return new self($context, $context->release());
    }

    /** La versione in servizio, solo per chi gestisce l'installazione; per gli altri la pagina non esiste. */
    public function show(): Response
    {
        if (!$this->context->operator()) {
            throw new NotFoundError('Versione in servizio chiesta da chi non tiene su l\'installazione.');
        }
        $this->context->streamHead();

        return Response::html(Response::STATUS_OK, Response::view(__DIR__ . '/../View/version.php', [
            'view' => $this->context->viewAttributes(),
            'colophon' => $this->context->colophon(),
            'title' => $this->context->text('version.title'),
            'name' => $this->context->text('app.name'),
            'share' => $this->context->share(),
            'navigation' => $this->context->navigation(),
            'intro' => $this->context->text('version.intro'),
            'caption' => $this->context->text('version.caption'),
            'columns' => [
                $this->context->text('version.column.fact'),
                $this->context->text('version.column.value'),
            ],
            'rows' => $this->rows(),
            'absent' => $this->release === null ? $this->context->text('version.absent') : null,
            'statusLabel' => $this->context->text('version.status'),
            'statusPath' => Routes::DIAGNOSTICS,
            'metricsLabel' => $this->context->text('metrics.title'),
            'metricsPath' => Routes::METRICS,
        ]));
    }

    /**
     * Una riga per campo del manifesto; un campo che manca resta e lo dice.
     *
     * @return list<array{label: string, value: string}>
     */
    private function rows(): array
    {
        $release = $this->release;

        if ($release === null) {
            return [];
        }

        $unknown = $this->context->text('version.unknown');

        return [
            ['label' => $this->context->text('version.revision'), 'value' => $release->revision],
            ['label' => $this->context->text('version.built_at'), 'value' => $release->builtAt ?? $unknown],
            ['label' => $this->context->text('version.folder'), 'value' => $release->name ?? $unknown],
            [
                'label' => $this->context->text('version.files'),
                'value' => $release->files === null ? $unknown : (string) $release->files,
            ],
        ];
    }
}
