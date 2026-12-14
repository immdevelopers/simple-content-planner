@extends('layouts.app')

@section('title', 'Arsip jadwal')

@section('content')
<main class="wrap studio-shell team-task-page">
    <header class="team-section-heading">
        <a class="btn" href="{{ route('brands.workspace', $brand) }}">Kembali ke {{ $brand->name }}</a>
        <h1>Arsip jadwal</h1>
    </header>
    <section class="team-card">
        @forelse ($plans as $plan)
            <div class="team-card-header">
                <div><strong>{{ $plan->headline }}</strong><p>{{ $plan->formatted_schedule }}</p></div>
                @if (\App\Models\TeamWorkflow::enabled())
                    <a class="btn" href="{{ $plan->teamUrl() }}">Lihat riwayat</a>
                @else
                    <a class="btn" href="{{ route('contents.preview', $plan) }}">Lihat konten</a>
                @endif
                <form method="POST" action="{{ route('contents.restore', $plan) }}">
                    @csrf @method('PATCH')
                    <button class="btn" type="submit">Pulihkan</button>
                </form>
            </div>
        @empty
            <p>Belum ada jadwal diarsipkan.</p>
        @endforelse
        {{ $plans->links() }}
    </section>
</main>
@endsection
