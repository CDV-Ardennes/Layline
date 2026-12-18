<?php
declare(strict_types=1);

namespace App\Domain\RaceCourse;

enum MarkKind: string
{
    /** a mark to round or pass: "1", "3" */
    case Mark = 'marque';
    /** two marks to pass between, then to round either one: "2t/2b" */
    case Gate = 'porte';
    /** an offset mark a short distance from a mark: "1a" */
    case Offset = 'degagement';
}
