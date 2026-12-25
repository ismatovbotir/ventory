@extends('layouts.app')

@section('title', __('Contacts and messages'))

{{-- The public site's contact details and the messages guests sent. Params: $tab, $contacts, $messages, $waiting. --}}
@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Contacts and messages') }}</h1>
            <div class="sub">{{ __('What guests see on the Contacts page of the public site, and what they wrote to you there.') }}</div>
        </div>
        <div class="acts"><a href="{{ route('site.contacts') }}" class="btn" target="_blank" rel="noopener">{{ __('View on the site') }}</a></div>
    </div>

    <nav class="tabs">
        <a href="{{ route('admin.site.index') }}" class="{{ $tab === 'messages' ? 'on' : '' }}">{{ __('Messages from the site') }}@if ($waiting) <span class="cnt">{{ $waiting }}</span>@endif</a>
        <a href="{{ route('admin.site.index', ['tab' => 'contacts']) }}" class="{{ $tab === 'contacts' ? 'on' : '' }}">{{ __('Contact details') }}</a>
    </nav>

    @if ($tab === 'contacts')
        <form method="POST" action="{{ route('admin.site.update') }}" class="card">
            @csrf @method('PUT')
            <div class="fields">
                @include('partials.field', ['name' => 'phone', 'label' => __('Phone'), 'value' => old('phone', $contacts['phone']), 'optional' => true])
                @include('partials.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'value' => old('email', $contacts['email']), 'optional' => true])
                @include('partials.field', ['name' => 'telegram', 'label' => 'Telegram', 'value' => old('telegram', $contacts['telegram']), 'optional' => true, 'hint' => __('A username like @ventory or a t.me link.')])
                @include('partials.field', ['name' => 'hours', 'label' => __('Working hours'), 'value' => old('hours', $contacts['hours']), 'optional' => true])
                <div class="fld wide">@include('partials.field', ['name' => 'address', 'label' => __('Address'), 'value' => old('address', $contacts['address']), 'optional' => true])</div>
            </div>
            <span class="hint">{{ __('Every field is optional: an empty one is not shown on the site.') }}</span>
            <div class="mt16"><button class="btn p"><x-icon name="check" size="15" /> {{ __('Save contacts') }}</button></div>
        </form>
    @else
        <div class="tbl">
            <table>
                <thead><tr><th>{{ __('From') }}</th><th>{{ __('Message') }}</th><th>{{ __('Received') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($messages as $m)
                        <tr>
                            <td><span class="b">{{ $m->name }}</span><div class="small"><a href="tel:{{ preg_replace('/[^\d+]/', '', $m->phone) }}">{{ $m->phone }}</a>@if ($m->email) · <a href="mailto:{{ $m->email }}">{{ $m->email }}</a>@endif</div></td>
                            <td style="white-space:pre-line">{{ $m->message }}</td>
                            <td class="small">{{ $m->created_at->format('d.m.Y H:i') }}<div class="muted">{{ strtoupper($m->locale) }}</div></td>
                            <td><span class="badge {{ $m->handled_at ? 'b-gry' : 'b-amb' }}">{{ $m->handled_at ? __('Handled') : __('support.new') }}</span></td>
                            <td class="row-acts">
                                @unless ($m->handled_at)
                                    <form method="POST" action="{{ route('admin.site.handle', $m) }}">@csrf<button class="btn sm"><x-icon name="check" size="15" /> {{ __('Mark as handled') }}</button></form>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">{{ __('No messages yet. They come from the Contacts page of the public site.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $messages->links() }}
    @endif
@endsection
