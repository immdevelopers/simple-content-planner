@extends('layouts.app')

@section('content')
    <div class="wrap studio-shell">
        <x-studio-header :tabs="$tabs" :team="true" active-tab="" />
        <main class="team-workbench" aria-labelledby="notice-history-title" data-studio-scroll>
            <header class="team-mast team-page-heading">
                <h1 id="notice-history-title">Notifikasi</h1>
                <nav class="team-segment" aria-label="Filter notifikasi">
                    <a href="{{ route('team.notices.history') }}" @if (!$unreadOnly) aria-current="page" @endif>Semua</a>
                    <a href="{{ route('team.notices.history', ['unread' => 1]) }}" @if ($unreadOnly) aria-current="page" @endif>Belum dibaca</a>
                </nav>
            </header>
            <section class="team-surface team-task-inbox" aria-label="Riwayat notifikasi">
                @forelse ($notices as $notice)
                    <form method="POST" action="{{ route('team.notices.open', $notice->id) }}">
                        @csrf
                        <button type="submit" @class(['team-notice', 'is-unread' => !$notice->read_at])>
                            <strong>{{ $notice->message }}</strong>
                            <span>{{ $notice->headline }} · {{ \Illuminate\Support\Carbon::parse($notice->created_at)->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</span>
                            @if (!$notice->read_at)<span class="sr-only">Belum dibaca</span>@endif
                        </button>
                    </form>
                @empty
                    <p class="team-empty-copy">{{ $unreadOnly ? 'Tidak ada notifikasi yang belum dibaca.' : 'Belum ada notifikasi.' }}</p>
                @endforelse
                @if ($notices->hasPages())<div class="team-inbox-pagination">{{ $notices->links() }}</div>@endif
            </section>
        </main>
    </div>
@endsection
