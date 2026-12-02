@extends('layouts.app')

@section('title', 'Dashboard')
@section('body-class', 'oopy-dashboard-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/oopy/dashboard/dashboard.css') }}?v={{ filemtime(public_path('css/oopy/dashboard/dashboard.css')) }}">
@endpush

@section('app-navigation')
    @include('dashboard.partials.navigation')
@endsection

@section('content')
<div class="oopy-dashboard">
    <div class="oopy-dashboard-container">
        <section class="oopy-dashboard-progress oopy-dashboard-panel" aria-labelledby="progress-title">
            <div class="oopy-dashboard-summary">
                <div class="oopy-dashboard-section-heading">
                    <h1 id="progress-title">Progres Belajarmu</h1>
                    <strong class="oopy-dashboard-percentage">{{ $dashboard['progress_percent'] }}%</strong>
                </div>
                <p><strong data-dashboard="completed">{{ $dashboard['completed_chapters'] }} <span>/ {{ $dashboard['total_chapters'] }}</span></strong> BAB inti telah selesai.</p>
                <div class="oopy-dashboard-progress-track" role="progressbar" aria-label="Progres enam BAB inti" aria-valuenow="{{ $dashboard['progress_percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuetext="{{ $dashboard['completed_chapters'] }} dari {{ $dashboard['total_chapters'] }} BAB selesai"><span style="width: {{ $dashboard['progress_percent'] }}%"></span></div>
                <dl class="oopy-dashboard-stats" aria-label="Ringkasan kuis">
                    <div><dt>Rata-rata nilai kuis</dt><dd data-dashboard="average">{{ $dashboard['average_score_label'] }}</dd>@if ($dashboard['average_score'] === null)<span class="oopy-dashboard-stat-note">Belum ada nilai kuis</span>@endif</div>
                    <div><dt>Kuis dikerjakan</dt><dd data-dashboard="attempts">{{ $dashboard['completed_attempts'] }}</dd></div>
                </dl>
            </div>
            <div class="oopy-dashboard-recommendation">
                <p class="oopy-dashboard-next-label">Langkah berikutnya</p>
                <h2>{{ $dashboard['recommendation']['title'] }}</h2>
                <a class="btn oopy-dashboard-primary-action" href="{{ $dashboard['recommendation']['url'] }}" data-dashboard="continue">{{ $dashboard['recommendation']['action'] }}</a>
            </div>
        </section>

        <div class="oopy-dashboard-overview">
            <section class="oopy-dashboard-profile oopy-dashboard-panel" id="profil" aria-labelledby="profile-title">
                <h2 id="profile-title" class="oopy-dashboard-panel-title" tabindex="-1"><x-dashboard-icon name="user" />Data Profil</h2>
                <div class="oopy-dashboard-profile-identity">
                    <div class="oopy-dashboard-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim(auth()->user()->name), 0, 1)) }}</div>
                    <p class="oopy-dashboard-profile-name">{{ auth()->user()->name }}</p>
                </div>
                <dl class="oopy-dashboard-profile-data">
                    <div><dt>Email</dt><dd>{{ auth()->user()->email }}</dd></div>
                    <div><dt>Role Akun</dt><dd>{{ auth()->user()->role === 'admin' ? 'Admin' : 'User' }}</dd></div>
                </dl>
            </section>

            <section class="oopy-dashboard-grades oopy-dashboard-panel" aria-labelledby="grades-title">
                <div class="oopy-dashboard-section-heading">
                    <h2 id="grades-title" class="oopy-dashboard-panel-title"><x-dashboard-icon name="scores" />Daftar Nilai</h2>
                    <span class="oopy-dashboard-table-caption">Kuis BAB 1–6</span>
                </div>
                <div class="oopy-dashboard-table-wrap">
                    <table class="oopy-dashboard-grade-table">
                        <caption class="visually-hidden">Nilai kuis terbaik dan progres setiap BAB pada akunmu</caption>
                        <thead><tr><th scope="col">BAB &amp; Materi</th><th scope="col">Nilai Terbaik</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead>
                        <tbody>
                            @foreach ($dashboard['chapters'] as $chapter)
                                <tr data-dashboard-chapter="{{ $chapter['slug'] }}">
                                    <th scope="row"><span class="oopy-dashboard-chapter-number">{{ $chapter['bab'] }}</span><span>{{ $chapter['title'] }}</span></th>
                                    <td data-label="Nilai terbaik" class="oopy-dashboard-grade-value">{{ $chapter['best_score_label'] }}</td>
                                    <td data-label="Status"><span class="oopy-dashboard-status is-{{ $chapter['status'] }}">{{ $chapter['status_label'] }}</span></td>
                                    <td data-label="Aksi"><a class="oopy-dashboard-row-action is-{{ $chapter['status'] }}" href="{{ $chapter['url'] }}">{{ $chapter['action'] }}<span class="visually-hidden"> {{ $chapter['bab'] }}</span></a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="oopy-dashboard-table-note">Nilai terbaik dari kuis yang telah kamu selesaikan. Nilai minimum kelulusan {{ \App\Services\Learning\ChapterQuizScoring::format(\App\Services\Learning\ChapterQuizScoring::passingScore()) }} dari 100. Jumlah jawaban benar yang diperlukan mengikuti jumlah soal pada percobaan.</p>
            </section>
        </div>

        <div class="oopy-dashboard-coding-grid">
        <section class="oopy-dashboard-coding oopy-dashboard-panel" aria-labelledby="coding-progress-title">
            <div class="oopy-dashboard-section-heading">
                <h2 id="coding-progress-title" class="oopy-dashboard-panel-title"><x-dashboard-icon name="code" />Progres Latihan Coding</h2>
                <strong class="oopy-dashboard-percentage">{{ $dashboard['coding']['progress_percent'] }}%</strong>
            </div>
            <p>{{ $dashboard['coding']['completed_exercises'] }} dari {{ $dashboard['coding']['total_exercises'] }} latihan selesai.</p>
            <div class="oopy-dashboard-progress-track" role="progressbar" aria-labelledby="coding-progress-title" aria-valuenow="{{ $dashboard['coding']['progress_percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuetext="{{ $dashboard['coding']['completed_exercises'] }} dari {{ $dashboard['coding']['total_exercises'] }} latihan selesai"><span style="width: {{ $dashboard['coding']['progress_percent'] }}%"></span></div>
            <ul class="oopy-dashboard-coding-list">
                @foreach ($dashboard['coding']['exercises'] as $exercise)
                    <li data-dashboard-coding="{{ $exercise['key'] }}">
                        <div>
                            <h3>{{ $exercise['title'] }}</h3>
                            <span class="oopy-dashboard-status is-{{ $exercise['status'] }}">{{ $exercise['status_label'] }}</span>
                        </div>
                        <p>Nilai terbaik: <strong class="oopy-dashboard-grade-value">{{ $exercise['best_score_label'] }}</strong></p>
                        <a class="oopy-dashboard-row-action" href="{{ $exercise['url'] }}">{{ $exercise['action'] }}<span class="visually-hidden"> {{ $exercise['title'] }}</span></a>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="oopy-dashboard-coding-history oopy-dashboard-panel" aria-labelledby="coding-history-title">
            <h2 id="coding-history-title">Riwayat Latihan Coding</h2>
            @if ($dashboard['coding']['recent_activity'])
                <p class="oopy-dashboard-section-description">Maksimal lima pengerjaan terbaru.</p>
                <ol class="oopy-dashboard-activity-list">
                    @foreach ($dashboard['coding']['recent_activity'] as $activity)
                        <li>
                            <div><a href="{{ $activity['url'] }}">{{ $activity['title'] }}</a><time datetime="{{ $activity['datetime'] }}">{{ $activity['date_label'] }}</time></div>
                            <p>Skor: <strong>{{ $activity['score'] }}</strong><span class="oopy-dashboard-status {{ match ($activity['status']) { 'passed' => 'is-completed', 'error' => 'is-error', default => 'is-in_progress' } }}">{{ $activity['status_label'] }}</span></p>
                        </li>
                    @endforeach
                </ol>
            @else
                <div class="oopy-dashboard-empty"><p>Belum ada riwayat latihan coding. Pilih latihan, lalu Submit untuk menyimpan hasil penilaian resmi.</p><a href="{{ route('coding.index') }}">Buka Latihan Coding</a></div>
            @endif
        </section>
        </div>

        <details class="oopy-dashboard-additional" id="informasi">
            <summary><x-dashboard-icon name="info" /><span>Aktivitas &amp; Informasi Belajar</span><span class="oopy-dashboard-disclosure" aria-hidden="true">⌄</span></summary>
            <div class="oopy-dashboard-bottom-grid">
            <section class="oopy-dashboard-activity oopy-dashboard-panel" aria-labelledby="activity-title">
                <h2 id="activity-title">Aktivitas Terbaru</h2>
                @if ($dashboard['recent_activity'])
                    <ol class="oopy-dashboard-activity-list">
                        @foreach ($dashboard['recent_activity'] as $activity)
                            <li><div><a href="{{ $activity['url'] }}">{{ $activity['title'] }}</a><time datetime="{{ $activity['datetime'] }}">{{ $activity['date_label'] }}</time></div><p>Nilai: <strong>{{ $activity['score'] }}</strong><span class="oopy-dashboard-status {{ $activity['passed'] ? 'is-completed' : 'is-in_progress' }}">{{ $activity['passed'] ? 'Lulus' : 'Belum Lulus' }}</span></p></li>
                        @endforeach
                    </ol>
                @else
                    <div class="oopy-dashboard-empty"><p>Belum ada aktivitas belajar yang tersimpan. Mulai BAB pertama untuk membangun progres belajarmu.</p><a href="{{ $dashboard['chapters'][0]['url'] }}">Mulai Belajar <span aria-hidden="true">→</span></a></div>
                @endif
            </section>
            <section class="oopy-dashboard-information oopy-dashboard-panel" aria-labelledby="information-title">
                <h2 id="information-title" class="oopy-dashboard-panel-title"><x-dashboard-icon name="info" />Informasi Belajar</h2>
                <p>Pelajari materi Python OOP secara bertahap, lalu selesaikan kuis setiap BAB untuk membangun progresmu.</p>
                <div class="oopy-dashboard-evaluation">
                    <span class="oopy-dashboard-eyebrow">BAB 7</span>
                    <h3>Evaluasi Akhir OOPy</h3>
                    <p>Uji pemahamanmu setelah mempelajari BAB 1–6.</p>
                    <p data-dashboard="final-exam">Evaluasi Akhir: nilai terbaik <strong>{{ $dashboard['final_exam']['best_score_label'] }}</strong> / 100 dari {{ $dashboard['final_exam']['submitted'] }} percobaan terkumpul.
                        @if($dashboard['final_exam']['pending'] > 0)<span>Riwayat menunggu penilaian uraian: {{ $dashboard['final_exam']['pending'] }}.</span>@endif
                        <a href="{{ route('evaluasi.index') }}#riwayat">Lihat riwayat evaluasi</a>
                    </p>
                    <a class="btn oopy-dashboard-secondary-action" href="{{ route('evaluasi.index') }}">Buka Evaluasi Akhir</a>
                </div>
            </section>
            </div>
        </details>

        <section class="oopy-dashboard-panel oopy-dashboard-certification" aria-labelledby="dashboard-certification-title">
            <div>
                <h2 id="dashboard-certification-title" class="oopy-dashboard-panel-title">Sertifikasi OOPy</h2>
                <p>Periksa persyaratan, selesaikan simulasi penerbitan, dan unduh sertifikat Anda di satu halaman.</p>
            </div>
            <a class="oopy-dashboard-certificate-action" href="{{ route('certification.index') }}">Ambil Sertifikat</a>
        </section>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/oopy-dashboard.js') }}?v={{ filemtime(public_path('js/oopy-dashboard.js')) }}" defer></script>
@endpush
