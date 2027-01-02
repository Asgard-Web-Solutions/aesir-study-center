@extends('layouts.app2', ['heading' => "What's New"])

@section('content')

    <x-card.main title="What's New">
        @forelse ($releaseNotes as $note)
            {{-- Unescaped on purpose: x-card.mini escapes the title itself. --}}
            <x-card.mini title="{!! $note['title'] !!}">
                <x-text.dim>{{ $note['date']->format('F j, Y') }}</x-text.dim>
                <div id="markdown" class="w-full">{!! $note['html'] !!}</div>
            </x-card.mini>
        @empty
            <x-text.main>There are no release notes yet.</x-text.main>
        @endforelse
    </x-card.main>

@endsection
