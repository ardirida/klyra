<?php
declare(strict_types=1);

namespace Wf\View;

/** I componenti della libreria, in ordine di lettura. */
enum ComponentName: string
{
    case Card = 'card';
    case Table = 'table';
    case Filters = 'filters';
    case AppliedFilters = 'applied-filters';
    case SavedViews = 'saved-views';
    case Companion = 'companion';
    case Conflict = 'conflict';
    case Field = 'field';
    case Form = 'form';
    case Modal = 'modal';
    case Toast = 'toast';
    case EmptyState = 'empty-state';
    case Skeleton = 'skeleton';
    case Chart = 'chart';
    case Glossary = 'glossary';
    case Denied = 'denied';
    case Advice = 'advice';
}
