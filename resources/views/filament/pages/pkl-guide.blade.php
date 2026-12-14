<x-filament-panels::page>
    @php
        $quickLinks = $this->quickLinks;
        $tabs = [
            'siswa' => [
                'label' => 'Siswa PKL',
                'summary' => 'Alur pengisian jurnal harian, foto realtime ber-GPS, mode kerja, dan batas waktu H+1.',
            ],
            'dudi' => [
                'label' => 'Pembimbing DUDI',
                'summary' => 'Verifikasi jurnal harian siswa binaan, pengecekan bukti foto, dan pengisian Raport PKL.',
            ],
            'guru' => [
                'label' => 'Guru Pembimbing',
                'summary' => 'Pemantauan kepatuhan siswa di Dashboard PKL, pencatatan Jurnal Guru PKL, dan evaluasi.',
            ],
            'admin' => [
                'label' => 'Admin & Waka Kurikulum',
                'summary' => 'Urutan persiapan kalender PKL, manajemen DUDI, penempatan siswa, dan rekap menyeluruh.',
            ],
        ];
    @endphp

    <div
        x-data="{ activeTab: @js($activeTab) }"
        class="scp-guide-root"
    >
        {{-- Context banner: shows detected user role and active workflow overview --}}
        <section class="scp-guide-hero" aria-label="Ringkasan Panduan PKL">
            <div class="scp-guide-hero-copy">
                <span class="scp-guide-role-pill">
                    Peran Aktif: {{ $detectedRoleLabel }}
                </span>
                <h2 class="scp-guide-hero-title">
                    Alur Lengkap Pengelolaan dan Pelaporan PKL
                </h2>
                <p class="scp-guide-hero-desc">
                    Panduan ini disusun sesuai menu aktif di sistem SCP Web dan aplikasi SCP Mobile. Tab utama otomatis diarahkan ke peran akun Anda, dan Anda tetap dapat membuka tab lain untuk memahami keterkaitan antar peran.
                </p>
            </div>
            <div class="scp-guide-hero-meta" aria-label="Aturan Kunci PKL">
                <div class="scp-guide-meta-item">
                    <span class="scp-guide-meta-label">Batas Pengisian Jurnal</span>
                    <strong class="scp-guide-meta-value">Hari-H s/d H+1 (23:59 WIB)</strong>
                </div>
                <div class="scp-guide-meta-item">
                    <span class="scp-guide-meta-label">Otoritas Validasi Jurnal</span>
                    <strong class="scp-guide-meta-value">Pembimbing Industri (DUDI)</strong>
                </div>
                <div class="scp-guide-meta-item">
                    <span class="scp-guide-meta-label">Bukti Foto Kegiatan</span>
                    <strong class="scp-guide-meta-value">Kamera Realtime + GPS</strong>
                </div>
            </div>
        </section>

        {{-- Role switcher tabs --}}
        <nav
            class="scp-guide-tabs"
            role="tablist"
            aria-label="Pilih panduan berdasarkan peran"
        >
            @foreach($tabs as $key => $tab)
                <button
                    type="button"
                    role="tab"
                    id="scp-tab-{{ $key }}"
                    aria-controls="scp-panel-{{ $key }}"
                    :aria-selected="(activeTab === '{{ $key }}').toString()"
                    @click="activeTab = '{{ $key }}'"
                    class="scp-guide-tab"
                    :class="{ 'is-active': activeTab === '{{ $key }}' }"
                >
                    <span>{{ $tab['label'] }}</span>
                    @if($detectedRoleKey === $key)
                        <span class="scp-guide-tab-tag">Anda</span>
                    @endif
                </button>
            @endforeach
        </nav>

        {{-- TAB 1: SISWA PKL --}}
        <section
            id="scp-panel-siswa"
            role="tabpanel"
            aria-labelledby="scp-tab-siswa"
            x-show="activeTab === 'siswa'"
            class="scp-guide-panel"
        >
            <div class="scp-guide-panel-head">
                <div>
                    <h3 class="scp-guide-panel-title">Panduan untuk Siswa PKL</h3>
                    <p class="scp-guide-panel-sub">{{ $tabs['siswa']['summary'] }}</p>
                </div>
                @if(! empty($quickLinks['siswa']))
                    <div class="scp-guide-quick-links">
                        @foreach($quickLinks['siswa'] as $link)
                            <a href="{{ $link['url'] }}" class="scp-guide-quick-btn">
                                {{ $link['label'] }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            <ol class="scp-guide-steps">
                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">1</span>
                    <div class="scp-guide-step-body">
                        <h4>Buka Menu Jurnal Siswa PKL</h4>
                        <p>
                            Masuk ke panel web di <strong>Manajemen PKL &gt; Jurnal Siswa PKL</strong> lalu tekan <strong>Buat</strong>, atau buka menu <strong>Jurnal PKL</strong> langsung dari beranda aplikasi <strong>SCP Mobile</strong>.
                        </p>
                    </div>
                </li>

                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">2</span>
                    <div class="scp-guide-step-body">
                        <h4>Pilih Tanggal, Status, dan Mode Kerja</h4>
                        <p>
                            Pilih <strong>Tanggal Kegiatan PKL</strong> (hari ini atau maksimal 1 hari sebelumnya). Pilih status <strong>Hadir PKL</strong>, <strong>Sakit</strong>, atau <strong>Izin</strong>. Bila berstatus <strong>Hadir PKL</strong>, pilih mode kerja sesuai penugasan: <strong>WFO</strong> (di kantor/DUDI), <strong>WFA</strong>, <strong>WFC</strong>, atau <strong>WFH</strong>. Nama DUDI akan terisi otomatis dari data penempatan aktif Anda.
                        </p>
                    </div>
                </li>

                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">3</span>
                    <div class="scp-guide-step-body">
                        <h4>Isi Uraian Kegiatan dan Ambil Foto Realtime</h4>
                        <p>
                            Tuliskan ringkasan pekerjaan yang dilakukan pada kolom <strong>Uraian Kegiatan / Pekerjaan PKL</strong>. Untuk status <strong>Hadir PKL</strong>, ambil foto langsung melalui kamera perangkat (tidak bisa unggah dari galeri). Izinkan akses kamera dan GPS agar watermark waktu WIB serta lokasi tercatat otomatis. Gunakan tombol <strong>Putar ke Kamera Depan/Belakang</strong> jika perlu mengganti lensa, lalu tekan <strong>Ambil Foto</strong>.
                        </p>
                    </div>
                </li>

                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">4</span>
                    <div class="scp-guide-step-body">
                        <h4>Simpan dan Pantau Status Validasi</h4>
                        <p>
                            Tekan <strong>Create</strong> / <strong>Simpan</strong>. Jurnal akan berstatus <strong>Menunggu</strong> sampai diperiksa Pembimbing Industri (DUDI). Selama belum berstatus <strong>Disetujui</strong> dan masih dalam batas waktu H+1, Anda masih dapat memperbaikinya jika diminta revisi.
                        </p>
                    </div>
                </li>
            </ol>

            <div class="scp-guide-callout-grid">
                <div class="scp-guide-callout scp-guide-callout--info">
                    <h4>Aturan Batas Waktu dan Revisi</h4>
                    <ul>
                        <li>Jurnal wajib diisi pada hari kegiatan atau paling lambat <strong>H+1 pukul 23:59 WIB</strong>.</li>
                        <li>Saat status <strong>Sakit</strong> atau <strong>Izin</strong>, foto kegiatan dan mode kerja tidak diwajibkan, namun uraian keterangan tetap harus diisi.</li>
                        <li>Jurnal yang sudah berstatus <strong>Disetujui</strong> oleh Pembimbing DUDI otomatis terkunci dan tidak dapat diedit lagi.</li>
                    </ul>
                </div>

                <div class="scp-guide-callout scp-guide-callout--warn">
                    <h4>Kendala Umum di Lapangan</h4>
                    <ul>
                        <li><strong>GPS belum terdeteksi:</strong> aktifkan lokasi HP, pastikan izin lokasi browser/aplikasi aktif, lalu tekan tombol <strong>Perbarui GPS</strong>.</li>
                        <li><strong>Foto tersimpan tidak langsung muncul:</strong> pada halaman Detail, foto memang dimuat secara on-demand untuk menghemat kuota. Tekan <strong>Tampilkan Gambar</strong> atau <strong>Download &amp; Tampilkan Foto</strong> untuk membukanya.</li>
                    </ul>
                </div>
            </div>
        </section>

        {{-- TAB 2: PEMBIMBING DUDI --}}
        <section
            id="scp-panel-dudi"
            role="tabpanel"
            aria-labelledby="scp-tab-dudi"
            x-show="activeTab === 'dudi'"
            x-cloak
            class="scp-guide-panel"
        >
            <div class="scp-guide-panel-head">
                <div>
                    <h3 class="scp-guide-panel-title">Panduan untuk Pembimbing Industri (DUDI)</h3>
                    <p class="scp-guide-panel-sub">{{ $tabs['dudi']['summary'] }}</p>
                </div>
                @if(! empty($quickLinks['dudi']))
                    <div class="scp-guide-quick-links">
                        @foreach($quickLinks['dudi'] as $link)
                            <a href="{{ $link['url'] }}" class="scp-guide-quick-btn">
                                {{ $link['label'] }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            <ol class="scp-guide-steps">
                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">1</span>
                    <div class="scp-guide-step-body">
                        <h4>Login dan Amankan Akun Industri</h4>
                        <p>
                            Masuk ke panel web menggunakan akun Pembimbing Industri (username dari kode/nama instansi yang diberikan sekolah). Setelah login pertama kali, segera ganti kata sandi default melalui menu <strong>Profil</strong> di pojok kanan atas.
                        </p>
                    </div>
                </li>

                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">2</span>
                    <div class="scp-guide-step-body">
                        <h4>Pantau Kehadiran Harian di Dashboard PKL</h4>
                        <p>
                            Buka <strong>Manajemen PKL &gt; Dashboard PKL</strong> untuk melihat ringkasan jumlah siswa binaan di instansi Anda, siapa saja yang sudah mengisi jurnal hari ini, dan siapa yang belum mengisi.
                        </p>
                    </div>
                </li>

                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">3</span>
                    <div class="scp-guide-step-body">
                        <h4>Validasi Jurnal Siswa PKL</h4>
                        <p>
                            Buka <strong>Manajemen PKL &gt; Jurnal Siswa PKL</strong>, lalu klik <strong>Lihat / Detail</strong> pada jurnal siswa. Tekan <strong>Tampilkan Gambar</strong> untuk memeriksa bukti foto realtime beserta watermark waktu dan lokasi GPS. Setelah diperiksa, pilih <strong>Setujui Jurnal</strong> jika sudah sesuai, atau <strong>Minta Revisi</strong> agar siswa memperbaiki isian.
                        </p>
                    </div>
                </li>

                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">4</span>
                    <div class="scp-guide-step-body">
                        <h4>Input Nilai Akhir di Raport PKL</h4>
                        <p>
                            Menjelang atau setelah periode PKL berakhir, buka <strong>Manajemen PKL &gt; Raport PKL</strong> untuk mengisikan nilai kompetensi dan sikap kerja siswa sesuai panduan rentang skor pada formulir, lalu simpan untuk diteruskan ke sekolah.
                        </p>
                    </div>
                </li>
            </ol>

            <div class="scp-guide-callout scp-guide-callout--info">
                <h4>Kewenangan Validasi DUDI</h4>
                <ul>
                    <li>Sistem membatasi persetujuan jurnal hanya untuk Pembimbing Industri dari DUDI tempat siswa ditempatkan.</li>
                    <li>Setelah Anda menekan <strong>Setujui Jurnal</strong>, catatan jurnal tersebut terkunci agar data presensi dan aktivitas siswa tidak berubah lagi.</li>
                </ul>
            </div>
        </section>

        {{-- TAB 3: GURU PEMBIMBING PKL --}}
        <section
            id="scp-panel-guru"
            role="tabpanel"
            aria-labelledby="scp-tab-guru"
            x-show="activeTab === 'guru'"
            x-cloak
            class="scp-guide-panel"
        >
            <div class="scp-guide-panel-head">
                <div>
                    <h3 class="scp-guide-panel-title">Panduan untuk Guru Pembimbing PKL</h3>
                    <p class="scp-guide-panel-sub">{{ $tabs['guru']['summary'] }}</p>
                </div>
                @if(! empty($quickLinks['guru']))
                    <div class="scp-guide-quick-links">
                        @foreach($quickLinks['guru'] as $link)
                            <a href="{{ $link['url'] }}" class="scp-guide-quick-btn">
                                {{ $link['label'] }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            <ol class="scp-guide-steps">
                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">1</span>
                    <div class="scp-guide-step-body">
                        <h4>Pantau Kepatuhan Siswa di Dashboard PKL</h4>
                        <p>
                            Buka <strong>Manajemen PKL &gt; Dashboard PKL</strong>. Data otomatis terfilter hanya untuk siswa dan DUDI bimbingan Anda. Gunakan filter tanggal, kelas, DUDI, dan status <strong>Belum Isi Jurnal</strong> untuk menindaklanjuti siswa yang belum melapor.
                        </p>
                    </div>
                </li>

                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">2</span>
                    <div class="scp-guide-step-body">
                        <h4>Tinjau Detail Jurnal Siswa PKL</h4>
                        <p>
                            Buka <strong>Manajemen PKL &gt; Jurnal Siswa PKL</strong> untuk membaca uraian kegiatan harian, mode kerja, status validasi DUDI, dan bukti foto siswa bimbingan. Peran guru pada menu ini adalah pemantauan (read-only), sedangkan persetujuan jurnal dilakukan oleh Pembimbing DUDI.
                        </p>
                    </div>
                </li>

                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">3</span>
                    <div class="scp-guide-step-body">
                        <h4>Catat Kunjungan di Jurnal Guru PKL</h4>
                        <p>
                            Setiap kali melaksanakan monitoring atau kunjungan ke DUDI, buka <strong>Manajemen PKL &gt; Jurnal Guru PKL</strong>, pilih DUDI binaan dan tanggal kunjungan, isi catatan pembinaan, lalu ambil <strong>Bukti Foto Monitoring PKL</strong> secara realtime. Laporan kunjungan dapat dicetak dari halaman tabel.
                        </p>
                    </div>
                </li>

                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">4</span>
                    <div class="scp-guide-step-body">
                        <h4>Koordinasi Penilaian Raport PKL</h4>
                        <p>
                            Pantau kelengkapan nilai siswa bimbingan di menu <strong>Manajemen PKL &gt; Raport PKL</strong> bersama Pembimbing Industri hingga seluruh siswa memiliki penilaian lengkap.
                        </p>
                    </div>
                </li>
            </ol>

            <div class="scp-guide-callout scp-guide-callout--info">
                <h4>Catatan KBM Kelas PKL</h4>
                <ul>
                    <li>Untuk kelas yang sedang berada dalam periode PKL sesuai Kalender Akademik, jadwal KBM reguler kelas tersebut otomatis ditandai <strong>Sedang PKL</strong> sehingga guru mapel tidak perlu mengisi jurnal KBM reguler untuk kelas tersebut.</li>
                </ul>
            </div>
        </section>

        {{-- TAB 4: ADMIN & WAKA KURIKULUM --}}
        <section
            id="scp-panel-admin"
            role="tabpanel"
            aria-labelledby="scp-tab-admin"
            x-show="activeTab === 'admin'"
            x-cloak
            class="scp-guide-panel"
        >
            <div class="scp-guide-panel-head">
                <div>
                    <h3 class="scp-guide-panel-title">Panduan untuk Admin &amp; Waka Kurikulum</h3>
                    <p class="scp-guide-panel-sub">{{ $tabs['admin']['summary'] }}</p>
                </div>
                @if(! empty($quickLinks['admin']))
                    <div class="scp-guide-quick-links">
                        @foreach($quickLinks['admin'] as $link)
                            <a href="{{ $link['url'] }}" class="scp-guide-quick-btn">
                                {{ $link['label'] }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            <ol class="scp-guide-steps">
                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">1</span>
                    <div class="scp-guide-step-body">
                        <h4>Tetapkan Periode PKL di Kalender Akademik</h4>
                        <p>
                            Buka <strong>Manajemen Akademik &gt; Tahun Ajaran</strong> dan tambahkan agenda pada Kalender Akademik dengan kategori <strong>Praktik Kerja Lapangan (PKL)</strong> untuk tingkat/kelas terkait. Pengaturan ini mengaktifkan pengingat Jurnal PKL siswa dan menandai status PKL di dashboard web maupun mobile.
                        </p>
                    </div>
                </li>

                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">2</span>
                    <div class="scp-guide-step-body">
                        <h4>Kelola Data DUDI / Industri dan Akun Mitra</h4>
                        <p>
                            Buka <strong>Manajemen PKL &gt; Data DUDI / Industri</strong> untuk memasukkan kode DUDI, nama instansi, pembimbing lapangan (PIC), nomor WhatsApp, dan alamat. Aktifkan opsi <strong>Auto-Generate Akun Pembimbing Industri</strong> saat membuat DUDI agar sistem otomatis membuatkan akun login mitra (password default: <code>password</code>).
                        </p>
                    </div>
                </li>

                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">3</span>
                    <div class="scp-guide-step-body">
                        <h4>Atur Penempatan PKL Siswa Kelas XII</h4>
                        <p>
                            Buka <strong>Manajemen PKL &gt; Penempatan PKL</strong> untuk memasangkan setiap siswa kelas XII dengan DUDI tujuan serta Guru Pembimbing sekolah. Setelah penempatan aktif tersimpan, nama DUDI akan otomatis terisi dan terkunci di formulir Jurnal Siswa PKL agar tidak terjadi salah ketik.
                        </p>
                    </div>
                </li>

                <li class="scp-guide-step-card">
                    <span class="scp-guide-step-num" aria-hidden="true">4</span>
                    <div class="scp-guide-step-body">
                        <h4>Monitoring Menyeluruh dan Rekap Akhir</h4>
                        <p>
                            Gunakan <strong>Dashboard PKL</strong> untuk memantau tingkat pengisian lintas kelas dan DUDI, cek kunjungan pembimbing di <strong>Jurnal Guru PKL</strong>, serta pastikan nilai seluruh siswa terisi lengkap di <strong>Raport PKL</strong>.
                        </p>
                    </div>
                </li>
            </ol>

            <div class="scp-guide-callout scp-guide-callout--warn">
                <h4>Urutan Setup yang Disarankan</h4>
                <ul>
                    <li>Pastikan <strong>Data DUDI</strong> dan <strong>Penempatan PKL</strong> sudah terisi sebelum tanggal mulai agenda PKL di Kalender Akademik agar nama tempat PKL dan ruang lingkup Guru Pembimbing / DUDI langsung tersinkron sejak hari pertama.</li>
                    <li>Jika nama DUDI diubah di menu <strong>Data DUDI / Industri</strong>, perubahan akan otomatis disinkronkan ke penempatan dan jurnal terkait.</li>
                </ul>
            </div>
        </section>
    </div>
</x-filament-panels::page>
