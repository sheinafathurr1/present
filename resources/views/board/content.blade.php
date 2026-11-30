{{-- Bagian yang diperbarui otomatis tiap menit oleh public/js/board.js. --}}
@if ($dayOff)
    <section class="card board-off">
        <x-icon name="calendar-off" :size="32" />
        <div>
            <h2>Tidak ada jadwal presensi hari ini</h2>
            <p>{{ $dayOff }}</p>
        </div>
    </section>
@elseif ($board['total'] === 0)
    <section class="card board-off">
        <x-icon name="users" :size="32" />
        <div>
            <h2>Belum ada data guru & staf</h2>
            <p>Daftar hadir tampil setelah admin sekolah menambahkan akun guru & staf.</p>
        </div>
    </section>
@else
    @php
        $groups = \App\Http\Controllers\PublicBoardController::GROUPS;
        $counts = $board['counts'];
        $empty = ['hadir' => 'Belum ada yang hadir.', 'belum' => 'Semua sudah hadir atau izin.', 'izin' => 'Tidak ada yang izin hari ini.', 'alpa' => 'Tidak ada.'];
        // Di layar lebar (TV), kelompok terbanyak dibuat dua kolom agar muat tanpa digulir.
        $widest = max($counts) > 6 ? array_search(max($counts), $counts, true) : null;
    @endphp
    <section class="card board-summary" aria-labelledby="ringkasan-hadir">
        <div class="board-summary__head">
            <h2 id="ringkasan-hadir">Daftar hadir guru & staf</h2>
            <p class="board-summary__figure"><strong>{{ $counts['hadir'] }}</strong> dari {{ $board['total'] }} orang sudah hadir</p>
        </div>
        <div class="statusbar" aria-hidden="true">
            @foreach (['hadir' => 'hadir', 'izin' => 'izin', 'alpa' => 'alpa', 'belum' => 'belum'] as $key => $tone)
                <span class="statusbar__seg statusbar__seg--{{ $tone }} @if ($counts[$key] === 0) is-empty @endif" style="flex-grow: {{ $counts[$key] }}"></span>
            @endforeach
        </div>
        <ul class="board-counts">
            @foreach ($groups as $key => $title)
                @continue($key === 'alpa' && $counts['alpa'] === 0)
                <li class="board-tone--{{ $key }}"><span class="board-dot" aria-hidden="true"></span><strong>{{ $counts[$key] }}</strong> {{ $key === 'alpa' ? 'Tanpa keterangan' : $title }}</li>
            @endforeach
        </ul>
    </section>

    <div class="board-groups">
        @foreach ($groups as $key => $title)
            @continue($key === 'alpa' && $counts['alpa'] === 0)
            <section class="card board-group board-tone--{{ $key }} @if ($key === $widest) is-wide @endif" aria-labelledby="grup-{{ $key }}">
                <h2 class="board-group__title" id="grup-{{ $key }}">
                    <span class="board-dot" aria-hidden="true"></span>{{ $title }}
                    <span class="board-group__count"><span class="sr-only">jumlah </span>{{ $counts[$key] }}</span>
                </h2>
                @if ($counts[$key] === 0)
                    <p class="board-empty">{{ $empty[$key] }}</p>
                @else
                    <ul class="board-list">
                        @foreach ($board['groups'][$key] as $person)
                            <li class="board-person">
                                <span class="avatar avatar--sm" aria-hidden="true">{{ $person['initials'] }}</span>
                                <span class="board-person__who">
                                    <strong>{{ $person['name'] }}</strong>
                                    <span>{{ $person['position'] }}</span>
                                </span>
                                <span class="board-person__state">
                                    <span class="badge badge--{{ $person['tone'] }}">{{ $person['label'] }}</span>
                                    @if ($showTimes && $person['in'])
                                        <span class="board-person__time">
                                            @if ($person['out']) {{ $person['in'] }}–{{ $person['out'] }} @else Datang {{ $person['in'] }} @endif
                                        </span>
                                    @endif
                                    @if ($person['until'])
                                        <span class="board-person__time">s.d. {{ $person['until']->translatedFormat('j M') }}</span>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
    </div>
@endif

<p class="board-updated" data-updated-note>Diperbarui otomatis tiap menit · terakhir {{ now()->format('H:i') }}</p>
