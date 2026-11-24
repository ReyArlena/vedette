Event dropped in {!! $project->name !!}

An error event was too large to store. It was {!! $size !!} and the maximum event size is {!! $limit !!}, so it was not saved and will not appear in the issue list.
@if ($othersDropped > 0)
{!! number_format($othersDropped) !!} other oversized {!! \Illuminate\Support\Str::plural('event', $othersDropped) !!} from this project {!! $othersDropped === 1 ? 'was' : 'were' !!} also dropped since the last notice.
@endif

Raise the limit in Settings, or send less from the app (very large local variables, request bodies or breadcrumbs are the usual cause).

Open settings: {!! $settingsUrl !!}
View project: {!! $projectUrl !!}

What we know about it
@foreach (['Project' => $project->name, 'Size' => $size] + $hints as $label => $value)
  {!! $label !!}: {!! $value !!}
@endforeach
