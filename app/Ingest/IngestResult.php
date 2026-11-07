<?php

namespace App\Ingest;

use App\Models\Event;
use App\Models\Issue;

final readonly class IngestResult
{
    public function __construct(
        public Issue $issue,
        public Event $event,
        public bool $isNewIssue,
        public bool $isRegression,
    ) {}
}
