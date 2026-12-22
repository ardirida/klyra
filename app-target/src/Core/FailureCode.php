<?php
declare(strict_types=1);

namespace Wf\Core;

/** Le parole stabili con cui una risposta di errore dice che cosa è successo. */
enum FailureCode: string
{
    case TooLarge = 'request_too_large';
    case Overloaded = 'service_overloaded';
    case SessionRequired = 'session_required';
    case CsrfFailed = 'csrf_failed';
    case ProofSpent = 'proof_spent';
    case SecondFactorRequired = 'second_factor_required';
    case ImpersonationReadOnly = 'impersonation_read_only';
    case TooManyRequests = 'too_many_requests';
    case BadRequest = 'bad_request';
    case NotFound = 'not_found';
    case MethodNotAllowed = 'method_not_allowed';
    case Conflict = 'conflict';
    case InvalidInput = 'invalid_input';
    case Internal = 'internal_error';
    case Unavailable = 'service_unavailable';
    case Offline = 'offline';
    case ApiUnauthorized = 'api_unauthorized';
    case ApiTokenExpired = 'api_token_expired';
    case ApiForbidden = 'api_forbidden';
}
