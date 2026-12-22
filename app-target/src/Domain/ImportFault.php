<?php
declare(strict_types=1);

namespace Wf\Domain;

/** I motivi per cui una cella non si accetta. */
enum ImportFault: string
{
    case RequiredFault = 'required';
    case TooLong = 'too_long';
    case NotText = 'not_text';
    case NotAmount = 'not_amount';
    case NotPositive = 'not_positive';
    case TooBig = 'too_big';
    case UnknownDirection = 'unknown_direction';
    case UnknownFrequency = 'unknown_frequency';
    case BadDay = 'bad_day';
    case BadMonth = 'bad_month';
    case MonthOnMonthly = 'month_on_monthly';
    case UnknownCategory = 'unknown_category';
    case UnknownEssential = 'unknown_essential';
    case UnknownAccount = 'unknown_account';
    case NotDate = 'not_date';
    case OutOfOrder = 'out_of_order';
    case Repeated = 'repeated';
    case AlreadyThere = 'already_there';
    case Ambiguous = 'ambiguous';
    case WrongWidth = 'wrong_width';
    case NotReadable = 'not_readable';
    case OverQuota = 'over_quota';
    case Reversed = 'reversed';
}
