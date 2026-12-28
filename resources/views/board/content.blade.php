{{-- Bagian yang diperbarui otomatis tiap menit oleh public/js/board.js. --}}
@php
    $greeting = \App\Http\Controllers\PublicBoardController::greeting();
    $sectionTitles = \App\Http\Controllers\PublicBoardController::SECTIONS;
@endphp

@if ($dayOff)
    <div class="libur">
        <span class="cap cap--libur cap--besar" style="--miring: -6deg">Libur</span>
        <div>
            <h1 class="libur__judul">Tidak ada jadwal presensi hari ini</h1>
            <p>{{ $dayOff }}</p>
            <p class="libur__sapa">{{ $greeting }}, selamat beristirahat.</p>
        </div>
    </div>
@elseif ($board['total'] === 0)
    <h1 class="judul">Daftar Hadir Guru dan Tenaga Kependidikan</h1>
    <p class="sapa">Daftar hadir tampil setelah admin sekolah menambahkan akun guru & staf.</p>
@else
    @php
        $c = $board['counts'];
        $total = $board['total'];
        $rest = array_values(array_filter([
            $c['izin'] ? $c['izin'].' izin' : null,
            $c['belum'] ? $c['belum'].' belum datang' : null,
            $c['alpa'] ? $c['alpa'].' tidak hadir tanpa keterangan' : null,
        ]));
        $restText = match (count($rest)) {
            0 => null,
            1 => $rest[0],
            default => implode(', ', array_slice($rest, 0, -1)).' dan '.end($rest),
        };

        // Baris buku: judul bagian lalu orang-orangnya, nomor urut per bagian.
        $lines = [];
        foreach (array_keys($board['sections']) as $index => $section) {
            $people = $board['sections'][$section];
            $lines[] = ['bagian' => chr(65 + $index).'. '.$sectionTitles[$section], 'jumlah' => count($people)];
            foreach ($people as $number => $person) {
                $lines[] = ['no' => $number + 1, 'orang' => $person];
            }
        }
        // Daftar panjang dibagi dua halaman berdampingan di layar lebar (TV); di HP tetap bersambung.
        $pages = [$lines];
        if (count($lines) > 10) {
            $cut = (int) ceil(count($lines) / 2);
            if (isset($lines[$cut - 1]['bagian'])) {
                $cut--;
            }
            $second = array_slice($lines, $cut);
            if (! isset($second[0]['bagian'])) {
                // Halaman kedua dimulai di tengah bagian: ulangi judulnya seperti di kertas.
                for ($i = $cut - 1; $i >= 0 && ! isset($lines[$i]['bagian']); $i--);
                array_unshift($second, ['bagian' => $lines[$i]['bagian'].' (lanjutan)', 'lanjutan' => true]);
            }
            $pages = [array_slice($lines, 0, $cut), $second];
        }
        $tilts = [-3, 1.5, -1.2, 2.4, -2.2, 0.8];
    @endphp

    @php
        // Kalimat dirangkai di sini agar tanda baca menempel tanpa spasi (semua angka berupa bilangan bulat).
        $late = $c['terlambat'] ? ', <span class="hitung hitung--terlambat">'.$c['terlambat'].'</span> di antaranya terlambat' : '';
        // Lewat tengah malam daftar mulai dari awal; sebelum presensi dibuka cukup diberi tahu jamnya.
        $opens = $schoolSettings->checkInOpens();
        // Hari kerja berbeda (mis. Sabtu): sebut siapa saja yang masuk hari ini.
        $onlyType = count($board['types'] ?? []) === 1 ? $board['types'][0] : null;
        $who = match ($onlyType) {
            \App\Enums\EmployeeType::Tendik => 'tenaga kependidikan',
            \App\Enums\EmployeeType::Guru => 'guru',
            default => 'guru &amp; staf',
        };
        $offWhy = ! empty($board['off_name']) ? ' ('.e($board['off_name']).')' : '';
        $offNote = match ($onlyType) {
            \App\Enums\EmployeeType::Tendik => ' <span class="sapa__catatan">Hari ini guru libur'.$offWhy.'; hanya tenaga kependidikan yang masuk.</span>',
            \App\Enums\EmployeeType::Guru => ' <span class="sapa__catatan">Hari ini tenaga kependidikan libur'.$offWhy.'; hanya guru yang masuk.</span>',
            default => '',
        };
        $summary = ($c['hadir'] === 0 && now()->format('H:i') < $opens
            ? 'Presensi hari ini dibuka pukul '.e(str_replace(':', '.', $opens)).'.'
            : ($c['hadir'] === $total
            ? 'Semua '.$who.' sudah hadir'.$late.'. Terima kasih!'
            : 'Hari ini <span class="hitung hitung--hadir">'.$c['hadir'].' dari '.$total.'</span> '.$who.' sudah hadir'.$late.'.'
                .($restText ? ' '.e(ucfirst($restText)).'.' : '')))
            .$offNote;
    @endphp
    <div class="isi__kepala">
        <h1 class="judul">Daftar Hadir Guru dan Tenaga Kependidikan</h1>
        <p class="sapa"><strong>{{ $greeting }}!</strong> {!! $summary !!}</p>
    </div>

    {{-- Di layar lebar hanya bagian ini yang bergulir; kop, judul, dan sapaan tetap di atas. --}}
    <div class="buku-gulir" data-scroll-box>
    <div class="buku @if (count($pages) > 1) buku--dua @endif @if ($total > 24) buku--padat @endif @unless ($showTimes) buku--tanpa-jam @endunless">
        @foreach ($pages as $pageIndex => $page)
            <table class="halaman">
                @if ($pageIndex === 0)<caption class="sr-only">Daftar hadir hari ini</caption>@endif
                <colgroup>
                    <col class="kolom-no"><col>
                    @if ($showTimes)<col class="kolom-jam"><col class="kolom-jam">@endif
                    <col class="kolom-ket">
                </colgroup>
                <thead>
                <tr>
                    <th scope="col" class="no">No.</th>
                    <th scope="col" class="nama">Nama &amp; jabatan</th>
                    @if ($showTimes)
                        <th scope="col" class="jam">Datang</th>
                        <th scope="col" class="jam">Pulang</th>
                    @endif
                    <th scope="col" class="ket">Keterangan</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($page as $line)
                    @if (isset($line['bagian']))
                        <tr class="bagian @if (! empty($line['lanjutan'])) bagian--lanjutan @endif">
                            <th scope="colgroup" colspan="{{ $showTimes ? 5 : 3 }}">
                                {{ $line['bagian'] }}@isset($line['jumlah'])<span class="bagian__jumlah">{{ $line['jumlah'] }} orang</span>@endisset
                            </th>
                        </tr>
                    @else
                        @php $person = $line['orang']; @endphp
                        <tr class="baris baris--{{ $person['status'] }}" data-key="{{ $person['key'] }}" data-status="{{ $person['status'] }}">
                            <td class="no">{{ $line['no'] }}.</td>
                            <th scope="row" class="nama">
                                <span class="nama__orang">{{ $person['name'] }}</span>
                                <span class="nama__jabatan">{{ $person['position'] }}</span>
                            </th>
                            @if ($showTimes)
                                <td class="jam @unless ($person['in']) jam--kosong @endunless" data-label="Datang">@if ($person['in']){{ $person['in'] }}@else<span class="kosong" aria-label="belum ada">–</span>@endif</td>
                                <td class="jam @unless ($person['out']) jam--kosong @endunless" data-label="Pulang">@if ($person['out']){{ $person['out'] }}@else<span class="kosong" aria-label="belum ada">–</span>@endif</td>
                            @endif
                            <td class="ket">
                                @if ($person['status'] === 'belum')
                                    <span class="ket__kosong">belum datang</span>
                                @else
                                    <span class="cap cap--{{ $person['status'] }}" style="--miring: {{ $tilts[hexdec(substr($person['key'], 0, 2)) % 6] }}deg">
                                        {{ $person['status'] === 'alpa' ? 'Tidak hadir' : $person['label'] }}
                                        @if ($person['late'] !== null)
                                            <small>{{ $person['late'] }} menit</small>
                                        @elseif ($person['until'])
                                            <small>s.d. {{ $person['until']->translatedFormat('j M') }}</small>
                                        @elseif ($person['status'] === 'alpa')
                                            <small>tanpa keterangan</small>
                                        @endif
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @endif
                @endforeach
                </tbody>
            </table>
        @endforeach
    </div>
    <p class="isi__catatan" data-updated-note>Diperbarui otomatis tiap menit · terakhir pukul {{ now()->format('H.i') }}</p>
    </div>
@endif

@if ($dayOff || $board['total'] === 0)
    <p class="isi__catatan" data-updated-note>Diperbarui otomatis tiap menit · terakhir pukul {{ now()->format('H.i') }}</p>
@endif
