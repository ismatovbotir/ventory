{{-- A selling or service page for a company not approved for it yet. Params: $kind (sells|services), $title. --}}
@extends('layouts.app')

@section('title', $title)

@section('content')
    <div class="ph"><div><h1>{{ $title }}</h1></div></div>
    @include('company.ask-note', ['kind' => $kind])
@endsection
