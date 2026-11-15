<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\EventResource;
use App\Models\Event;

class EventController extends Controller
{
    /**
     * GET /api/v1/events/{event}?frames=all&raw=1
     */
    public function show(Event $event): EventResource
    {
        return new EventResource($event);
    }
}
