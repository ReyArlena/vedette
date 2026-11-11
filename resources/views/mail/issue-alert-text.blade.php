{!! $kind !!} in {!! $issue->project->name !!}

{!! $issue->title !!}
@if ($detail)
{!! $detail !!}
@endif
@if ($issue->culprit)
{!! $issue->culprit !!}
@endif
@if ($requestUrl)
{!! trim($requestMethod.' '.$requestUrl) !!}
@elseif ($location)
{!! $location !!}
@endif

View issue: {!! $issueUrl !!}
@foreach ($tables as $heading => $rows)

{!! $heading !!}
@foreach ($rows as $key => $value)
  {!! $key !!}: {!! $value !!}
@endforeach
@endforeach
