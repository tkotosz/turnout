<?php

declare(strict_types=1);

namespace Turnout\Http\Input;

/** What a JSON body may be, for a step reading it: an object (fields by name), a list, or either. */
enum BodyShape
{
    /** fields by name: what `MapRequest` reads for most commands */
    case Object;

    /** a list: what `MapList` reads */
    case List;

    /** either: a command taking the whole body on one parameter (`#[FromBody(asRoot: true)]`, an array) */
    case ObjectOrList;
}
