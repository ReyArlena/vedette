<?php

namespace App\Http\Resources\V1;

/**
 * An event in a listing: ids, timing, environment and release only.
 */
class EventSummaryResource extends EventResource
{
    protected bool $detailed = false;
}
