{{-- Cell "Performed by" of a maintenance type. Params: $t, $agreement (null = in-house), $exceptions, $canManage. --}}
@if ($agreement)
    <div class="b">{{ __('Outsourced') }}</div>
    <div>{{ $agreement->label() }}</div>
    @if ($agreement->status() !== 'active')<div>@include('service.agreement-status')</div>@endif
@else
    <div>{{ __('In-house') }}</div>
@endif
@if ($exceptions)<div class="muted">{{ __('Exceptions: :count', ['count' => $exceptions]) }}</div>@endif
@if ($canManage)<a href="{{ route('mtemplates.performers', $t) }}">{{ __('Change') }}</a>@endif
